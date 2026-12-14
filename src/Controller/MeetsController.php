<?php
declare(strict_types=1);

namespace App\Controller;

use App\Lib\SwimTime;
use App\Model\Entity\Meet;
use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\MeetEntries\TestMeets;
use App\Service\MeetRuleEngineService;
use App\Service\RequestThrottle;
use App\Service\SandboxStripe;
use Cake\Core\Configure;
use Cake\Datasource\Exception\RecordNotFoundException;
use Cake\Event\EventInterface;
use Cake\Http\Exception\NotFoundException;
use Cake\Log\Log;
use Cake\Mailer\MailerAwareTrait;
use Cake\Routing\Router;
use Cake\Utility\Text;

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

    protected \App\Model\Table\MeetsTable $Meets;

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
        if ($meet->get('is_test') && !TestMeets::maySee($this->request->getAttribute('identity'))) {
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
        // Anonymous users may only see step 1 (the email + name form). Everything
        // past that requires an authenticated identity, established either via
        // normal login or via the magic-link round-trip kicked off by
        // requestAccess() above.
        $identity = $this->request->getAttribute('identity');
        if (!$identity && $step > 1) {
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
        $this->_setWizardViewVars($meetId, $step, $meet, $wizardData, $totalSteps, $storeStep, $reviewStep, $payStep);
        return null;
    }

    /**
     * Step 1 email submission for anonymous users.
     *
     * Branches by whether the email already belongs to a real account:
     *   - Existing user with a real password → redirect to /login?redirect=... so
     *     they can sign in (the login page already exposes "Send me a login link"
     *     as a fallback).
     *   - Unknown email OR guest user (auto-created previously) → find/create the
     *     guest User, stash the wizard URL in users.additional_data.post_login_redirect
     *     (consumed by UsersController::singleTokenLogin), and fire the plugin's
     *     sendLoginLink. The user then receives a standard magic-link email; clicking
     *     it authenticates them and lands them back at /meets/register/{meetId}/1
     *     where the existing logged-in branch picks up.
     */
    public function requestAccess(int $meetId): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();
        $this->request->allowMethod(['post']);

        $email     = strtolower(trim((string)$this->request->getData('email')));
        $firstName = trim((string)$this->request->getData('first_name'));
        $lastName  = trim((string)$this->request->getData('last_name'));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $firstName === '' || $lastName === '') {
            $this->Flash->error(__('Please provide a valid email, first name, and last name.'));
            return $this->redirect("/meets/register/{$meetId}/1");
        }

        // One inbox, one link at a time; see RequestThrottle::forMeetLinks().
        if (RequestThrottle::forMeetLinks()->hit($this->request, $email)) {
            $this->_throttled('swimmer magic link refused', $email);
            $this->Flash->error(__(
                'Too many requests from your connection or for this address. Please wait a little while and try again.',
            ));

            return $this->redirect("/meets/register/{$meetId}/1");
        }

        $meet = $this->_loadPublishedMeet($meetId);
        if (!$meet) {
            return $this->redirect('/meets');
        }

        $Users    = $this->fetchTable('Users');
        $existing = $Users->find()->where(['Users.email' => $email])->first();
        $isGuest  = $existing
            && is_array($existing->additional_data)
            && !empty($existing->additional_data['is_guest']);

        // Existing real account → send them to /login (which already routes them
        // back to the wizard via ?redirect= and exposes the magic-link fallback).
        if ($existing && !$isGuest) {
            $redirect = urlencode("/meets/register/{$meetId}/1");
            return $this->redirect("/login?redirect={$redirect}");
        }

        $user = $Users->findOrCreateGuest($email, $firstName, $lastName);

        // Stash the post-login redirect for UsersController::singleTokenLogin.
        $data = is_array($user->additional_data) ? $user->additional_data : [];
        $data['post_login_redirect'] = "/meets/register/{$meetId}/1";
        $user->additional_data = $data;
        $user->setDirty('additional_data', true);
        $Users->saveOrFail($user);

        try {
            $Users->sendLoginLink($email);
        } catch (\Throwable $e) {
            \Cake\Log\Log::warning('Magic link send failed for ' . $email . ': ' . $e->getMessage());
            // Fall through to the same "check inbox" view — never leak whether the
            // email exists or whether sending failed.
        }

        $this->set(compact('meet', 'email'));
        $this->viewBuilder()->setTemplate('registration_verify_sent');
        return null;
    }

    /**
     * Volunteer counterpart of requestAccess(): same magic-link flow, but the
     * post-auth redirect lands the recipient in /meets/volunteer/{id}/1
     * instead of /meets/register/{id}/1.
     */
    public function volunteerRequestAccess(int $meetId): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();
        $this->request->allowMethod(['post']);

        $email     = strtolower(trim((string)$this->request->getData('email')));
        $firstName = trim((string)$this->request->getData('first_name'));
        $lastName  = trim((string)$this->request->getData('last_name'));

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $firstName === '' || $lastName === '') {
            $this->Flash->error(__('Please provide a valid email, first name, and last name.'));
            return $this->redirect("/meets/volunteer/{$meetId}/1");
        }

        // One inbox, one link at a time; see RequestThrottle::forMeetLinks().
        if (RequestThrottle::forMeetLinks()->hit($this->request, $email)) {
            $this->_throttled('volunteer magic link refused', $email);
            $this->Flash->error(__(
                'Too many requests from your connection or for this address. Please wait a little while and try again.',
            ));

            return $this->redirect("/meets/volunteer/{$meetId}/1");
        }

        $meet = $this->_loadPublishedMeet($meetId);
        if (!$meet) {
            return $this->redirect('/meets');
        }

        $Users    = $this->fetchTable('Users');
        $existing = $Users->find()->where(['Users.email' => $email])->first();
        $isGuest  = $existing
            && is_array($existing->additional_data)
            && !empty($existing->additional_data['is_guest']);

        if ($existing && !$isGuest) {
            $redirect = urlencode("/meets/volunteer/{$meetId}/1");
            return $this->redirect("/login?redirect={$redirect}");
        }

        $user = $Users->findOrCreateGuest($email, $firstName, $lastName);

        $data = is_array($user->additional_data) ? $user->additional_data : [];
        $data['post_login_redirect'] = "/meets/volunteer/{$meetId}/1";
        $user->additional_data = $data;
        $user->setDirty('additional_data', true);
        $Users->saveOrFail($user);

        try {
            $Users->sendLoginLink($email);
        } catch (\Throwable $e) {
            \Cake\Log\Log::warning('Volunteer magic link send failed for ' . $email . ': ' . $e->getMessage());
        }

        $this->set(compact('meet', 'email'));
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
            $this->_autoSaveWizard($wizardData);
            return null;
        }

        // Review step
        if ($step === $reviewStep) {
            // Compute total and store on registration
            $total = $this->_computeTotal($meetId, $wizardData);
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
                    'date_of_birth' => $d1['date_of_birth'] ?: null,
                    'swim_gender_id' => $d1['swim_gender_id'] ?: null,
                    'club_name'     => $d1['club_name'] ?: null,
                    'club_code'     => $d1['club_code'] ?: null,
                    'registration_number' => self::_remsId($d1['registration_number'] ?? null),
                    'is_registered_with_governing_body' => !empty($d1['is_registered_with_governing_body']),
                ]);
                return (bool)$swimmersTable->save($swimmer);
            }
            return true;
        }

        $d1 = $wizardData['step1'] ?? [];
        $email = $wizardData['email'] ?? '';

        // Check if this swimmer already registered for this meet (by email)
        $swimmersTable = $this->fetchTable('MeetSwimmers');
        $existing = $swimmersTable->find()
            ->where(['MeetSwimmers.email' => $email, 'MeetSwimmers.meet_id' => $meetId])
            ->first();

        $identity = $this->request->getAttribute('identity');
        $userId   = $identity?->get('id') ?? null;

        if ($existing) {
            $swimmer = $existing;
        } else {
            $swimmer = $swimmersTable->newEntity([
                'meet_id'        => $meetId,
                'email'          => $email,
                'user_id'        => $userId,
                'email_verified_at' => new \DateTime(),
                'first_name'     => trim($d1['first_name'] ?? ''),
                'last_name'      => trim($d1['last_name'] ?? ''),
                'date_of_birth'  => $d1['date_of_birth'] ?: null,
                'swim_gender_id' => $d1['swim_gender_id'] ?: null,
                'club_name'      => $d1['club_name'] ?: null,
                'club_code'      => $d1['club_code'] ?: null,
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
        $eventEntries       = [];   // [{session_event_id, seed_time}]
        $comboEntries       = [];   // [combo_id, ...]
        $seedTimeDisplay    = [];

        foreach ($postedEvents as $sessionId => $events) {
            foreach ($events as $seId => $seedTime) {
                if ($seId && $seId !== '0') {
                    $seed                        = SwimTime::parse((string)($seedTime ?? ''));
                    $allSessionEventIds[]        = (int)$seId;
                    $seedTimeDisplay[(int)$seId] = SwimTime::format($seed) ?? 'NT';
                    $eventEntries[]              = [
                        'meet_swimmer_registration_id' => $registrationId,
                        'meet_session_event_id'        => (int)$seId,
                        'seed_time'                    => $seed,
                    ];
                }
            }
        }
        foreach ($postedCombos as $sessionId => $combos) {
            foreach ($combos as $comboId => $checked) {
                if ($comboId && $comboId !== '0' && $checked) {
                    $allComboIds[]  = (int)$comboId;
                    $comboEntries[] = [
                        'meet_swimmer_registration_id' => $registrationId,
                        'meet_event_combo_id'          => (int)$comboId,
                    ];
                }
            }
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

        $eventsTable->deleteAll(['meet_swimmer_registration_id' => $registrationId]);
        $combosTable->deleteAll(['meet_swimmer_registration_id' => $registrationId]);

        foreach ($eventEntries as $ed) {
            $eventsTable->save($eventsTable->newEntity($ed));
        }
        foreach ($comboEntries as $cd) {
            $combosTable->save($combosTable->newEntity($cd));
        }

        $this->_autoSaveWizard($wizardData);

        return [];
    }

    // ── Fee computation ────────────────────────────────────────────────────────

    private function _computeTotal(int $meetId, array $wizardData): float
    {
        $feesTable = $this->fetchTable('MeetFees');
        $meet      = $this->Meets->get($meetId);
        $fees      = $feesTable->find()->where(['meet_id' => $meetId])->all();

        $eventCount = count($wizardData['step3']['session_event_ids'] ?? []);
        $comboCount = count($wizardData['step3']['combo_ids'] ?? []);
        $total      = 0.0;

        foreach ($fees as $fee) {
            $amount = (float)($fee->amount ?? 0);
            switch ($fee->fee_type) {
                case 'base':
                    $total += $amount;
                    break;
                case 'per_event':
                    $total += $amount * $eventCount;
                    break;
                case 'per_combo':
                    $total += $amount * $comboCount;
                    break;
                case 'late':
                    if ($meet->registration_deadline !== null
                        && new \DateTime() > $meet->registration_deadline->toNative()
                    ) {
                        $total += $amount;
                    }
                    break;
            }
        }
        $total += $this->_clubCharge($meet, $total);

        // Add store product prices
        $flat = $this->_flattenStoreSelections($wizardData['step_store'] ?? []);
        if (!empty($flat)) {
            $variantsTable = $this->fetchTable('StoreProductVariants');
            foreach ($flat as $variantId => $qty) {
                $variant = $variantsTable->find()
                    ->contain(['StoreProducts'])
                    ->where(['StoreProductVariants.id' => $variantId])
                    ->first();
                if ($variant) {
                    $price  = (float)($variant->price ?? $variant->store_product?->base_price ?? 0);
                    $total += $price * $qty;
                }
            }
        }

        return round($total, 2);
    }

    // ── Auto-save wizard state to DB ───────────────────────────────────────────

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
        int $meetId, int $step, object $meet, array $wizardData,
        int $totalSteps, ?int $storeStep, int $reviewStep, int $payStep
    ): void {
        $stepTitles = $this->_buildStepTitles($storeStep, $reviewStep, $payStep);

        // Meet sessions + events for step 3
        $sessions    = [];
        $ruleGroups  = [];
        $storeProducts = [];
        $swimGenders = [];

        if ($step === 3 || $step === $reviewStep) {
            $sessions = $this->fetchTable('MeetSessions')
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
                    'MeetEventCombos' => ['MeetEventComboItems' => ['MeetSessionEvents' => ['SwimEvents']]],
                ])
                ->where(['MeetSessions.meet_id' => $meetId])
                ->orderBy(['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC'])
                ->all()
                ->toList();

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
            // Regular products: in meets_store_products join table (in-stock items).
            $storeProducts = $this->fetchTable('StoreProducts')
                ->find('translations')
                ->contain(['StoreProductVariants' => ['StoreProductPhotos'], 'StoreProductPhotos'])
                ->matching('Meets', fn($q) => $q->where(['Meets.id' => $meetId]))
                ->all()
                ->toList();

            // What is on the shelf is not all for sale: some of it is owed to
            // people who have already ordered it and not collected yet.
            $variants = [];
            foreach ($storeProducts as $product) {
                foreach ($product->store_product_variants ?? [] as $variant) {
                    $variants[] = $variant;
                }
            }
            $availableStock = (new \App\Service\StoreStockService())->availableForVariants($variants);

            // Group order products: load the open group order + its distinct products.
            $go = $this->fetchTable('StoreGroupOrders')
                ->find()
                ->where(['meet_id' => $meetId])
                ->first();
            if ($go) {
                $deadline = $go->deadline;
                $isOpen   = $deadline === null || $deadline->getTimestamp() > time();
                if ($isOpen) {
                    $storeGroupOrder = $go;

                    // Resolve variant IDs → unique product IDs (avoid translation ambiguity)
                    $variantIds = $this->fetchTable('StoreGroupOrderItems')
                        ->unhydratedFind()
                        ->select(['store_product_variant_id'])
                        ->where(['store_group_order_id' => $go->id])
                        ->all()
                        ->map(fn($r) => $r['store_product_variant_id'])
                        ->toArray();

                    if (!empty($variantIds)) {
                        $groupProductIds = array_unique(
                            $this->fetchTable('StoreProductVariants')
                                ->unhydratedFind()
                                ->select(['store_product_id'])
                                ->where(['StoreProductVariants.id IN' => $variantIds])
                                ->all()
                                ->map(fn(array $r): int => (int)$r['store_product_id'])
                                ->toArray()
                        );

                        $groupOrderProducts = $this->fetchTable('StoreProducts')
                            ->find('translations')
                            ->contain(['StoreProductVariants' => ['StoreProductPhotos'], 'StoreProductPhotos'])
                            ->where(['StoreProducts.id IN' => $groupProductIds])
                            ->all()
                            ->toList();
                    }
                }
            }
        }

        if ($step === 1) {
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

    /**
     * The club's own charge on a meet somebody else hosts, on top of the host's fees: the same one
     * ClubEntryPayments adds to the entries the club makes, so a member pays the same either way.
     * Mostly it covers what the card processor keeps. Nothing when there are no fees to pay.
     */
    private function _clubCharge(Meet $meet, float $hostFees): float
    {
        if (empty($meet->is_externally_hosted) || $hostFees <= 0) {
            return 0.0;
        }

        return round(ClubEntryPayments::withCharge($meet, $hostFees) - $hostFees, 2);
    }

    private function _buildFeeBreakdown(int $meetId, array $wizardData): array
    {
        $feesTable   = $this->fetchTable('MeetFees');
        $meet        = $this->Meets->get($meetId);
        $fees        = $feesTable->find()->where(['meet_id' => $meetId])->all();
        $eventCount  = count($wizardData['step3']['session_event_ids'] ?? []);
        $comboCount  = count($wizardData['step3']['combo_ids'] ?? []);
        $breakdown   = [];

        $feeTypeDefaults = [
            'base'      => __('Registration Fee'),
            'per_event' => __('Event Fee'),
            'per_combo' => __('Combo Fee'),
            'late'      => __('Late Registration Fee'),
        ];

        foreach ($fees as $fee) {
            $amount = (float)($fee->amount ?? 0);
            $label  = $fee->label ?: ($feeTypeDefaults[$fee->fee_type] ?? $fee->fee_type);

            switch ($fee->fee_type) {
                case 'base':
                    $breakdown[] = ['label' => $label, 'amount' => $amount];
                    break;
                case 'per_event':
                    if ($eventCount > 0) {
                        $breakdown[] = ['label' => $label . " × {$eventCount}", 'amount' => $amount * $eventCount];
                    }
                    break;
                case 'per_combo':
                    if ($comboCount > 0) {
                        $breakdown[] = ['label' => $label . " × {$comboCount}", 'amount' => $amount * $comboCount];
                    }
                    break;
                case 'late':
                    if ($meet->registration_deadline !== null
                        && new \DateTime() > $meet->registration_deadline->toNative()
                    ) {
                        $breakdown[] = ['label' => $label, 'amount' => $amount];
                    }
                    break;
            }
        }
        $charge = $this->_clubCharge($meet, (float)array_sum(array_column($breakdown, 'amount')));
        if ($charge > 0) {
            $breakdown[] = ['label' => __('Club charge'), 'amount' => $charge];
        }

        // Store items
        $flat = $this->_flattenStoreSelections($wizardData['step_store'] ?? []);
        foreach ($flat as $variantId => $qty) {
            $variant = $this->fetchTable('StoreProductVariants')
                ->find()
                ->contain(['StoreProducts'])
                ->where(['StoreProductVariants.id' => $variantId])
                ->first();
            if ($variant) {
                $price = (float)($variant->price ?? $variant->store_product?->base_price ?? 0);
                $name  = $variant->store_product?->name ?? "Product #{$variantId}";
                $label = $variant->label ? "{$name} ({$variant->label})" : $name;
                if ($qty > 1) {
                    $label .= " × {$qty}";
                }
                $breakdown[] = [
                    'label'  => $label,
                    'amount' => $price * $qty,
                ];
            }
        }

        return $breakdown;
    }

    // =========================================================================
    // Email check (AJAX)
    // =========================================================================

    // =========================================================================
    // Already-registered pages (duplicate guard)
    // =========================================================================

    /**
     * GET /meets/already-registered/{meetId}
     *
     * Shown when a non-logged-in swimmer tries to register but already has a
     * confirmed registration.  No personal information is displayed.
     */
    public function alreadyRegistered(int $meetId): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        $meet = $this->_loadPublishedMeet($meetId);
        if (!$meet) {
            return $this->redirect('/meets');
        }

        // The session key must exist — otherwise someone landed here directly.
        $session = $this->request->getSession();
        if (!$session->check("MeetRegDupe_{$meetId}")) {
            return $this->redirect("/meets/register/{$meetId}/1");
        }

        $this->set('meet', $meet);
        return null;
    }

    /**
     * POST /meets/resend-confirmation/{meetId}
     *
     * Re-sends the registration confirmation email.
     * Email is read from the session only — never from user input — so no
     * personal data can be exfiltrated by probing the endpoint.
     * Always shows the same success message regardless of whether the email
     * was found (anti-enumeration pattern).
     */
    public function resendConfirmation(int $meetId): \Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();
        $this->request->allowMethod('post');

        $meet = $this->_loadPublishedMeet($meetId);
        if (!$meet) {
            return $this->redirect('/meets');
        }

        $session = $this->request->getSession();
        $email   = $session->read("MeetRegDupe_{$meetId}");

        if ($email && RequestThrottle::forMeetLinks()->hit($this->request, (string)$email)) {
            $this->_throttled('confirmation resend refused', (string)$email);
            $this->Flash->error(__(
                'Too many requests from your connection or for this address. Please wait a little while and try again.',
            ));

            return $this->redirect("/meets/already-registered/{$meetId}");
        }

        if ($email) {
            $confirmedReg = $this->_findConfirmedRegistration($meetId, $email);
            if ($confirmedReg) {
                $swimmer = $this->fetchTable('MeetSwimmers')
                    ->find()
                    ->where(['id' => $confirmedReg->meet_swimmer_id])
                    ->first();

                // Configurable trigger (force: explicit resend bypasses dedupe).
                try {
                    (new \App\Service\Email\EmailDispatcher())->dispatch(
                        'meet_registration.confirmed',
                        $confirmedReg,
                        [
                            'force'   => true,
                            'subject' => ['email' => $email, 'name' => $swimmer?->first_name],
                        ]
                    );
                } catch (\Throwable $e) {
                    Log::error('[MeetReg] resend trigger dispatch failed: ' . $e->getMessage());
                }
            }
        }

        // Always show the same message — do not reveal whether the email existed.
        $this->Flash->success(__('If an account with this email address exists, a confirmation email has been sent.'));
        return $this->redirect("/meets/already-registered/{$meetId}");
    }

    /**
     * One line in the log for every refusal, with the address the throttle actually keyed on:
     * behind Nginx Proxy Manager REMOTE_ADDR is the proxy for everyone.
     */
    private function _throttled(string $what, string $target): void
    {
        Log::warning(sprintf(
            '[Throttle] %s | ip=%s | target=%s',
            $what,
            RequestThrottle::resolveClientIp($this->request) ?? 'unknown',
            $target,
        ));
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
        $reg = $regTable->find()->where(['id' => $registrationId])->first();
        if ($reg === null) {
            $this->request->getSession()->delete($sKey);
            $this->set([
                'client_secret'     => null,
                'payment_intent_id' => null,
                'error'             => __('Your registration could not be found. Please start again.'),
            ]);

            return;
        }

        $total = (float)($wizardData['total_amount'] ?? 0);
        if ($total <= 0) {
            // No payment required — mark as confirmed directly
            $this->_confirmRegistration($registrationId, $wizardData, $meetId);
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

        $currency = strtolower(Configure::read('App.currency', 'cad'));
        $totalCents = (int)round($total * 100);

        try {
            $intent = $stripe->createPaymentIntent($totalCents, $currency, [
                'meet_id'         => (string)$meetId,
                'registration_id' => $registrationId,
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

        } catch (\Exception $e) {
            Log::error('[MeetReg] paymentIntent error: ' . $e->getMessage());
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

        $intentId      = $this->request->getQuery('payment_intent') ?? '';
        $redirectStatus = $this->request->getQuery('redirect_status') ?? '';

        $regTable = $this->fetchTable('MeetSwimmerRegistrations');
        $reg = $regTable->find()
            ->where(['provider_payment_reference' => $intentId])
            ->contain(['MeetSwimmers'])
            ->first();

        if (!$reg) {
            $this->Flash->error(__('Registration not found for this payment.'));
            return $this->redirect('/meets');
        }

        if ($redirectStatus === 'succeeded' || $reg->payment_status === 'paid') {
            if ($reg->payment_status !== 'paid') {
                // Verify with Stripe
                try {
                    $stripe = TestMeets::stripe(TestMeets::registrationIsTest((string)$reg->get('id')));
                    $intent = $stripe->retrievePaymentIntent($intentId);
                    if ($intent->status === 'succeeded') {
                        $sKey       = "MeetReg_{$meetId}";
                        $wizardData = $this->request->getSession()->read($sKey) ?? [];
                        $wizardData['registration_id'] = $reg->id;
                        $this->_confirmRegistration($reg->id, $wizardData, $meetId, $intent->id, (float)($reg->total_amount ?? 0));
                    }
                } catch (\Exception $e) {
                    Log::error('[MeetReg] paymentReturn verify error: ' . $e->getMessage());
                }
            }
            return $this->redirect("/meets/complete/{$meetId}?reg={$reg->id}");
        }

        // Payment failed
        $sKey       = "MeetReg_{$meetId}";
        $wizardData = $this->request->getSession()->read($sKey) ?? [];
        $meet       = $this->_loadPublishedMeet($meetId);
        $hasStoreProducts = $this->_meetHasStoreProducts($meetId);
        $payStep = $hasStoreProducts ? 6 : 5;

        $this->Flash->error(__('Payment was not completed. Please try again.'));
        $this->set(compact('reg', 'meet', 'meetId'));
        return $this->redirect("/meets/register/{$meetId}/{$payStep}");
    }

    // =========================================================================
    // Confirm registration
    // =========================================================================

    private function _confirmRegistration(
        string $registrationId, array $wizardData, int $meetId,
        ?string $paymentIntentId = null, float $totalPaid = 0.0
    ): void {
        $regTable = $this->fetchTable('MeetSwimmerRegistrations');
        $reg = $regTable->find()->where(['MeetSwimmerRegistrations.id' => $registrationId])->contain(['MeetSwimmers'])->first();
        if (!$reg) {
            return;
        }

        $reg->registration_status = 'confirmed';
        $reg->payment_status      = $totalPaid > 0 ? 'paid' : 'not_required';
        $reg->wizard_step         = 99; // completed
        $regTable->save($reg);

        // Save store product orders
        $this->_saveStoreOrders($registrationId, $wizardData, $meetId);

        // Create payment record + itemised payment_items for Stripe payments
        if ($paymentIntentId && $totalPaid > 0) {
            $this->_createPaymentRecord($registrationId, $meetId, $paymentIntentId, $totalPaid, $wizardData, $reg);
        }

        $email     = $wizardData['email'] ?? $reg->meet_swimmer?->email ?? '';
        $firstName = $reg->meet_swimmer?->first_name ?? '';

        // Send the confirmation via the configurable email trigger. The meet
        // swimmer's contact info lives on the related row, so pass it explicitly.
        try {
            (new \App\Service\Email\EmailDispatcher())->dispatch(
                'meet_registration.confirmed',
                $reg,
                [
                    'actor_id' => $reg->meet_swimmer?->user_id,
                    'subject'  => ['email' => $email, 'name' => $firstName],
                ]
            );
        } catch (\Throwable $e) {
            Log::error('[MeetReg] trigger dispatch failed: ' . $e->getMessage());
        }
    }

    /**
     * Create a `payments` record and per-component `payment_items` after a
     * successful Stripe payment during meet registration.
     *
     * Three types of payment_items are created:
     *   - MeetSwimmerRegistrations → reg.id  (base registration fee)
     *   - StoreGroupOrders         → group_order.id  (if group items were ordered)
     *   - StoreOrders              → order.id  (the in-stock items, as one order)
     *
     * The payment type is looked up by its code, `stripe`, as PaymentLedgerService does for
     * season payments. It used to be the literal id 3, which in the original database was Stripe
     * and in every install seeded since is PayPal, so meet payments were filed as PayPal.
     * user_id is taken from the linked MeetSwimmer when available.
     * Validation is bypassed so that anonymous (non-logged-in) registrations,
     * which have no user_id, can still create a payment record.
     */
    private function _createPaymentRecord(
        string $registrationId,
        int $meetId,
        string $paymentIntentId,
        float $totalPaid,
        array $wizardData,
        object $reg
    ): void {
        try {
            $paymentsTable = $this->fetchTable('Payments');
            $itemsTable    = $this->fetchTable('PaymentItems');

            // Guard: don't create a duplicate payments record if one already exists.
            $existing = $paymentsTable->find()
                ->where(['provider_transaction_id' => $paymentIntentId])
                ->first();
            if ($existing) {
                return;
            }

            // ── Compute per-component amounts ───────────────────────────────────

            // Regular store items (stored as JSON on the registration)
            $regularFlat    = $this->_flattenStoreSelections(['store_regular' => $wizardData['step_store']['store_regular'] ?? $wizardData['step_store']['store'] ?? []]);
            $regularAmounts = []; // variantId → amount (dollars)
            $regularTotal   = 0.0;

            if (!empty($regularFlat)) {
                $variantIds = array_keys($regularFlat);
                $variants   = $this->fetchTable('StoreProductVariants')
                    ->find()->contain(['StoreProducts'])
                    ->where(['StoreProductVariants.id IN' => $variantIds])
                    ->all()->toList();
                foreach ($variants as $v) {
                    $unitPrice = (float)($v->price ?? $v->store_product?->base_price ?? 0);
                    $qty       = $regularFlat[$v->id] ?? 0;
                    $lineTotal = round($unitPrice * $qty, 2);
                    $regularAmounts[$v->id] = $lineTotal;
                    $regularTotal += $lineTotal;
                }
            }

            // Group order items (already saved to DB by _saveStoreOrders)
            $groupOrder      = null;
            $groupTotal      = 0.0;
            $groupUserItems  = [];

            $groupFlat = $this->_flattenStoreSelections(['store_group' => $wizardData['step_store']['store_group'] ?? []]);
            if (!empty($groupFlat)) {
                $groupOrder = $this->fetchTable('StoreGroupOrders')
                    ->find()->where(['meet_id' => $meetId])->first();

                if ($groupOrder) {
                    $gVariantIds = array_keys($groupFlat);
                    $gVariants   = $this->fetchTable('StoreProductVariants')
                        ->find()->contain(['StoreProducts'])
                        ->where(['StoreProductVariants.id IN' => $gVariantIds])
                        ->all()->toList();
                    foreach ($gVariants as $v) {
                        $unitPrice = (float)($v->price ?? $v->store_product?->base_price ?? 0);
                        $qty       = $groupFlat[$v->id] ?? 0;
                        $groupTotal += round($unitPrice * $qty, 2);
                    }
                }
            }

            $registrationFee = round($totalPaid - $regularTotal - $groupTotal, 2);

            // ── Create payments row ─────────────────────────────────────────────
            $userId  = $reg->meet_swimmer?->user_id ?? null;
            // Written already-succeeded, so the webhook that fills in Stripe's cut
            // never revisits it; ask for the fee now or it is lost. Null means
            // Stripe could not say, which is not the same as costing nothing.
            $isTest     = TestMeets::meetIsTest($meetId);
            $settlement = TestMeets::stripe($isTest)->feeForCharge((string)$paymentIntentId, 3);

            $payment = $paymentsTable->newEntity([
                'payment_type_id'         => $this->fetchTable('PaymentTypes')->idForCode('stripe'),
                'user_id'                 => $userId,
                'amount'                  => $totalPaid,
                'fee'                     => $settlement['fee'] ?? null,
                'raw_metadata'            => isset($settlement['raw']) ? json_encode($settlement['raw']) : null,
                'provider'                => 'stripe',
                'provider_transaction_id' => $paymentIntentId,
                'status'                  => 'succeeded',
                'notes'                   => 'meet_registration:' . $registrationId,
            ], ['validate' => false]);
            // A test meet's payment is recorded as a real one is, and left out of every figure.
            $payment->set('is_test', $isTest, ['guard' => false]);

            if (!$paymentsTable->save($payment, ['validate' => false])) {
                Log::error('[MeetReg] Failed to save payment record for registration ' . $registrationId);
                return;
            }

            // ── Create payment_items ────────────────────────────────────────────

            // Registration fee component
            if ($registrationFee > 0) {
                $itemsTable->save($itemsTable->newEntity([
                    'payment_id'  => $payment->id,
                    'model'       => 'MeetSwimmerRegistrations',
                    'foreign_key' => $registrationId,
                    'amount'      => $registrationFee,
                ], ['validate' => false]));
            }

            // Group order component (single row for the whole group order)
            if ($groupOrder && $groupTotal > 0) {
                $itemsTable->save($itemsTable->newEntity([
                    'payment_id'  => $payment->id,
                    'model'       => 'StoreGroupOrders',
                    'foreign_key' => $groupOrder->id,
                    'amount'      => $groupTotal,
                ], ['validate' => false]));
            }

            // Regular store items: one row for the order they were bought as.
            // Naming each variant instead left the money attached to a product
            // rather than to a purchase, so nothing could tell what had been
            // paid for or refund it later.
            $storeOrder = $this->fetchTable('StoreOrders')->find()
                ->where(['StoreOrders.meet_swimmer_registration_id' => $registrationId])
                ->first();
            if ($storeOrder && $regularTotal > 0) {
                $itemsTable->save($itemsTable->newEntity([
                    'payment_id'  => $payment->id,
                    'model'       => 'StoreOrders',
                    'foreign_key' => (string)$storeOrder->id,
                    'amount'      => $regularTotal,
                ], ['validate' => false]));

                // Paid at the same moment as the entry.
                $storeOrder->set(
                    'store_order_status_id',
                    $this->fetchTable('StoreOrderStatuses')->idForCode('paid')
                );
                $this->fetchTable('StoreOrders')->save($storeOrder);
            }

        } catch (\Exception $e) {
            Log::error('[MeetReg] _createPaymentRecord failed for registration ' . $registrationId . ': ' . $e->getMessage());
        }
    }

    /**
     * Persist a meet entry's in-stock purchases as a store order.
     *
     * Idempotent per registration: re-confirming the wizard replaces the order
     * rather than adding a second one. The order starts unpaid -- the money
     * rides on the entry, and the goods stay reserved until the booth hands
     * them over.
     */
    private function _saveMeetStoreOrder(?object $reg, array $lines, int $meetId): void
    {
        if (!$reg) {
            return;
        }

        try {
            $ordersTable = $this->fetchTable('StoreOrders');
            $itemsTable  = $this->fetchTable('StoreOrderItems');

            $prior = $ordersTable->find()
                ->where(['StoreOrders.meet_swimmer_registration_id' => $reg->id])
                ->all();
            foreach ($prior as $order) {
                $itemsTable->deleteAll(['store_order_id' => $order->id]);
                $ordersTable->delete($order);
            }

            if (empty($lines)) {
                return;
            }

            $userId = $reg->meet_swimmer?->user_id;
            $order  = $ordersTable->newEntity([
                'season_id'                    => $this->_seasonForMeet($meetId),
                'user_id'                      => $userId,
                'meet_swimmer_registration_id' => (string)$reg->id,
                'store_order_status_id'        => $this->fetchTable('StoreOrderStatuses')->idForCode('pending'),
                'total'                        => 0,
            ]);
            $order->set('id', \Cake\Utility\Text::uuid());
            $order->set('created_by', $userId, ['guard' => false]);
            $order->set('modified_by', $userId, ['guard' => false]);
            $ordersTable->saveOrFail($order);

            $total    = 0.0;
            $variants = $this->fetchTable('StoreProductVariants')->find()
                ->contain(['StoreProducts'])
                ->where(['StoreProductVariants.id IN' => array_keys($lines)])
                ->all();

            foreach ($variants as $variant) {
                $qty   = (int)($lines[$variant->id] ?? 0);
                $price = (float)($variant->effective_price ?? 0);
                if ($qty <= 0) {
                    continue;
                }
                $itemsTable->saveOrFail($itemsTable->newEntity([
                    'store_order_id'           => $order->id,
                    'store_product_variant_id' => $variant->id,
                    'quantity'                 => $qty,
                    'unit_price'               => $price,
                ]));
                $total += $price * $qty;
            }

            $order->total = $total;
            $ordersTable->save($order);
        } catch (\Throwable $e) {
            Log::error('[MeetReg] store order creation failed: ' . $e->getMessage());
        }
    }

    /**
     * The season a meet's store order belongs to.
     *
     * Store orders are always a season's revenue, and a meet has no season of
     * its own -- it has dates. The season those dates fall in is the honest
     * answer; an out-of-season meet falls back to whichever season the club is
     * currently running, and finally to the most recent one, because the column
     * cannot be empty.
     */
    private function _seasonForMeet(int $meetId): ?int
    {
        $seasons = $this->fetchTable('Seasons');
        $meet    = $this->fetchTable('Meets')->find()
            ->select(['id', 'start_datetime'])
            ->where(['Meets.id' => $meetId])
            ->first();

        if ($meet?->start_datetime) {
            $date   = $meet->start_datetime->format('Y-m-d');
            $season = $seasons->find()
                ->where(['Seasons.start_date <=' => $date, 'Seasons.end_date >=' => $date])
                ->first();
            if ($season) {
                return (int)$season->id;
            }
        }

        $fallback = $seasons->find('currentSeason')->first()
            ?? $seasons->find('currentRegistrationSeason')->first()
            ?? $seasons->find()->orderByDesc('Seasons.start_date')->first();

        return $fallback ? (int)$fallback->id : null;
    }

    /**
     * Expand step_store data into a flat [variantId => qty] list, handling both
     * the new format ([productId][variantId] = qty) and the legacy format
     * ([productId] = variantId, implicit qty 1).
     *
     * @return array<int,int>  variantId => qty, zeros excluded
     */
    private function _flattenStoreSelections(array $stepStore): array
    {
        $raw = array_merge(
            $stepStore['store_regular'] ?? $stepStore['store'] ?? [],
            $stepStore['store_group']   ?? []
        );
        $flat = [];
        foreach ($raw as $productId => $val) {
            if (is_array($val)) {
                // New format: [variantId => qty]
                foreach ($val as $variantId => $qty) {
                    $variantId = (int)$variantId;
                    $qty       = (int)$qty;
                    if ($variantId > 0 && $qty > 0) {
                        $flat[$variantId] = ($flat[$variantId] ?? 0) + $qty;
                    }
                }
            } else {
                // Legacy format: variantId scalar, qty = 1
                $variantId = (int)$val;
                if ($variantId > 0) {
                    $flat[$variantId] = ($flat[$variantId] ?? 0) + 1;
                }
            }
        }
        return $flat;
    }

    private function _saveStoreOrders(string $registrationId, array $wizardData, int $meetId): void
    {
        $stepStore = $wizardData['step_store'] ?? [];
        if (empty($stepStore)) {
            return;
        }

        // ── Regular (in-stock) items ─────────────────────────────────────────
        // A store order like any other, named after the entry it was bought
        // with. These used to be a JSON map on the registration row, which no
        // stock count, ledger or store screen could see.
        $regularFlat = $this->_flattenStoreSelections(['store_regular' => $stepStore['store_regular'] ?? $stepStore['store'] ?? []]);

        $regTable = $this->fetchTable('MeetSwimmerRegistrations');
        $reg = $regTable->find()->contain(['MeetSwimmers'])
            ->where(['MeetSwimmerRegistrations.id' => $registrationId])->first();
        $this->_saveMeetStoreOrder($reg, $regularFlat, $meetId);

        // ── Group order items ────────────────────────────────────────────────
        $groupFlat = $this->_flattenStoreSelections(['store_group' => $stepStore['store_group'] ?? []]);

        $userItemsTable = $this->fetchTable('StoreGroupOrderUserItems');
        // Delete any previous group items for this registration (idempotent on re-confirm)
        $userItemsTable->deleteAll(['meet_swimmer_registration_id' => $registrationId]);

        if (!empty($groupFlat)) {
            $groupOrder = $this->fetchTable('StoreGroupOrders')
                ->find()
                ->where(['meet_id' => $meetId])
                ->first();

            if ($groupOrder) {
                foreach ($groupFlat as $variantId => $qty) {
                    $item = $userItemsTable->newEntity([
                        'store_group_order_id'         => $groupOrder->id,
                        'meet_swimmer_registration_id' => $registrationId,
                        'store_product_variant_id'     => $variantId,
                        'quantity'                     => $qty,
                        // Whether the entry has actually been paid for -- an
                        // unpaid entry's swag is not the club's to hand over,
                        // and claiming otherwise offers a refund of money that
                        // was never taken.
                        'is_paid'                      => in_array($reg->payment_status, ['paid', 'not_required'], true),
                        'is_received'                  => false,
                    ]);
                    $userItemsTable->save($item);
                }
            }
        }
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
        $this->set(compact('meet', 'reg', 'meetId'));

        // Clear wizard session
        $this->request->getSession()->delete("MeetReg_{$meetId}");
    }

    // =========================================================================
    // Volunteer wizard (unchanged from before)
    // =========================================================================

    public function volunteer(int $meetId = 0, int $step = 1): ?\Cake\Http\Response
    {
        $this->Authorization->skipAuthorization();

        try {
            $meet = $this->Meets->get($meetId, contain: ['PlaceTypes']);
            if ($meet->get('is_test') && !TestMeets::maySee($this->request->getAttribute('identity'))) {
                throw new RecordNotFoundException();
            }
        } catch (\Cake\Datasource\Exception\RecordNotFoundException $e) {
            $this->Flash->error(__('Meet not found.'));
            return $this->redirect('/meets');
        }

        $sessionKey = "MeetVolunteer_{$meetId}";
        $session    = $this->request->getSession();
        $wizardData = $session->read($sessionKey) ?? [];
        $totalSteps = 3;
        $wizardBase = "/meets/volunteer/{$meetId}";

        // Auth gate — anonymous users can only see step 1 (the email form).
        // The form POSTs to /meets/volunteer-request-access/{id} which sends a
        // magic link; clicking it lands them back here authenticated.
        $identity = $this->request->getAttribute('identity');
        if (!$identity && $step > 1) {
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
                ->where(['meet_session_id IN' => $sessionIds])
                ->all();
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
            if ($lanesRaw !== null && $lanesRaw !== '') {
                $lanesArr = is_array($lanesRaw) ? $lanesRaw : json_decode($lanesRaw, true);
                $laneCount = is_array($lanesArr) ? count(array_filter($lanesArr)) : 0;
            } else {
                $laneCount = (int)($sess->facility?->lanes ?? 0);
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

        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action   = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action']);

            $wizardData["step{$step}"] = $postData;
            $session->write($sessionKey, $wizardData);

            if ($action === 'back' && $step > 1) {
                return $this->redirect($wizardBase . '/' . ($step - 1));
            } elseif ($action === 'submit') {
                return $this->_finalizeVolunteer($meetId, $wizardData, $wizardBase);
            } else {
                return $this->redirect($wizardBase . '/' . min($step + 1, $totalSteps));
            }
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
        $hasRegular = $this->Meets->StoreProducts
            ->find()
            ->matching('Meets', fn($q) => $q->where(['Meets.id' => $meetId]))
            ->count() > 0;

        $hasGroupOrder = $this->fetchTable('StoreGroupOrders')
            ->find()
            ->where(['meet_id' => $meetId])
            ->count() > 0;

        return $hasRegular || $hasGroupOrder;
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

    private function _finalizeVolunteer(int $meetId, array $data, string $wizardBase): \Cake\Http\Response
    {
        $s1 = $data['step1'] ?? [];
        $s2 = $data['step2'] ?? [];

        $volunteersTable    = $this->fetchTable('MeetVolunteers');
        $assignmentsTable   = $this->fetchTable('MeetVolunteerAssignments');
        $requirementsTable  = $this->fetchTable('MeetSessionRoleRequirements');

        // Determine whether we are creating a new record or updating an existing one
        $existingId = !empty($data['volunteer_id']) ? (int)$data['volunteer_id'] : null;

        if ($existingId) {
            try {
                $volunteer = $volunteersTable->get($existingId);
            } catch (\Cake\Datasource\Exception\RecordNotFoundException) {
                $existingId = null;
                $volunteer  = null;
            }
        }

        if ($existingId && $volunteer) {
            // Update personal info + comments; keep existing token
            $volunteersTable->patchEntity($volunteer, [
                'first_name' => $s1['first_name'] ?? $volunteer->first_name,
                'last_name'  => $s1['last_name']  ?? $volunteer->last_name,
                'email'      => $s1['email']       ?? $volunteer->email,
                'city'       => $s1['city']        ?? $volunteer->city,
                'phone'      => $s1['phone']       ?? $volunteer->phone,
                'comments'   => $s2['comments']    ?? $volunteer->comments,
            ]);
            if (!$volunteersTable->save($volunteer)) {
                $this->Flash->error(__('Could not update your registration. Please try again.'));
                return $this->redirect($wizardBase . '/2');
            }
            // Remove old assignments so we can save the updated selection
            $assignmentsTable->deleteAll(['meet_volunteer_id' => $volunteer->id]);
        } else {
            // user_id picked up from the authenticated identity (guests get
            // auto-created with one; real members already have one). The previous
            // 'token' field was a no-op — meet_volunteers has no such column.
            $userId = $this->request->getAttribute('identity')?->get('id');
            $volunteer = $volunteersTable->newEntity([
                'meet_id'    => $meetId,
                'user_id'    => $userId,
                'first_name' => $s1['first_name'] ?? '',
                'last_name'  => $s1['last_name']  ?? '',
                'email'      => $s1['email']       ?? '',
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
            if (!$roleId) continue;

            // Re-query filled count for this session+role right now
            $nowFilled = $assignmentsTable->find()
                ->where(['meet_session_id' => $sessionId, 'meet_role_id' => $roleId])
                ->count();

            // Re-query the requirement (prefer session-specific, fall back to role default)
            $req = $requirementsTable->find()
                ->where(['meet_session_id' => $sessionId, 'meet_role_id' => $roleId])
                ->first();
            $required = $req ? (int)$req->required_count : null;
            if ($required === null) {
                $role = $this->fetchTable('MeetRoles')->get($roleId);
                $required = (int)($role->number_required ?? 1);
            }

            if ($nowFilled >= $required) {
                $slotsFilledErrors[] = ['session_id' => $sessionId, 'role_id' => $roleId];
                continue;
            }

            $assignmentsTable->save($assignmentsTable->newEntity([
                'meet_volunteer_id' => $volunteer->id,
                'meet_session_id'   => $sessionId,
                'meet_role_id'      => $roleId,
            ]));
        }

        $meet = $this->Meets->get($meetId);

        // Send the confirmation via the configurable email trigger.
        try {
            (new \App\Service\Email\EmailDispatcher())->dispatch(
                'meet_volunteer.signed_up',
                $volunteer,
                ['actor_id' => $volunteer->user_id]
            );
        } catch (\Throwable $e) {
            Log::warning('[MeetVolunteer] trigger dispatch failed: ' . $e->getMessage());
        }

        $this->request->getSession()->delete("MeetVolunteer_{$meetId}");
        $this->set('meet', $meet);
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
