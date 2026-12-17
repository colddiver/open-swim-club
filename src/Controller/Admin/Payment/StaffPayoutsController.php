<?php
declare(strict_types=1);

namespace App\Controller\Admin\Payment;

use App\Controller\AppController;
use App\Lib\AlreadyPaidException;
use App\Model\Entity\ClubCoach;
use App\Model\Entity\Payment;
use App\Model\Table\ClubCoachesSeasonPracticesTable;
use App\Model\Table\ClubCoachesTable;
use App\Model\Table\PaymentsTable;
use App\Model\Table\SeasonsTable;
use App\Model\Table\UsersTable;
use App\Service\CoachPayableService;
use App\Service\CoachPayouts;
use App\Service\CoachPayoutSetup;
use App\Service\RefundService;
use App\Service\RequestThrottle;
use App\Service\StripeService;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Log\Log;
use Stripe\Exception\ApiErrorException;
use Throwable;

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
    protected ClubCoachesTable $ClubCoaches;
    protected ClubCoachesSeasonPracticesTable $ClubCoachesSeasonPractices;
    protected SeasonsTable $Seasons;
    protected UsersTable $Users;

    public function initialize(): void
    {
        parent::initialize();
        $this->Payments                    = $this->fetchTable('Payments');
        $this->ClubCoaches                 = $this->fetchTable('ClubCoaches');
        $this->ClubCoachesSeasonPractices  = $this->fetchTable('ClubCoachesSeasonPractices');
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
                        'ClubCoachRoles',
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
    public function pay(string $coachId): ?Response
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
        $invitedAt = CoachPayoutSetup::invitedAt($payee);

        $stripeConfigured = (new StripeService())->isConfigured();

        $this->set(compact(
            'coach',
            'months',
            'defaultFees',
            'expenseTypes',
            'seasonId',
            'connectState',
            'invitedAt',
            'stripeConfigured',
        ));

        return null;
    }

    // ── Invite: ask a coach to set up being paid to their bank account ───────

    public function invite(string $userId): ?Response
    {
        $this->request->allowMethod(['post']);
        /** @var \App\Model\Entity\User $coach */
        $coach = $this->Users->get($userId);
        $setup = new CoachPayoutSetup();
        $back = $this->referer(['action' => 'unpaid']);

        if (!$setup->isForCoach($coach->id)) {
            throw new NotFoundException();
        }
        if (!(new StripeService())->isConfigured()) {
            $this->Flash->error(__('Stripe is not configured.'));

            return $this->redirect($back);
        }
        // They may have finished since, and not come back to say so.
        $setup->refresh($coach);
        if ($coach->provider_payout_onboarding_complete) {
            $this->Flash->success(
                __('{0} has finished setting this up, and can be paid now.', $coach->get('full_name')),
            );

            return $this->redirect($back);
        }
        if (!$setup->emailIsOn()) {
            // phpcs:ignore Generic.Files.LineLength.TooLong
            $message = __('The email for this is switched off, under Email → Triggers, so nothing was sent. You can give {0} this address yourself: {1}', $coach->get('full_name'), CoachPayoutSetup::url());
            $this->Flash->error($message);

            return $this->redirect($back);
        }
        if (RequestThrottle::forAccountLinks()->hit($this->request, $coach->email)) {
            $this->Flash->error(__('That address has been sent several messages already. Please wait a little while.'));

            return $this->redirect($back);
        }

        $setup->invite($coach, $this->request->getAttribute('identity')?->getIdentifier());
        $this->Flash->success(__('An email is on its way to {0}, with a link to set this up.', $coach->email));

        return $this->redirect($back);
    }

    // ── Private: process the payout POST ─────────────────────────────────────

    private function _processPayout(
        ClubCoach $coach,
        iterable $assignments,
        array $expenseTypes
    ): Response {
        $data          = $this->request->getData();
        $selectedIds   = array_filter((array)($data['assignment_ids'] ?? []));
        $fees          = (array)($data['fees'] ?? []);
        $expenseTypeId = (int)($data['club_expense_type_id'] ?? 0);
        $notes         = trim((string)($data['notes'] ?? ''));
        $userId        = $this->request->getAttribute('identity')?->id;

        if (empty($selectedIds)) {
            $this->Flash->error(__('Please select at least one practice.'));

            return $this->redirect($this->_keepingReturn(['action' => 'pay', $coach->id]));
        }

        if (!array_key_exists($expenseTypeId, $expenseTypes)) {
            $this->Flash->error(__('Please select an expense type.'));

            return $this->redirect($this->_keepingReturn(['action' => 'pay', $coach->id]));
        }

        // Resolve assignments by ID and validate fees.
        $assignmentMap = [];
        foreach ($assignments as $a) {
            $assignmentMap[$a->id] = $a;
        }

        // By assignment: one named twice is still one practice.
        $cents = [];
        foreach ($selectedIds as $aId) {
            if (!isset($assignmentMap[$aId])) continue;
            $cents[$aId] = (int)round((float)($fees[$aId] ?? 0) * 100);
            if ($cents[$aId] < 0) {
                $this->Flash->error(__('Fees cannot be negative.'));

                return $this->redirect($this->_keepingReturn(['action' => 'pay', $coach->id]));
            }
        }

        if (array_diff(array_filter($selectedIds, 'is_string'), array_keys($cents)) !== []) {
            $this->Flash->error((new AlreadyPaidException())->getMessage());

            return $this->redirect($this->_keepingReturn(['action' => 'pay', $coach->id]));
        }

        if (array_sum($cents) <= 0) {
            $this->Flash->error(__('Total payout amount must be greater than zero.'));

            return $this->redirect($this->_keepingReturn(['action' => 'pay', $coach->id]));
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

            return $this->redirect($this->_keepingReturn(['action' => 'pay', $coach->id]));
        }

        if ($isConnect) {
            if (empty($payee->provider_payout_account_id) || !$payee->provider_payout_onboarding_complete) {
                $this->Flash->error(__('This coach has not finished setting up card payouts.'));

                return $this->redirect($this->_keepingReturn(['action' => 'pay', $coach->id]));
            }

            if (!(new StripeService())->isConfigured()) {
                $this->Flash->error(__('The payment provider is not configured.'));

                return $this->redirect($this->_keepingReturn(['action' => 'pay', $coach->id]));
            }
        }

        try {
            $payment = (new CoachPayouts())->pay($coach, $cents, $method, [
                'expenseTypeId' => $expenseTypeId,
                'notes' => $notes ?: null,
                'actorId' => $userId,
            ]);
        } catch (AlreadyPaidException $e) {
            $this->Flash->error($e->getMessage());

            return $this->redirect($this->_keepingReturn(['action' => 'pay', $coach->id]));
        } catch (ApiErrorException $e) {
            Log::error('[StaffPayouts] Transfer refused for coach ' . $coach->id, ['exception' => $e]);
            $this->Flash->error(__('The transfer failed: {0}', $e->getMessage()));

            return $this->redirect($this->_keepingReturn(['action' => 'pay', $coach->id]));
        } catch (Throwable $e) {
            Log::error('[StaffPayouts] Could not record a payment to coach ' . $coach->id, ['exception' => $e]);
            $this->Flash->error(__('The payment could not be recorded. Nothing has been marked as paid.'));

            return $this->redirect($this->_keepingReturn(['action' => 'pay', $coach->id]));
        }

        if ($isConnect) {
            $this->_saySent($payment, $payee->full_name);
        } else {
            $this->Flash->success(__(
                'Recorded a payment of ${0} to {1}. No money has moved — pay it yourself.',
                number_format((float)$payment->amount, 2),
                $payee->full_name,
            ));
        }

        return $this->redirect($this->_safeRedirect(['action' => 'view', $payment->id]));
    }

    /**
     * Settle a payout the provider never answered about. Asking again cannot pay the coach twice.
     */
    public function finish(string $id): Response
    {
        $this->request->allowMethod(['post']);
        /** @var \App\Model\Entity\Payment $payment */
        $payment = $this->Payments->find('outbound')
            ->where(['Payments.id' => $id, 'Payments.provider' => 'stripe_connect'])
            ->contain(['Users'])
            ->firstOrFail();

        try {
            $payment = (new CoachPayouts())->finish($payment);
        } catch (ApiErrorException $e) {
            Log::error('[StaffPayouts] Transfer refused for payment ' . $id, ['exception' => $e]);
            $this->Flash->error(__(
                'The payment provider refused this payment: {0} Nothing was sent, and its practices can be paid again.',
                $e->getMessage(),
            ));

            return $this->redirect(['action' => 'index']);
        }
        $this->_saySent($payment, (string)$payment->user?->full_name);

        return $this->redirect(['action' => 'view', $id]);
    }

    private function _saySent(Payment $payment, string $payee): void
    {
        if ($payment->status === 'succeeded') {
            $this->Flash->success(__(
                'Payment of ${0} sent to {1} (reference {2}).',
                number_format((float)$payment->amount, 2),
                $payee,
                $payment->provider_transfer_id,
            ));

            return;
        }
        // phpcs:ignore Generic.Files.LineLength.TooLong
        $this->Flash->warning(__('The payment provider did not answer, so it is not known yet whether the money was sent. Do not pay this again: press “Finish this payment” in a few minutes.'));
    }
}
