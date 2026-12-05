<?php
declare(strict_types=1);

namespace App\Controller\Admin\Season;

use App\Controller\AppController;
use App\Model\Entity\SeasonMembership;
use App\Model\Table\SeasonMembershipsTable;
use App\Service\GoverningBodyName;
use App\Service\MembershipMarginService;
use App\Service\MembershipPaymentService;
use App\Service\SeasonWarnings;
use Cake\Http\Response;
use Cake\I18n\Number;
use IntlDateFormatter;

/**
 * Memberships Controller
 *
 * @property \App\Model\Table\SeasonMembershipsTable $SeasonMemberships
 */
class MembershipsController extends AppController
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
    protected SeasonMembershipsTable $SeasonMemberships;

    public function initialize(): void
    {
        parent::initialize();
        $this->SeasonMemberships = $this->fetchTable('SeasonMemberships');
    }

    public function index()
    {
        $memberships = $this->paginate($this->SeasonMemberships->find()->contain(['Users', 'Seasons', 'SeasonMembershipPackages']));
        $this->set(compact('memberships'));
    }

    /**
     * The governing-body year this membership falls in, and what has been filed.
     *
     * @return array{0: object|null, 1: object|null, 2: string|null}
     */
    private function _governingBodyContext(\Cake\Datasource\EntityInterface $membership): array
    {
        $season = $membership->get('season')
            ?? $this->SeasonMemberships->Seasons->get($membership->get('season_id'));
        if (!$season->get('club_governing_body_year_id')) {
            return [null, null, null];
        }

        $year = $this->fetchTable('ClubGoverningBodyYears')->find()
            ->contain(['ClubGoverningBodies'])
            ->where(['ClubGoverningBodyYears.id' => $season->get('club_governing_body_year_id')])
            ->first();
        if (!$year) {
            return [null, null, null];
        }

        $registration = $this->fetchTable('ClubGoverningBodyRegistrations')->find()
            ->where([
                'user_id' => $membership->get('user_id'),
                'club_governing_body_year_id' => $year->id,
            ])
            ->first();

        return [$year, $registration, $year->club_governing_body?->name];
    }

    /**
     * File this swimmer with the governing body, or take the filing back.
     *
     * The same record the season's registrations tab writes -- one row per
     * member per governing-body year -- so both screens agree, and the fee the
     * club owes follows from it either way.
     */
    public function markGoverningBody(string $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $membership = $this->SeasonMemberships->get($id, contain: ['Seasons']);
        [$year] = $this->_governingBodyContext($membership);
        $back    = $this->_safeRedirect(['action' => 'view', $id]);

        if (!$year) {
            $this->Flash->error(__('This season has no governing-body year recorded, so there is nothing to register against.'));

            return $this->redirect($back);
        }

        $registrations = $this->fetchTable('ClubGoverningBodyRegistrations');
        $existing = $registrations->find()
            ->where(['user_id' => $membership->user_id, 'club_governing_body_year_id' => $year->id])
            ->first();

        if ($this->request->getData('registered')) {
            $entity = $existing ?? $registrations->newEntity([
                'user_id'                     => $membership->user_id,
                'club_governing_body_year_id' => $year->id,
                'registered_on'               => date('Y-m-d'),
            ]);
            $number = trim((string)$this->request->getData('registration_number'));
            $entity->set('registration_number', $number !== '' ? $number : null);
            $registrations->save($entity);
            $this->Flash->success(__('Recorded as registered with {0}.', $year->club_governing_body?->name ?? __('the governing body')));
        } elseif ($existing) {
            $registrations->delete($existing);
            $this->Flash->success(__('No longer recorded as registered.'));
        }

        // The membership carries a copy of the answer for the screens that read
        // it per row; keep it in step with what was just filed.
        $this->SeasonMemberships->updateAll(
            ['is_registered_with_governing_body' => (bool)$this->request->getData('registered')],
            ['user_id' => $membership->user_id, 'season_id' => $membership->season_id]
        );

        return $this->redirect($back);
    }

    public function view($id = null)
    {
        $membership = $this->SeasonMemberships->get($id, contain: [
                // The swimmer's own details, which is what somebody filing this
                // registration on the governing body's website is reading off.
                'Users' => ['Locations', 'SwimGenders'],
                'Seasons',
                'SeasonMembershipPackages',
                'SwimAgeGroups',
                'SeasonPractices',
                'SeasonMembershipRebates' => ['SeasonRebateTypes'],
            ]);
        $totalPaid = $this->SeasonMemberships->amountPaid((string)$membership->id);
        // Every payment with what is still refundable on it, so the registrar can
        // take money in and hand it back from the one screen.
        $ledger         = $this->SeasonMemberships->paymentLedger((string)$membership->id);
        $paymentMethods = $this->_offlinePaymentMethods();
        $refundReasons  = $this->fetchTable('PaymentRefundReasons')->listForPicker();
        // Closed books: the screen hides what the controller would refuse anyway.
        $season         = $membership->season
            ?? $this->SeasonMemberships->Seasons->get($membership->season_id);
        $lockState      = $this->SeasonMemberships->Seasons->financialLockState($season);
        // The rebate panel lives here as well as on the edit form: applying a
        // discount is a routine registrar act, and making it require the full
        // edit screen invites accidental edits to everything else on it.
        $rebateTypesData = $this->_rebateTypesData();
        $amountDue       = $this->SeasonMemberships->amountDue($membership);

        // Filing a swimmer with the governing body happens here as much as on
        // the season's registrations tab: the registrar is already on this
        // screen, reading the details off it.
        [$govYear, $govRegistration, $govBodyName] = $this->_governingBodyContext($membership);

        // What this one registration left the club with, which is not what it was
        // charged: the processor keeps its cut of a payment even after the payment
        // is handed back, and the governing body bills the club for the swimmer
        // either way.
        $margin = (new MembershipMarginService())->for(
            (string)$membership->id,
            (float)($membership->total_cost ?? 0),
            (bool)$membership->is_registered_with_governing_body,
        );

        /*
         * Whatever the season's Overview is saying about this registration, said here too.
         *
         * The overview names the problem and this is the page it sends you to, so arriving to a
         * screen that looks ordinary is how a warning survives being clicked on.
         */
        $warnings = (new SeasonWarnings())
            ->forMemberships($season, $season->get('club_governing_body_year_id'));

        // Which manual payments the registrar may delete as entered in error, and why not.
        $deleteBlockers = (new MembershipPaymentService())
            ->deletionBlockers((string)$id, $ledger['refundable']);

        $this->set('margin', $margin);
        $this->set('warnings', $warnings[(string)$membership->get('id')] ?? []);
        $this->set(compact(
            'membership',
            'totalPaid',
            'rebateTypesData',
            'amountDue',
            'ledger',
            'paymentMethods',
            'refundReasons',
            'lockState',
            'deleteBlockers',
            'govYear',
            'govRegistration',
            'govBodyName',
        ));
    }

    /**
     * Admin-created registration (Workflow C). Creates a draft membership for a
     * new or existing member, optionally applies a rebate and records an
     * already-received offline payment. The member is later emailed (manually,
     * via sendInvitation) to accept the waiver and pay any balance.
     */
    public function add()
    {
        $membership = $this->SeasonMemberships->newEmptyEntity();

        if ($this->request->is('post')) {
            $data    = $this->request->getData();
            $actorId = $this->request->getAttribute('identity')?->id;

            $userId   = $this->_resolveMemberUserId($data);
            $seasonId = (int)($data['season_id'] ?? 0);
            $pkgId    = !empty($data['season_membership_package_id']) ? (int)$data['season_membership_package_id'] : null;

            if ($userId !== null && $seasonId && $pkgId) {
                try {
                    $membership = $this->SeasonMemberships->getConnection()->transactional(
                        fn() => $this->_createAdminRegistration($data, $userId, $seasonId, $pkgId, $actorId)
                    );

                    // "Save & invite" sends the branded invitation now; "Save draft"
                    // just creates it. Either way land on the view page (where the
                    // Send Invitation button lives).
                    if (($data['submit_action'] ?? 'draft') === 'invite') {
                        $result = $this->_dispatchMembershipInvitation((string)$membership->id);
                        if ($result['status'] === 'sent') {
                            $this->Flash->success(__('Registration created and invitation sent to {0}.', $result['email']));
                        } else {
                            $this->Flash->success(__('The registration draft has been created.'));
                            $this->_flashInvitation($result);
                        }
                    } else {
                        $this->Flash->success(__('The registration draft has been created. Send the invitation from this page when you are ready.'));
                    }

                    return $this->redirect(['action' => 'view', $membership->id]);
                } catch (\Throwable $e) {
                    \Cake\Log\Log::error('[MembershipAdd] failed: ' . $e->getMessage());
                    $this->Flash->error(__('The registration could not be created. Please check the details and try again.'));
                }
            } elseif ($userId !== null) {
                $this->Flash->error(__('Please choose a season and a membership package.'));
            }
            // else: _resolveMemberUserId already flashed the reason.
        }

        $this->_setMembershipFormVars($membership);
    }

    /**
     * Persist an admin-created draft membership plus its optional rebate and
     * optional already-received offline payment. Runs inside a transaction.
     */
    private function _createAdminRegistration(array $data, string $userId, int $seasonId, int $pkgId, ?string $actorId): \App\Model\Entity\SeasonMembership
    {
        $memberships = $this->SeasonMemberships;
        $pkg = $memberships->SeasonMembershipPackages->find()
            ->where(['SeasonMembershipPackages.id' => $pkgId])->first();
        $fee = (float)($pkg->fee ?? 0);

        $user = $memberships->Users->find()
            ->select(['id', 'date_of_birth'])->where(['Users.id' => $userId])->first();
        $swimAgeGroupId = $this->fetchTable('SwimAgeGroups')->idForDateOfBirth($user?->date_of_birth);

        $membership = $memberships->newEntity([
            'user_id'                           => $userId,
            'season_id'                         => $seasonId,
            'season_membership_package_id'      => $pkgId,
            'swim_age_group_id'                 => $swimAgeGroupId,
            'total_cost'                        => $fee,
            'is_paid'                           => false,
            'is_complete'                       => false,
            'is_cancelled'                      => false,
            'is_coach_membership'               => false,
            'is_admin_created'                  => true,
            'is_registered_with_governing_body' => !empty($data['is_registered_with_governing_body']),
            'wizard_step'                       => 2,
        ]);
        $membership->set('created_by', $actorId, ['guard' => false]);
        $membership->set('modified_by', $actorId, ['guard' => false]);
        $memberships->saveOrFail($membership);

        // Optional rebate.
        $rebateTypeId = (int)($data['rebate_type_id'] ?? 0);
        $rebateAmount = (float)($data['rebate_amount'] ?? 0);
        if ($rebateTypeId && $rebateAmount > 0) {
            $rebates = $this->fetchTable('SeasonMembershipRebates');
            $rebate  = $rebates->newEntity([
                'season_membership_id'  => $membership->id,
                'season_rebate_type_id' => $rebateTypeId,
                'amount'                => $rebateAmount,
                'notes'                 => trim($data['rebate_notes'] ?? '') ?: null,
            ]);
            $rebate->set('created_by', $actorId, ['guard' => false]);
            $rebate->set('modified_by', $actorId, ['guard' => false]);
            $rebates->saveOrFail($rebate);
            $membership->total_cost = max(0, round($fee - $rebateAmount, 2));
            $memberships->saveOrFail($membership);
        }

        // Optional payment already received offline (eTransfer / cash / cheque…).
        if (!empty($data['payment_received'])) {
            $method = (string)($data['payment_method'] ?? 'cash');
            $amount = ($data['payment_amount'] ?? '') !== ''
                ? (float)$data['payment_amount']
                : (float)$membership->total_cost;
            if ($amount > 0) {
                (new \App\Service\MembershipPaymentService())->record($membership, [
                    'amount'                => $amount,
                    'method'                => $method,
                    'status'                => 'succeeded',
                    'providerTransactionId' => trim($data['payment_reference'] ?? '') ?: 'offline',
                    'actorId'               => $actorId,
                    'notes'                 => __('Payment received offline, recorded by admin at registration.'),
                ]);
                if ($memberships->amountDue($membership) <= 0) {
                    $membership->is_paid = true;
                    $memberships->saveOrFail($membership);
                }
            }
        }

        return $membership;
    }

    /**
     * Resolve the member for an admin-created registration: an existing user
     * (autocomplete) or a newly created guest user (magic-link auth). Returns
     * null and flashes an error when the input is invalid.
     */
    private function _resolveMemberUserId(array $data): ?string
    {
        $mode = $data['member_mode'] ?? 'existing';

        if ($mode === 'new') {
            $email = strtolower(trim($data['new_email'] ?? ''));
            $first = trim($data['new_first_name'] ?? '');
            $last  = trim($data['new_last_name'] ?? '');
            if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $first === '' || $last === '') {
                $this->Flash->error(__('For a new member, provide a valid email, first name and last name.'));
                return null;
            }
            $Users = $this->fetchTable('Users');
            // Admins don't know the swimmer's date of birth; the member supplies
            // it (and a password) when they complete their profile on first login.
            $user  = $Users->find()->where(['Users.email' => $email])->first()
                ?? $Users->findOrCreateGuest($email, $first, $last);

            return (string)$user->id;
        }

        $userId = (string)($data['user_id'] ?? '');
        if ($userId === '') {
            $this->Flash->error(__('Please select a member.'));
            return null;
        }
        return $userId;
    }

    /**
     * Shared view variables for the create-registration form.
     */
    private function _setMembershipFormVars(\App\Model\Entity\SeasonMembership $membership): void
    {
        $users = $this->SeasonMemberships->Users->find('list', keyField: 'id', valueField: 'full_name')
            ->orderBy(['Users.last_name' => 'ASC'])->toArray();
        $seasons = $this->SeasonMemberships->Seasons->find('list')
            ->orderBy(['Seasons.start_date' => 'DESC'])->toArray();
        // Packages grouped by season so the form can show only the chosen
        // season's packages ([season_id => [pkg_id => name]]).
        $packagesBySeason = $this->SeasonMemberships->SeasonMembershipPackages
            ->find('list', keyField: 'id', valueField: 'name', groupField: 'season_id')
            ->toArray();
        $packageFees = $this->SeasonMemberships->SeasonMembershipPackages
            ->find()->select(['id', 'fee'])->all()
            ->combine('id', 'fee')->toArray();
        $rebateTypesData = $this->_rebateTypesData();
        $paymentMethods  = $this->_offlinePaymentMethods();
        $governingBodyName = $this->_governingBodyName(null);

        $this->set(compact('membership', 'users', 'seasons', 'packagesBySeason', 'packageFees', 'rebateTypesData', 'paymentMethods', 'governingBodyName'));
    }

    /**
     * Rebate types keyed by id, with the data the form's auto-fill JS needs.
     */
    private function _rebateTypesData(): array
    {
        $data = [];
        foreach ($this->fetchTable('SeasonRebateTypes')->find('translations')->all() as $rt) {
            $data[$rt->id] = [
                'name'          => $rt->name ?? $rt->code,
                'is_percentage' => (bool)$rt->is_percentage,
                'amount'        => (float)$rt->amount,
                'max_amount'    => $rt->max_amount ? (float)$rt->max_amount : null,
            ];
        }
        return $data;
    }

    /**
     * Offline payment methods ([code => translated name]) for recording a
     * payment received outside the system. Excludes Stripe (online only), which
     * is also what recordPayment() validates the submitted method against.
     */
    private function _offlinePaymentMethods(): array
    {
        $out = [];
        $types = $this->fetchTable('PaymentTypes')->find('translations')
            ->where(['PaymentTypes.code IN' => ['cash', 'cheque', 'etransfer', 'paypal', 'staff']])
            ->all();
        foreach ($types as $t) {
            $out[$t->code] = $t->name ?? $t->code;
        }
        return $out;
    }

    /**
     * What to call the governing body here.
     *
     * The season's own body when it has one, the club's otherwise -- the add form has no season
     * chosen yet and should still name the real body. One definition, in
     * {@see \App\Service\GoverningBodyName}, because this used to exist twice with the two copies
     * disagreeing about which body to pick when a club has more than one.
     */
    private function _governingBodyName(?int $seasonId): string
    {
        return GoverningBodyName::forSeasonOrClub($seasonId) ?? __('the swimming governing body');
    }

    /**
     * Manually email the member their "complete your registration" invitation
     * (waiver + payment). Always the site-branded membership.admin_created email
     * — never CakeDC's generic magic-link email. For guest accounts (no password)
     * the branded email carries a one-time magic-login link; existing accounts
     * get a link that routes through normal sign-in. Stamps invitation_sent_at so
     * the admin can see it went out and avoid double-sending.
     */
    public function sendInvitation(string $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $this->_flashInvitation($this->_dispatchMembershipInvitation($id));

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * Send the branded registration invitation and stamp invitation_sent_at.
     * Shared by sendInvitation() and add()'s "Save & invite" path.
     *
     * @return array{status: string, email: ?string}
     *         status = 'sent' | 'no_email' | 'trigger_disabled' | 'error'
     */
    private function _dispatchMembershipInvitation(string $id): array
    {
        $membership = $this->SeasonMemberships->get($id, contain: ['Users', 'Seasons', 'SeasonMembershipPackages']);
        $user  = $membership->user;
        $email = $user->email ?? null;
        if (!$user || empty($email)) {
            return ['status' => 'no_email', 'email' => null];
        }

        // The invite is the branded, configurable email; report rather than
        // silently no-op if an admin disabled its trigger.
        if (!$this->fetchTable('EmailTriggers')->exists(['event_key' => 'membership.admin_created', 'is_active' => true])) {
            return ['status' => 'trigger_disabled', 'email' => $email];
        }

        $Users  = $this->fetchTable('Users');
        $tokens = [];

        try {
            // Embed a one-time magic-login link so the recipient is signed in with
            // a single click — new/guest members (who have no password) and
            // existing members alike — then routed into the resume flow (which
            // sends a guest through profile completion first). Without this the
            // link would land on /login and require a password.
            $extra = is_array($user->additional_data) ? $user->additional_data : [];
            $extra['post_login_redirect'] = '/seasons/membership/' . $membership->id;
            $user->additional_data = $extra;
            $user->setDirty('additional_data', true);
            $Users->saveOrFail($user);

            $token = $Users->issueLoginToken($user);
            $tokens['membership.action_url'] = \Cake\Routing\Router::url(
                '/users/single-token-login?token=' . $token,
                true
            );

            // Tell the member how long the sign-in link lasts and how to get a fresh one.
            $loginUrl = \Cake\Routing\Router::url('/login', true);
            $tokens['membership.link_note'] = '<p style="font-size:13px;color:#666;">'
                . __('For your security, this sign-in link is valid for 24 hours. If it has expired, request a new one from the <a href="{0}">sign-in page</a>.', $loginUrl)
                . '</p>';

            (new \App\Service\Email\EmailDispatcher())->dispatch('membership.admin_created', $membership, [
                'force'   => true,
                'tokens'  => $tokens,
                'subject' => ['email' => $email, 'name' => $user->first_name ?? '', 'locale' => $user->preferred_language ?? null],
            ]);

            $membership->set('invitation_sent_at', \Cake\I18n\DateTime::now(), ['guard' => false]);
            $membership->set('modified_by', $this->request->getAttribute('identity')?->id ?? $user->id, ['guard' => false]);
            $this->SeasonMemberships->saveOrFail($membership);

            return ['status' => 'sent', 'email' => $email];
        } catch (\Throwable $e) {
            \Cake\Log\Log::error('[MembershipInvite] send failed for ' . $id . ': ' . $e->getMessage());

            return ['status' => 'error', 'email' => $email];
        }
    }

    /**
     * Flash the outcome of _dispatchMembershipInvitation().
     *
     * @param array{status: string, email: ?string} $result
     */
    private function _flashInvitation(array $result): void
    {
        switch ($result['status']) {
            case 'sent':
                $this->Flash->success(__('Invitation sent to {0}.', $result['email']));
                break;
            case 'no_email':
                $this->Flash->error(__('This member has no email address on file.'));
                break;
            case 'trigger_disabled':
                $this->Flash->error(
                    __('The registration-invitation email is currently disabled. Enable it under <a href="/admin/email/triggers">Admin → Email → Triggers</a>, then send again.'),
                    ['escape' => false]
                );
                break;
            default:
                $this->Flash->error(__('The invitation could not be sent. Please try again later.'));
        }
    }

    public function edit($id = null)
    {
        $membership = $this->SeasonMemberships->get($id, contain: [
                'Seasons',
                'SeasonMembershipPackages',
                'SeasonMembershipRebates' => ['SeasonRebateTypes'],
            ]);

        if ($this->request->is(['patch', 'post', 'put'])) {
            $data = $this->request->getData();
            // Cancelling is its own screen (see cancel()), because it has to settle
            // the money at the same time. Dropping the field here means a stale tab
            // still carrying the old checkbox cannot quietly flip it either way.
            unset($data['is_cancelled'], $data['cancelled_at'], $data['cancellation_notes']);
            $membership = $this->SeasonMemberships->patchEntity($membership, $data);

            // The price can also be typed straight in here, and changing it changes what is owed.
            // Only then is the flag re-derived: leaving it alone otherwise keeps the Paid checkbox
            // on this form meaning what it says, for the registrar who ticks it on a membership
            // settled in a way the ledger does not know about.
            if ($membership->isDirty('total_cost')) {
                $membership->is_paid = $this->SeasonMemberships->amountDue($membership) <= 0;
            }

            $membership->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
            if ($this->SeasonMemberships->save($membership)) {
                $this->Flash->success(__('The membership has been saved.'));
                return $this->redirect(['action' => 'view', $id]);
            }
            $this->Flash->error($this->_formatEntityErrors($membership->getErrors()));
        }

        $users           = $this->SeasonMemberships->Users->find('list', keyField: 'id', valueField: 'full_name')->orderBy(['Users.last_name' => 'ASC'])->toArray();
        $seasons         = $this->SeasonMemberships->Seasons->find('list')->orderBy(['Seasons.start_date' => 'DESC'])->toArray();
        $membershipPackages = $this->SeasonMemberships->SeasonMembershipPackages->find('list', limit: 200, keyField: 'id', valueField: 'name');
        $practices       = $this->SeasonMemberships->SeasonPractices->find('list', limit: 200);

        $rebateTypesData   = $this->_rebateTypesData();
        $governingBodyName = $this->_governingBodyName($membership->season_id);

        // Net amount already paid (succeeded inbound minus refunds).
        $totalPaid = $this->SeasonMemberships->amountPaid((string)$membership->id);

        // A Stripe charge on record means an overpayment can be auto-refunded;
        // otherwise the refund must be issued (and recorded) manually.
        $stripeChargeId = $this->_findStripeChargeId((string)$membership->id);

        // The same payments card as the view screen, so money can be taken in, refunded or
        // deleted as entered in error from here too (FB-0043). The old card listed amount,
        // status and date only: a full refund read as a second payment of the same amount,
        // and a cash payment looked exactly like a card one. Its forms come back here.
        assert($membership instanceof SeasonMembership);
        $this->set($this->_paymentsCardVars($membership));
        $this->set('returnTo', '/admin/season/memberships/edit/' . $membership->id);

        $this->set(compact('membership', 'users', 'seasons', 'membershipPackages', 'practices', 'rebateTypesData', 'totalPaid', 'stripeChargeId', 'governingBodyName'));
    }

    /**
     * What the shared payments card (element admin/membership_payments_card) needs,
     * apart from where its forms should send the registrar back to.
     *
     * @return array<string, mixed>
     */
    private function _paymentsCardVars(SeasonMembership $membership): array
    {
        $memberships = $this->SeasonMemberships;
        $reasons = $this->fetchTable('PaymentRefundReasons');

        $id        = (string)$membership->id;
        $ledger    = $memberships->paymentLedger($id);
        $season    = $membership->season ?? $memberships->Seasons->get($membership->season_id);
        $lockState = $memberships->Seasons->financialLockState($season);

        return [
            'ledger'         => $ledger,
            'totalPaid'      => $memberships->amountPaid($id),
            'amountDue'      => $memberships->amountDue($membership),
            'paymentMethods' => $this->_offlinePaymentMethods(),
            'refundReasons'  => $reasons->listForPicker(),
            'lockState'      => $lockState,
            'booksClosed'    => (bool)$lockState['locked'],
            // Which manual payments may be deleted as entered in error, and why not.
            'deleteBlockers' => (new MembershipPaymentService())->deletionBlockers($id, $ledger['refundable']),
        ];
    }

    /**
     * Record a payment the club received outside Stripe -- cash at the pool, a
     * cheque, an e-transfer. The registrar has the money in hand; this makes the
     * ledger say so, which is what drives amount-due, the paid flag, and what can
     * later be refunded.
     */
    public function recordPayment(string $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $membership = $this->SeasonMemberships->get($id, contain: ['SeasonMembershipPackages']);
        if ($blocked = $this->_blockedByClosedBooks($membership)) {
            return $blocked;
        }
        $back = $this->_membershipRedirect($id);

        $method = (string)$this->request->getData('method');
        $amount = round((float)$this->request->getData('amount'), 2);

        // Stripe money arrives through Stripe; letting it be typed in here would
        // invent a charge that cannot be refunded and that no webhook agrees with.
        if (!array_key_exists($method, $this->_offlinePaymentMethods())) {
            $this->Flash->error(__('Choose how the payment was received.'));

            return $this->redirect($back);
        }

        if ($amount <= 0) {
            $this->Flash->error(__('Enter a payment amount greater than zero.'));

            return $this->redirect($back);
        }

        $actorId = $this->request->getAttribute('identity')?->id ?? $membership->user_id;
        $notes   = trim((string)$this->request->getData('notes'));

        (new \App\Service\MembershipPaymentService())->record($membership, [
            'amount'                => $amount,
            'method'                => $method,
            'status'                => 'succeeded',
            'providerTransactionId' => trim((string)$this->request->getData('reference')) ?: 'offline',
            'actorId'               => $actorId,
            'notes'                 => $notes !== '' ? $notes : __('Payment received offline, recorded by an administrator.'),
        ]);

        $money = \Cake\I18n\Number::currency($amount);
        $due   = $this->SeasonMemberships->amountDue($membership);

        if ($due <= 0 && !$membership->is_paid) {
            $membership->is_paid = true;
            $membership->set('modified_by', $actorId, ['guard' => false]);
            $this->SeasonMemberships->saveOrFail($membership);
            $this->Flash->success(__('Recorded a payment of {0}. The membership is now paid in full.', $money));
        } elseif ($due > 0) {
            $this->Flash->success(__('Recorded a payment of {0}. {1} is still owing.', $money, \Cake\I18n\Number::currency($due)));
        } else {
            $this->Flash->success(__('Recorded a payment of {0}.', $money));
        }

        return $this->redirect($back);
    }

    /**
     * Delete a manual payment that was recorded in error.
     *
     * Not a refund: nothing goes back to the member and nobody is emailed, the ledger
     * simply stops claiming money that never arrived. So it is refused for anything a
     * refund is the honest answer to -- a card payment, a payment already refunded in
     * part or in full, a payment that also covers another record -- and for a season
     * whose books are closed. See MembershipPaymentService::deletionBlockers().
     */
    public function deletePayment(string $id, string $paymentId): Response
    {
        $this->request->allowMethod(['post', 'delete']);

        $memberships = $this->SeasonMemberships;
        $membership = $memberships->get($id);
        assert($membership instanceof SeasonMembership);
        $blocked = $this->_blockedByClosedBooks($membership);
        if ($blocked !== null) {
            return $blocked;
        }
        $back = $this->_membershipRedirect($id);

        $entries = array_values(array_filter(
            $memberships->refundablePayments($id),
            fn($e) => (string)$e['payment']->id === $paymentId,
        ));
        if ($entries === []) {
            $this->Flash->error(__('That payment is not on this membership.'));

            return $this->redirect($back);
        }

        $service  = new MembershipPaymentService();
        $blockers = $service->deletionBlockers($id, $entries);
        if (!array_key_exists($paymentId, $blockers)) {
            $this->Flash->error(__(
                'Only a payment recorded by hand can be deleted. '
                . 'A card payment is given back with a refund, which also tells the member.',
            ));

            return $this->redirect($back);
        }
        if ($blockers[$paymentId] !== null) {
            $this->Flash->error(__('This payment cannot be deleted. {0}', $blockers[$paymentId]));

            return $this->redirect($back);
        }

        $payment = $entries[0]['payment'];
        $service->delete($payment);

        $identity = $this->request->getAttribute('identity');
        $this->_syncPaidFlagAfterRefund($membership, $identity !== null ? (string)$identity->id : $membership->user_id);

        $this->Flash->success(__(
            'The {0} payment recorded on {1} has been deleted. The member was not notified.',
            Number::currency($entries[0]['amount']),
            $payment->created?->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE]) ?? '—',
        ));

        return $this->redirect($back);
    }

    /**
     * Refund part or all of a payment on a membership.
     *
     * The amount is spread across the membership's payments by
     * MembershipRefundService, which sends back through Stripe whatever Stripe
     * took and records the rest as handed back at the bank.
     *
     * Called with no payment chosen -- which is how the overpayment button on the
     * edit screen calls it -- it refunds the difference between what was paid and
     * what is now owed.
     */
    public function refund(string $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $membership = $this->SeasonMemberships->get($id, contain: ['SeasonMembershipPackages']);
        if ($blocked = $this->_blockedByClosedBooks($membership)) {
            return $blocked;
        }
        $back = $this->_membershipRedirect($id);

        $paymentId = (string)$this->request->getData('payment_id') ?: null;
        $entries   = $this->SeasonMemberships->refundablePayments($id);

        // The edit screen's overpayment button names neither a payment nor a
        // reason, because there is only one thing it can mean.
        $isOverpayment = $paymentId === null && $this->request->getData('refund_type') === null;
        $reasonId      = $this->_refundReasonId($this->request->getData('payment_refund_reason_id'))
            ?? ($isOverpayment ? $this->fetchTable('PaymentRefundReasons')->idForCode('overpayment') : null);

        if ($paymentId !== null) {
            $entries = array_values(array_filter($entries, fn($e) => (string)$e['payment']->id === $paymentId));
        }
        $refundable = round((float)array_sum(array_column($entries, 'refundable')), 2);

        if ($refundable <= 0) {
            $this->Flash->error(__('There is no payment left to refund on this membership.'));

            return $this->redirect($back);
        }

        $refund = $this->_requestedRefund($membership, $id, $refundable);
        if ($refund === null) {
            return $this->redirect($back);
        }

        $actorId = $this->request->getAttribute('identity')?->id ?? $membership->user_id;
        $result  = (new \App\Service\MembershipRefundService())
            ->issue(
                $membership,
                $refund,
                $reasonId,
                $actorId,
                $paymentId,
                $this->_refundFormToken(),
                (string)$this->request->getData('refund_method') ?: null,
            );

        $this->_flashRefund($result);
        $this->_syncPaidFlagAfterRefund($membership, $actorId);

        return $this->redirect($back);
    }

    /**
     * Put a registration back in front of the member so they can pay by card.
     *
     * A registration ticked "paid" that never took any money is a dead end for the member, not
     * only a wrong figure in the books: the wizard sees a completed registration and shows them
     * the confirmation page, so the card-payment step they were waiting for is gone. It happens
     * when somebody applies an executive rebate and marks the registration paid in the same
     * sitting, while the member is waiting for the new price before paying.
     *
     * Reopening clears both flags and sends them back to the start of the wizard, which keeps the
     * package and the rebate and walks forward to payment. Nothing about the money is touched --
     * any payment already recorded still counts against what they owe.
     */
    public function reopenForPayment(string $id): Response
    {
        $this->request->allowMethod('post');
        /** @var \App\Model\Entity\SeasonMembership $membership */
        $membership = $this->SeasonMemberships->get($id, contain: ['Users', 'Seasons']);

        $blocked = $this->_blockedByClosedBooks($membership);
        if ($blocked) {
            return $blocked;
        }

        if ($this->SeasonMemberships->amountDue($membership) <= 0) {
            $this->Flash->error(__('This registration owes nothing, so there is nothing to pay.'));

            return $this->redirect(['action' => 'view', $id]);
        }

        $membership->is_paid = false;
        $membership->is_complete = false;
        // Step 2 rather than the payment step: which number that is depends on whether the season
        // has a waiver and a store, and a wrong guess lands the member on a step the wizard will
        // bounce. Two is always live, and they walk forward from there.
        $membership->wizard_step = 2;
        $membership->set('modified_by', $this->request->getAttribute('identity')?->getIdentifier(), [
            'guard' => false,
        ]);

        if (!$this->SeasonMemberships->save($membership)) {
            $this->Flash->error(__('That registration could not be reopened.'));

            return $this->redirect(['action' => 'view', $id]);
        }

        $this->Flash->success(__(
            '{0} can now pay by card again. Let them know to open the season registration — their '
            . 'package and any rebate are still on it, and they will be asked for what is left to '
            . 'pay.',
            $membership->user->full_name ?? __('The member'),
        ));

        return $this->redirect(['action' => 'view', $id]);
    }

    /**
     * Cancel a membership, settling the money at the same time.
     *
     * Cancelling used to be a checkbox on the edit form, which said nothing about
     * the money -- so a paid membership could be cancelled and the member simply
     * never refunded. This screen puts the two together: what the fee was made
     * of, how much of the season is left, what has already been paid, and a
     * suggested refund the registrar can accept, change or decline outright.
     *
     * GET shows that screen; POST cancels, and refunds the amount entered.
     */
    public function cancel(string $id)
    {
        $membership = $this->SeasonMemberships->get($id, contain: [
            'Users',
            'Seasons',
            'SeasonMembershipPackages',
            'SeasonMembershipRebates' => ['SeasonRebateTypes'],
        ]);

        if ($membership->is_cancelled) {
            $this->Flash->error(__('This membership is already cancelled.'));

            return $this->redirect(['action' => 'view', $id]);
        }

        // Cancelling settles money, so it is governed by the same lock.
        if ($blocked = $this->_blockedByClosedBooks($membership)) {
            return $blocked;
        }

        $context = (new \App\Service\MembershipCancellationService())->context($membership);

        if ($this->request->is('post')) {
            return $this->_applyCancellation($membership, $context);
        }

        $reasons = $this->fetchTable('PaymentRefundReasons')->listForPicker();
        $ledger  = $this->SeasonMemberships->paymentLedger($id);
        $defaultReasonId = $this->fetchTable('PaymentRefundReasons')->idForCode('membership_cancelled');

        $this->set(compact('membership', 'context', 'reasons', 'ledger', 'defaultReasonId'));

        return null;
    }

    /**
     * Cancel the membership and issue whatever refund was asked for. The
     * cancellation stands even when no money goes back -- a membership cancelled
     * with nothing refunded is a normal outcome, and the two are recorded
     * separately so a failed Stripe call cannot leave the member still enrolled.
     */
    private function _applyCancellation(
        \App\Model\Entity\SeasonMembership $membership,
        array $context
    ): \Cake\Http\Response {
        $id      = (string)$membership->id;
        $actorId = $this->request->getAttribute('identity')?->id ?? $membership->user_id;
        $refund  = round((float)$this->request->getData('refund_amount'), 2);
        $maximum = $context['money']['refundable'];

        if ($refund > $maximum) {
            $this->Flash->error(__(
                'That is more than this membership has left to refund — at most {0} can be returned.',
                \Cake\I18n\Number::currency($maximum)
            ));

            return $this->redirect(['action' => 'cancel', $id]);
        }

        $membership->is_cancelled = true;
        $membership->set('cancelled_at', \Cake\I18n\DateTime::now(), ['guard' => false]);
        $membership->set('cancellation_notes', trim((string)$this->request->getData('notes')) ?: null, ['guard' => false]);
        $membership->set('modified_by', $actorId, ['guard' => false]);
        $this->SeasonMemberships->saveOrFail($membership);

        $this->_announceCancellation($membership, $refund);

        if ($refund > 0) {
            $result = (new \App\Service\MembershipRefundService())->issue(
                $membership,
                $refund,
                $this->_refundReasonId($this->request->getData('payment_refund_reason_id'))
                    ?? $this->fetchTable('PaymentRefundReasons')->idForCode('membership_cancelled'),
                $actorId
            );
            $this->Flash->success(__('The membership has been cancelled.'));
            $this->_flashRefund($result);
            $this->_syncPaidFlagAfterRefund($membership, $actorId);
        } else {
            $this->Flash->success(__('The membership has been cancelled. No refund was issued.'));
        }

        return $this->redirect($this->_membershipRedirect($id));
    }

    /**
     * Tell the member (and the executives) that the membership is cancelled.
     *
     * Sent before the refund is attempted, and separately from it: the
     * cancellation is a fact whether or not money moves, and a refund that fails
     * at Stripe must not also swallow the notice that the swimmer is no longer
     * registered. The refund gets its own generic notice from
     * MembershipPaymentService.
     */
    private function _announceCancellation(\App\Model\Entity\SeasonMembership $membership, float $refund): void
    {
        try {
            (new \App\Service\Email\EmailDispatcher())->dispatch('season_membership.cancelled', $membership, [
                'tokens' => [
                    'membership.cancelled_on'  => $membership->cancelled_at?->i18nFormat(\IntlDateFormatter::MEDIUM) ?? '',
                    'membership.refund_amount' => $refund > 0
                        ? \Cake\I18n\Number::currency($refund)
                        : (string)__('none'),
                    'membership.notes'         => (string)($membership->cancellation_notes ?? ''),
                ],
            ]);
        } catch (\Throwable $e) {
            \Cake\Log\Log::error('[MembershipCancel] Could not send the cancellation notice for ' . $membership->id . ': ' . $e->getMessage());
        }
    }

    /**
     * The amount this refund request is for, or null when it was rejected (the
     * reason having been flashed). Covers the two shapes the form can take: a
     * full-or-partial refund of a chosen payment, and the edit screen's bare
     * "the member overpaid" button, which names neither.
     */
    private function _requestedRefund(
        \App\Model\Entity\SeasonMembership $membership,
        string $id,
        float $refundable
    ): ?float {
        $type = $this->request->getData('refund_type');

        if ($this->request->getData('payment_id') === null && $type === null) {
            $overpaid = round($this->SeasonMemberships->amountPaid($id) - (float)($membership->total_cost ?? 0), 2);
            if ($overpaid <= 0) {
                $this->Flash->error(__('There is no overpayment to refund.'));

                return null;
            }

            return min($overpaid, $refundable);
        }

        $refund = $type === 'partial'
            ? round((float)$this->request->getData('amount'), 2)
            : $refundable;

        if ($refund <= 0) {
            $this->Flash->error(__('Enter a refund amount greater than zero.'));

            return null;
        }

        if ($refund > $refundable) {
            $this->Flash->error(__(
                'That is more than this payment has left to refund — at most {0} can be returned.',
                \Cake\I18n\Number::currency($refundable)
            ));

            return null;
        }

        return $refund;
    }

    /**
     * Refuse to change a closed season's money.
     *
     * Enforced here rather than only by hiding buttons: the screens are the
     * polite half of this, but a stale tab, a bookmarked URL or a re-submitted
     * form all arrive at the action regardless. Returns the redirect to bounce
     * to, or null when the action may proceed.
     *
     * A superuser is not exempt: they reopen the season deliberately, in the
     * open, and act with the books shown as open. That way nobody carries a
     * silent power to edit closed accounts.
     */
    private function _blockedByClosedBooks(\App\Model\Entity\SeasonMembership $membership): ?\Cake\Http\Response
    {
        $seasons = $this->SeasonMemberships->Seasons;
        $season  = $membership->season ?? $seasons->find()
            ->where(['Seasons.id' => $membership->season_id])->first();

        if ($season === null) {
            return null;
        }

        $state = $seasons->financialLockState($season);
        if (!$state['locked']) {
            return null;
        }

        $this->Flash->error(
            __('This season’s accounts are closed, so its payments can no longer be changed. {0} {1}',
                $state['reason'],
                (bool)$this->request->getAttribute('identity')?->get('is_superuser')
                    ? __('Reopen them from the season’s Finances tab if this really needs correcting.')
                    : __('Ask an administrator to reopen them if this really needs correcting.')
            )
        );

        return $this->redirect($this->_membershipRedirect((string)$membership->id));
    }

    /** A submitted refund reason id, or null when none/unknown was chosen. */
    private function _refundReasonId(mixed $submitted): ?int
    {
        $id = (int)$submitted;
        if ($id <= 0) {
            return null;
        }

        // Qualified: the Translate behaviour joins content_translations, which has
        // an `id` of its own, and an unqualified one is ambiguous in SQL.
        return $this->fetchTable('PaymentRefundReasons')->exists(['PaymentRefundReasons.id' => $id]) ? $id : null;
    }

    /**
     * The token the refund form carried, identifying this submission.
     *
     * It becomes the provider's idempotency key. A double-click sends the same token twice and the
     * provider returns the first refund rather than issuing a second; a freshly loaded page carries
     * a new one, so a deliberate repeat still goes through.
     *
     * Falls back to the CSRF token, which is per-session rather than per-form and so a weaker
     * guarantee, but better than none for any form not yet carrying its own.
     */
    private function _refundFormToken(): ?string
    {
        $token = (string)$this->request->getData('refund_form_token');

        return $token !== '' ? $token : ($this->request->getAttribute('csrfToken') ?: null);
    }

    /**
     * Report what actually went back. A refund can be part Stripe and part
     * recorded-by-hand, and the two mean different things to the registrar: one
     * is done, the other is a reminder to go and do it.
     *
     * @param array{refunded: float, stripe: float, manual: float, error: ?string, alreadyRefunded: bool, manualMethod: ?string} $result
     */
    private function _flashRefund(array $result): void
    {
        if ($result['stripe'] > 0) {
            $this->Flash->success(__('A Stripe refund of {0} has been issued to the member.',
                \Cake\I18n\Number::currency($result['stripe'])));
        }
        if ($result['manual'] > 0) {
            $byWhat = [
                'etransfer' => __('by e-Transfer'),
                'cheque'    => __('by cheque'),
                'cash'      => __('in cash'),
            ][$result['manualMethod'] ?? ''] ?? '';
            // Naming the method matters: this is a promise the registrar has just made on the
            // club's behalf, and the ledger now says so.
            $this->Flash->success(__('A refund of {0} {1} has been recorded — pay it to the member yourself.',
                \Cake\I18n\Number::currency($result['manual']),
                $byWhat));
        }
        if ($result['error'] !== null) {
            $this->Flash->error($result['error']);
        } elseif ($result['refunded'] <= 0) {
            $this->Flash->error(__('No refund could be issued.'));
        }
    }

    /**
     * A membership that has just had money taken back off it -- refunded, or a payment
     * deleted as entered in error -- may no longer be paid in full, and the screens
     * that gate on is_paid need to know that.
     */
    private function _syncPaidFlagAfterRefund(\App\Model\Entity\SeasonMembership $membership, ?string $actorId): void
    {
        $stillPaid = $this->SeasonMemberships->amountDue($membership) <= 0;
        if ($membership->is_paid === $stillPaid) {
            return;
        }

        $membership->is_paid = $stillPaid;
        $membership->set('modified_by', $actorId, ['guard' => false]);
        $this->SeasonMemberships->saveOrFail($membership);
    }

    /**
     * Where a money action should return to. The season manager links in with
     * ?redirect=<local path> and expects to get its own page back; everything
     * else lands on the membership. Local paths only, since this arrives from the
     * request and must not be able to point at another site.
     */
    private function _membershipRedirect(string $id): string|array
    {
        $to = (string)($this->request->getData('redirect') ?? $this->request->getQuery('redirect'));

        return $to !== '' && str_starts_with($to, '/') && !str_starts_with($to, '//')
            ? $to
            : ['action' => 'view', $id];
    }

    /**
     * The Stripe charge id backing a membership's most recent succeeded inbound
     * Stripe payment, or null when none (offline-only payments).
     */
    private function _findStripeChargeId(string $membershipId): ?string
    {
        $row = $this->fetchTable('PaymentItems')->unhydratedFind()
            ->innerJoinWith('Payments')
            ->where([
                'PaymentItems.model'                  => 'SeasonMemberships',
                'PaymentItems.foreign_key'            => $membershipId,
                'Payments.direction'                  => 'inbound',
                'Payments.status'                     => 'succeeded',
                'Payments.provider'                   => 'stripe',
                'Payments.provider_transaction_id !=' => '',
            ])
            ->orderBy(['Payments.created' => 'DESC'])
            ->select(['charge' => 'Payments.provider_transaction_id'])
            ->first();

        return $row['charge'] ?? null;
    }

    /**
     * Add a rebate to a membership, recalculate total_cost.
     */
    public function addRebate(string $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $SeasonMembershipRebates = $this->fetchTable('SeasonMembershipRebates');

        $membership = $this->SeasonMemberships->get($id, contain: ['SeasonMembershipPackages', 'SeasonMembershipRebates']);

        // A rebate restates what the season earned, so closed books bind it too.
        if ($blocked = $this->_blockedByClosedBooks($membership)) {
            return $blocked;
        }

        // Return to whichever screen the form was submitted from — the rebate
        // panel exists on both the view and the edit page.
        $back = $this->request->getData('return_to') === 'view' ? 'view' : 'edit';

        $data   = $this->request->getData();
        $typeId = (int)($data['season_rebate_type_id'] ?? 0);
        $notes  = trim((string)($data['notes'] ?? ''));

        // The club's earliest seasons were sold without packages, so those
        // memberships carry their price on total_cost and have no package fee to
        // discount against. Refuse rather than compute a rebate against zero.
        if ($membership->season_membership_package === null) {
            $this->Flash->error(__('This membership has no package, so there is no fee to apply a rebate against. Record an adjustment on the membership instead.'));

            return $this->redirect(['action' => $back, $id]);
        }

        $fee    = (float)($membership->season_membership_package->fee ?? 0);

        // Entered either as a dollar figure or as a percentage of the package
        // fee. Only the resulting amount is stored -- the schema has no column
        // for a rate -- so the percentage is recorded in the note, otherwise
        // "why is this $39.50?" becomes unanswerable a season later.
        $mode  = ($data['rebate_mode'] ?? 'amount') === 'percent' ? 'percent' : 'amount';
        $value = (float)($data['value'] ?? 0);

        if ($mode === 'percent') {
            if ($value <= 0 || $value > 100) {
                $this->Flash->error(__('Enter a percentage between 0 and 100.'));

                return $this->redirect(['action' => $back, $id]);
            }
            $amount = round($fee * $value / 100, 2);
            $pctNote = __('{0}% of {1}', rtrim(rtrim(number_format($value, 2), '0'), '.'), $this->_money($fee));
            $notes = $notes === '' ? $pctNote : $pctNote . ' — ' . $notes;
        } else {
            $amount = round($value, 2);
        }

        if (!$typeId || $amount <= 0) {
            $this->Flash->error(__('Please select a rebate type and enter a valid amount.'));

            return $this->redirect(['action' => $back, $id]);
        }

        // A rebate may not exceed what is still owed on the membership: a
        // negative balance is not a discount, it is a refund, and refunds go
        // through refund() so the money actually moves.
        $alreadyRebated = array_sum(array_column($membership->season_membership_rebates ?? [], 'amount'));
        if (round($alreadyRebated + $amount, 2) > round($fee, 2)) {
            $this->Flash->error(__(
                'That rebate would exceed the package fee ({0}). Rebates already applied: {1}.',
                $this->_money($fee),
                $this->_money((float)$alreadyRebated)
            ));

            return $this->redirect(['action' => $back, $id]);
        }

        $rebate = $SeasonMembershipRebates->newEntity([
            'season_membership_id'  => $id,
            'season_rebate_type_id' => $typeId,
            'amount'                => $amount,
            'notes'                 => $notes ?: null,
        ]);
        $rebate->created_by  = $this->request->getAttribute('identity')?->id ?? 0;
        $rebate->modified_by = $rebate->created_by;

        if (!$SeasonMembershipRebates->save($rebate)) {
            $this->Flash->error($this->_formatEntityErrors($rebate->getErrors()));

            return $this->redirect(['action' => $back, $id]);
        }

        // Re-read before recalculating. $membership was contained *before* the
        // rebate was saved, so its rebate collection is one behind — recalculating
        // from it silently left total_cost at the old figure and every rebate took
        // effect only when the next one was added.
        $membership = $this->SeasonMemberships->get($id, contain: ['SeasonMembershipPackages', 'SeasonMembershipRebates']);
        $this->_recalculateMembershipCost($membership);
        $this->_notifyRebateApplied($id, $rebate);

        $this->Flash->success(__('Rebate applied. The member has been emailed the new total.'));

        return $this->redirect(['action' => $back, $id]);
    }

    /**
     * Currency for a flash message / note, in the club's format.
     */
    private function _money(float $value): string
    {
        return \Cake\I18n\Number::currency($value);
    }

    /**
     * Tell the member a rebate was applied, and what they now owe.
     *
     * A discount they are never told about is a discount that does not change
     * anyone's behaviour -- and someone sitting on an unpaid registration is
     * exactly who a rebate is meant to move. The link goes to the payment step,
     * so the reply to "you owe less now" is one click.
     */
    private function _notifyRebateApplied(string $membershipId, \Cake\Datasource\EntityInterface $rebate): void
    {
        $membership = $this->SeasonMemberships->get($membershipId, contain: [
                'Users',
                'Seasons',
                'SeasonMembershipPackages',
                'SeasonMembershipRebates' => ['SeasonRebateTypes'],
            ]);

        $email = $membership->user->email ?? null;
        if (!$email) {
            return;
        }

        $fee       = (float)($membership->season_membership_package->fee ?? 0);
        $rebates   = $membership->season_membership_rebates ?? [];
        $totalReb  = (float)array_sum(array_column($rebates, 'amount'));
        $due       = $this->SeasonMemberships->amountDue($membership);
        $rebateRow = $this->fetchTable('SeasonMembershipRebates')->get($rebate->id, contain: ['SeasonRebateTypes' => fn($q) => $q->find('translations')]);

        $payStep = $this->_payStepForSeason((int)$membership->season_id);
        $payUrl  = \Cake\Routing\Router::url([
            'prefix'     => false,
            'controller' => 'SeasonRegistrations',
            'action'     => 'register',
            (int)$membership->season_id,
            $payStep,
        ], true);

        try {
            (new \App\Service\Email\EmailDispatcher())->dispatch(
                'season_membership.rebate_applied',
                $membership,
                [
                    // Every rebate is its own news; deduping would silence the
                    // second one on a membership that gets two.
                    'force'   => true,
                    'subject' => [
                        'email'  => $email,
                        'name'   => $membership->user->first_name ?? '',
                        'locale' => $membership->user->preferred_language ?? null,
                    ],
                    'tokens'  => [
                        'rebate.name'          => (string)($rebateRow->season_rebate_type->name
                                                   ?? $rebateRow->season_rebate_type->code ?? __('Rebate')),
                        'rebate.amount'        => $this->_money((float)$rebate->amount),
                        'rebate.notes'         => (string)($rebate->notes ?? ''),
                        'membership.package'   => (string)($membership->season_membership_package->name ?? ''),
                        'membership.fee'       => $this->_money($fee),
                        'membership.rebates'   => $this->_money($totalReb),
                        'membership.amount_due' => $this->_money($due),
                        'membership.payment_url' => $payUrl,
                    ],
                ]
            );
        } catch (\Throwable $e) {
            // The rebate is saved and the total already reduced; a mail failure
            // must not roll that back or block the registrar.
            \Cake\Log\Log::error('[Membership] rebate notification failed: ' . $e->getMessage());
        }
    }

    /**
     * The wizard's pay-step number for a season (the optional waiver and store
     * steps move it).
     */
    private function _payStepForSeason(int $seasonId): int
    {
        $season = $this->fetchTable('Seasons')->find()
            ->select(['Seasons.id', 'Seasons.club_liability_waiver_id'])
            ->where(['Seasons.id' => $seasonId])
            ->first();

        $hasWaiver = !empty($season?->club_liability_waiver_id);
        $hasStore  = $this->fetchTable('StoreProducts')->find()
            ->matching('Seasons', fn($q) => $q->where(['Seasons.id' => $seasonId]))
            ->where(['StoreProducts.is_active' => true, 'StoreProducts.is_discontinued' => false])
            ->count() > 0;

        $storeStep = $hasStore ? ($hasWaiver ? 4 : 3) : null;

        return $storeStep ? $storeStep + 1 : ($hasWaiver ? 4 : 3);
    }

    /**
     * Delete a rebate from a membership, recalculate total_cost.
     */
    public function deleteRebate(string $membershipId, int $rebateId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post', 'delete']);

        $SeasonMembershipRebates = $this->fetchTable('SeasonMembershipRebates');

        $rebate = $SeasonMembershipRebates->get($rebateId);
        $SeasonMembershipRebates->deleteOrFail($rebate);

        $membership = $this->SeasonMemberships->get($membershipId, contain: ['SeasonMembershipPackages', 'SeasonMembershipRebates']);
        $this->_recalculateMembershipCost($membership);

        $this->Flash->success(__('Rebate removed.'));
        return $this->redirect(['action' => 'edit', $membershipId]);
    }

    /**
     * Recalculate total_cost = package fee − sum of applied rebates, then save.
     */
    protected function _recalculateMembershipCost(\App\Model\Entity\SeasonMembership $membership): void
    {
        // Without a package there is no fee to derive a total from, and treating
        // that as zero would wipe the price stored on a legacy membership.
        if ($membership->season_membership_package === null) {
            return;
        }

        $fee = (float)($membership->season_membership_package->fee ?? 0);
        $rebatesTotal = array_sum(array_column($membership->season_membership_rebates, 'amount'));
        $membership->total_cost = max(0, round($fee - $rebatesTotal, 2));

        // Rebating a membership down to nothing leaves nothing owed, and a member who owes nothing
        // is paid. Without this the club could comp somebody and still have every screen treat
        // them as owing -- including meet registration, which refuses anybody not marked paid. The
        // precedent is already here: a coach on a free package is created paid and complete.
        $membership->is_paid = $this->SeasonMemberships->amountDue($membership) <= 0;

        $membership->modified_by = $this->request->getAttribute('identity')?->id ?? 0;
        $this->SeasonMemberships->save($membership);
    }

    public function resendNotification(string $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $membership = $this->SeasonMemberships->get($id, contain: ['Users', 'Seasons', 'SeasonMembershipPackages']);

        $user = $membership->user;
        if (!$user || empty($user->email)) {
            $this->Flash->error(__('This member has no email address on file.'));
            return $this->redirect(['action' => 'view', $id]);
        }

        try {
            // force: an explicit admin resend should bypass the dedupe window.
            (new \App\Service\Email\EmailDispatcher())->dispatch('coach_membership.invited', $membership, [
                'force'   => true,
                'subject' => ['email' => $user->email, 'name' => $user->first_name ?? '', 'locale' => $user->preferred_language ?? null],
            ]);
            $this->Flash->success(__('Notification email sent to {0}.', $user->email));
        } catch (\Throwable $e) {
            \Cake\Log\Log::error('[MembershipNotify] dispatch failed for membership ' . $id . ': ' . $e->getMessage());
            $this->Flash->error(__('The email could not be sent. Please try again later.'));
        }

        return $this->redirect(['action' => 'view', $id]);
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $membership = $this->SeasonMemberships->get($id);
        if ($this->SeasonMemberships->delete($membership)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }
}
