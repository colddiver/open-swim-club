<?php
declare(strict_types=1);

namespace App\Controller;

use App\Auth\Staff;
use App\Lib\PaymentRefusedException;
use App\Lib\SoldOutException;
use App\Lib\SwimTime;
use App\Model\Entity\Meet;
use App\Model\Entity\MeetEventCombo;
use App\Model\Entity\MeetSessionEvent;
use App\Model\Table\MeetsTable;
use App\Service\Checkout\CardCheckouts;
use App\Service\Checkout\MeetPurchase;
use App\Service\Checkout\StoreLines;
use App\Service\Email\EmailDispatcher;
use App\Service\MeetEntries\EnteredEvents;
use App\Service\MeetEntries\MemberDetails;
use App\Service\MeetEntries\TestMeets;
use App\Service\MeetRuleEngineService;
use App\Service\MeetSignUp;
use App\Service\RequestThrottle;
use App\Service\SandboxStripe;
use App\Service\WhosComing;
use App\Service\WizardStore;
use Cake\Core\Configure;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Mailer\MailerAwareTrait;
use Cake\Routing\Router;
use Throwable;

/**
 * Public Meets Controller
 *
 * Handles:
 *   - Public meet listing (/meets)
 *   - Swimmer registration wizard (/meets/register/{meetId}/{step})
 *   - Volunteer sign-up wizard (/meets/volunteer/{meetId}/{step})
 */
class MeetsController extends AppController
{
    use MailerAwareTrait;

    protected MeetsTable $Meets;

    public function initialize(): void
    {
        parent::initialize();
        $this->Meets = $this->fetchTable('Meets');
    }

    public function beforeFilter(EventInterface $event): void
    {
        parent::beforeFilter($event);

    }

    // =========================================================================
    // Public meet list + detail
    // =========================================================================

    public function index(): void
    {
        $this->Authorization->skipAuthorization();

        $query = $this->Meets->find('translations')
            ->contain(['PlaceTypes', 'SwimCourses'])
            ->where(['Meets.is_published' => true, 'Meets.is_test' => false])
            // Newest first. Ascending was harmless while nothing was published;
            // with the club's whole history public it puts 2003 on page one and
            // this season's meets on page five. The columns sort, so anyone who
            // wants it chronological can ask for that.
            ->orderBy(['Meets.start_datetime' => 'DESC']);

        $meets = $this->paginate($query);

        $meetIds = array_map(fn($m) => $m->id, iterator_to_array($meets));
        [$entryCounts, $swimmerCounts] = $meetIds
            ? $this->_loadResultCounts($meetIds)
            : [[], []];

        $this->set(compact('meets', 'entryCounts', 'swimmerCounts'));
    }

