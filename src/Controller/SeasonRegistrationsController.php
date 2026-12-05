<?php
declare(strict_types=1);

namespace App\Controller;

use App\Lib\PackageValidity;
use App\Service\MembershipPaymentService;
use App\Service\StripeService;
use Cake\Datasource\EntityInterface;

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
            $ageGroupId = $this->fetchTable('SwimAgeGroups')->idForDateOfBirth($user->date_of_birth);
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
     * so the club knows what to order. _createStoreOrderIfNeeded is idempotent per
     * membership, so paying by card later replaces the order rather than doubling
     * it.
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

        $this->_createStoreOrderIfNeeded($wizardData, (string)$membershipId, $seasonId, $identity->get('id'));
        $this->_createGroupOrderItemsIfNeeded($wizardData, (string)$membershipId, $seasonId, $identity->get('id'));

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
                    'tokens'  => [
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
            \Cake\Log\Log::error('[SeasonReg] offline-payment dispatch failed: ' . $e->getMessage());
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

        $nextPractices = $this->_getNextPractices($seasonId, 3);
        $purchases     = $this->_purchaseSummary($seasonId, $identity->get('id'), (string)$membership->id);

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

    /**
     * Builds the swimmer's store purchases for this season from the persisted
     * records (the wizard session is gone by the confirmation page): regular
     * store-order items and group-order user items, each with priced lines.
     *
     * @return array{regular: array<int, array>, group: array<int, array>, regularTotal: float, groupTotal: float, deadline: ?string}
     */
    private function _purchaseSummary(int $seasonId, string $userId, ?string $membershipId = null): array
    {
        $lineFrom = function ($item): array {
            $variant   = $item->store_product_variant ?? null;
            $unitPrice = (float)($item->unit_price ?? $variant?->effective_price ?? 0);
            $qty       = (int)($item->quantity ?? 0);

            // Representative image: variant photo first, else the product's first.
            $image = $variant?->store_product_photos[0]->file_path
                ?? $variant?->store_product?->store_product_photos[0]->file_path
                ?? null;

            return [
                'name'       => $variant?->store_product?->name ?? __('Store item'),
                'size'       => $variant?->variant_name,
                'qty'        => $qty,
                'unit_price' => $unitPrice,
                'line_total' => $unitPrice * $qty,
                'image'      => $image,
            ];
        };

        $photoContain = ['StoreProductVariants' => ['StoreProducts' => ['StoreProductPhotos'], 'StoreProductPhotos']];

        // Regular store-order items for this registration. Scope to the
        // membership when known so orphaned orders from other/earlier attempts
        // for the same season don't leak into this confirmation.
        $regular = [];
        $orderItems = $this->fetchTable('StoreOrderItems')->find()
            ->contain($photoContain)
            ->matching('StoreOrders', function ($q) use ($seasonId, $userId, $membershipId) {
                $conditions = ['StoreOrders.season_id' => $seasonId, 'StoreOrders.user_id' => $userId];
                if ($membershipId !== null) {
                    $conditions['StoreOrders.season_membership_id'] = $membershipId;
                }

                return $q->where($conditions);
            })
            ->all();
        foreach ($orderItems as $item) {
            $regular[] = $lineFrom($item);
        }

        // Group-order user items for this user + the season's group order.
        $group    = [];
        $deadline = null;
        $groupOrder = $this->fetchTable('StoreGroupOrders')->find()
            ->where(['season_id' => $seasonId])->first();
        if ($groupOrder) {
            $deadline = $groupOrder->deadline?->i18nFormat(\IntlDateFormatter::LONG);
            $groupConditions = ['store_group_order_id' => $groupOrder->id, 'user_id' => $userId];
            if ($membershipId !== null) {
                $groupConditions['season_membership_id'] = $membershipId;
            }
            $userItems = $this->fetchTable('StoreGroupOrderUserItems')->find()
                ->contain($photoContain)
                ->where($groupConditions)
                ->all();
            foreach ($userItems as $item) {
                $group[] = $lineFrom($item);
            }
        }

        return [
            'regular'      => $regular,
            'group'        => $group,
            'regularTotal' => array_sum(array_column($regular, 'line_total')),
            'groupTotal'   => array_sum(array_column($group, 'line_total')),
            'deadline'     => $deadline,
        ];
    }

    // ── paymentIntent (Stripe) ─────────────────────────────────────────────────

    public function paymentIntent(int $seasonId): void
    {
        $this->Authorization->skipAuthorization();
        $this->request->allowMethod('post');
        $this->viewBuilder()->setClassName('Json');
        $this->viewBuilder()->setOption('serialize', ['client_secret', 'payment_intent_id', 'error']);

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
            $store      = $this->_storeLineItems($wizardData);
            // Charge the outstanding balance (honours rebates + any already-received
            // offline/partial payment), not the raw package fee.
            $totalCents = (int)round(($membershipsTable->amountDue($membership) + $store['subtotal']) * 100);

            if ($totalCents <= 0) {
                // Free membership — finalise immediately
                $membership->is_paid     = true;
                $membership->is_complete = true;
                $membership->wizard_step = 99;
                $membership->set('modified_by', $identity->get('id'), ['guard' => false]);
                $membershipsTable->saveOrFail($membership);
                $this->_createStoreOrderIfNeeded($wizardData, $membershipId, $seasonId, $identity->get('id'));
                $this->_createGroupOrderItemsIfNeeded($wizardData, $membershipId, $seasonId, $identity->get('id'));
                $this->_sendConfirmationEmail($membership, $identity, $membership->season);
                $this->request->getSession()->delete($sKey);
                $this->set(['client_secret' => null, 'payment_intent_id' => 'free', 'error' => null]);
                return;
            }

            $stripe = new \App\Service\StripeService();
            $intent = $stripe->createPaymentIntent(
                $totalCents,
                'cad',
                [
                    'season_membership_id' => $membershipId,
                    'season_id'            => $seasonId,
                    'user_id'              => $identity->get('id'),
                ]
            );

            $wizardData['payment_intent_id'] = $intent->id;
            $this->request->getSession()->write($sKey, $wizardData);
            $this->_autoSave($wizardData, $membershipId);

            $this->set(['client_secret' => $intent->client_secret, 'payment_intent_id' => $intent->id, 'error' => null]);
        } catch (\Throwable $e) {
            \Cake\Log\Log::error('[SeasonReg] paymentIntent error: ' . $e->getMessage());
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
        $membershipId = $wizardData['membership_id'] ?? null;
        $intentId     = $this->request->getQuery('payment_intent') ?? ($wizardData['payment_intent_id'] ?? '');

        // Free registration: paymentIntent already finalised everything
        if ($intentId === 'free') {
            return $this->redirect("/seasons/registration-complete/{$seasonId}");
        }

        if (!$membershipId || !$intentId) {
            $this->Flash->error(__('Could not confirm payment. Please contact support.'));
            return $this->redirect("/seasons/register/{$seasonId}");
        }

        try {
            $stripe = new \App\Service\StripeService();
            $intent = $stripe->retrievePaymentIntent($intentId);

            if (!in_array($intent->status, ['succeeded', 'processing'])) {
                $this->Flash->error(__('Payment was not completed. Please try again.'));
                return $this->redirect("/seasons/register/{$seasonId}");
            }

            $membershipsTable = $this->fetchTable('SeasonMemberships');
            $membership = $membershipsTable->get($membershipId, contain: ['Seasons', 'SeasonMembershipPackages']);

            // What the membership still owed before this charge: its share of the payment below.
            $membershipDue = $membershipsTable->amountDue($membership);

            $membership->is_paid     = true;
            $membership->is_complete = true;
            $membership->wizard_step = 99;
            $membership->set('modified_by', $identity->get('id'), ['guard' => false]);
            $membershipsTable->saveOrFail($membership);

            // The store rows first, so the payment can name them. The charge paid for these too,
            // and only the membership's share used to reach the ledger: store sales bought with a
            // registration were missing from the books, and the whole charge's fee sat on the
            // membership. One charge is one payment, with a line for each thing it paid for.
            $userId     = $identity->get('id');
            $storeOrder = $this->_createStoreOrderIfNeeded($wizardData, $membershipId, $seasonId, $userId);
            $groupItems = $this->_createGroupOrderItemsIfNeeded($wizardData, $membershipId, $seasonId, $userId);

            $extraItems = [];
            if ($storeOrder !== null && (float)$storeOrder->get('total') > 0) {
                $extraItems[] = [
                    'model'       => 'StoreOrders',
                    'foreign_key' => (string)$storeOrder->get('id'),
                    'amount'      => (float)$storeOrder->get('total'),
                ];
            }
            if ($groupItems !== null && $groupItems['subtotal'] > 0) {
                $extraItems[] = [
                    'model'       => 'StoreGroupOrders',
                    'foreign_key' => $groupItems['id'],
                    'amount'      => $groupItems['subtotal'],
                ];
            }

            if ($membershipDue > 0 || $extraItems !== []) {
                $chargeId = StripeService::chargeIdOf($intent);

                // Stripe's cut, read from the charge's balance transaction.
                //
                // Three attempts, because Stripe attaches that balance transaction about 2.7
                // seconds after the card clears and this runs the moment the member returns. Asking
                // once got nothing, every time: the comment that used to sit here said the webhook
                // would never touch this row, which was wrong in a way that hid the problem -- the
                // webhook does fill in a null fee, when it can find the row, and it usually arrives
                // before the row exists. Between the two misses, no Stripe payment this club has
                // taken was ever costed automatically.
                //
                // A null still means Stripe could not say, and is left null rather than recorded as
                // a fee of zero. The webhook remains the backstop.
                $settlement = $stripe->feeForCharge($chargeId, 3);

                (new MembershipPaymentService())->record($membership, [
                    'amount'                => max(0.0, $membershipDue),
                    'method'                => 'stripe',
                    'status'                => 'succeeded',
                    'providerTransactionId' => $chargeId,
                    'fee'                   => $settlement['fee'] ?? null,
                    'rawMetadata'           => $settlement['raw'] ?? null,
                    'actorId'               => $identity->get('id'),
                    'extraItems'            => $extraItems,
                ]);
            }

            // Paid now that the charge is booked against it.
            if ($storeOrder !== null) {
                $storeOrder->set('store_order_status_id', $this->fetchTable('StoreOrderStatuses')->idForCode('paid'));
                $this->fetchTable('StoreOrders')->save($storeOrder);
            }

            $this->_sendConfirmationEmail($membership, $identity, $membership->season);

            $this->request->getSession()->delete($sKey);
            $this->Flash->success(__('Payment confirmed! Your registration is complete.'));
        } catch (\Throwable $e) {
            \Cake\Log\Log::error('[SeasonReg] paymentReturn error: ' . $e->getMessage());
            $this->Flash->error(__('An error occurred confirming your payment. Please contact support.'));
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
            $season = $this->fetchTable('Seasons')->find('translations')
                ->where(['Seasons.id' => $seasonId])->first();
            $this->_sendConfirmationEmail($membership, $identity, $season, true); // force: bypass dedupe on explicit resend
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
            $pgId  = !empty($postData['club_practice_group_id']) ? (int)$postData['club_practice_group_id'] : null;

            if (!$pkgId) {
                $this->Flash->error(__('Please select a membership package.'));
                return $this->redirect("/seasons/register/{$seasonId}/2");
            }

            // Determine coach status for this season
            $isCoach = $this->fetchTable('ClubCoaches')->exists([
                'ClubCoaches.user_id'   => $identity->get('id'),
                'ClubCoaches.season_id' => $seasonId,
            ]);

            // Load package — must belong to this season and match coach status
            $packagesTable = $this->fetchTable('SeasonMembershipPackages');
            $pkg = $packagesTable->find('translations')->where([
                'SeasonMembershipPackages.id'               => $pkgId,
                'SeasonMembershipPackages.season_id'        => $seasonId,
                'SeasonMembershipPackages.is_coach_package' => $isCoach,
            ])->first();

            if (!$pkg) {
                $this->Flash->error(__('Invalid package selection.'));
                return $this->redirect("/seasons/register/{$seasonId}/2");
            }

            // Adding a further session: the narrowed list on step 2 is a
            // convenience, not the guard. Re-check here so a posted id cannot buy
            // a session that overlaps one already paid for.
            if (!empty($wizardData['adding_session'])) {
                $offerable = $this->_packagesForNextSession($seasonId, $identity->get('id'), $season);
                $allowed   = array_map(fn($p) => (int)$p->id, $offerable);
                if (!in_array($pkgId, $allowed, true)) {
                    $this->Flash->error(__('That package is not available to you.'));
                    return $this->redirect("/seasons/registration-complete/{$seasonId}");
                }
            }

            // Note: new/returning eligibility is a recommendation only — any package
            // shown on step 2 may be selected (e.g. a swimmer transferring from
            // another club who already holds a valid governing-body registration).

            $userId = $identity->get('id');

            // Swim age group lookup (Dec 31 policy)
            $swimAgeGroupId = null;
            $dob = $identity->get('date_of_birth');
            if ($dob) {
                $refDate = new \DateTime(date('Y') . '-12-31');
                // $dob may be a Cake\I18n\Date (Chronos 3 no longer implements
                // DateTimeInterface), so normalise it before the native diff().
                $dobNative = $dob instanceof \DateTimeInterface
                    ? $dob
                    : new \DateTime($dob->format('Y-m-d'));
                $age = (int)$refDate->diff($dobNative)->y;
                $ageGroup = $this->fetchTable('SwimAgeGroups')->find()->where([
                    'OR' => ['min_age IS' => null, 'min_age <=' => $age],
                ])->andWhere([
                    'OR' => ['max_age IS' => null, 'max_age >=' => $age],
                ])->first();
                $swimAgeGroupId = $ageGroup?->id;
            }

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
                'store_regular' => $postData['store_regular'] ?? [],
                'store_group'   => $postData['store_group'] ?? [],
            ];
            $this->_autoSave($wizardData, $wizardData['membership_id'] ?? '');
            return null;
        }

        // Step 5 (payStep): payment / completion
        if ($step === $payStep) {
            $membershipId = $wizardData['membership_id'] ?? null;
            if (!$membershipId) {
                return $this->redirect("/seasons/register/{$seasonId}/2");
            }

            $membershipsTable = $this->fetchTable('SeasonMemberships');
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
                $membership->is_paid     = true;
                $membership->is_complete = true;
                $membership->wizard_step = 99;
                $membership->set('modified_by', $identity->get('id'), ['guard' => false]);
                $membershipsTable->saveOrFail($membership);

                $this->_createStoreOrderIfNeeded($wizardData, $membershipId, $seasonId, $identity->get('id'));
                $this->_createGroupOrderItemsIfNeeded($wizardData, $membershipId, $seasonId, $identity->get('id'));
                $this->_sendConfirmationEmail($membership, $identity, $membership->season);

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
            ->where(['is_closed_for_registration' => false])
            ->orderBy(['Seasons.start_date' => 'DESC'])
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
            $pkgQuery = $this->fetchTable('SeasonMembershipPackages')
                ->find('translations')
                ->contain(['ClubPracticeGroups'])
                ->where([
                    'SeasonMembershipPackages.season_id'        => $seasonId,
                    'SeasonMembershipPackages.is_coach_package' => $isCoach,
                ])
                ->orderBy(['SeasonMembershipPackages.fee' => 'ASC']);

            // Availability dates apply to swimmer packages only; coach access is
            // already controlled by the club_coaches entry for this season.
            // NOTE: we deliberately do NOT filter packages by new/returning here.
            // Whether a swimmer already holds a valid governing-body registration
            // cannot be known for certain (e.g. a transfer from another club), so all
            // packages stay selectable and we only *recommend* one (see below).
            $isLikelyReturning = false;
            if (!$isCoach) {
                $today = date('Y-m-d');
                $pkgQuery->where([
                    'SeasonMembershipPackages.available_start_date <=' => $today,
                    'SeasonMembershipPackages.available_end_date >='   => $today,
                ]);
                $isLikelyReturning = $this->_isRegisteredWithGoverningBody($identity->get('id'), $seasonId);
            }

            $packages = $pkgQuery->all();

            // Adding a further session: only what starts after their current
            // coverage ends, so they cannot buy back time they already paid for.
            if (!empty($wizardData['adding_session'])) {
                $offerable = $this->_packagesForNextSession($seasonId, $identity->get('id'), $season);
                $allowed   = array_map(fn($p) => (int)$p->id, $offerable);
                $packages  = array_values(array_filter(
                    $packages->toList(),
                    fn($p) => in_array((int)$p->id, $allowed, true)
                ));
            }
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
            $storeProducts = $this->fetchTable('StoreProducts')
                ->find('translations')
                ->contain(['StoreProductVariants', 'StoreProductPhotos'])
                ->matching('Seasons', fn($q) => $q->where(['Seasons.id' => $seasonId]))
                ->where(['StoreProducts.is_active' => true, 'StoreProducts.is_discontinued' => false])
                ->all();
            $viewVars['storeProducts']  = $storeProducts;
            $viewVars['savedRegular']   = $wizardData['step4']['store_regular'] ?? [];
            // What is on the shelf is not all for sale: some of it is owed to
            // members who have already ordered it and not collected yet.
            $variants = [];
            foreach ($storeProducts as $product) {
                foreach ($product->store_product_variants ?? [] as $variant) {
                    $variants[] = $variant;
                }
            }
            $viewVars['availableStock'] = (new \App\Service\StoreStockService())
                ->availableForVariants($variants);

            $groupOrder = $this->_openSeasonGroupOrder($seasonId);
            $viewVars['storeGroupOrder']    = $groupOrder;
            $viewVars['groupOrderProducts'] = $groupOrder ? $this->_groupOrderProducts($groupOrder) : [];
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
        $map   = $this->viewBuilder()->getVar('siteStringMap') ?? [];
        $lang  = $this->viewBuilder()->getVar('lang') ?? 'en';
        $value = $map[$lang]['payment.offline_instructions']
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

    private function _seasonHasStoreProducts(int $seasonId): bool
    {
        $hasRegular = $this->fetchTable('StoreProducts')
            ->find()
            ->matching('Seasons', fn($q) => $q->where(['Seasons.id' => $seasonId]))
            ->where(['StoreProducts.is_active' => true, 'StoreProducts.is_discontinued' => false])
            ->count() > 0;

        // A season with only an open group order must still show the store step.
        return $hasRegular || $this->_openSeasonGroupOrder($seasonId) !== null;
    }

    /**
     * Returns the season's group order if one exists and is still open (no
     * deadline, or deadline in the future); null otherwise.
     */
    private function _openSeasonGroupOrder(int $seasonId): ?object
    {
        $go = $this->fetchTable('StoreGroupOrders')->find()
            ->where(['season_id' => $seasonId])
            ->first();
        if (!$go) {
            return null;
        }
        $deadline = $go->deadline;
        $isOpen   = $deadline === null || $deadline->getTimestamp() > time();

        return $isOpen ? $go : null;
    }

    /**
     * Resolves the distinct products offered by a group order, with variants and
     * photos, for rendering in the store step.
     *
     * @return array<int, \Cake\Datasource\EntityInterface>
     */
    private function _groupOrderProducts(object $groupOrder): array
    {
        $variantIds = $this->fetchTable('StoreGroupOrderItems')->unhydratedFind()
            ->select(['store_product_variant_id'])
            ->where(['store_group_order_id' => $groupOrder->id])
            ->all()
            ->map(fn($r) => $r['store_product_variant_id'])->toArray();
        if (empty($variantIds)) {
            return [];
        }

        $productIds = array_unique(
            $this->fetchTable('StoreProductVariants')->unhydratedFind()
                ->select(['store_product_id'])
                ->where(['StoreProductVariants.id IN' => $variantIds])
                ->all()
                ->map(fn(array $r): int => (int)$r['store_product_id'])->toArray(),
        );
        if (empty($productIds)) {
            return [];
        }

        return $this->fetchTable('StoreProducts')->find('translations')
            ->contain(['StoreProductVariants', 'StoreProductPhotos'])
            ->where(['StoreProducts.id IN' => $productIds])
            ->all()->toList();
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

    private function _getNextPractices(int $seasonId, int $limit = 3): array
    {
        return $this->fetchTable('SeasonPractices')->find()
            ->contain(['Places' => fn($q) => $q->find('translations')])
            ->where([
                'SeasonPractices.season_id' => $seasonId,
                'SeasonPractices.date >='   => date('Y-m-d'),
                'SeasonPractices.is_cancelled' => false,
            ])
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC'])
            ->limit($limit)
            ->all()
            ->toArray();
    }

    /**
     * Resolves the store products selected in the store step into priced line
     * items + a subtotal. Shared by the payment summary, the Stripe charge and
     * the free-vs-paid decision so all three agree on the amount owed.
     *
     * @param array $wizardData wizard session state (reads step4.store_regular)
     * @return array{lines: array<int, array{name: string, size: ?string, qty: int, unit_price: float, line_total: float}>, subtotal: float}
     */
    private function _storeLineItems(array $wizardData): array
    {
        // Format: {store_regular|store_group}[productId][variantId] = qty (0 = none).
        // Both regular and group-order selections are billed to the swimmer.
        $selections = array_merge(
            $wizardData['step4']['store_regular'] ?? [],
            $wizardData['step4']['store_group']   ?? []
        );
        $lines    = [];
        $subtotal = 0.0;

        foreach ($selections as $variants) {
            if (!is_array($variants)) {
                continue;
            }
            foreach ($variants as $variantId => $qty) {
                $qty = (int)$qty;
                if ($qty <= 0) {
                    continue;
                }
                $variant = $this->fetchTable('StoreProductVariants')->find()
                    ->contain(['StoreProducts'])
                    ->where(['StoreProductVariants.id' => (int)$variantId])
                    ->first();
                if (!$variant) {
                    continue;
                }
                // effective_price = variant override, else the product base_price.
                $price     = (float)($variant->effective_price ?? 0);
                $lineTotal = $price * $qty;
                $lines[]   = [
                    'name'       => $variant->store_product->name ?? __('Store item'),
                    'size'       => (string)$variant->get('variant_name'),
                    'qty'        => $qty,
                    'unit_price' => $price,
                    'line_total' => $lineTotal,
                ];
                $subtotal += $lineTotal;
            }
        }

        return ['lines' => $lines, 'subtotal' => $subtotal];
    }

    /**
     * @return \Cake\Datasource\EntityInterface|null The order created, with its total; null when
     *     nothing was ordered or the order could not be saved.
     */
    private function _createStoreOrderIfNeeded(
        array $wizardData, string $membershipId, int $seasonId, string $userId
    ): ?EntityInterface {
        // Format: store_regular[productId][variantId] = qty  (0 = not ordered)
        $regular = $wizardData['step4']['store_regular'] ?? [];
        if (empty($regular)) {
            return null;
        }

        // Flatten to [variantId => qty], filtering zeros
        $lines = [];
        foreach ($regular as $productId => $variants) {
            if (!is_array($variants)) continue;
            foreach ($variants as $variantId => $qty) {
                $qty = (int)$qty;
                if ($qty > 0) {
                    $lines[(int)$variantId] = $qty;
                }
            }
        }
        if (empty($lines)) {
            return null;
        }

        try {
            $ordersTable = $this->fetchTable('StoreOrders');
            $itemsTable  = $this->fetchTable('StoreOrderItems');

            // Idempotent per membership: clear any prior store order for this
            // registration so re-running the wizard replaces rather than
            // accumulates duplicate orders.
            $priorOrders = $ordersTable->find()
                ->where(['StoreOrders.season_membership_id' => $membershipId])
                ->all();
            foreach ($priorOrders as $prior) {
                $itemsTable->deleteAll(['store_order_id' => $prior->id]);
                $ordersTable->delete($prior);
            }

            $order = $ordersTable->newEntity([
                'season_id'             => $seasonId,
                'season_membership_id'  => $membershipId,
                'user_id'               => $userId,
                // Awaiting payment: the money rides on the membership, and the
                // goods stay reserved until the club hands them over.
                'store_order_status_id' => $this->fetchTable('StoreOrderStatuses')->idForCode('pending'),
                'total'                 => 0,
            ]);
            $order->set('created_by',  $userId, ['guard' => false]);
            $order->set('modified_by', $userId, ['guard' => false]);
            $ordersTable->saveOrFail($order);

            $total = 0;
            foreach ($lines as $variantId => $qty) {
                $variant = $this->fetchTable('StoreProductVariants')->get($variantId, contain: ['StoreProducts']);
                // effective_price = variant override, else the product base_price.
                $price = (float)($variant->effective_price ?? 0);

                $orderItem = $itemsTable->newEntity([
                    'store_order_id'           => $order->id,
                    'store_product_variant_id' => $variantId,
                    'quantity'                 => $qty,
                    'unit_price'               => $price,
                ]);
                $orderItem->set('created_by',  $userId, ['guard' => false]);
                $orderItem->set('modified_by', $userId, ['guard' => false]);
                $itemsTable->saveOrFail($orderItem);
                $total += $price * $qty;
            }

            $order->total = $total;
            $ordersTable->save($order);

            return $order;
        } catch (\Throwable $e) {
            \Cake\Log\Log::error('[SeasonReg] store order creation failed: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * Persists the swimmer's group-order selections as store_group_order_user_items
     * (linked by user_id) for the season's open group order. Idempotent: clears any
     * prior items for this user + order before re-inserting, so re-confirming or
     * deselecting is handled cleanly.
     *
     * @return array{id: string, subtotal: float}|null The group order and what this member's items
     *     in it cost; null when there is no open group order or the items could not be saved.
     */
    private function _createGroupOrderItemsIfNeeded(
        array $wizardData, string $membershipId, int $seasonId, string $userId
    ): ?array {
        $groupOrder = $this->_openSeasonGroupOrder($seasonId);
        if (!$groupOrder) {
            return null;
        }

        // Flatten store_group[productId][variantId] = qty to [variantId => qty]
        $lines = [];
        foreach (($wizardData['step4']['store_group'] ?? []) as $variants) {
            if (!is_array($variants)) {
                continue;
            }
            foreach ($variants as $variantId => $qty) {
                $qty = (int)$qty;
                if ($qty > 0) {
                    $lines[(int)$variantId] = $qty;
                }
            }
        }

        try {
            $userItems = $this->fetchTable('StoreGroupOrderUserItems');
            $userItems->deleteAll([
                'store_group_order_id' => $groupOrder->id,
                'user_id'              => $userId,
            ]);

            // Whether the membership has actually been paid for. Marking these
            // paid on sight was optimistic -- a registration can be confirmed
            // now and paid weeks later -- and it made the store screens offer to
            // refund money the club had never taken.
            $isPaid = (bool)$this->fetchTable('SeasonMemberships')->find()
                ->select(['is_paid'])
                ->where(['SeasonMemberships.id' => $membershipId])
                ->first()?->is_paid;

            $subtotal = 0.0;
            foreach ($lines as $variantId => $qty) {
                // effective_price = variant override, else the product base_price, as the wizard
                // priced it in _storeLineItems().
                $variant   = $this->fetchTable('StoreProductVariants')->get($variantId, contain: ['StoreProducts']);
                $subtotal += (float)($variant->effective_price ?? 0) * $qty;
                $item = $userItems->newEntity([
                    'store_group_order_id'     => $groupOrder->id,
                    'season_membership_id'     => $membershipId,
                    'user_id'                  => $userId,
                    'store_product_variant_id' => $variantId,
                    'quantity'                 => $qty,
                    'is_paid'                  => $isPaid,
                    'is_received'              => false,
                ]);
                $userItems->saveOrFail($item);
            }

            return ['id' => (string)$groupOrder->id, 'subtotal' => round($subtotal, 2)];
        } catch (\Throwable $e) {
            \Cake\Log\Log::error('[SeasonReg] group order items creation failed: ' . $e->getMessage());

            return null;
        }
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
            \Cake\Log\Log::error('[SeasonReg] saveForLater dispatch failed: ' . $e->getMessage());
        }
    }

    private function _sendConfirmationEmail(object $membership, object $identity, ?object $season, bool $force = false): void
    {
        if (!$identity->get('email')) return;

        // Confirmation email is sent via the configurable email-trigger system
        // (event: season_registration.completed); the legacy mailer was retired.
        // The order recap + upcoming practices are passed as composite HTML tokens
        // since they aren't derivable from the membership entity alone.
        try {
            $nextPractices = $this->_getNextPractices($membership->season_id, 3);
            $purchases     = $this->_purchaseSummary($membership->season_id, $identity->get('id'), (string)$membership->id);

            // Load the regular fee + rebates so the recap itemises exactly like the
            // wizard's pay step (regular fee, each rebate as a minus, then store).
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
                ];
            }

            (new \App\Service\Email\EmailDispatcher())->dispatch(
                'season_registration.completed',
                $membership,
                [
                    'actor_id' => $identity->get('id'),
                    'force'    => $force,
                    'tokens'   => [
                        'membership.order_recap'    => \App\Service\Email\EmailTokenBuilder::orderRecapHtml(
                            $season?->name ?? '', $regularFee, $rebates, $purchases
                        ),
                        'membership.next_practices' => \App\Service\Email\EmailTokenBuilder::practicesHtml($nextPractices),
                    ],
                ]
            );
        } catch (\Throwable $e) {
            \Cake\Log\Log::error('[SeasonReg] confirmation dispatch failed: ' . $e->getMessage());
        }
    }
}
