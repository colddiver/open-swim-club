<?php
declare(strict_types=1);

namespace App\Controller;

use App\Lib\PackageValidity;
use App\Lib\PaymentRefusedException;
use App\Lib\SoldOutException;
use App\Model\Entity\SeasonMembership;
use App\Service\Checkout\CardCheckouts;
use App\Service\Checkout\SeasonPurchase;
use App\Service\Checkout\StoreLines;
use App\Service\SeasonSignUp;
use App\Service\StripeService;
use App\Service\WizardStore;
use Cake\I18n\Date;
use Cake\Log\Log;
use Cake\Routing\Router;

/**
 * Public season self-registration wizard.
 *
 * Authentication is required throughout.  Unauthenticated visitors are
 * redirected to /login with a return URL.
 *
 * Steps
 *  1 — Season info & eligibility
 *  2 — Membership package + practice group
 *  3 — Liability waiver  (skipped when season has no waiver)
 *  4 — Store products    (skipped when season has no linked products)
 *  5 — Payment / completion
 */
class SeasonRegistrationsController extends AppController
{
    // ── Entry point ────────────────────────────────────────────────────────────

    public function register(int $seasonId = 0, int $step = 1): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        // ── Authentication gate ───────────────────────────────────────────────
        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            $redirect = urlencode("/seasons/register/{$seasonId}");
            return $this->redirect("/login?redirect={$redirect}");
        }

        // ── Picker: no season specified yet ──────────────────────────────────
        if ($seasonId === 0) {
            return $this->_renderSeasonPicker($identity);
        }

        // ── Load season ───────────────────────────────────────────────────────
        $season = $this->_loadOpenSeason($seasonId);
        if (!$season) {
            $this->Flash->error(__('This season is not available for registration.'));
            return $this->redirect('/');
        }

        $userId  = $identity->get('id');
        $session = $this->request->getSession();
        $sKey    = "SeasonReg_{$seasonId}";

        // ── Compute optional steps ────────────────────────────────────────────
        $hasWaiver = !empty($season->club_liability_waiver_id);
        $hasStore  = $this->_seasonHasStoreProducts($seasonId);
        [$waiverStep, $storeStep, $payStep, $totalSteps, $stepTitles] =
            $this->_computeSteps($hasWaiver, $hasStore);

        // ── Resume in-progress registration from DB ───────────────────────────
        $draftMembership = $this->_findDraftMembership($seasonId, $userId);
        $wizardData = $session->read($sKey) ?? [];

        // ── Already fully registered? ─────────────────────────────────────────
        // A season sold as sessions can be joined more than once — a Fall member
        // comes back in January for Winter/Spring — so being registered is only a
        // dead end when nothing is in progress and nothing further has been
        // deliberately chosen from the confirmation page.
        if (!$draftMembership && empty($wizardData['adding_session'])) {
            if ($this->_findCompleteMembership($seasonId, $userId)) {
                return $this->redirect("/seasons/registration-complete/{$seasonId}");
            }
        }

        if ($draftMembership && empty($wizardData['membership_id'])) {
            // Restore from DB
            $saved = $draftMembership->wizard_data
                ? json_decode($draftMembership->wizard_data, true)
                : [];
            $saved['membership_id'] = $draftMembership->id;
            $session->write($sKey, $saved);
            $wizardData = $saved;
            $resumeStep = max(2, (int)($draftMembership->wizard_step ?? 2));
            $this->Flash->success(__('Your in-progress registration has been restored.'));
            return $this->redirect("/seasons/register/{$seasonId}/{$resumeStep}");
        }

        // ── Skip steps that don't apply ───────────────────────────────────────
        // The waiver (3) and store (4) steps are optional and the pay step slides
        // up when either is absent, so an inactive step number is sent forward to
        // the next active one.  Never test against the literal 3 / 4 here: with a
        // waiver but no store the pay step *is* 4, and redirecting it to itself
        // loops forever.
        $activeSteps = array_values(array_filter([1, 2, $waiverStep, $storeStep, $payStep]));
        if (!in_array($step, $activeSteps, true)) {
            $target = $this->_adjacentStep($step, $activeSteps, true);
            return $this->redirect("/seasons/register/{$seasonId}/{$target}");
        }

        // ── Guards ────────────────────────────────────────────────────────────
        if ($step > 2 && empty($wizardData['membership_id'])) {
            return $this->redirect("/seasons/register/{$seasonId}/2");
        }

        if (
            $waiverStep !== null && $step > $waiverStep
            && $this->_waiverIsOutstanding($season, $wizardData['membership_id'])
        ) {
            $this->Flash->info(__('Please accept the liability waiver before going on.'));

            return $this->redirect("/seasons/register/{$seasonId}/{$waiverStep}");
        }

        // What is paid for is what can still be had: things sell out, and group orders close.
        if ($step === $payStep) {
            $problems = $this->_recheckStore($wizardData, $seasonId);
            $session->write($sKey, $wizardData);
            if ($problems !== []) {
                $this->Flash->warning(implode(' ', $problems));
                if ($this->request->is(['post', 'put'])) {
                    return $this->redirect("/seasons/register/{$seasonId}/{$payStep}");
                }
            }
        }

        // ── POST: save current step ───────────────────────────────────────────
        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action   = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action'], $postData['_Token'], $postData['_csrfToken']);

            if ($action === 'back' && $step > 1) {
                $prevStep = $this->_adjacentStep($step, $activeSteps, false);
                return $this->redirect("/seasons/register/{$seasonId}/{$prevStep}");
            }

            // Settle by cheque or e-transfer. The registration is left exactly as
            // it is — a draft, unpaid, incomplete — because the money has not
            // arrived; only the member's intent is recorded, so the club and the
            // member can both tell this apart from an abandoned wizard. Attendance
            // already works for a draft membership, so the swimmer can start
            // training while the cheque is in the post.
            if ($action === 'pay_offline' && $step === $payStep) {
                $result = $this->_requestOfflinePayment($wizardData, $seasonId, $identity);
                $session->write($sKey, $wizardData);

                return $result;
            }

            if ($action === 'save_for_later') {
                $session->write($sKey, $wizardData);
                if (!empty($wizardData['membership_id'])) {
                    $this->_autoSave($wizardData, $wizardData['membership_id']);
                }
                $this->_sendSaveForLaterEmail($identity, $wizardData, $seasonId);
                $this->Flash->success(__('Your progress has been saved. Check your email for a link to resume your registration.'));
                return $this->redirect('/');
            }

            $result = $this->_processStep(
                $step, $seasonId, $postData, $wizardData,
                $season, $identity, $waiverStep, $storeStep, $payStep, $totalSteps
            );

            $session->write($sKey, $wizardData);

            if ($result !== null) {
                return $result;
            }

            // Advance — skip inactive steps
            $nextStep = $this->_adjacentStep($step, $activeSteps, true);
            return $this->redirect("/seasons/register/{$seasonId}/{$nextStep}");
        }

        // ── GET: render step ──────────────────────────────────────────────────
        $this->_setViewVars(
            $seasonId, $step, $season, $wizardData, $identity,
            $totalSteps, $waiverStep, $storeStep, $payStep, $stepTitles
        );

        return $this->render('register');
    }

    // ── resumeMembership ───────────────────────────────────────────────────────

    /**
     * Entry point from an admin-created membership email link (coach invitation
     * or an admin-created swimmer registration).
     *
     * Seeds the season registration wizard session from the existing membership
     * and redirects into the appropriate wizard step (waiver if not yet signed,
     * otherwise the pay step — which charges only the outstanding balance, so a
     * fully pre-paid membership lands on a waiver-only / already-complete flow).
     *
     * @param string $membershipId UUID of the season_membership.
     */
    public function resumeMembership(string $membershipId): \Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            $redirect = urlencode("/seasons/membership/{$membershipId}");
            return $this->redirect("/login?redirect={$redirect}");
        }

        $membership = $this->fetchTable('SeasonMemberships')->find()
            ->contain(['Seasons', 'SeasonMembershipPackages'])
            ->where([
                'SeasonMemberships.id'           => $membershipId,
                'SeasonMemberships.user_id'      => $identity->get('id'),
                'SeasonMemberships.is_cancelled' => false,
                'OR' => [
                    'SeasonMemberships.is_coach_membership' => true,
                    'SeasonMemberships.is_admin_created'    => true,
                ],
            ])
            ->first();

        if (!$membership) {
            $this->Flash->error(__('Membership not found or no longer available.'));
            return $this->redirect('/');
        }

        $seasonId = $membership->season_id;

        if ($membership->is_complete) {
            return $this->redirect("/seasons/registration-complete/{$seasonId}");
        }

        // First-login guests (admin-created accounts) must complete their own
        // profile — including date of birth and a password — before finishing
        // the registration. Once done, is_guest is cleared and they return here.
        $user = $this->fetchTable('Users')->get(
            $identity->get('id'),
            ['fields' => ['id', 'date_of_birth', 'additional_data']]
        );
        if (is_array($user->additional_data) && !empty($user->additional_data['is_guest'])) {
            $target = urlencode("/seasons/membership/{$membershipId}");
            return $this->redirect("/users/complete-profile?redirect={$target}");
        }

        // Now that the member's DOB is known, backfill the swim age group the
        // admin couldn't set at creation time.
        if (empty($membership->swim_age_group_id) && !empty($user->date_of_birth)) {
            $ageGroupId = $this->fetchTable('SwimAgeGroups')
                ->idForDateOfBirth($user->date_of_birth, $this->_seasonStart((int)$membership->get('season_id')));
            if ($ageGroupId) {
                $membership->swim_age_group_id = $ageGroupId;
                $membership->set('modified_by', $user->id, ['guard' => false]);
                $this->fetchTable('SeasonMemberships')->save($membership);
            }
        }

        // Seed the wizard session so steps 3+ work without going through step 2
        $sKey = "SeasonReg_{$seasonId}";
        $existing = $this->request->getSession()->read($sKey) ?? [];
        $existing['membership_id'] = $membershipId;
        $existing['step2'] = [
            'season_membership_package_id' => $membership->season_membership_package_id,
            'club_practice_group_id'       => $membership->club_practice_group_id,
            'fee'                          => (float)($membership->total_cost ?? $membership->season_membership_package->fee ?? 0),
            'pkg_name'                     => $membership->season_membership_package->name ?? '',
        ];
        $this->request->getSession()->write($sKey, $existing);

        // Determine which step to land on
        $hasWaiver = !empty($membership->season->club_liability_waiver_id);
        $hasStore  = $this->_seasonHasStoreProducts($seasonId);
        [, , $payStep] = $this->_computeSteps($hasWaiver, $hasStore);

        if ($hasWaiver && !($membership->is_waiver_accepted ?? false)) {
            return $this->redirect("/seasons/register/{$seasonId}/3");
        }
        return $this->redirect("/seasons/register/{$seasonId}/{$payStep}");
    }

    /**
     * Record that the member intends to pay by cheque or e-transfer.
     *
     * Deliberately does NOT touch is_paid or is_complete. The payment step tells
     * the member their registration stays pending until the club receives and
     * records the money, and that promise has to hold: only the registrar, seeing
     * the actual cheque, may mark it paid.
     *
     * The store selection is written out here even though nothing has been paid,
     * so the club knows what to order. SeasonSignUp replaces what a membership had, so
     * paying by card later replaces the order rather than doubling it.
     */
    private function _requestOfflinePayment(
        array &$wizardData,
        int $seasonId,
        object $identity
    ): \Cake\Http\Response {
        $membershipId = $wizardData['membership_id'] ?? null;
        if (!$membershipId) {
            return $this->redirect("/seasons/register/{$seasonId}/2");
        }

        $membershipsTable = $this->fetchTable('SeasonMemberships');
        /** @var \App\Model\Entity\SeasonMembership|null $membership */
        $membership = $membershipsTable->find()
            ->where(['SeasonMemberships.id' => $membershipId])
            ->first();

        if (!$membership) {
            return $this->redirect("/seasons/register/{$seasonId}/2");
        }

        $membership->offline_payment_requested_at = new \Cake\I18n\DateTime();
        // Park the wizard on the pay step. The emailed link goes straight there,
        // but a resume from /seasons/register/{id} reads this column, so both
        // routes back have to land in the same place.
        $membership->wizard_step = $this->_payStepFor($seasonId);
        $membership->set('modified_by', $identity->get('id'), ['guard' => false]);
        $membershipsTable->saveOrFail($membership);

        (new SeasonSignUp())->place($membership, $this->_lines($wizardData, $membership));

        $wizardData['offline_payment'] = true;
        $this->_autoSave($wizardData, (string)$membershipId);

        $this->_sendOfflinePaymentEmail($membership, $identity, $seasonId, $wizardData);

        $this->Flash->success(__('Your registration has been saved. Check your email for confirmation and payment details.'));

        return $this->redirect("/seasons/registration-complete/{$seasonId}");
    }

    /**
     * The language to write to a member in, for mail sent during their own visit.
     *
     * Their stored preference first — that is an explicit choice and outranks
     * whatever tab they happen to have open. Failing that, the language they are
     * reading the site in right now, which is a far better guess than the site
     * default: a member who registered in French and had no preference recorded
     * was being confirmed in English.
     */
    private function _recipientLocale(object $identity): ?string
    {
        $preferred = $identity->get('preferred_language');

        return $preferred ?: ($this->lang ?? null);
    }

    /**
     * Which step number is the pay step for a season.
     *
     * The wizard's optional steps shift it, so it cannot be assumed — see
     * _computeSteps().
     */
    private function _payStepFor(int $seasonId): int
    {
        $season = $this->fetchTable('Seasons')->find()
            ->select(['Seasons.id', 'Seasons.club_liability_waiver_id'])
            ->where(['Seasons.id' => $seasonId])
            ->first();

        [, , $payStep] = $this->_computeSteps(
            !empty($season?->club_liability_waiver_id),
            $this->_seasonHasStoreProducts($seasonId)
        );

        return $payStep;
    }

    /**
     * Confirm an offline-payment registration by email.
     *
     * Two things the member needs and cannot get anywhere else once they close
     * the tab: that we received the registration but it is not complete until the
     * money arrives, and how much to send. The link goes straight to the payment
     * step rather than the wizard's front door, so someone who changes their mind
     * about the cheque can pay by card in one click.
     */
    private function _sendOfflinePaymentEmail(
        object $membership,
        object $identity,
        int $seasonId,
        array $wizardData
    ): void {
        $email = $identity->get('email');
        if (!$email) {
            return;
        }

        $membershipsTable = $this->fetchTable('SeasonMemberships');
        $store  = $this->_storeLineItems($wizardData);
        $amount = $membershipsTable->amountDue($membership) + $store['subtotal'];

        // Array form, not a string path: Router::url() only prepends the full base
        // for a routed array, and a relative link in an email is a dead link.
        $paymentUrl = \Cake\Routing\Router::url([
            'controller' => 'SeasonRegistrations',
            'action'     => 'register',
            $seasonId,
            $this->_payStepFor($seasonId),
        ], true);

        try {
            // force: choosing to pay offline is an explicit act and must always
            // confirm, even if this member was mailed about this season before.
            (new \App\Service\Email\EmailDispatcher())->dispatch(
                'season_registration.payment_pending',
                $membership,
                [
                    'force'   => true,
                    'subject' => [
                        'email'  => $email,
                        'name'   => $identity->get('first_name') ?? '',
                        'locale' => $this->_recipientLocale($identity),
                    ],
                    'tokens'  => fn(): array => [
                        'membership.payment_url' => $paymentUrl,
                        // Currency-formatted for the reader, not the bare number
                        // the generic builder produces — this is the figure they
                        // have to write on a cheque.
                        'membership.amount_due'  => \Cake\I18n\Number::currency($amount),
                    ],
                ]
            );
        } catch (\Throwable $e) {
            // The registration itself is already saved; a mail failure must not
            // undo it or show the member an error about something they cannot fix.
            Log::error('[SeasonReg] offline-payment dispatch failed: ' . $e->getMessage());
        }
    }

    // ── registerSession ────────────────────────────────────────────────────────

    /**
     * Start a second registration for a session later in the same season.
     *
     * Reached from the confirmation page, which is where a member who already
     * holds a Fall package finds the Winter/Spring one. Without this the wizard
     * would bounce them straight back: being registered for the season used to
     * mean there was nothing left to do.
     *
     * The package is re-checked here rather than trusted from the link, so a
     * hand-edited URL cannot buy a session that is not on sale or that overlaps
     * one already paid for.
     *
     * @param int $seasonId  The season.
     * @param int $packageId The package to start with; it is pre-selected on
     *   step 2, where the list is narrowed to the same offerable set.
     */
    public function registerSession(int $seasonId, int $packageId = 0): \Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            $redirect = urlencode("/seasons/registration-complete/{$seasonId}");

            return $this->redirect("/login?redirect={$redirect}");
        }

        $season = $this->_loadOpenSeason($seasonId);
        if (!$season) {
            $this->Flash->error(__('This season is not available for registration.'));

            return $this->redirect('/');
        }

        $offerable = $this->_packagesForNextSession($seasonId, $identity->get('id'), $season);
        if (!$offerable) {
            $this->Flash->error(__('There are no further sessions available for you in this season.'));

            return $this->redirect("/seasons/registration-complete/{$seasonId}");
        }

        $chosen = null;
        foreach ($offerable as $pkg) {
            if ((int)$pkg->id === $packageId) {
                $chosen = $pkg;
                break;
            }
        }
        if ($packageId && !$chosen) {
            $this->Flash->error(__('That package is not available to you.'));

            return $this->redirect("/seasons/registration-complete/{$seasonId}");
        }

        // A fresh wizard, deliberately not carrying anything over: the completed
        // membership stays as it is and the new one starts from an empty slate.
        // The flag lives inside the wizard data so that finishing the
        // registration, which deletes the whole key, clears it too.
        $wizardData = ['adding_session' => true];
        if ($chosen) {
            $wizardData['step2'] = [
                'season_membership_package_id' => (int)$chosen->id,
                'club_practice_group_id'       => null,
                'fee'                          => $chosen->fee ?? 0,
                'pkg_name'                     => $chosen->name ?? '',
            ];
        }
        $this->request->getSession()->write("SeasonReg_{$seasonId}", $wizardData);

        return $this->redirect("/seasons/register/{$seasonId}/2");
    }

    // ── registerComplete ───────────────────────────────────────────────────────

    public function registerComplete(int $seasonId): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->redirect("/login?redirect=" . urlencode("/seasons/registration-complete/{$seasonId}"));
        }

        $membership = $this->_findCompleteMembership($seasonId, $identity->get('id'));
        if (!$membership) {
            $membership = $this->_findDraftMembership($seasonId, $identity->get('id'));
        }
        if (!$membership) {
            return $this->redirect("/seasons/register/{$seasonId}");
        }

        $season = $this->fetchTable('Seasons')->find('translations')
            ->where(['Seasons.id' => $seasonId])->first();

        $signUp        = new SeasonSignUp();
        $nextPractices = $signUp->nextPractices($seasonId);
        $purchases     = $signUp->purchases($seasonId, $identity->get('id'), (string)$membership->id);

        // Regular fee + rebates so the summary itemises the discount (matches the
        // wizard pay step and the confirmation email).
        $breakdown = $this->fetchTable('SeasonMemberships')->find()
            ->contain(['SeasonMembershipPackages', 'SeasonMembershipRebates' => ['SeasonRebateTypes']])
            ->where(['SeasonMemberships.id' => $membership->id])
            ->first();
        $regularFee = (float)($breakdown?->season_membership_package?->fee ?? $membership->total_cost ?? 0);
        $rebates = [];
        foreach ($breakdown?->season_membership_rebates ?? [] as $r) {
            $rebates[] = [
                'label'  => $r->season_rebate_type->name ?? $r->season_rebate_type->code ?? __('Rebate'),
                'amount' => (float)$r->amount,
                'notes'  => $r->notes ?? null,
            ];
        }

        // Everything they hold for this season, each with the window its package
        // covers and how close that window is to closing. A season sold as
        // sessions means this page is not a one-off receipt any more: it is where
        // a Fall member sees their coverage ending and picks up Winter/Spring.
        $memberships = [];
        foreach ($this->_activeMemberships($seasonId, $identity->get('id')) as $m) {
            $window = PackageValidity::window($m->season_membership_package ?? null, $season);
            $memberships[] = [
                'membership' => $m,
                'package'    => $m->season_membership_package ?? null,
                'window'     => $window,
                'hasWindow'  => PackageValidity::hasExplicitWindow($m->season_membership_package ?? null),
                'daysLeft'   => $this->_daysUntil($window['end']),
            ];
        }

        $nextPackages = $this->_packagesForNextSession($seasonId, $identity->get('id'), $season);
        $nextWindows  = [];
        foreach ($nextPackages as $pkg) {
            $nextWindows[(int)$pkg->id] = PackageValidity::window($pkg, $season);
        }

        // Awaiting a cheque or e-transfer is a state of its own: the member has
        // finished the wizard and owes nothing further *to do*, but the club has
        // not seen the money. Without this the page would tell them their
        // registration is incomplete and send them back through the wizard.
        $awaitingOfflinePayment = ($membership->offline_payment_requested_at ?? null) !== null
            && !($membership->is_paid ?? false);
        $offlineInstructions = $awaitingOfflinePayment ? $this->_offlinePaymentInstructions() : null;

        $this->set(compact(
            'membership', 'season', 'nextPractices', 'purchases', 'regularFee', 'rebates',
            'memberships', 'nextPackages', 'nextWindows',
            'awaitingOfflinePayment', 'offlineInstructions'
        ));
        return null;
    }

    /**
     * Whole days from today until a date; negative once it has passed.
     *
     * Drives the expiry warning on the confirmation page, which is the only
     * prompt a member gets that their session is about to run out.
     */
    private function _daysUntil(\Cake\I18n\Date $date): int
    {
        $today = new \Cake\I18n\Date('today');
        $days  = (int)$today->diff($date)->days;

        return $date->lessThan($today) ? -$days : $days;
    }

    // ── paymentIntent (Stripe) ─────────────────────────────────────────────────

    public function paymentIntent(int $seasonId): void
    {
        $this->Authorization->skipAuthorization();
        $this->request->allowMethod('post');
        $this->viewBuilder()->setClassName('Json');
        $this->viewBuilder()->setOption('serialize', ['client_secret', 'payment_intent_id', 'error', 'complete_url']);
        // Where a registration with nothing left to pay is shown as finished.
        $done = ['client_secret' => null, 'payment_intent_id' => 'free', 'error' => null, 'complete_url' => Router::url(
            "/seasons/payment-return/{$seasonId}?payment_intent=free&redirect_status=succeeded",
        )];

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            $this->set(['client_secret' => null, 'payment_intent_id' => null, 'error' => 'Unauthenticated']);
            return;
        }

        $sKey       = "SeasonReg_{$seasonId}";
        $wizardData = $this->request->getSession()->read($sKey) ?? [];
        $membershipId = $wizardData['membership_id'] ?? null;

        if (!$membershipId) {
            $this->set(['client_secret' => null, 'payment_intent_id' => null, 'error' => __('Registration not found.')]);
            return;
        }

        try {
            $membershipsTable = $this->fetchTable('SeasonMemberships');
            $membership = $membershipsTable->get($membershipId, contain: ['SeasonMembershipPackages', 'Seasons']);
            if ($membership->is_complete) {
                // Paid for already: in another tab, by a payment this browser never heard of, or by hand.
                $this->request->getSession()->delete($sKey);
                $this->set($done);

                return;
            }
            $refusal = $this->_waiverIsOutstanding($membership->season, (string)$membershipId)
                ? (string)__('Please accept the liability waiver before paying.')
                : implode(' ', $this->_recheckStore($wizardData, $seasonId));
            $this->request->getSession()->write($sKey, $wizardData);
            if ($refusal !== '') {
                $this->set([
                    'client_secret' => null,
                    'payment_intent_id' => null,
                    'error' => $refusal . ' ' . __('Reload this page before paying.'),
                ]);

                return;
            }
            $store      = $this->_storeLineItems($wizardData);
            // Charge the outstanding balance (honours rebates + any already-received
            // offline/partial payment), not the raw package fee.
            $totalCents = (int)round(($membershipsTable->amountDue($membership) + $store['subtotal']) * 100);

            if ($totalCents <= 0) {
                // Free membership — finalise immediately.
                $this->_finish($wizardData, $membership);
                $this->request->getSession()->delete($sKey);
                $this->set($done);
                return;
            }

            $intent = (new CardCheckouts())->start(SeasonPurchase::KIND, $totalCents, [
                'user_id' => (string)$identity->get('id'),
                'foreign_key' => (string)$membershipId,
                'payload' => ['season_id' => $seasonId] + $this->_lines($wizardData, $membership),
            ]);

            $wizardData['payment_intent_id'] = $intent->id;
            $this->request->getSession()->write($sKey, $wizardData);
            $this->_autoSave($wizardData, $membershipId);

            $this->set(['client_secret' => $intent->client_secret, 'payment_intent_id' => $intent->id, 'error' => null]);
        } catch (SoldOutException $e) {
            $this->set(['client_secret' => null, 'payment_intent_id' => null, 'error' => $e->getMessage()]);
        } catch (\Throwable $e) {
            Log::error('[SeasonReg] paymentIntent error: ' . $e->getMessage(), ['exception' => $e]);
            $this->set(['client_secret' => null, 'payment_intent_id' => null, 'error' => __('Payment processing error. Please try again.')]);
        }
    }

    // ── paymentReturn ──────────────────────────────────────────────────────────

    public function paymentReturn(int $seasonId): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->redirect('/login');
        }

        $sKey         = "SeasonReg_{$seasonId}";
        $wizardData   = $this->request->getSession()->read($sKey) ?? [];
        $intentId     = (string)($this->request->getQuery('payment_intent') ?? $wizardData['payment_intent_id'] ?? '');

        // Free registration: paymentIntent already finalised everything
        if ($intentId === 'free') {
            return $this->redirect("/seasons/registration-complete/{$seasonId}");
        }

        $checkouts = new CardCheckouts();
        $checkout  = $checkouts->find($intentId, SeasonPurchase::KIND, (string)$identity->get('id'));
        if ($checkout === null || (int)$checkout->payload['season_id'] !== $seasonId) {
            $this->Flash->error(__('Could not confirm payment. Please contact support.'));
            return $this->redirect("/seasons/register/{$seasonId}");
        }

        try {
            $checkouts->settle((new StripeService())->retrievePaymentIntent($intentId));
            // Unless it has gone on to another of the season's memberships meanwhile.
            if (($wizardData['membership_id'] ?? null) === $checkout->foreign_key) {
                $this->request->getSession()->delete($sKey);
            }
            $this->Flash->success(__('Payment confirmed! Your registration is complete.'));
        } catch (PaymentRefusedException $e) {
            $this->Flash->error($e->forTheMember());

            // Back to the wizard only where trying again is the answer: its payment step asks for
            // the money a second time.
            return $this->redirect(
                $e->reason === PaymentRefusedException::UNFINISHED ? "/seasons/register/{$seasonId}" : '/seasons',
            );
        } catch (\Throwable $e) {
            Log::error('[SeasonReg] paymentReturn error: ' . $e->getMessage(), ['exception' => $e]);
            // phpcs:ignore Generic.Files.LineLength.TooLong
            $this->Flash->error(__('Your payment could not be confirmed yet. If your card was charged, your registration will be completed shortly. Please do not pay again.'));

            return $this->redirect('/seasons');
        }

        return $this->redirect("/seasons/registration-complete/{$seasonId}");
    }

    // ── resendConfirmation ─────────────────────────────────────────────────────

    public function resendConfirmation(int $seasonId): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();
        $this->request->allowMethod('post');

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->redirect('/login');
        }

        $membership = $this->_findCompleteMembership($seasonId, $identity->get('id'));
        if ($membership) {
            (new SeasonSignUp())->confirm($membership, true);
            $this->Flash->success(__('Confirmation email resent.'));
        }

        return $this->redirect("/seasons/registration-complete/{$seasonId}");
    }

    // ── Step processor ─────────────────────────────────────────────────────────

    private function _processStep(
        int $step, int $seasonId, array $postData, array &$wizardData,
        object $season, object $identity,
        ?int $waiverStep, ?int $storeStep, int $payStep, int $totalSteps
    ): ?\Cake\Http\Response {

        // Step 1: Season info — no input, just advance
        if ($step === 1) {
            $wizardData['step1_seen'] = true;
            return null;
        }

        // Step 2: Package selection
        if ($step === 2) {
            $pkgId = (int)($postData['season_membership_package_id'] ?? 0);
            // One list per package on the page, so one per package in the form.
            $pgId  = (int)($postData['practice_group'][$pkgId] ?? 0) ?: null;

            if (!$pkgId) {
                $this->Flash->error(__('Please select a membership package.'));
                return $this->redirect("/seasons/register/{$seasonId}/2");
            }

            // Determine coach status for this season
            $isCoach = $this->fetchTable('ClubCoaches')->exists([
                'ClubCoaches.user_id'   => $identity->get('id'),
                'ClubCoaches.season_id' => $seasonId,
            ]);

            // One of those the page offers, with one of its practice groups: both are posted ids.
            $pkg = null;
            foreach ($this->_packagesOnOffer($seasonId, $season, $identity, $isCoach, $wizardData) as $offered) {
                if ((int)$offered->get('id') === $pkgId) {
                    $pkg = $offered;
                }
            }
            if ($pkg === null) {
                $this->Flash->error(__('That package is not available to you.'));
                return $this->redirect("/seasons/register/{$seasonId}/2");
            }

            $groups = array_map(fn($group) => (int)$group->id, $pkg->get('club_practice_groups') ?? []);
            if ($pgId === null && count($groups) === 1) {
                $pgId = $groups[0];
            }
            if ($groups === [] ? $pgId !== null : !in_array($pgId, $groups, true)) {
                $this->Flash->error(__('Please select a practice group for this package.'));

                return $this->redirect("/seasons/register/{$seasonId}/2");
            }

            // Note: new/returning eligibility is a recommendation only — any package
            // shown on step 2 may be selected (e.g. a swimmer transferring from
            // another club who already holds a valid governing-body registration).

            $userId = $identity->get('id');

            $swimAgeGroupId = $this->fetchTable('SwimAgeGroups')
                ->idForDateOfBirth($identity->get('date_of_birth'), $this->_seasonStart($seasonId));

            $membershipsTable = $this->fetchTable('SeasonMemberships');
            $membershipId = $wizardData['membership_id'] ?? null;

            if ($membershipId) {
                // Update existing draft
                $membership = $membershipsTable->find()
                    ->where(['SeasonMemberships.id' => $membershipId, 'SeasonMemberships.user_id' => $userId])
                    ->first();
            } else {
                // No draft in this session — reuse an in-progress (incomplete,
                // unpaid) membership for this user + season if one exists, so a
                // lost session doesn't spawn a duplicate registration row.
                $membership = $membershipsTable->find()
                    ->where([
                        'SeasonMemberships.season_id'    => $seasonId,
                        'SeasonMemberships.user_id'      => $userId,
                        'SeasonMemberships.is_complete'  => false,
                        'SeasonMemberships.is_paid'      => false,
                        'SeasonMemberships.is_cancelled' => false,
                    ])
                    ->orderBy(['SeasonMemberships.created' => 'DESC'])
                    ->first();
            }

            if (!$membership) {
                $membership = $membershipsTable->newEntity([
                    'user_id'                      => $userId,
                    'season_id'                    => $seasonId,
                    'season_membership_package_id' => $pkgId,
                    'club_practice_group_id'       => $pgId,
                    'swim_age_group_id'            => $swimAgeGroupId,
                    'total_cost'                   => $pkg->fee ?? 0,
                    'is_paid'                      => false,
                    'is_complete'                  => false,
                    'is_cancelled'                 => false,
                    'is_coach_membership'          => $isCoach,
                    'wizard_step'                  => 3,
                ]);
                $membership->set('created_by',  $userId, ['guard' => false]);
                $membership->set('modified_by', $userId, ['guard' => false]);
            } else {
                // Re-selecting a package must not wipe an admin-applied rebate:
                // subtract any existing rebates from the package fee.
                $rebatesTotal = $this->_membershipRebatesTotal((string)$membership->id);
                $membership->season_membership_package_id = $pkgId;
                $membership->club_practice_group_id       = $pgId;
                $membership->swim_age_group_id            = $swimAgeGroupId;
                $membership->total_cost                   = max(0, round((float)($pkg->fee ?? 0) - $rebatesTotal, 2));
                $membership->is_coach_membership          = $isCoach;
                $membership->wizard_step                  = 3;
                $membership->set('modified_by', $userId, ['guard' => false]);
            }

            $membershipsTable->saveOrFail($membership);
            $wizardData['membership_id'] = $membership->id;
            $wizardData['step2'] = [
                'season_membership_package_id' => $pkgId,
                'club_practice_group_id'       => $pgId,
                'fee'                          => $pkg->fee ?? 0,
                'pkg_name'                     => $pkg->name ?? '',
            ];
            $this->_autoSave($wizardData, $membership->id);
            return null;
        }

        // Step 3: Liability waiver
        if ($step === $waiverStep) {
            if (empty($postData['waiver_accepted'])) {
                $this->Flash->error(__('You must accept the liability waiver to continue.'));
                return $this->redirect("/seasons/register/{$seasonId}/3");
            }

            $membershipId = $wizardData['membership_id'];
            $membershipsTable = $this->fetchTable('SeasonMemberships');
            $membership = $membershipsTable->find()->where(['SeasonMemberships.id' => $membershipId])->first();
            if ($membership) {
                $membership->is_waiver_accepted = true;
                $membership->wizard_step = 4;
                $membership->set('modified_by', $identity->get('id'), ['guard' => false]);
                $membershipsTable->save($membership);
            }

            $wizardData['step3'] = ['waiver_accepted' => true];
            $this->_autoSave($wizardData, $membershipId);
            return null;
        }

        // Step 4: Store products
        if ($storeStep !== null && $step === $storeStep) {
            $wizardData['step4'] = [
                'store_regular' => (array)($postData['store_regular'] ?? []),
                'store_group'   => (array)($postData['store_group'] ?? []),
            ];
            $this->_autoSave($wizardData, $wizardData['membership_id'] ?? '');
            $problems = $this->_recheckStore($wizardData, $seasonId);
            if ($problems !== []) {
                $this->Flash->error(implode(' ', $problems));

                return $this->redirect("/seasons/register/{$seasonId}/{$storeStep}");
            }

            return null;
        }

        // Step 5 (payStep): payment / completion
        if ($step === $payStep) {
            $membershipId = $wizardData['membership_id'] ?? null;
            if (!$membershipId) {
                return $this->redirect("/seasons/register/{$seasonId}/2");
            }

            $membershipsTable = $this->fetchTable('SeasonMemberships');
            /** @var \App\Model\Entity\SeasonMembership|null $membership */
            $membership = $membershipsTable->find()
                ->contain(['Seasons', 'SeasonMembershipPackages'])
                ->where(['SeasonMemberships.id' => $membershipId])
                ->first();

            if (!$membership) {
                return $this->redirect("/seasons/register/{$seasonId}/2");
            }

            $store = $this->_storeLineItems($wizardData);
            $total = $membershipsTable->amountDue($membership) + $store['subtotal'];

            if ($total <= 0) {
                // Nothing left to pay (free, or already covered by an offline/partial
                // payment) — complete immediately.
                $this->_finish($wizardData, $membership);

                $sKey = "SeasonReg_{$seasonId}";
                $this->request->getSession()->delete($sKey);

                $this->Flash->success(__('Your registration is complete!'));
                return $this->redirect("/seasons/registration-complete/{$seasonId}");
            }

            // Paid: Stripe — handled client-side; this POST should not be reached normally.
            // The payment flow goes: JS → paymentIntent → Stripe.js confirm → paymentReturn.
            return null;
        }

        return null;
    }

    /**
     * Whether a swimmer already holds a registration with the swimming governing
     * body (provincial or national) for this season's governing-body year — used
     * only to *recommend* a package, never to restrict the choice.
     *
     * Authoritative lookup: the club season is linked to a governing-body year
     * (auto-detected by date), and a registration is recorded once per year by the
     * club registrar. A swimmer is registered if a club_governing_body_registrations
     * row exists for (user, that year).
     *
     * Returns false (recommend "new") when the season has no governing-body year or
     * the swimmer has no record — including the transfer-from-another-club case,
     * who may still choose a returning package (the recommendation is soft).
     */
    private function _isRegisteredWithGoverningBody(string $userId, int $seasonId): bool
    {
        $season = $this->fetchTable('Seasons')->find()
            ->select(['Seasons.club_governing_body_year_id'])
            ->where(['Seasons.id' => $seasonId])
            ->first();

        $yearId = $season?->club_governing_body_year_id;
        if (!$yearId) {
            return false;
        }

        return $this->fetchTable('ClubGoverningBodyRegistrations')->exists([
            'ClubGoverningBodyRegistrations.user_id'                     => $userId,
            'ClubGoverningBodyRegistrations.club_governing_body_year_id' => $yearId,
        ]);
    }

    // ── Season picker (no seasonId supplied) ───────────────────────────────────

    private function _renderSeasonPicker(object $identity): ?\Cake\Http\Response
    {
        $seasonsTable = $this->fetchTable('Seasons');
        $openSeasons  = $seasonsTable->find('translations')
            ->find('openForRegistration')
            ->all();

        if ($openSeasons->count() === 1) {
            return $this->redirect('/seasons/register/' . $openSeasons->first()->id);
        }

        $this->set(compact('openSeasons'));

        return $this->render('pick_season');
    }

    // ── View-variable setter ───────────────────────────────────────────────────

    private function _setViewVars(
        int $seasonId, int $step, object $season, array $wizardData, object $identity,
        int $totalSteps, ?int $waiverStep, ?int $storeStep, int $payStep, array $stepTitles
    ): void {
        $viewVars = compact('seasonId', 'step', 'season', 'wizardData', 'totalSteps',
            'waiverStep', 'storeStep', 'payStep', 'stepTitles');

        // Sidebar data — shown on every step. Once a package has been chosen its
        // coverage window bounds the count: a Fall package inside a September-to-
        // June season includes 41 practices, not the season's 123.
        $chosenPackage = null;
        $chosenPackageId = (int)($wizardData['step2']['season_membership_package_id'] ?? 0);
        if ($chosenPackageId) {
            $chosenPackage = $this->fetchTable('SeasonMembershipPackages')->find()
                ->where(['SeasonMembershipPackages.id' => $chosenPackageId])
                ->first();
        }
        $practiceWindow = $chosenPackage
            ? PackageValidity::window($chosenPackage, $season)
            : null;

        $practiceData = $this->_buildPracticeSchedule($season, $practiceWindow);
        $viewVars['practiceSchedule']   = $practiceData['schedule'];
        $viewVars['totalPracticeCount'] = $practiceData['total'];
        $viewVars['seasonCoaches']      = $this->_buildCoachesList($season);

        // Step 2: packages + practice groups
        if ($step === 2) {
            $isCoach = $this->fetchTable('ClubCoaches')->exists([
                'ClubCoaches.user_id'   => $identity->get('id'),
                'ClubCoaches.season_id' => $seasonId,
            ]);
            // NOTE: we deliberately do NOT filter packages by new/returning here.
            // Whether a swimmer already holds a valid governing-body registration
            // cannot be known for certain (e.g. a transfer from another club), so all
            // packages stay selectable and we only *recommend* one (see below).
            $isLikelyReturning = !$isCoach
                && $this->_isRegisteredWithGoverningBody($identity->get('id'), $seasonId);
            $packages = $this->_packagesOnOffer($seasonId, $season, $identity, $isCoach, $wizardData);
            $viewVars['packages']           = $packages;
            $viewVars['isCoach']            = $isCoach;
            $viewVars['isLikelyReturning']  = $isLikelyReturning;
        }

        // Step 3: waiver — already contained on the season entity
        if ($step === 3 && $waiverStep === 3) {
            $viewVars['waiver'] = $season->club_liability_waiver ?? null;
        }

        // Store step: regular products + an open group order's products
        if ($storeStep !== null && $step === $storeStep) {
            $store = $this->_store($seasonId, $wizardData['membership_id'] ?? null);
            $viewVars['storeProducts']      = $store->products();
            $viewVars['availableStock']     = $store->available();
            $viewVars['storeGroupOrder']    = $store->groupOrder();
            $viewVars['groupOrderProducts'] = $store->groupProducts();
            $viewVars['savedRegular']       = $wizardData['step4']['store_regular'] ?? [];
            $viewVars['savedGroup']         = $wizardData['step4']['store_group'] ?? [];
        }

        // Pay step: load membership with package
        if ($step === $payStep) {
            $membershipId = $wizardData['membership_id'] ?? null;
            if ($membershipId) {
                $membership = $this->fetchTable('SeasonMemberships')
                    ->find()
                    ->contain([
                        'SeasonMembershipPackages',
                        'ClubPracticeGroups',
                        'SeasonMembershipRebates' => ['SeasonRebateTypes'],
                    ])
                    ->where(['SeasonMemberships.id' => $membershipId])
                    ->first();
                $viewVars['membership'] = $membership;
                $viewVars['storeItems'] = $wizardData['step4'] ?? [];

                $store = $this->_storeLineItems($wizardData);
                $membershipsTable = $this->fetchTable('SeasonMemberships');
                $membershipDue = $membershipsTable->amountDue($membership);
                $viewVars['storeLines']     = $store['lines'];
                $viewVars['storeSubtotal']  = $store['subtotal'];
                $viewVars['membershipDue']  = $membershipDue;
                // Already-paid (e.g. an admin-recorded offline payment) so the pay
                // step can show it as a deduction from the itemised total.
                $viewVars['amountPaid']     = $membershipsTable->amountPaid((string)$membership->id);
                $viewVars['grandTotal']     = $membershipDue + $store['subtotal'];
            }

            $viewVars['paymentIntentUrl'] = "/seasons/payment-intent/{$seasonId}";
            // Club-editable cheque / e-transfer details (Site Administration →
            // tokens). Empty until an administrator fills them in, which is what
            // the pay step checks before offering the option at all.
            $viewVars['offlineInstructions'] = $this->_offlinePaymentInstructions();
        }

        $this->set($viewVars);
    }

    // ── Helpers ────────────────────────────────────────────────────────────────

    /**
     * The packages this person can buy now: what step 2 shows, and what it accepts.
     *
     * @param array<string, mixed> $wizardData
     * @return list<\Cake\Datasource\EntityInterface>
     */
    private function _packagesOnOffer(
        int $seasonId,
        object $season,
        object $identity,
        bool $isCoach,
        array $wizardData,
    ): array {
        $query = $this->fetchTable('SeasonMembershipPackages')
            ->find('translations')
            ->contain(['ClubPracticeGroups'])
            ->where([
                'SeasonMembershipPackages.season_id' => $seasonId,
                'SeasonMembershipPackages.is_coach_package' => $isCoach,
            ])
            ->orderBy(['SeasonMembershipPackages.fee' => 'ASC']);
        // The dates a package is sold between are for swimmers. Coaches have theirs by being on the
        // season's coaching staff.
        if (!$isCoach) {
            $today = date('Y-m-d');
            $query->where([
                'SeasonMembershipPackages.available_start_date <=' => $today,
                'SeasonMembershipPackages.available_end_date >=' => $today,
            ]);
        }
        $packages = $query->all()->toList();
        if (empty($wizardData['adding_session'])) {
            return $packages;
        }

        // Adding a further session: only what starts after their current coverage ends, so they
        // cannot buy back time they already paid for.
        $next = array_map(
            fn($package) => (int)$package->get('id'),
            $this->_packagesForNextSession($seasonId, (string)$identity->get('id'), $season),
        );

        return array_values(array_filter($packages, fn($package) => in_array((int)$package->get('id'), $next, true)));
    }

    /** The merchandise sold with a registration for this season. */
    private function _store(int $seasonId, ?string $membershipId): WizardStore
    {
        return WizardStore::forSeason($seasonId, $this->request->getAttribute('identity'), $membershipId);
    }

    /**
     * Keep only the merchandise that can still be sold, and say what was taken off.
     *
     * Before any money is asked for, never after: what has been charged has to be recorded.
     *
     * @param array<string, mixed> $wizardData
     * @return list<string> What to tell the member; empty when nothing changed.
     */
    private function _recheckStore(array &$wizardData, int $seasonId): array
    {
        if (empty($wizardData['step4'])) {
            return [];
        }
        $membershipId = (string)($wizardData['membership_id'] ?? '');
        $checked = $this->_store($seasonId, $membershipId)->check(
            (array)($wizardData['step4']['store_regular'] ?? []),
            (array)($wizardData['step4']['store_group'] ?? []),
        );
        $wizardData['step4'] = ['store_regular' => $checked['regular'], 'store_group' => $checked['group']];
        $this->_autoSave($wizardData, $membershipId);

        return $checked['problems'];
    }

    /** Whether this season's waiver still has to be accepted before anything can be paid for. */
    private function _waiverIsOutstanding(object $season, ?string $membershipId): bool
    {
        return !empty($season->club_liability_waiver_id)
            && !$this->fetchTable('SeasonMemberships')->exists([
                'id' => (string)$membershipId,
                'is_waiver_accepted' => true,
            ]);
    }

    /**
     * Neighbouring active step, skipping over the optional waiver / store steps.
     *
     * @param int   $step        Current (possibly inactive) step number.
     * @param int[] $activeSteps Ascending list of the steps this season uses.
     * @param bool  $forward     True for the next step, false for the previous.
     */
    private function _adjacentStep(int $step, array $activeSteps, bool $forward): int
    {
        if ($forward) {
            foreach ($activeSteps as $candidate) {
                if ($candidate > $step) {
                    return $candidate;
                }
            }

            return (int)end($activeSteps);
        }

        foreach (array_reverse($activeSteps) as $candidate) {
            if ($candidate < $step) {
                return $candidate;
            }
        }

        return (int)reset($activeSteps);
    }

    private function _computeSteps(bool $hasWaiver, bool $hasStore): array
    {
        $waiverStep = $hasWaiver ? 3 : null;
        $storeStep  = $hasStore ? ($hasWaiver ? 4 : 3) : null;
        $payStep    = $storeStep ? $storeStep + 1 : ($waiverStep ? 4 : 3);
        $totalSteps = $payStep;

        $titles = [
            1 => __('Season Info'),
            2 => __('Package'),
        ];
        if ($hasWaiver)          { $titles[3] = __('Waiver'); }
        if ($hasStore && $hasWaiver)  { $titles[4] = __('Store'); }
        elseif ($hasStore)            { $titles[3] = __('Store'); }
        $titles[$payStep] = __('Payment');

        return [$waiverStep, $storeStep, $payStep, $totalSteps, $titles];
    }

    private function _loadOpenSeason(int $seasonId): ?object
    {
        return $this->fetchTable('Seasons')
            ->find('translations')
            ->contain([
                'ClubLiabilityWaivers' => ['finder' => 'translations'],
                'SeasonPractices' => function ($q) {
                    return $q
                        ->contain(['Places' => fn($q2) => $q2->find('translations')])
                        ->where(['SeasonPractices.is_cancelled' => false])
                        ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC']);
                },
                'ClubCoaches' => function ($q) {
                    return $q->contain([
                        'Users',
                        'ClubCoachRoles' => fn($q2) => $q2->find('translations'),
                    ]);
                },
            ])
            ->where(['Seasons.id' => $seasonId, 'Seasons.is_closed_for_registration' => false])
            ->first();
    }

    /**
     * Weekly practice pattern and total count for the sidebar.
     *
     * @param array{start: \Cake\I18n\Date, end: \Cake\I18n\Date}|null $window
     *   Restricts the count to the selected package's coverage window. Null shows
     *   the whole season, which is all that can be said before a package is picked.
     */
    private function _buildPracticeSchedule(object $season, ?array $window = null): array
    {
        $rows  = [];
        $total = 0;
        foreach ($season->practices ?? [] as $p) {
            if ($p->is_not_regular_datetime) continue;
            if ($window !== null
                && ($p->date->lessThan($window['start']) || $p->date->greaterThan($window['end']))
            ) {
                continue;
            }
            $total++;
            $dow  = (int)$p->date->format('N'); // 1=Mon … 7=Sun (ISO)
            $day  = ucfirst($p->date->i18nFormat('EEEE')); // localized weekday
            $s    = is_object($p->start_time) ? $p->start_time->format('H:i') : substr((string)($p->start_time ?? ''), 0, 5);
            $e    = is_object($p->end_time)   ? $p->end_time->format('H:i')   : substr((string)($p->end_time ?? ''), 0, 5);
            $place = $p->place?->name ?? null;
            $key   = "{$dow}|{$s}|{$e}|{$p->place_id}";
            if (!isset($rows[$key])) {
                $rows[$key] = ['dow' => $dow, 'day' => $day, 'start' => $s, 'end' => $e, 'place' => $place, 'count' => 0];
            }
            $rows[$key]['count']++;
        }
        usort($rows, fn($a, $b) => $a['dow'] <=> $b['dow'] ?: strcmp($a['start'], $b['start']));
        return ['schedule' => array_values($rows), 'total' => $total];
    }

    private function _buildCoachesList(object $season): array
    {
        $list = [];
        foreach ($season->coaches ?? [] as $coach) {
            $list[] = [
                'name' => trim(($coach->user?->first_name ?? '') . ' ' . ($coach->user?->last_name ?? '')),
                'role' => $coach->club_coach_role?->name ?? null,
            ];
        }
        return $list;
    }

    /**
     * Every active membership the user holds for a season, newest last.
     *
     * A season sold as sessions produces more than one: a Fall registration and,
     * come January, a Winter/Spring one alongside it.
     *
     * @return array<int, object>
     */
    private function _activeMemberships(int $seasonId, string $userId): array
    {
        return $this->fetchTable('SeasonMemberships')->find()
            ->contain(['SeasonMembershipPackages', 'ClubPracticeGroups'])
            ->where([
                'SeasonMemberships.season_id'    => $seasonId,
                'SeasonMemberships.user_id'      => $userId,
                'SeasonMemberships.is_cancelled' => false,
            ])
            ->orderBy(['SeasonMemberships.created' => 'ASC'])
            ->all()
            ->toList();
    }

    /**
     * The last day the user's existing memberships cover for a season.
     *
     * Null when they hold nothing. A membership whose package has no window of
     * its own covers the whole season, which is why that case returns the season
     * end and leaves nothing further to sell.
     */
    private function _coveredThrough(int $seasonId, string $userId, object $season): ?\Cake\I18n\Date
    {
        $latest = null;
        foreach ($this->_activeMemberships($seasonId, $userId) as $m) {
            $end = PackageValidity::window($m->season_membership_package ?? null, $season)['end'];
            if ($latest === null || $end->greaterThan($latest)) {
                $latest = $end;
            }
        }

        return $latest;
    }

    /**
     * Packages the user could still buy for a season they are already in.
     *
     * Two tests, both necessary. The package must be on sale today -- the
     * Winter/Spring packages open on December 1, and offering them in September
     * would be selling something the club has not opened yet. And it must begin
     * after everything the member already holds runs out, which is what keeps the
     * full-year package off a Fall member's list: it starts in September, so
     * buying it would mean paying for the autumn twice.
     *
     * Returns nothing for a member whose package covers the whole season, and
     * nothing for coaches, whose access comes from club_coaches rather than
     * from a package they select.
     *
     * @return array<int, object>
     */
    private function _packagesForNextSession(int $seasonId, string $userId, object $season): array
    {
        $covered = $this->_coveredThrough($seasonId, $userId, $season);
        if ($covered === null) {
            return [];
        }

        $isCoach = $this->fetchTable('ClubCoaches')->exists([
            'ClubCoaches.user_id'   => $userId,
            'ClubCoaches.season_id' => $seasonId,
        ]);
        if ($isCoach) {
            return [];
        }

        $today = date('Y-m-d');
        $candidates = $this->fetchTable('SeasonMembershipPackages')->find('translations')
            ->contain(['ClubPracticeGroups'])
            ->where([
                'SeasonMembershipPackages.season_id'              => $seasonId,
                'SeasonMembershipPackages.is_coach_package'       => false,
                'SeasonMembershipPackages.available_start_date <=' => $today,
                'SeasonMembershipPackages.available_end_date >='   => $today,
            ])
            ->orderBy(['SeasonMembershipPackages.fee' => 'ASC'])
            ->all();

        $held = [];
        foreach ($this->_activeMemberships($seasonId, $userId) as $m) {
            $held[(int)$m->season_membership_package_id] = true;
        }

        $offerable = [];
        foreach ($candidates as $pkg) {
            if (isset($held[(int)$pkg->id])) {
                continue;
            }
            $window = PackageValidity::window($pkg, $season);
            if ($window['start']->greaterThanOrEquals($covered)) {
                $offerable[] = $pkg;
            }
        }

        return $offerable;
    }

    /**
     * The club's cheque / e-transfer instructions, in the visitor's language.
     *
     * Held in a CMS token so the treasurer's address is edited in the admin
     * rather than in a template. Returns null when unset, which is the signal to
     * hide the pay-by-cheque option entirely: offering it without telling the
     * member where to send the money would strand them.
     */
    private function _offlinePaymentInstructions(): ?string
    {
        $map   = $this->siteStrings();
        $value = $map[$this->lang]['payment.offline_instructions']
            ?? $map['en']['payment.offline_instructions']
            ?? '';

        return trim(strip_tags($value)) === '' ? null : $value;
    }

    private function _findCompleteMembership(int $seasonId, string $userId): ?object
    {
        return $this->fetchTable('SeasonMemberships')->find()
            ->contain(['SeasonMembershipPackages', 'ClubPracticeGroups'])
            ->where([
                'SeasonMemberships.season_id'    => $seasonId,
                'SeasonMemberships.user_id'      => $userId,
                'SeasonMemberships.is_complete'  => true,
                'SeasonMemberships.is_cancelled' => false,
            ])
            ->first();
    }

    private function _findDraftMembership(int $seasonId, string $userId): ?object
    {
        return $this->fetchTable('SeasonMemberships')->find()
            ->contain(['SeasonMembershipPackages', 'ClubPracticeGroups'])
            ->where([
                'SeasonMemberships.season_id'    => $seasonId,
                'SeasonMemberships.user_id'      => $userId,
                'SeasonMemberships.is_complete'  => false,
                'SeasonMemberships.is_cancelled' => false,
            ])
            ->first();
    }

    private function _seasonStart(int $seasonId): ?Date
    {
        return $this->fetchTable('Seasons')->get($seasonId)->get('start_date');
    }

    private function _seasonHasStoreProducts(int $seasonId): bool
    {
        return $this->_store($seasonId, null)->isOpen();
    }

    /**
     * Sum of rebates applied to a membership. Zero for a not-yet-persisted draft.
     */
    private function _membershipRebatesTotal(string $membershipId): float
    {
        if ($membershipId === '') {
            return 0.0;
        }
        $rebates = $this->fetchTable('SeasonMembershipRebates');
        $query = $rebates->unhydratedFind()->where(['season_membership_id' => $membershipId]);
        $row = $query->select(['total' => $query->func()->sum('amount')])->first();

        return round((float)($row['total'] ?? 0), 2);
    }

    private function _autoSave(array $wizardData, string $membershipId): void
    {
        if (!$membershipId) return;
        $table = $this->fetchTable('SeasonMemberships');
        $membership = $table->find()->where(['SeasonMemberships.id' => $membershipId])->first();
        if ($membership) {
            $membership->wizard_data = json_encode($wizardData);
            $table->save($membership);
        }
    }

    /**
     * The merchandise chosen in the store step, priced, and what it comes to. The payment summary, the
     * charge and the free-vs-paid decision all read it here, so the three agree.
     *
     * @return array{lines: list<array<string, mixed>>, subtotal: float}
     */
    private function _storeLineItems(array $wizardData): array
    {
        $store = new StoreLines();
        $lines = [
            ...$store->priced((array)($wizardData['step4']['store_regular'] ?? [])),
            ...$store->priced((array)($wizardData['step4']['store_group'] ?? [])),
        ];

        return ['lines' => $lines, 'subtotal' => StoreLines::total($lines)];
    }

    /**
     * @return array{regular: list<array<string, mixed>>, group: list<array<string, mixed>>, group_order_id: ?string}
     */
    private function _lines(array $wizardData, SeasonMembership $membership): array
    {
        return (new SeasonSignUp())->lines($wizardData, (int)$membership->season_id, (string)$membership->id);
    }

    /** Complete a registration with nothing left to pay. */
    private function _finish(array $wizardData, SeasonMembership $membership): void
    {
        $signUp = new SeasonSignUp();
        $signUp->finish($membership, $this->_lines($wizardData, $membership));
        $signUp->confirm($membership);
    }

    private function _sendSaveForLaterEmail(object $identity, array $wizardData, int $seasonId): void
    {
        $email = $identity->get('email');
        if (!$email) {
            return;
        }

        // Resolve the draft membership if one exists; otherwise pass a transient
        // entity (a registration can be saved before a membership row is created).
        // The token builder only reads user_id/season_id off it for user + season
        // tokens; the resume link is supplied via context.
        $memberships = $this->fetchTable('SeasonMemberships');
        $membership  = null;
        if (!empty($wizardData['membership_id'])) {
            $membership = $memberships->find()
                ->where(['SeasonMemberships.id' => $wizardData['membership_id']])->first();
        }
        if ($membership === null) {
            $membership = $memberships->newEntity(
                ['user_id' => $identity->get('id'), 'season_id' => $seasonId],
                ['validate' => false]
            );
        }

        $resumeUrl = \Cake\Routing\Router::url([
            'controller' => 'SeasonRegistrations',
            'action'     => 'register',
            $seasonId,
        ], true);

        try {
            // force: an explicit "save for later" should always send (bypass dedupe).
            (new \App\Service\Email\EmailDispatcher())->dispatch('season_registration.saved', $membership, [
                'force'   => true,
                'subject' => [
                    'email'  => $email,
                    'name'   => $identity->get('first_name') ?? '',
                    'locale' => $this->_recipientLocale($identity),
                ],
                'tokens'  => ['membership.resume_url' => $resumeUrl],
            ]);
        } catch (\Throwable $e) {
            Log::error('[SeasonReg] saveForLater dispatch failed: ' . $e->getMessage());
        }
    }
}
