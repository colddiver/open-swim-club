<?php
declare(strict_types=1);

namespace App\Controller\Admin\Payment;

use App\Controller\AppController;
use App\Model\Table\ClubCoachesSeasonPracticesTable;
use App\Model\Table\ClubCoachesTable;
use App\Model\Table\ClubExpensesTable;
use App\Model\Table\PaymentItemsTable;
use App\Model\Table\PaymentsTable;
use App\Model\Table\SeasonsTable;
use App\Model\Table\UsersTable;
use App\Service\CoachPayableService;
use App\Service\RefundService;
use App\Service\StripeService;
use Cake\Core\Configure;
use Cake\I18n\Date;
use Cake\Log\Log;

/**
 * Admin Staff Payouts Controller
 *
 * Manages outbound payments to coaches and other club staff via Stripe Connect.
 */
class StaffPayoutsController extends AppController
{
    /**
     * Tables this controller reaches for, held as properties so its actions can read
     * `$this->Thing` rather than fetching one each time.
     *
     * Declared rather than conjured: PHP 8.2 deprecates creating a property that was never
     * declared, and in debug mode CakePHP renders each deprecation into the page before any header
     * is sent -- which then makes every redirect from the controller fail with "headers already
     * sent". The assignments themselves are unchanged.
     */
    protected PaymentsTable $Payments;
    protected PaymentItemsTable $PaymentItems;
    protected ClubCoachesTable $ClubCoaches;
    protected ClubCoachesSeasonPracticesTable $ClubCoachesSeasonPractices;
    protected ClubExpensesTable $ClubExpenses;
    protected SeasonsTable $Seasons;
    protected UsersTable $Users;

    public function initialize(): void
    {
        parent::initialize();
        $this->Payments                    = $this->fetchTable('Payments');
        $this->PaymentItems                = $this->fetchTable('PaymentItems');
        $this->ClubCoaches                 = $this->fetchTable('ClubCoaches');
        $this->ClubCoachesSeasonPractices  = $this->fetchTable('ClubCoachesSeasonPractices');
        $this->ClubExpenses              = $this->fetchTable('ClubExpenses');
        $this->Seasons                     = $this->fetchTable('Seasons');
        $this->Users                       = $this->fetchTable('Users');
    }

    // ── Index: list all outbound payments ─────────────────────────────────────

    public function index(): void
    {
        $payments = $this->paginate(
            $this->Payments->find('outbound')
                ->contain(['Users', 'PaymentTypes'])
                ->orderBy(['Payments.created' => 'DESC'])
        );
        $this->set(compact('payments'));
    }

    // ── View: one payout detail ────────────────────────────────────────────────

    public function view(string $id): void
    {
        $payment = $this->Payments->find()
            ->where(['Payments.id' => $id, 'Payments.direction' => 'outbound'])
            ->contain(['Users', 'PaymentTypes', 'PaymentItems'])
            ->firstOrFail();

        $this->set(compact('payment'));
    }

    // ── Unpaid: coaches with unpaid practices for a season ───────────────────

    public function unpaid(): void
    {
        $seasons = $this->Seasons->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['Seasons.start_date' => 'DESC'])
            ->toArray();

        $seasonId = $this->request->getQuery('season_id');
        $coachSummaries = [];

        if ($seasonId) {
            // Load all assignments where is_paid = false for this season, excluding cancelled practices.
            $assignments = $this->ClubCoachesSeasonPractices->find()
                ->where(['ClubCoachesSeasonPractices.is_paid' => false])
                ->innerJoinWith('SeasonPractices', fn($q) => $q->where(['SeasonPractices.is_cancelled' => false]))
                ->contain([
                    'ClubCoaches' => [
                        'conditions' => ['ClubCoaches.season_id' => $seasonId],
                        'Users',
                    ],
                    'SeasonPractices',
                ])
                ->all()
                ->filter(fn($a) => $a->club_coach !== null);

            // Compute per-coach totals and default per-practice fees.
            foreach ($assignments as $a) {
                $coachId = $a->club_coach_id;
                if (!isset($coachSummaries[$coachId])) {
                    $coachSummaries[$coachId] = [
                        'coach'       => $a->club_coach,
                        'assignments' => [],
                    ];
                }
                $a->set('default_fee', $this->_defaultFee($a->club_coach, $a->season_practice));
                $coachSummaries[$coachId]['assignments'][] = $a;
            }
        }