    public function results(int $meetId): void
    {
        $this->Authorization->skipAuthorization();

        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $meetId])
            ->firstOrFail();
        $identity = $this->request->getAttribute('identity');
        if ($meet->get('is_test') && !TestMeets::maySee($identity)) {
            throw new NotFoundException();
        }
        // The admin list of meets links here too, whether or not the meet is published.
        if (!$meet->get('is_published') && !Staff::is($identity)) {
            throw new NotFoundException();
        }

        $entries = $this->fetchTable('SwimTimeEntries')->find()
            ->where(['SwimTimeEntries.meet_id' => $meetId, 'SwimTimeEntries.is_valid' => true])
            ->contain([
                'SwimEvents' => ['SwimEventDefinitions' => ['SwimStrokes'], 'SwimGenders'],
                'SwimAgeGroups',
                'SwimGenders',
                'SwimTimeEntrySwimmers' => ['Users'],
                'SwimTimeEntrySplits',
                'MeetRelayTeams',
            ])
            ->orderBy(['SwimTimeEntries.place' => 'ASC', 'SwimTimeEntries.time' => 'ASC'])
            ->all();

        // Organise: strokeCode → distance → genderName → [entries]
        $strokeOrder = ['FR' => 'Freestyle', 'BK' => 'Backstroke', 'BR' => 'Breaststroke', 'FL' => 'Butterfly', 'IM' => 'Individual Medley'];
        $grouped = [];
        foreach ($entries as $entry) {
            $def    = $entry->swim_event?->swim_event_definition;
            $stroke = $def?->swim_stroke?->code ?? 'Other';
            $dist   = $def ? (int)$def->distance : 0;
            $gender = $entry->swim_gender?->name ?? '—';
            if ($def?->is_relay) { // its distance is the team's, so it is not among the 200s
                $gender = __('{0}, relay', $gender);
            }
            $grouped[$stroke][$dist][$gender][] = $entry;
        }

        // Sort strokes by predefined order, distances ascending
        $results = [];
        foreach (array_keys($strokeOrder) as $code) {
            if (!isset($grouped[$code])) continue;
            ksort($grouped[$code]);
            $results[$code] = $grouped[$code];
        }
        // Append any unknown strokes
        foreach ($grouped as $code => $data) {
            if (!isset($strokeOrder[$code])) {
                ksort($data);
                $results[$code] = $data;
            }
        }

        $this->set(compact('meet', 'results', 'strokeOrder'));
    }

    private function _loadResultCounts(array $meetIds): array
    {
        return $this->fetchTable('SwimTimeEntries')->resultCountsByMeet($meetIds);
    }

    /**
     * GET /meets/view/{meetId}
     *
     * Public detail page for a single published meet.
     * Shows dates, description, location, and the appropriate registration CTA:
     *   - Internally hosted          → "Register" open to everyone (no auth required)
     *   - Externally hosted + club   → "Register" requires auth + paid current-season membership
     *   - Externally hosted + indiv. → links to the external URL(s) only
     */
    public function view(int $meetId): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        try {
            $meet = $this->Meets->find('translations')
                ->contain([
                    'PlaceTypes',
                    'MeetFees',
                    'Places' => fn($q) => $q->contain(['Locations']),
                    'SwimCourses',
                    'MeetSessions' => fn($q) => $q
                        ->find('translations')
                        ->contain([
                            'MeetSessionEvents' => fn($q) => $q
                                ->orderByAsc('MeetSessionEvents.event_number')
                                ->orderByAsc('MeetSessionEvents.event_letter')
                                ->contain([
                                    'SwimEvents' => fn($q) => $q->contain([
                                        'SwimEventDefinitions' => fn($q) => $q->contain(['SwimStrokes']),
                                        'SwimGenders',
                                    ]),
                                ]),
                        ])
                        ->orderByAsc('MeetSessions.date')
                        ->orderByAsc('MeetSessions.start_time'),
                ])
                ->where(['Meets.id' => $meetId, 'Meets.is_published' => true])
                ->firstOrFail();
            if ($meet->get('is_test') && !TestMeets::maySee($this->request->getAttribute('identity'))) {
                throw new RecordNotFoundException();
            }
        } catch (\Cake\Datasource\Exception\RecordNotFoundException) {
            $this->Flash->error(__('Meet not found or not available.'));
            return $this->redirect('/meets');
        }

        $isExternal = (bool)$meet->is_externally_hosted;
        $isClubReg  = (bool)$meet->has_club_registration;

        $identity      = $this->request->getAttribute('identity');
        $isPaidMember  = $identity ? $this->_hasPaidMembership($identity) : false;

        // Can the visitor click "Register" (wizard entry)?
        $canRegister = !$isExternal                          // internal: always
                    || ($isClubReg && $isPaidMember);        // external+club: paid members only
        // A test meet: executives only, members or not.
        if ($meet->get('is_test')) {
            $canRegister = (!$isExternal || $isClubReg) && TestMeets::mayRegister($identity);
        }

        // ── Participants (attendance + carpooling) ───────────────────────────
        $participantsTable = $this->fetchTable('MeetParticipants');

        $participants = $participantsTable->find()
            ->contain(['Users'])
            ->where(['MeetParticipants.meet_id' => $meetId])
            ->orderByAsc('Users.first_name')
            ->orderByAsc('Users.last_name')
            ->all();

        $myParticipant = null;
        if ($identity) {
            foreach ($participants as $p) {
                if ($p->user_id === $identity->get('id')) {
                    $myParticipant = $p;
                    break;
                }
            }
        }

        // external+individual: must explicitly say they're going before ride options appear
        $participationNeedsAttendance = $isExternal && !$isClubReg;

        $this->set(compact(
            'meet', 'isExternal', 'isClubReg', 'identity', 'isPaidMember', 'canRegister',
            'participants', 'myParticipant', 'participationNeedsAttendance'
        ));
        $this->set('mayReadNames', WhosComing::mayReadNames($identity));
        return null;
    }

    // =========================================================================
    // Meet participation (attendance + carpooling)
    // =========================================================================

    /**
     * POST /meets/participate/{meetId}
     *
     * Saves or deletes a MeetParticipant record for the authenticated user.
     *
     * For externally-hosted + individual-registration meets the user explicitly
     * declares attendance (is_attending) before ride flags are shown.
     * Unchecking attendance removes the record entirely.
     *
     * For internally-hosted and club-managed-external meets attendance is
     * implied; the record exists only when the user has at least one ride flag.
     * Clearing both flags removes the record.
     */
    public function participate(int $meetId): \Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();
        $this->request->allowMethod(['post']);

        $identity = $this->request->getAttribute('identity');
        if (!$identity) {
            return $this->redirect('/login?redirect=' . urlencode("/meets/view/{$meetId}"));
        }

        $meet = $this->_loadPublishedMeet($meetId);
        if (!$meet) {
            return $this->redirect('/meets');
        }

        $isExternal  = (bool)$meet->is_externally_hosted;
        $isClubReg   = (bool)$meet->has_club_registration;
        $needsAttendance = $isExternal && !$isClubReg;

        $data        = $this->request->getData();
        $isAttending = $needsAttendance ? !empty($data['is_attending']) : true;
        $needsRide   = !empty($data['is_needing_transportation']);
        $offersRide  = !empty($data['is_providing_transportation']);

        $participantsTable = $this->fetchTable('MeetParticipants');
        $userId = $identity->get('id');

        $participant = $participantsTable->find()
            ->where(['meet_id' => $meetId, 'user_id' => $userId])
            ->first();

        // Determine whether to delete the record
        $shouldDelete = $needsAttendance
            ? !$isAttending                    // external+individual: un-ticking "going" removes record
            : (!$needsRide && !$offersRide);   // internal/club-managed: no ride flags → nothing to store

        if ($shouldDelete) {
            if ($participant) {
                $participantsTable->delete($participant);
            }
            return $this->redirect("/meets/view/{$meetId}");
        }

        if (!$participant) {
            $participant = $participantsTable->newEmptyEntity();
            $participant->meet_id = $meetId;
            $participant->user_id = $userId;
        }

        $participant->is_attending              = $isAttending;
        $participant->is_needing_transportation  = $needsRide;
        $participant->is_providing_transportation = $offersRide;

        if (!$participantsTable->save($participant)) {
            \Cake\Log\Log::error(sprintf(
                '[Meets] participant save failed (meet %s, user %s): %s',
                (string)$meetId,
                (string)$userId,
                json_encode($participant->getErrors())
            ));
            $this->Flash->error(__('Your response could not be saved. Please try again.'));
        }

        return $this->redirect("/meets/view/{$meetId}");
    }

    // =========================================================================
    // Registration wizard
    // =========================================================================

    /**
     * Step-based swimmer registration wizard.
     *
     * URL: GET/POST /meets/register/{meetId}/{step}
     *
     * Step 1 — Identity / Personal Info
     * Step 2 — Meet Package Review
     * Step 3 — Event Selection
     * Step 4 — Store Products       (only if meet has linked products)
     * Step N-1 — Review & Summary
     * Step N — Payment
     */
    public function register(int $meetId = 0, int $step = 1): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        $meet = $this->_loadPublishedMeet($meetId);
        if (!$meet) {
            return $this->redirect('/meets');
        }

        $isExternal = (bool)$meet->is_externally_hosted;
        $isClubReg  = (bool)$meet->has_club_registration;

        // External + individual: swimmer registers on the external site — no wizard.
        if ($isExternal && !$isClubReg) {
            return $this->redirect("/meets/view/{$meetId}");
        }

        // A test meet: only executives, signed in; no membership asked. Its card payments go to the
        // processor's sandbox, so the payment step is given the sandbox's key.
        if ($meet->get('is_test')) {
            $identity = $this->request->getAttribute('identity');
            if (!$identity) {
                return $this->redirect('/login?redirect=' . urlencode("/meets/register/{$meetId}"));
            }
            if (!TestMeets::mayRegister($identity)) {
                $this->Flash->error(__('This is a test meet. Only the club’s executives can register for it.'));

                return $this->redirect("/meets/view/{$meetId}");
            }
            $this->set('sandboxPublishableKey', (new SandboxStripe())->publishableKey());
        } elseif ($isExternal && $isClubReg) {
            // External + club-managed: only paid members of the current season may register.
            $identity = $this->request->getAttribute('identity');
            if (!$identity) {
                return $this->redirect('/login?redirect=' . urlencode("/meets/register/{$meetId}"));
            }
            if (!$this->_hasPaidMembership($identity)) {
                $this->Flash->error(__('An active paid membership for the current season is required to register for this meet.'));
                return $this->redirect("/meets/view/{$meetId}");
            }
        }

        $session    = $this->request->getSession();
        $sKey       = "MeetReg_{$meetId}";
        $wizardData = $session->read($sKey) ?? [];

        // ── Authentication gate ─────────────────────────────────────────────
        // Anonymous users may only see step 1 (the email + name form), which posts to
        // requestAccess(). Everything past that, and anything posted here, requires an authenticated identity, established either via
        // normal login or via the magic-link round-trip kicked off by
        // requestAccess() above.
        $identity = $this->request->getAttribute('identity');
        if (!$identity && ($step > 1 || $this->request->is(['post', 'put']))) {
            return $this->redirect("/meets/register/{$meetId}/1");
        }

        if ($identity) {
            $dob = $identity->get('date_of_birth');
            $wizardData['email'] = strtolower($identity->get('email') ?? '');
            $wizardData['step1'] = array_merge($wizardData['step1'] ?? [], [
                'first_name'     => $identity->get('first_name')     ?? '',
                'last_name'      => $identity->get('last_name')      ?? '',
                'date_of_birth'  => $dob !== null ? $dob->format('Y-m-d') : '',
                'swim_gender_id' => $identity->get('swim_gender_id') ?? '',
            ]);
            $session->write($sKey, $wizardData);

            // First visit (no registration in progress yet) — check for a prior
            // confirmed or pending registration on this meet for this email.
            if (empty($wizardData['registration_id'])) {
                $email = $wizardData['email'];
                $confirmedReg = $this->_findConfirmedRegistration($meetId, $email);
                if ($confirmedReg) {
                    return $this->redirect("/meets/complete/{$meetId}?reg={$confirmedReg->id}");
                }
                $pendingReg = $this->_findPendingRegistration($meetId, $email);
                if ($pendingReg) {
                    $saved = $pendingReg->wizard_data ? json_decode($pendingReg->wizard_data, true) : [];
                    $saved['email']           = $email;
                    $saved['registration_id'] = $pendingReg->id;
                    $saved['swimmer_id']      = $pendingReg->meet_swimmer_id;
                    $this->_dropEntriesNoLongerOpen($meetId, $saved);
                    $session->write($sKey, $saved);
                    $resumeStep = max(2, (int)($pendingReg->wizard_step ?? 2));
                    return $this->redirect("/meets/register/{$meetId}/{$resumeStep}");
                }
            }
        }

        // Guard: require step 1 personal info saved before steps > 2
        if ($step > 2 && empty($wizardData['registration_id'])) {
            return $this->redirect("/meets/register/{$meetId}/1");
        }

        // ── Determine step count (depends on meet having store products) ─────
        $hasStoreProducts = $this->_meetHasStoreProducts($meetId);
        $wizardData['has_store_step'] = $hasStoreProducts;
        $session->write($sKey, $wizardData);

        $storeStep   = $hasStoreProducts ? 4 : null;
        $reviewStep  = $hasStoreProducts ? 5 : 4;
        $payStep     = $hasStoreProducts ? 6 : 5;
        $totalSteps  = $hasStoreProducts ? 6 : 5;

        $wizardBase = "/meets/register/{$meetId}";

        // ── POST: save current step ──────────────────────────────────────────
        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action   = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action']);

            // A session outlives the entry it made: once that is confirmed, what was paid for is
            // settled, and the steps that chose it no longer change it.
            $registrationId = (string)($wizardData['registration_id'] ?? '');
            if ($registrationId !== '' && !$this->_isInProgress($registrationId)) {
                $session->delete($sKey);
                $this->Flash->info(__('This registration is complete and can no longer be changed here.'));

                return $this->redirect($wizardBase);
            }

            // "Back" navigation
            if ($action === 'back' && $step > 1) {
                return $this->redirect($wizardBase . '/' . ($step - 1));
            }

            // Step-specific processing
            $result = $this->_processStep(
                $step, $meetId, $postData, $wizardData, $meet,
                $storeStep, $reviewStep, $payStep, $totalSteps, $wizardBase
            );

            // Always persist wizard data (even on error, so form values survive the redirect)
            $session->write($sKey, $wizardData);

            if ($result !== null) {
                return $result;
            }

            if ($action === 'save_for_later') {
                return $this->_saveForLaterFromWizard($meetId, $wizardData, $meet);
            }

            // Advance
            $nextStep = min($step + 1, $totalSteps);
            return $this->redirect($wizardBase . '/' . $nextStep);
        }

        // ── GET: render step template ────────────────────────────────────────
        // What is reviewed and paid for is the entry as it is saved, which is what is charged.
        if ($step >= $reviewStep && !empty($wizardData['registration_id'])) {
            // And what can still be had: things sell out, and group orders close.
            $problems = $this->_recheckStore($wizardData, $meetId);
            if ($problems !== []) {
                $session->write($sKey, $wizardData);
                $this->_autoSaveWizard($wizardData);
                $this->Flash->warning(implode(' ', $problems));
            }
            $wizardData = $this->_withSavedEntries((string)$wizardData['registration_id'], $wizardData);
            $wizardData['total_amount'] = $this->_computeTotal($meetId, $wizardData);
        }
        $this->_setWizardViewVars($meetId, $step, $meet, $wizardData, $totalSteps, $storeStep, $reviewStep, $payStep);
        return null;
    }

    /**
     * Step 1 email submission for anonymous users: a sign-in link by email, back to the wizard.
     */
    public function requestAccess(int $meetId): ?\Cake\Http\Response
    {
        return $this->_emailAccessLink($meetId, "/meets/register/{$meetId}/1", 'swimmer magic link refused');
    }

    /**
     * Volunteer counterpart of requestAccess(): the link lands in /meets/volunteer/{id}/1.
     */
    public function volunteerRequestAccess(int $meetId): ?\Cake\Http\Response
    {
        return $this->_emailAccessLink($meetId, "/meets/volunteer/{$meetId}/1", 'volunteer magic link refused');
    }

    /**
     * Email a sign-in link to the address typed, and say so in the same words whoever it belongs to:
     * a member, a guest from an earlier meet, somebody the club switched off, or nobody yet. Sending
     * members to the sign-in page instead told anybody which addresses had an account.
     *
     * An address nobody has used gets a guest account, since a link needs one. Where the link leads is
     * kept in users.additional_data.post_login_redirect (read by UsersController::singleTokenLogin()).
     */
    private function _emailAccessLink(int $meetId, string $wizard, string $throttledAs): ?Response
    {
        $this->Authorization->skipAuthorization();
        $this->request->allowMethod(['post']);

        $email     = strtolower(trim((string)$this->request->getData('email')));
        $firstName = trim((string)$this->request->getData('first_name'));
        $lastName  = trim((string)$this->request->getData('last_name'));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $firstName === '' || $lastName === '') {
            $this->Flash->error(__('Please provide a valid email, first name, and last name.'));

            return $this->redirect($wizard);
        }

        // One inbox, one link at a time; see RequestThrottle::forMeetLinks().
        if (RequestThrottle::forMeetLinks()->hit($this->request, $email)) {
            RequestThrottle::logRefusal($this->request, $throttledAs, $email);
            $this->Flash->error(__(
                'Too many requests from your connection or for this address. Please wait a little while and try again.',
            ));

            return $this->redirect($wizard);
        }

        $meet = $this->_loadPublishedMeet($meetId);
        if (!$meet) {
            return $this->redirect('/meets');
        }

        /** @var \App\Model\Table\UsersTable $users */
        $users = $this->fetchTable('Users');
        /** @var list<\App\Model\Entity\User> $accounts */
        $accounts = $users->find()->where(['Users.email' => $email])->all()->toList();
        if ($accounts === []) {
            $accounts = [$users->findOrCreateGuest($email, $firstName, $lastName)];
        }
        foreach ($accounts as $account) {
            if ($account->deactivated_at !== null) {
                continue; // Switched off by the club: no link would let them in.
            }
            try {
                // Where the link leads, not an edit of the account: not in Change History.
                $users->updateAll(
                    ['additional_data' => ['post_login_redirect' => $wizard] + (array)$account->additional_data],
                    ['id' => $account->id],
                );
                // By username: two accounts may share an address, and each needs its own link.
                $users->sendLoginLink($account->username);
            } catch (Throwable $e) {
                // The page says the same: it must not tell whether the address is known.
                Log::warning('[MeetReg] sign-in link for "' . $account->username . '" not sent: ' . $e->getMessage());
            }
        }

        $this->set(compact('meet', 'email'));
        $this->set('signInUrl', '/login?redirect=' . urlencode($wizard));
        $this->viewBuilder()->setTemplate('registration_verify_sent');

        return null;
    }

    // ── Step processor ─────────────────────────────────────────────────────────

    private function _processStep(
        int $step, int $meetId, array $postData, array &$wizardData,
        object $meet, ?int $storeStep, int $reviewStep, int $payStep, int $totalSteps, string $wizardBase
    ): ?\Cake\Http\Response {

        // Step 1: Personal info. Anonymous POSTs are caught by the identity
        // gate in register(); only authenticated users get here.
        if ($step === 1) {
            $wizardData['step1'] = $postData;

            if (!$this->_createSwimmerRecord($meetId, $wizardData)) {
                $this->Flash->error(__('Could not save your information. Please try again.'));
                return $this->redirect("/meets/register/{$meetId}/1");
            }
            $this->_dropEntriesNoLongerOpen($meetId, $wizardData);

            return null;
        }

        // Step 2: Eligibility acknowledgment
        if ($step === 2) {
            if (empty($postData['eligible_confirmed'])) {
                $this->Flash->error(__('You must confirm your eligibility to proceed.'));
                return $this->redirect("/meets/register/{$meetId}/2");
            }
            $wizardData['step2'] = $postData;
            $this->_autoSaveWizard($wizardData);
            return null;
        }

        // Step 3: Event selection
        if ($step === 3) {
            $errors = $this->_validateAndSaveEvents($meetId, $postData, $wizardData);
            if (!empty($errors)) {
                foreach ($errors as $err) {
                    $this->Flash->error($err);
                }
                return $this->redirect("/meets/register/{$meetId}/3");
            }
            return null;
        }

        // Step 4 (store products, if applicable)
        if ($storeStep !== null && $step === $storeStep) {
            $wizardData['step_store'] = $postData;
            $problems = $this->_recheckStore($wizardData, $meetId);
            $this->_autoSaveWizard($wizardData);
            if ($problems !== []) {
                $this->Flash->error(implode(' ', $problems));

                return $this->redirect("/meets/register/{$meetId}/{$storeStep}");
            }

            return null;
        }

        // Review step
        if ($step === $reviewStep) {
            $problems = $this->_recheckStore($wizardData, $meetId);
            if ($problems !== []) {
                $this->_autoSaveWizard($wizardData);
                $this->Flash->warning(implode(' ', $problems));

                return $this->redirect("/meets/register/{$meetId}/{$reviewStep}");
            }
            // Compute total and store on registration
            $total = $this->_computeTotal(
                $meetId,
                $this->_withSavedEntries((string)($wizardData['registration_id'] ?? ''), $wizardData),
            );
            $wizardData['total_amount'] = $total;

            if (!empty($wizardData['registration_id'])) {
                $regTable = $this->fetchTable('MeetSwimmerRegistrations');
                $reg = $regTable->find()->where(['id' => $wizardData['registration_id']])->first();
                if ($reg) {
                    $reg->total_amount        = $total;
                    $reg->registration_status = 'pending_payment';
                    $reg->wizard_step         = $payStep;
                    $regTable->save($reg);
                }
            }

            $this->_autoSaveWizard($wizardData);
            return null;
        }

        return null;
    }

    // ── Create swimmer + registration record ────────────────────────────────────

    private function _createSwimmerRecord(int $meetId, array &$wizardData): bool
    {
        // A member is not asked what the club knows, and what is posted for it is not read.
        $member = $this->_memberDetails($meetId);
        if ($member !== null) {
            $wizardData['step1'] = $member + ($wizardData['step1'] ?? []);
        }

        // Skip if already created
        if (!empty($wizardData['registration_id'])) {
            // Update swimmer info
            $swimmersTable = $this->fetchTable('MeetSwimmers');
            $swimmer = $swimmersTable->find()->where(['id' => $wizardData['swimmer_id']])->first();
            if ($swimmer) {
                $d1 = $wizardData['step1'] ?? [];
                $swimmer = $swimmersTable->patchEntity($swimmer, [
                    'first_name'    => trim($d1['first_name'] ?? ''),
                    'last_name'     => trim($d1['last_name'] ?? ''),
                    'date_of_birth' => $d1['date_of_birth'] ?? '' ?: null,
                    'swim_gender_id' => $d1['swim_gender_id'] ?? '' ?: null,
                    'club_name'     => $d1['club_name'] ?? '' ?: null,
                    'club_code'     => $d1['club_code'] ?? '' ?: null,
                    // A number typed in by the club since (Entry Files) is not lost.
                    'registration_number' => self::_remsId($d1['registration_number'] ?? null)
                        ?? ($member !== null ? $swimmer->get('registration_number') : null),
                    'is_registered_with_governing_body' => !empty($d1['is_registered_with_governing_body']),
                ]);
                return (bool)$swimmersTable->save($swimmer);
            }
            return true;
        }

        $d1 = $wizardData['step1'] ?? [];
        $email = (string)($wizardData['email'] ?? '');
        if ($email === '') {
            // The entry is found again by its address: without one, two people would share an entry.
            return false;
        }

        // Check if this swimmer already registered for this meet (by email)
        $swimmersTable = $this->fetchTable('MeetSwimmers');
        $existing = $swimmersTable->find()
            ->where(['MeetSwimmers.email' => $email, 'MeetSwimmers.meet_id' => $meetId])
            ->first();

        $identity = $this->request->getAttribute('identity');
        $userId   = $identity?->get('id') ?? null;

        if ($existing) {
            $swimmer = $existing;
            if ($member !== null) {
                $known = array_filter($member, fn(mixed $value): bool => $value !== null && $value !== false);
                $swimmersTable->save($swimmersTable->patchEntity($swimmer, $known));
            }
        } else {
            $swimmer = $swimmersTable->newEntity([
                'meet_id'        => $meetId,
                'email'          => $email,
                'user_id'        => $userId,
                'email_verified_at' => new \DateTime(),
                'first_name'     => trim($d1['first_name'] ?? ''),
                'last_name'      => trim($d1['last_name'] ?? ''),
                'date_of_birth'  => $d1['date_of_birth'] ?? '' ?: null,
                'swim_gender_id' => $d1['swim_gender_id'] ?? '' ?: null,
                'club_name'      => $d1['club_name'] ?? '' ?: null,
                'club_code'      => $d1['club_code'] ?? '' ?: null,
                'registration_number' => self::_remsId($d1['registration_number'] ?? null),
                'is_registered_with_governing_body' => !empty($d1['is_registered_with_governing_body']),
            ]);

            if (!$swimmersTable->save($swimmer)) {
                return false;
            }
        }

        // Create (or re-use) the registration record
        $regTable   = $this->fetchTable('MeetSwimmerRegistrations');
        $existingReg = $regTable->find()
            ->where(['meet_swimmer_id' => $swimmer->id, 'registration_status IN' => ['draft', 'pending_payment']])
            ->first();

        if ($existingReg) {
            $registration = $existingReg;
        } else {
            $registration = $regTable->newEntity([
                'meet_swimmer_id'     => $swimmer->id,
                'registration_status' => 'draft',
                'payment_status'      => 'not_required',
                'wizard_step'         => 1,
            ]);

            if (!$regTable->save($registration)) {
                return false;
            }
        }

        $wizardData['swimmer_id']      = $swimmer->id;
        $wizardData['registration_id'] = $registration->id;
        $this->_autoSaveWizard($wizardData);

        return true;
    }

    // ── Event selection + save ─────────────────────────────────────────────────

    private function _validateAndSaveEvents(int $meetId, array $postData, array &$wizardData): array
    {
        $registrationId = $wizardData['registration_id'] ?? null;
        if (!$registrationId) {
            return [__('Registration not found. Please restart from step 1.')];
        }

        // Parse posted events: events[{session_id}][{session_event_id}] = seed_time
        $postedEvents = $postData['events'] ?? [];
        // Parse posted combos: combos[{session_id}][{combo_id}] = '1'
        $postedCombos = $postData['combos'] ?? [];

        $allSessionEventIds = [];
        $allComboIds        = [];
        $eventEntries       = [];   // by session event id
        $comboEntries       = [];   // by combo id
        $seedTimeDisplay    = [];

        foreach ($postedEvents as $events) {
            foreach ((array)$events as $seId => $seedTime) {
                $seId = (int)$seId;
                if ($seId > 0 && !isset($eventEntries[$seId])) {
                    $seed                   = SwimTime::parse(is_string($seedTime) ? $seedTime : '');
                    $allSessionEventIds[]   = $seId;
                    $seedTimeDisplay[$seId] = SwimTime::format($seed) ?? 'NT';
                    $eventEntries[$seId]    = [
                        'meet_swimmer_registration_id' => $registrationId,
                        'meet_session_event_id'        => $seId,
                        'seed_time'                    => $seed,
                    ];
                }
            }
        }
        foreach ($postedCombos as $combos) {
            foreach ((array)$combos as $comboId => $checked) {
                $comboId = (int)$comboId;
                if ($comboId > 0 && $checked && !isset($comboEntries[$comboId])) {
                    $allComboIds[]          = $comboId;
                    $comboEntries[$comboId] = [
                        'meet_swimmer_registration_id' => $registrationId,
                        'meet_event_combo_id'          => $comboId,
                    ];
                }
            }
        }

        // The ids are the visitor's to write: each must be in this meet's program and open to them.
        $open = $this->_openTo($this->_program($meetId), $registrationId);
        if (array_diff($allSessionEventIds, $open['events']) || array_diff($allComboIds, $open['combos'])) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $why = __('One of the events chosen is not open to you, or is no longer in this meet. Please choose your events again.');

            return [$why];
        }

        // Persist the submitted selection into the session now, before validation.
        // This ensures checkboxes are restored correctly even when validation fails
        // and the user is redirected back to step 3.
        $wizardData['step3'] = [
            'session_event_ids' => $allSessionEventIds,
            'combo_ids'         => $allComboIds,
            'seed_times'        => $seedTimeDisplay,
        ];

        // Validate against rules
        $ruleEngine = new MeetRuleEngineService();
        $errors = $ruleEngine->validate($meetId, 0, $allSessionEventIds, $allComboIds);
        if (!empty($errors)) {
            return $errors;
        }

        // Replace existing events and combos for this registration
        $eventsTable = $this->fetchTable('MeetRegistrationEvents');
        $combosTable = $this->fetchTable('MeetRegistrationEventCombos');

        $eventsTable->getConnection()->transactional(
            function () use ($eventsTable, $combosTable, $registrationId, $eventEntries, $comboEntries): void {
                // Change History has what replaces them.
                $eventsTable->deleteAll(['meet_swimmer_registration_id' => $registrationId]);
                $combosTable->deleteAll(['meet_swimmer_registration_id' => $registrationId]);
                $eventsTable->saveManyOrFail($eventsTable->newEntities(array_values($eventEntries)));
                $combosTable->saveManyOrFail($combosTable->newEntities(array_values($comboEntries)));
            },
        );

        $this->_autoSaveWizard($wizardData);

        return [];
    }

    /**
     * The meet's sessions with their events and combos, as the swimmer chooses among them.
     *
     * @return list<\App\Model\Entity\MeetSession>
     */
    private function _program(int $meetId): array
    {
        /** @var list<\App\Model\Entity\MeetSession> */
        return $this->fetchTable('MeetSessions')
            ->find()
            ->contain([
                'MeetSessionEvents' => [
                    'strategy'   => 'select',
                    'sort'       => [
                        'MeetSessionEvents.display_order' => 'ASC',
                        'MeetSessionEvents.event_number' => 'ASC',
                        'MeetSessionEvents.event_letter' => 'ASC',
                    ],
                    'SwimEvents' => [
                        'SwimEventDefinitions' => ['SwimStrokes'],
                        'SwimGenders',
                    ],
                    'MeetEventComboItems' => ['MeetEventCombos'],
                ],
                'MeetEventCombos' => ['MeetEventComboItems' => ['MeetSessionEvents' => [
                    'SwimEvents' => ['SwimEventDefinitions' => ['SwimStrokes'], 'SwimGenders'],
                ]]],
            ])
            ->where(['MeetSessions.meet_id' => $meetId])
            ->orderBy(['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC'])
            ->all()
            ->toList();
    }

    /**
     * Which events and combos of the program the swimmer may enter: those of their gender, or for
     * everybody. A combo needs one event for them. A swimmer whose gender is not known is refused none.
     *
     * Never a relay: a swimmer cannot know who else is entered, so the club makes up the teams, on the
     * meet's relay page.
     *
     * @param list<\App\Model\Entity\MeetSession> $sessions From _program().
     * @return array{events: list<int>, combos: list<int>}
     */
    private function _openTo(array $sessions, ?string $registrationId): array
    {
        $registration = $registrationId === null ? null : $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->contain(['MeetSwimmers'])
            ->where(['MeetSwimmerRegistrations.id' => $registrationId])
            ->first();
        $gender = $registration?->get('meet_swimmer')?->get('swim_gender_id');
        $isOpen = function (?MeetSessionEvent $event) use ($gender): bool {
            $swimEvent = $event?->swim_event;

            return $swimEvent !== null && !$swimEvent->swim_event_definition?->is_relay && ($gender === null
                || (int)$swimEvent->swim_gender_id === (int)$gender
                || ($swimEvent->swim_gender?->isForEverybody() ?? true));
        };
        $open = ['events' => [], 'combos' => []];
        foreach ($sessions as $session) {
            foreach ($session->meet_session_events as $event) {
                if ($isOpen($event)) {
                    $open['events'][] = (int)$event->id;
                }
            }
            foreach ($session->meet_event_combos as $combo) {
                foreach ($combo->meet_event_combo_items as $item) {
                    if ($isOpen($item->meet_session_event)) {
                        $open['combos'][] = (int)$combo->id;
                        break;
                    }
                }
            }
        }

        return $open;
    }

    /** @param list<\App\Model\Entity\MeetSession> $sessions From _program(). */
    private function _hasRelays(array $sessions): bool
    {
        foreach ($sessions as $session) {
            foreach ($session->meet_session_events as $event) {
                if ($event->swim_event?->swim_event_definition?->is_relay) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Takes out of the registration the events and combos chosen before step 1 was changed which are
     * not open to the swimmer it now describes, and the relays chosen when members could, and says so.
     *
     * @param array<string, mixed> $wizardData
     */
    private function _dropEntriesNoLongerOpen(int $meetId, array &$wizardData): void
    {
        $registrationId = (string)($wizardData['registration_id'] ?? '');
        $saved = $this->_withSavedEntries($registrationId, $wizardData);
        $events = $saved['step3']['session_event_ids'] ?? [];
        $combos = $saved['step3']['combo_ids'] ?? [];
        if ($events === [] && $combos === []) {
            return;
        }
        $open = $this->_openTo($this->_program($meetId), $registrationId);
        $closedEvents = array_diff($events, $open['events']);
        $closedCombos = array_diff($combos, $open['combos']);
        if ($closedEvents === [] && $closedCombos === []) {
            return;
        }
        $ofThisOne = ['meet_swimmer_registration_id' => $registrationId];
        // Taken out of an unfinished registration: nothing for Change History.
        if ($closedEvents !== []) {
            $this->fetchTable('MeetRegistrationEvents')
                ->deleteAll($ofThisOne + ['meet_session_event_id IN' => $closedEvents]);
        }
        if ($closedCombos !== []) {
            $this->fetchTable('MeetRegistrationEventCombos')
                ->deleteAll($ofThisOne + ['meet_event_combo_id IN' => $closedCombos]);
        }
        $wizardData['step3']['session_event_ids'] = array_values(array_diff($events, $closedEvents));
        $wizardData['step3']['combo_ids'] = array_values(array_diff($combos, $closedCombos));
        $this->_autoSaveWizard($wizardData);
        $this->Flash->warning(__('Some of the events you had chosen are not open to you, and were taken out.'));
    }

    // ── Fee computation ────────────────────────────────────────────────────────

    /**
     * The wizard's data with the events and combos that are saved on the registration in place of
     * the ones last submitted, which the meet's rules may have refused.
     */
    private function _withSavedEntries(string $registrationId, array $wizardData): array
    {
        if ($registrationId === '') {
            return $wizardData;
        }
        $saved = fn(string $table, string $column): array => $this->fetchTable($table)->find()
            ->select([$column])
            ->where(['meet_swimmer_registration_id' => $registrationId])
            ->all()
            ->extract($column)
            ->toList();
        $wizardData['step3']['session_event_ids'] = $saved('MeetRegistrationEvents', 'meet_session_event_id');
        $wizardData['step3']['combo_ids'] = $saved('MeetRegistrationEventCombos', 'meet_event_combo_id');

        return $wizardData;
    }

    /** Whether the wizard may still change a registration. */
    private function _isInProgress(string $registrationId): bool
    {
        // One that is gone is not refused here: the payment step says so and starts again.
        return !$this->fetchTable('MeetSwimmerRegistrations')->exists([
            'id' => $registrationId,
            'registration_status NOT IN' => MeetSignUp::IN_PROGRESS,
        ]);
    }

    /** What the wizard's data comes to: the entry, and the merchandise chosen with it. */
    private function _computeTotal(int $meetId, array $wizardData): float
    {
        $signUp = new MeetSignUp();
        $lines  = $signUp->lines($wizardData['step_store'] ?? [], $meetId);
        $entry  = $signUp->entryFee(
            $meetId,
            count($wizardData['step3']['session_event_ids'] ?? []),
            count($wizardData['step3']['combo_ids'] ?? []),
        );

        return round($entry + StoreLines::total($lines['regular']) + StoreLines::total($lines['group']), 2);
    }

    // ── Auto-save wizard state to DB ───────────────────────────────────────────

    /**
     * @param array<string, mixed> $wizardData
     */
    private function _autoSaveWizard(array &$wizardData): void
    {
        $registrationId = $wizardData['registration_id'] ?? null;
        if (!$registrationId) {
            return;
        }
        $regTable = $this->fetchTable('MeetSwimmerRegistrations');
        $reg = $regTable->find()->where(['id' => $registrationId])->first();
        if ($reg) {
            $reg->wizard_data = json_encode($wizardData);
            $regTable->save($reg);
        }
    }

    // ── View vars ─────────────────────────────────────────────────────────────

    private function _setWizardViewVars(
        int $meetId,
        int $step,
        object $meet,
        array $wizardData,
        int $totalSteps,
        ?int $storeStep,
        int $reviewStep,
        int $payStep,
    ): void {
        $stepTitles = $this->_buildStepTitles($storeStep, $reviewStep, $payStep);

        // Meet sessions + events for step 3
        $sessions    = [];
        $ruleGroups  = [];
        $storeProducts = [];
        $swimGenders = [];

        if ($step === 3 || $step === $reviewStep) {
            $sessions = $this->_program($meetId);
            if ($step === 3) {
                $this->set('hasRelays', $this->_hasRelays($sessions));
                $open = $this->_openTo($sessions, $wizardData['registration_id'] ?? null);
                foreach ($sessions as $session) {
                    $session->meet_session_events = array_values(array_filter(
                        $session->meet_session_events,
                        fn(MeetSessionEvent $event): bool => in_array((int)$event->id, $open['events'], true),
                    ));
                    $session->meet_event_combos = array_values(array_filter(
                        $session->meet_event_combos,
                        fn(MeetEventCombo $combo): bool => in_array((int)$combo->id, $open['combos'], true),
                    ));
                }
            }

            $ruleGroups = $this->fetchTable('MeetRuleGroups')
                ->find()
                ->contain(['MeetRuleItems'])
                ->where(['meet_id' => $meetId])
                ->all()
                ->toList();
        }

        $storeGroupOrder    = null;
        $groupOrderProducts = [];
        $availableStock     = [];
        if ($storeStep !== null && $step === $storeStep) {
            $store = $this->_store($meetId, (string)($wizardData['registration_id'] ?? ''));
            $storeProducts      = $store->products();
            $availableStock     = $store->available();
            $storeGroupOrder    = $store->groupOrder();
            $groupOrderProducts = $store->groupProducts();
        }

        if ($step === 1) {
            $this->set('memberDetails', $this->_memberDetails($meetId));
            $swimGenders = $this->fetchTable('SwimGenders')
                ->find('translations')
                ->find('list', keyField: 'id', valueField: 'name')
                ->all()
                ->toArray();
        }

        // Review step: build fee breakdown
        $feeBreakdown = [];
        if ($step === $reviewStep) {
            $feeBreakdown = $this->_buildFeeBreakdown($meetId, $wizardData);
        }

        $this->set(compact(
            'meet', 'step', 'totalSteps', 'stepTitles', 'wizardData',
            'sessions', 'ruleGroups', 'storeProducts', 'swimGenders',
            'feeBreakdown', 'storeStep', 'reviewStep', 'payStep',
            'meetId', 'storeGroupOrder', 'groupOrderProducts', 'availableStock'
        ));
    }

    private function _buildStepTitles(?int $storeStep, int $reviewStep, int $payStep): array
    {
        $titles = [
            1 => __('Your Info'),
            2 => __('Meet Package'),
            3 => __('Event Selection'),
        ];
        if ($storeStep !== null) {
            $titles[$storeStep] = __('Merchandise');
        }
        $titles[$reviewStep] = __('Review');
        $titles[$payStep]    = __('Payment');
        ksort($titles);
        return $titles;
    }

    private function _buildFeeBreakdown(int $meetId, array $wizardData): array
    {
        /** @var \App\Model\Entity\Meet $meet */
        $meet = $this->Meets->get($meetId);
        $names = [
            'base' => __('Registration Fee'),
            'per_event' => __('Event Fee'),
            'per_combo' => __('Combo Fee'),
            'late' => __('Late Registration Fee'),
        ];
        $lines = (new MeetSignUp())->feeLines(
            $meet,
            count($wizardData['step3']['session_event_ids'] ?? []),
            count($wizardData['step3']['combo_ids'] ?? []),
        );
        $breakdown = [];
        foreach ($lines as ['fee' => $fee, 'times' => $times, 'amount' => $amount]) {
            $label = $fee->label ?: ($names[$fee->fee_type] ?? $fee->fee_type);
            $counted = in_array($fee->fee_type, ['per_event', 'per_combo'], true);
            $breakdown[] = ['label' => $counted ? "{$label} × {$times}" : $label, 'amount' => $amount];
        }
        $charge = (new MeetSignUp())->clubCharge($meet, (float)array_sum(array_column($breakdown, 'amount')));
        if ($charge > 0) {
            $breakdown[] = ['label' => __('Club charge'), 'amount' => $charge];
        }

        // Store items
        $lines = (new MeetSignUp())->lines($wizardData['step_store'] ?? [], $meetId);
        foreach ([...$lines['regular'], ...$lines['group']] as $line) {
            $label = (string)$line['size'] !== '' ? "{$line['name']} ({$line['size']})" : $line['name'];
            $breakdown[] = [
                'label'  => $line['qty'] > 1 ? "{$label} × {$line['qty']}" : $label,
                'amount' => $line['line_total'],
            ];
        }

        return $breakdown;
    }

    // =========================================================================
    // Duplicate-registration helpers
    // =========================================================================

    /**
     * Returns the confirmed MeetSwimmerRegistration for the given meet + email,
     * or null if none exists.
     */
    private function _findConfirmedRegistration(int $meetId, string $email): ?object
    {
        $swimmer = $this->fetchTable('MeetSwimmers')
            ->find()
            ->where(['email' => $email, 'meet_id' => $meetId])
            ->first();

        if (!$swimmer) {
            return null;
        }

        return $this->fetchTable('MeetSwimmerRegistrations')
            ->find()
            ->where(['meet_swimmer_id' => $swimmer->id, 'registration_status' => 'confirmed'])
            ->first();
    }

    /**
     * Returns the most recent in-progress (draft / pending_payment) registration
     * for the given meet + email, or null.
     */
    private function _findPendingRegistration(int $meetId, string $email): ?object
    {
        $swimmer = $this->fetchTable('MeetSwimmers')
            ->find()
            ->where(['email' => $email, 'meet_id' => $meetId])
            ->first();

        if (!$swimmer) {
            return null;
        }

        return $this->fetchTable('MeetSwimmerRegistrations')
            ->find()
            ->where([
                'meet_swimmer_id'        => $swimmer->id,
                'registration_status IN' => ['draft', 'pending_payment'],
            ])
            ->orderBy(['created' => 'DESC'])
            ->first();
    }

    // =========================================================================

    private function _saveForLaterFromWizard(int $meetId, array $wizardData, object $meet): \Cake\Http\Response
    {
        $registrationId = $wizardData['registration_id'] ?? null;
        if (!$registrationId) {
            $this->Flash->error(__('Please complete step 1 before saving.'));
            return $this->redirect("/meets/register/{$meetId}/1");
        }

        // The registration is already persisted with its in-progress wizard data;
        // returning here later — same session or via magic-link login — picks it
        // back up automatically through the draft-detection in register().
        $this->Flash->success(__('Your registration has been saved. Sign in any time to continue.'));
        return $this->redirect("/meets/register/{$meetId}/1");
    }

    // =========================================================================
    // Payment intent (POST AJAX)
    // =========================================================================

    /**
     * POST /meets/payment-intent/{meetId}
     *
     * Creates a Stripe PaymentIntent for the swimmer's registration.
     * Returns JSON: {client_secret, payment_intent_id, error}, plus complete_url when nothing is owed.
     */
    public function paymentIntent(int $meetId): void
    {
        $this->Authorization->skipAuthorization();
        $this->request->allowMethod('post');
        $this->viewBuilder()->setClassName('Json');
        $this->viewBuilder()->setOption('serialize', ['client_secret', 'payment_intent_id', 'error', 'complete_url']);

        $sKey       = "MeetReg_{$meetId}";
        $wizardData = $this->request->getSession()->read($sKey) ?? [];
        $registrationId = $wizardData['registration_id'] ?? null;

        if (!$registrationId) {
            $this->set(['client_secret' => null, 'payment_intent_id' => null, 'error' => __('No active registration found.')]);
            return;
        }

        // The session can outlive its registration (deleted by an administrator, or by a cleanup,
        // while the member was in the wizard). Charging anyway took the member's money for a
        // registration nobody could find, and the free path "confirmed" one that did not exist.
        $regTable = $this->fetchTable('MeetSwimmerRegistrations');
        $reg = $regTable->find()->where(['MeetSwimmerRegistrations.id' => $registrationId])
            ->contain(['MeetSwimmers'])->first();
        if ($reg === null) {
            $this->request->getSession()->delete($sKey);
            $this->set([
                'client_secret'     => null,
                'payment_intent_id' => null,
                'error'             => __('Your registration could not be found. Please start again.'),
            ]);

            return;
        }

        if (!in_array($reg->get('registration_status'), MeetSignUp::IN_PROGRESS, true)) {
            // Confirmed already, from another tab or an earlier visit: nothing more to pay.
            $this->set([
                'client_secret'     => null,
                'payment_intent_id' => 'free',
                'error'             => null,
                'complete_url'      => Router::url("/meets/complete/{$meetId}?reg={$registrationId}"),
            ]);

            return;
        }

        $problems = $this->_recheckStore($wizardData, $meetId);
        if ($problems !== []) {
            $this->request->getSession()->write($sKey, $wizardData);
            $this->_autoSaveWizard($wizardData);
            $this->set([
                'client_secret'     => null,
                'payment_intent_id' => null,
                'error'             => implode(' ', $problems) . ' ' . __('Reload this page before paying.'),
            ]);

            return;
        }

        // Worked out here from what is saved. It was read from the session, where only the review
        // step wrote it: skipping the review made every entry free, and changing the entry after the
        // review left it at the old price.
        $total = $this->_computeTotal($meetId, $this->_withSavedEntries((string)$registrationId, $wizardData));
        $reg->set('total_amount', $total);
        $regTable->save($reg);
        if ($total <= 0) {
            // No payment required — mark as confirmed directly
            $signUp = new MeetSignUp();
            $signUp->finish($reg, $signUp->lines($wizardData['step_store'] ?? [], $meetId));
            $signUp->confirm($reg, (string)($wizardData['email'] ?? ''));
            // Straight to the completion page, which also ends the wizard's session. Through
            // paymentReturn() it looked for a registration paid by intent "free", found none, and
            // told the member it had failed while leaving the session holding this registration.
            $this->set([
                'client_secret'     => null,
                'payment_intent_id' => 'free',
                'error'             => null,
                'complete_url'      => Router::url("/meets/complete/{$meetId}?reg={$registrationId}"),
            ]);
            return;
        }

        // A test meet is paid on the processor's sandbox, and refuses rather than use the live keys.
        $stripe = TestMeets::stripe(TestMeets::meetIsTest($meetId));
        if (!$stripe->isConfigured()) {
            $this->set(['client_secret' => null, 'payment_intent_id' => null, 'error' => __('Payment processing is not available.')]);
            return;
        }

        $totalCents = (int)round($total * 100);

        try {
            $intent = (new CardCheckouts())->start(MeetPurchase::KIND, $totalCents, [
                'user_id' => $reg->get('meet_swimmer')?->user_id,
                'foreign_key' => (string)$registrationId,
                'payload' => ['meet_id' => $meetId, 'email' => (string)($wizardData['email'] ?? '')]
                    + (new MeetSignUp())->lines($wizardData['step_store'] ?? [], $meetId),
            ]);

            // Store PI ID on registration
            $reg->provider_payment_reference = $intent->id;
            $reg->payment_status           = 'pending';
            $reg->registration_status      = 'pending_payment';
            $regTable->save($reg);

            $this->set([
                'client_secret'     => $intent->client_secret,
                'payment_intent_id' => $intent->id,
                'error'             => null,
            ]);

        } catch (SoldOutException $e) {
            $this->set(['client_secret' => null, 'payment_intent_id' => null, 'error' => $e->getMessage()]);
        } catch (Throwable $e) {
            Log::error('[MeetReg] paymentIntent error: ' . $e->getMessage(), ['exception' => $e]);
            $this->set(['client_secret' => null, 'payment_intent_id' => null, 'error' => __('Payment processing error. Please try again.')]);
        }
    }

    // =========================================================================
    // Payment return (GET — Stripe redirect)
    // =========================================================================

    /**
     * GET /meets/payment-return/{meetId}?payment_intent=xxx&redirect_status=succeeded
     */
    public function paymentReturn(int $meetId): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        $intentId      = (string)($this->request->getQuery('payment_intent') ?? '');
        $redirectStatus = $this->request->getQuery('redirect_status') ?? '';

        // By the card payment, and nothing else: an entry paid by hand keeps "cash" or "cheque" as its
        // reference, which is anybody's to type, and led to somebody's registration.
        $checkouts = new CardCheckouts();
        $checkout = $checkouts->find($intentId, MeetPurchase::KIND);
        $registrationId = $checkout === null || (int)$checkout->payload['meet_id'] !== $meetId
            ? null
            : $checkout->foreign_key;
        if ($registrationId === null) {
            $this->Flash->error(__('Registration not found for this payment.'));
            return $this->redirect('/meets');
        }

        if ($redirectStatus === 'succeeded' || $checkout->settled_at !== null) {
            try {
                // Where it was started, which the meet no longer says once a rehearsal has gone live.
                $stripe = TestMeets::stripe($checkout->is_test);
                $checkouts->settle($stripe->retrievePaymentIntent($intentId));
            } catch (PaymentRefusedException $e) {
                $this->Flash->error($e->forTheMember());

                // Not to the payment step, which would ask for the money again.
                return $this->redirect(
                    $e->reason === PaymentRefusedException::UNFINISHED
                        ? "/meets/register/{$meetId}"
                        : "/meets/view/{$meetId}",
                );
            } catch (Throwable $e) {
                Log::error('[MeetReg] paymentReturn error: ' . $e->getMessage(), ['exception' => $e]);
                // The processor's own message confirms it when it comes, so nobody is told to pay again.
                // phpcs:ignore Generic.Files.LineLength.TooLong
                $this->Flash->error(__('Your payment could not be confirmed yet. If your card was charged, your registration will be completed shortly. Please do not pay again.'));

                return $this->redirect("/meets/view/{$meetId}");
            }

            return $this->redirect("/meets/complete/{$meetId}?reg={$registrationId}");
        }

        // Payment failed
        $payStep = $this->_meetHasStoreProducts($meetId) ? 6 : 5;
        $this->Flash->error(__('Payment was not completed. Please try again.'));

        return $this->redirect("/meets/register/{$meetId}/{$payStep}");
    }

    // =========================================================================
    // Registration complete page
    // =========================================================================

    /**
     * GET /meets/complete/{meetId}?reg=uuid
     */
    public function registerComplete(int $meetId): void
    {
        $this->Authorization->skipAuthorization();

        $regId = $this->request->getQuery('reg') ?? '';
        $reg   = null;

        if ($regId) {
            $reg = $this->fetchTable('MeetSwimmerRegistrations')
                ->find()
                ->where(['MeetSwimmerRegistrations.id' => $regId])
                ->contain(['MeetSwimmers'])
                ->first();
        }

        $meet = $this->_loadPublishedMeet($meetId);
        $entered = $reg !== null ? (new EnteredEvents())->of((string)$reg->get('id')) : [];
        $this->set(compact('meet', 'reg', 'meetId', 'entered'));

        // Clear wizard session
        $this->request->getSession()->delete("MeetReg_{$meetId}");
    }

    // =========================================================================
    // Volunteer wizard (unchanged from before)
    // =========================================================================

    public function volunteer(int $meetId = 0, int $step = 1): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();
        $this->_stepExists($step, 3);

        $meet = $this->_loadPublishedMeet($meetId);
        if ($meet === null) {
            return $this->redirect('/meets');
        }

        $sessionKey = "MeetVolunteer_{$meetId}";
        $session    = $this->request->getSession();
        $wizardData = $session->read($sessionKey) ?? [];
        $totalSteps = 3;
        $wizardBase = "/meets/volunteer/{$meetId}";

        // Auth gate — anonymous users can only see step 1 (the email form), and post nothing here.
        // The form POSTs to /meets/volunteer-request-access/{id} which sends a
        // magic link; clicking it lands them back here authenticated.
        $identity = $this->request->getAttribute('identity');
        if (!$identity && ($step > 1 || $this->request->is(['post', 'put']))) {
            return $this->redirect("/meets/volunteer/{$meetId}/1");
        }

        if ($identity && !$this->request->is(['post', 'put'])) {
            $email = strtolower($identity->get('email') ?? '');

            // Always keep step1 in sync with identity
            $wizardData['step1'] = array_merge($wizardData['step1'] ?? [], [
                'first_name' => $identity->get('first_name') ?? '',
                'last_name'  => $identity->get('last_name')  ?? '',
                'email'      => $email,
                'phone'      => $identity->get('phone')      ?? '',
                'city'       => $wizardData['step1']['city'] ?? '',
            ]);

            // If no volunteer session in progress yet, check for an existing record
            if (empty($wizardData['volunteer_id'])) {
                $existingVol = $this->_findExistingVolunteer($meetId, $email);
                if ($existingVol) {
                    $wizardData = $this->_loadVolunteerIntoWizard($existingVol, $wizardData);
                }
            }

            $session->write($sessionKey, $wizardData);

            // Skip step 1 for logged-in users — they don't need to fill in their info
            if ($step === 1) {
                return $this->redirect($wizardBase . '/2');
            }
        }

        // A step's answers are kept, and the next page loads what it shows. Only the last one needs
        // the schedule here: to check what was chosen against it.
        $submitted = false;
        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action   = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action']);

            $wizardData["step{$step}"] = $postData;
            $session->write($sessionKey, $wizardData);

            $submitted = $action === 'submit';
            if (!$submitted) {
                return $this->redirect($wizardBase . '/' . (
                    $action === 'back' ? max(1, $step - 1) : min($step + 1, $totalSteps)
                ));
            }
        }

        // Sessions with translations and facility for lane-count fallback
        $sessions = $this->fetchTable('MeetSessions')
            ->find('translations')
            ->contain(['Places', 'TechMeetingPlaces'])
            ->where(['MeetSessions.meet_id' => $meetId])
            ->orderBy(['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC'])
            ->all()->toList();

        // All roles as full entities (translations) — used for name + per_pool_lane flag
        $roles = $this->fetchTable('MeetRoles')
            ->find('translations')
            ->orderBy(['MeetRoles_name_translation.content' => 'ASC'])
            ->all()->toList();
        $rolesById = [];
        foreach ($roles as $r) {
            $rolesById[$r->id] = $r;
        }

        // Per-session slot requirements: [sessionId][roleId] => required_count
        $sessionIds = array_map(fn($s) => $s->id, $sessions);
        $requirements = [];   // [sessionId][roleId] => int
        if (!empty($sessionIds)) {
            $reqs = $this->fetchTable('MeetSessionRoleRequirements')
                ->find()
                ->where(['meet_session_id IN' => $sessionIds])
                ->all();
            foreach ($reqs as $req) {
                $requirements[$req->meet_session_id][$req->meet_role_id] = (int)$req->required_count;
            }
        }

        // Filled counts: [sessionId][roleId] => int
        $filledCounts = [];
        if (!empty($sessionIds)) {
            $assignmentRows = $this->fetchTable('MeetVolunteerAssignments')
                ->find()
                ->where(['meet_session_id IN' => $sessionIds]);
            // Somebody changing their own sign-up has not filled the role against themselves.
            $mine = $identity ? $this->_findExistingVolunteer($meetId, (string)$identity->get('email')) : null;
            if ($mine !== null) {
                $assignmentRows->where(['meet_volunteer_id !=' => $mine->id]);
            }
            foreach ($assignmentRows as $row) {
                $sid = $row->meet_session_id;
                $rid = $row->meet_role_id;
                $filledCounts[$sid][$rid] = ($filledCounts[$sid][$rid] ?? 0) + 1;
            }
        }

        // Build slot data: [sessionId][roleId] => ['required' => N, 'filled' => N]
        $slotData = [];
        foreach ($sessions as $sess) {
            $sid = $sess->id;
            // Compute lane count for per_pool_lane roles
            $lanesRaw = $sess->lanes ?? null;
            $lanesArr = is_array($lanesRaw) ? $lanesRaw : json_decode((string)$lanesRaw, true);
            $laneCount = is_array($lanesArr) ? count(array_filter($lanesArr)) : 0;
            if ($laneCount === 0) {
                $laneCount = (int)($sess->place?->lanes ?? 0); // none chosen: all of the pool's
            }
            if ($laneCount === 0) {
                $laneCount = 1; // safe fallback so per_pool_lane roles still appear
            }

            foreach ($roles as $role) {
                $rid = $role->id;
                if (isset($requirements[$sid][$rid])) {
                    // Session-specific required_count is always the final total
                    $total = $requirements[$sid][$rid];
                } else {
                    // Fall back to role default; apply per_pool_lane multiplier
                    $base  = (int)($role->number_required ?? 1);
                    $total = $role->per_pool_lane ? $base * $laneCount : $base;
                }
                $slotData[$sid][$rid] = [
                    'required' => $total,
                    'filled'   => $filledCounts[$sid][$rid] ?? 0,
                ];
            }
        }

        if ($submitted) {
            return $this->_finalizeVolunteer($meetId, $wizardData, $wizardBase, $identity, $slotData);
        }

        $this->set(compact('meet', 'meetId', 'step', 'totalSteps', 'wizardData', 'wizardBase',
            'sessions', 'roles', 'rolesById', 'slotData'));
        return null;
    }

    // =========================================================================
    // Private helpers
    // =========================================================================

    /**
     * Returns true when the given identity has a paid SeasonMembership for the
     * current season (is_paid = 1, is_cancelled = 0).
     */
    private function _hasPaidMembership(object $identity): bool
    {
        try {
            $currentSeason = $this->fetchTable('Seasons')
                ->find('currentSeason')
                ->select('Seasons.id')
                ->first();

            if (!$currentSeason) {
                return false;
            }

            return $this->fetchTable('SeasonMemberships')
                ->find()
                ->where([
                    'SeasonMemberships.user_id'   => $identity->get('id'),
                    'SeasonMemberships.season_id' => $currentSeason->id,
                    'SeasonMemberships.is_paid'   => true,
                    'SeasonMemberships.is_cancelled' => false,
                ])
                ->count() > 0;
        } catch (\Exception) {
            return false;
        }
    }

    private function _loadPublishedMeet(int $meetId): ?object
    {
        try {
            $meet = $this->Meets->find('translations')
                ->contain(['PlaceTypes', 'MeetFees'])
                ->where(['Meets.id' => $meetId, 'Meets.is_published' => true])
                ->firstOrFail();
            if ($meet->get('is_test') && !TestMeets::maySee($this->request->getAttribute('identity'))) {
                throw new RecordNotFoundException();
            }

            return $meet;
        } catch (\Cake\Datasource\Exception\RecordNotFoundException) {
            $this->Flash->error(__('Meet not found or not available.'));
            return null;
        }
    }

    private function _meetHasStoreProducts(int $meetId): bool
    {
        return $this->_store($meetId, null)->isOpen();
    }

    /** The merchandise sold with an entry to this meet. */
    private function _store(int $meetId, ?string $registrationId): WizardStore
    {
        return WizardStore::forMeet($meetId, $this->request->getAttribute('identity'), $registrationId);
    }

    /**
     * Keep only the merchandise that can still be sold, and say what was taken off.
     *
     * Before any money is asked for, never after: what has been charged has to be recorded.
     *
     * @param array<string, mixed> $wizardData
     * @return list<string> What to tell the swimmer; empty when nothing changed.
     */
    private function _recheckStore(array &$wizardData, int $meetId): array
    {
        $chosen = $wizardData['step_store'] ?? [];
        if (empty($chosen)) {
            return [];
        }
        $checked = $this->_store($meetId, (string)($wizardData['registration_id'] ?? ''))->check(
            (array)($chosen['store_regular'] ?? $chosen['store'] ?? []),
            (array)($chosen['store_group'] ?? []),
        );
        $wizardData['step_store'] = ['store_regular' => $checked['regular'], 'store_group' => $checked['group']];

        return $checked['problems'];
    }

    /**
     * What the club knows of the member signed in; null for a swimmer from elsewhere.
     *
     * @return array{club_name: string|null, club_code: string|null, registration_number: string|null, is_registered_with_governing_body: bool}|null
     */
    private function _memberDetails(int $meetId): ?array
    {
        $userId = (string)$this->request->getAttribute('identity')?->get('id');
        if ($userId === '') {
            return null;
        }
        $meet = $this->Meets->get($meetId);
        assert($meet instanceof Meet);

        return (new MemberDetails($meet))->of($userId);
    }

    /**
     * A registration number as somebody typed it: letters and digits, upper case, or nothing. Anything else is
     * dropped rather than refused -- the field is optional, and an entry file is the only reader.
     */
    private static function _remsId(mixed $value): ?string
    {
        $id = strtoupper(trim((string)$value));

        return preg_match('/^[A-Z0-9]{1,20}$/', $id) === 1 ? $id : null;
    }

    /**
     * Save the sign-up of whoever is signed in, and tell them.
     *
     * @param array<string, mixed> $data What the wizard collected.
     * @param array<int, array<int, array{required: int, filled: int}>> $slotData What the page offered:
     *   the meet's own sessions, and for each the roles and how many people they take.
     */
    private function _finalizeVolunteer(
        int $meetId,
        array $data,
        string $wizardBase,
        object $identity,
        array $slotData,
    ): Response {
        $s1 = $data['step1'] ?? [];
        $s2 = $data['step2'] ?? [];

        $volunteersTable    = $this->fetchTable('MeetVolunteers');
        $assignmentsTable   = $this->fetchTable('MeetVolunteerAssignments');

        // Looked up again by who is signed in: an id kept in the session may be somebody else's.
        $email = strtolower((string)$identity->get('email'));
        $volunteer = $email !== '' ? $this->_findExistingVolunteer($meetId, $email) : null;
        $isNew = $volunteer === null;

        // Nothing chosen in this session: the page was sent again after it was finished, which keeps
        // what was saved then, or the step that asks was skipped.
        if (!isset($data['step2'])) {
            return $isNew ? $this->redirect($wizardBase . '/2') : $this->_volunteerConfirmed($meetId, []);
        }

        if ($volunteer) {
            // Update contact details and comments. Who it is stays as it was signed up.
            $volunteersTable->patchEntity($volunteer, [
                'city'       => $s1['city']        ?? $volunteer->city,
                'phone'      => $s1['phone']       ?? $volunteer->phone,
                'comments'   => $s2['comments']    ?? $volunteer->comments,
            ]);
            if (!$volunteersTable->save($volunteer)) {
                $this->Flash->error(__('Could not update your registration. Please try again.'));
                return $this->redirect($wizardBase . '/2');
            }
            // Remove old assignments so we can save the updated selection
            // Change History has the new ones.
            $assignmentsTable->deleteAll(['meet_volunteer_id' => $volunteer->id]);
        } else {
            // Who it is comes from the account (a guest has one too), never from the form: the
            // confirmation is emailed to this address.
            $volunteer = $volunteersTable->newEntity([
                'meet_id'    => $meetId,
                'user_id'    => $identity->get('id'),
                'first_name' => (string)$identity->get('first_name'),
                'last_name'  => (string)$identity->get('last_name'),
                'email'      => $email,
                'city'       => $s1['city']        ?? null,
                'phone'      => $s1['phone']       ?? null,
                'comments'   => $s2['comments']    ?? null,
            ]);
            if (!$volunteersTable->save($volunteer)) {
                $this->Flash->error(__('Could not save your registration. Please try again.'));
                return $this->redirect($wizardBase . '/1');
            }
        }

        // Save session/role assignments — one role per session max.
        // Re-check slot availability at save time to guard against race conditions.
        $assignments        = $s2['assignments'] ?? [];  // [sessionId] => roleId ('' = not available)
        $slotsFilledErrors  = [];

        foreach ($assignments as $sessionId => $roleId) {
            $sessionId = (int)$sessionId;
            $roleId    = (int)$roleId;
            // Only the sessions and roles the page offered: a posted one can be another meet's.
            if (!isset($slotData[$sessionId][$roleId])) {
                continue;
            }

            // Re-query filled count for this session+role right now
            $nowFilled = $assignmentsTable->find()
                ->where(['meet_session_id' => $sessionId, 'meet_role_id' => $roleId])
                ->count();

            if ($nowFilled >= $slotData[$sessionId][$roleId]['required']) {
                $slotsFilledErrors[] = ['session_id' => $sessionId, 'role_id' => $roleId];
                continue;
            }

            $assignmentsTable->save($assignmentsTable->newEntity([
                'meet_volunteer_id' => $volunteer->id,
                'meet_session_id'   => $sessionId,
                'meet_role_id'      => $roleId,
            ]));
        }

        // Send the confirmation via the configurable email trigger: once, when they sign up. Changing
        // the roles afterwards is not signing up again.
        if ($isNew) {
            try {
                (new EmailDispatcher())->dispatch(
                    'meet_volunteer.signed_up',
                    $volunteer,
                    ['actor_id' => $volunteer->user_id],
                );
            } catch (Throwable $e) {
                Log::warning('[MeetVolunteer] trigger dispatch failed: ' . $e->getMessage());
            }
        }

        return $this->_volunteerConfirmed($meetId, $slotsFilledErrors);
    }

    /**
     * The page that thanks a volunteer, and the end of the wizard.
     *
     * @param array<int, array<string, int>> $slotsFilledErrors Roles somebody else took first.
     */
    private function _volunteerConfirmed(int $meetId, array $slotsFilledErrors): Response
    {
        $this->request->getSession()->delete("MeetVolunteer_{$meetId}");
        $this->set('meet', $this->Meets->get($meetId));
        $this->set('slotFilledErrors', $slotsFilledErrors);
        // Returned rather than followed by a redirect: the redirect to "/" that used to come after
        // it sent the browser to the home page, so nobody ever saw this confirmation.
        return $this->render('volunteer_confirm');
    }

    // =========================================================================
    // Volunteer private helpers
    // =========================================================================

    /**
     * Find an existing meet_volunteer record by meet + email.
     */
    private function _findExistingVolunteer(int $meetId, string $email): ?object
    {
        return $this->fetchTable('MeetVolunteers')->find()
            ->where(['meet_id' => $meetId, 'email' => strtolower(trim($email))])
            ->first();
    }

    /**
     * Load an existing volunteer's data into the wizard session array so the
     * user can review and update their assignments.
     */
    private function _loadVolunteerIntoWizard(object $volunteer, array $wizardData): array
    {
        // Tag the wizard so _finalizeVolunteer knows to update rather than insert
        $wizardData['volunteer_id'] = $volunteer->id;

        // Populate step1 with the volunteer's saved personal info
        $wizardData['step1'] = array_merge($wizardData['step1'] ?? [], [
            'first_name' => $volunteer->first_name,
            'last_name'  => $volunteer->last_name,
            'email'      => $volunteer->email,
            'phone'      => $volunteer->phone ?? '',
            'city'       => $volunteer->city  ?? '',
        ]);

        // Load existing assignments into step2: [sessionId] => roleId
        $assignments = $this->fetchTable('MeetVolunteerAssignments')
            ->find()
            ->where(['meet_volunteer_id' => $volunteer->id])
            ->all();

        $assignmentMap = [];
        foreach ($assignments as $a) {
            $assignmentMap[$a->meet_session_id] = (string)$a->meet_role_id;
        }

        $wizardData['step2'] = array_merge($wizardData['step2'] ?? [], [
            'assignments' => $assignmentMap,
            'comments'    => $volunteer->comments ?? ($wizardData['step2']['comments'] ?? ''),
        ]);

        return $wizardData;
    }
}