        $this->set(compact('seasons', 'seasonId', 'coachSummaries'));
    }

    /**
     * What one practice defaults to costing, derived from the coach's rate.
     *
     * `fee` is a rate and `fee_type` names its unit: a per-practice rate applies
     * once per practice, an hourly rate is scaled by how long that particular
     * practice runs. This used to divide the fee by the number of assigned
     * practices, reading the field as a season total -- which paid a coach on
     * $52.50 per practice $1.75 a session. Nothing here is binding: every line is
     * editable on the payout screen, this only seeds it.
     */
    private function _defaultFee(?object $coach, ?object $practice): float
    {
        $rate = (float)($coach?->get('fee') ?? 0);
        if ($rate <= 0) {
            return 0.0;
        }
        if (($coach?->get('fee_type') ?? 'hourly') !== 'hourly') {
            return round($rate, 2);
        }

        // Hourly: scale by the practice's length. A practice missing either end
        // of its window falls back to a single hour rather than to zero, so the
        // line arrives visible and wrong-looking instead of silently free.
        $start = $practice?->get('start_time');
        $end   = $practice?->get('end_time');
        if (!$start || !$end) {
            return round($rate, 2);
        }
        $minutes = ((int)$end->format('H') * 60 + (int)$end->format('i'))
                 - ((int)$start->format('H') * 60 + (int)$start->format('i'));

        return $minutes > 0 ? round($rate * ($minutes / 60), 2) : round($rate, 2);
    }

    // ── Pay: confirm and process payout for one coach ────────────────────────

    /**
     * Pay a coach for practices they have already coached.
     *
     * Shows only what is actually owed -- practices that have happened, were not cancelled, and
     * have not been paid -- grouped by month, because coaches are paid by the month far more often
     * than by the practice.
     *
     * The list used to be every unpaid assignment, which in a season generated months ahead meant
     * offering to pay for work nobody had done yet, all of it ticked by default.
     */
    public function pay(string $coachId): ?\Cake\Http\Response
    {
        $coach = $this->ClubCoaches->find()
            ->where(['ClubCoaches.id' => $coachId])
            ->contain(['Users', 'Seasons'])
            ->firstOrFail();

        $payable  = new CoachPayableService();
        $months   = $payable->groupedByMonth($coachId);
        $seasonId = $coach->season_id;

        // Seed each line from the coach's rate. The template previously read a $defaultFeeDollars
        // the controller never set, so every line rendered with an empty amount.
        $defaultFees = [];
        foreach ($months as $month) {
            foreach ($month['assignments'] as $a) {
                $defaultFees[$a->id] = $this->_defaultFee($coach, $a->season_practice);
            }
        }

        $expenseTypes = $this->fetchTable('ClubExpenseTypes')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();

        if ($this->request->is(['post', 'put'])) {
            return $this->_processPayout($coach, $payable->query($coachId)->all(), $expenseTypes);
        }

        /*
         * Whether the provider can pay this coach directly, and how far along setting that up is.
         * Three states, and the screen says something different for each -- "not set up" and
         * "started but unfinished" need different things from the treasurer.
         */
        $payee        = $coach->user;
        $connectState = 'none';
        if (!empty($payee->provider_payout_account_id)) {
            $connectState = $payee->provider_payout_onboarding_complete ? 'ready' : 'pending';
        }

        $stripeConfigured = (new StripeService())->isConfigured();

        $this->set(compact(
            'coach',
            'months',
            'defaultFees',
            'expenseTypes',
            'seasonId',
            'connectState',
            'stripeConfigured',
        ));

        return null;
    }

    // ── Onboard: initiate Stripe Connect for a user ──────────────────────────

    public function onboard(string $userId): ?\Cake\Http\Response
    {
        $user = $this->Users->get($userId);

        $stripe = new StripeService();
        if (!$stripe->isConfigured()) {
            $this->Flash->error(__('Stripe is not configured.'));
            return $this->redirect(['action' => 'unpaid']);
        }

        try {
            if (empty($user->provider_payout_account_id)) {
                $user->provider_payout_account_id          = $stripe->createConnectAccount(
                    $user->email,
                    $user->full_name,
                );
                $user->provider_payout_onboarding_complete = false;
                $this->Users->save($user);
            }

            $baseUrl = $this->request->scheme() . '://' . $this->request->host();

            return $this->redirect($stripe->createOnboardingLink(
                $user->provider_payout_account_id,
                $baseUrl . '/admin/payment/staff-payouts/onboard-return/' . $userId,
                $baseUrl . '/admin/payment/staff-payouts/onboard/' . $userId,
            ));

        } catch (\Exception $e) {
            Log::error('[StripeConnect] onboard() error for user ' . $userId . ': ' . $e->getMessage());
            $this->Flash->error(__('Could not start Stripe onboarding: {0}', $e->getMessage()));
            return $this->redirect(['action' => 'unpaid']);
        }
    }

    // ── Onboard return: Stripe redirects here after onboarding ───────────────

    public function onboardReturn(string $userId): void
    {
        $user = $this->Users->get($userId);
        $payoutState = null;

        $stripe = new StripeService();
        if ($stripe->isConfigured() && !empty($user->provider_payout_account_id)) {
            try {
                // Being sent back here is not the same as having finished: the coach can close
                // the tab part way through, or the provider can hold the account for review. Ask
                // whether it can actually receive money rather than assume the return trip means
                // it can -- believing otherwise shows the club a coach it cannot in fact pay.
                $payoutState = $stripe->connectAccountState($user->provider_payout_account_id, 3);
                $user->provider_payout_onboarding_complete = $payoutState['transfers'] === 'active';
                $this->Users->save($user);
            } catch (\Exception $e) {
                Log::error('[StripeConnect] onboardReturn() error: ' . $e->getMessage());
            }
        }

        $this->set(compact('user', 'payoutState'));
    }

    // ── Private: process the payout POST ─────────────────────────────────────

    private function _processPayout(
        \App\Model\Entity\ClubCoach $coach,
        iterable $assignments,
        array $expenseTypes
    ): \Cake\Http\Response {
        $data          = $this->request->getData();
        $selectedIds   = array_filter((array)($data['assignment_ids'] ?? []));
        $fees          = (array)($data['fees'] ?? []);
        $expenseTypeId = (int)($data['club_expense_type_id'] ?? 0);
        $notes         = trim((string)($data['notes'] ?? ''));
        $userId        = $this->request->getAttribute('identity')?->id;

        if (empty($selectedIds)) {
            $this->Flash->error(__('Please select at least one practice.'));
            return $this->redirect(['action' => 'pay', $coach->id]);
        }

        if (!$expenseTypeId) {
            $this->Flash->error(__('Please select an expense type.'));
            return $this->redirect(['action' => 'pay', $coach->id]);
        }

        // Resolve assignments by ID and validate fees.
        $assignmentMap = [];
        foreach ($assignments as $a) {
            $assignmentMap[$a->id] = $a;
        }

        $totalCents = 0;
        $selected   = [];
        foreach ($selectedIds as $aId) {
            if (!isset($assignmentMap[$aId])) continue;
            $feeCents = (int)round((float)($fees[$aId] ?? 0) * 100);
            if ($feeCents < 0) {
                $this->Flash->error(__('Fees cannot be negative.'));
                return $this->redirect(['action' => 'pay', $coach->id]);
            }
            $selected[]  = ['assignment' => $assignmentMap[$aId], 'fee_cents' => $feeCents];
            $totalCents += $feeCents;
        }

        if ($totalCents <= 0) {
            $this->Flash->error(__('Total payout amount must be greater than zero.'));
            return $this->redirect(['action' => 'pay', $coach->id]);
        }

        $payee  = $coach->user;
        $method = (string)($data['payment_method'] ?? '');

        /*
         * Two quite different things share this screen, and the difference is whether money moves.
         *
         * The provider can pay the coach directly, which really does send it. Everything else --
         * a transfer from the club's own bank, a cheque, cash -- the treasurer does themselves, and
         * pressing the button only writes down that they did. Both end in the same ledger entries,
         * because from the books' side a coach paid is a coach paid.
         */
        $isConnect = $method === 'stripe_connect';
        if (!$isConnect && !in_array($method, RefundService::MANUAL_METHODS, true)) {
            $this->Flash->error(__('Choose how this payment is being made.'));

            return $this->redirect(['action' => 'pay', $coach->id]);
        }

        $transfer = null;
        if ($isConnect) {
            if (empty($payee->provider_payout_account_id) || !$payee->provider_payout_onboarding_complete) {
                $this->Flash->error(__('This coach has not finished setting up card payouts.'));

                return $this->redirect(['action' => 'pay', $coach->id]);
            }

            $stripe = new StripeService();
            if (!$stripe->isConfigured()) {
                $this->Flash->error(__('The payment provider is not configured.'));

                return $this->redirect(['action' => 'pay', $coach->id]);
            }

            $currency = strtolower(Configure::read('App.currency', 'cad'));

            try {
                $transfer = $stripe->createTransfer(
                    $totalCents,
                    $currency,
                    $payee->provider_payout_account_id,
                    [
                        'coach_id'  => (string)$coach->id,
                        'season_id' => (string)$coach->season_id,
                        'user_id'   => (string)$payee->id,
                    ]
                );
            } catch (\Stripe\Exception\ApiErrorException $e) {
                Log::error('[StripeConnect] Transfer failed for coach ' . $coach->id . ': ' . $e->getMessage());
                $this->Flash->error(__('The transfer failed: {0}', $e->getMessage()));

                return $this->redirect(['action' => 'pay', $coach->id]);
            }
        }

        /*
         * Create payment record.
         *
         * `payment_type_id` was never set here, and the column has no default, so this row could
         * never be inserted -- the payout died on save every time, *after* the transfer had already
         * gone out. Money left the club's balance and nothing recorded it.
         *
         * The type mirrors how the money moved, which is what `PaymentLedgerService` does for every
         * other payment, so these group with the rest on the finance screens instead of alone.
         */
        $typeCode = $isConnect ? 'stripe' : $method;
        $payment = $this->Payments->newEntity([
            'payment_type_id'          => $this->fetchTable('PaymentTypes')->idForCode($typeCode),
            'user_id'                  => $payee->id,
            'direction'                => 'outbound',
            'amount'                   => $totalCents / 100,
            'fee'                      => 0,
            'provider'                 => $isConnect ? 'stripe_connect' : $method,
            // 'manual' is what this application writes wherever the club moved the money itself.
            'provider_transaction_id'  => $isConnect ? $transfer->id : 'manual',
            'provider_transfer_id'       => $isConnect ? $transfer->id : null,
            'provider_transfer_status'   => $isConnect ? ($transfer->object ?? 'transfer') : null,
            'provider_payout_account_id' => $isConnect ? $payee->provider_payout_account_id : null,
            'status'                   => 'succeeded',
            'raw_metadata'             => $isConnect ? json_encode($transfer->toArray()) : null,
            'notes'                    => $notes ?: null,
        ]);
        $payment->created_by  = $userId;
        $payment->modified_by = $userId;

        /*
         * The id comes from the saved row, not from one made up beforehand.
         *
         * `id` is not in Payment::$_accessible, so passing it to newEntity() dropped it in silence
         * and CakePHP generated a different one. Everything written afterwards -- the payment items,
         * the season expense, the page this redirects to -- pointed at a payment that did not
         * exist, which is the quietest way to lose a payout there is.
         */
        if (!$this->Payments->save($payment)) {
            Log::error(sprintf(
                '[StaffPayouts] Could not save payment record for coach %s (%s): %s',
                $coach->id,
                $isConnect ? 'transfer ' . $transfer->id : $method,
                json_encode($payment->getErrors()),
            ));
            $this->Flash->error($isConnect
                ? __('The transfer was sent but could not be recorded. Transfer ID: {0}', $transfer->id)
                : __('The payment could not be recorded. Nothing has been marked as paid.'));

            return $this->redirect(['action' => 'index']);
        }

        $paymentId = $payment->id;

        // Create payment_items + mark practices paid.
        foreach ($selected as $s) {
            $this->PaymentItems->save($this->PaymentItems->newEntity([
                'payment_id'  => $paymentId,
                'model'       => 'ClubCoachesSeasonPractices',
                'foreign_key' => $s['assignment']->id,
                'amount'      => $s['fee_cents'] / 100,
            ]));

            $a = $s['assignment'];
            $a->is_paid   = true;
            $a->coach_fee = $s['fee_cents'] / 100;
            $this->ClubCoachesSeasonPractices->save($a);
        }

        // Auto-create season_expense.
        $expense = $this->ClubExpenses->newEntity([
            // The ledger names its owner rather than carrying a season column;
            // passing season_id wrote nothing at all, and the row failed on a
            // missing `model` -- after the transfer had already gone out.
            'model'                => 'Seasons',
            'foreign_key'          => (string)$coach->season_id,
            'club_expense_type_id' => $expenseTypeId,
            'payment_id'           => $paymentId,
            'amount'               => $totalCents / 100,
            'date'                 => Date::now()->format('Y-m-d'),
        ]);
        // Set description translation.
        $expenseTypeLabel = $expenseTypes[$expenseTypeId] ?? 'Staff Payment';
        // Through translation() rather than set('_translations', [...]): the
        // behaviour expects translation entities and raw arrays only survive the
        // marshaller, so this threw on save -- after the Stripe transfer had
        // already gone out, which is the worst point in the sequence to fail.
        $descriptions = [
            'en' => $expenseTypeLabel . ' — ' . $payee->full_name . ' (' . count($selected) . ' practices)',
            'fr' => $expenseTypeLabel . ' — ' . $payee->full_name . ' (' . count($selected) . ' pratiques)',
        ];
        foreach ($descriptions as $locale => $description) {
            $expense->translation($locale)->set('description', $description);
        }
        $expense->setDirty('_translations', true);
        $expense->created_by  = $userId;
        $expense->modified_by = $userId;
        $this->ClubExpenses->save($expense);

        $this->Flash->success($isConnect
            ? __(
                'Payment of ${0} sent to {1} (reference {2}).',
                number_format($totalCents / 100, 2),
                $payee->full_name,
                $transfer->id,
            )
            : __(
                'Recorded a payment of ${0} to {1}. No money has moved — pay it yourself.',
                number_format($totalCents / 100, 2),
                $payee->full_name,
            ));
        return $this->redirect(['action' => 'view', $paymentId]);
    }
}
