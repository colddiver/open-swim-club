<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Controller\AppController;
use App\Lib\SwimTime;
use App\Model\Entity\Meet;
use App\Model\Table\MeetFilesTable;
use App\Model\Table\MeetsTable;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Task\MeetDocumentExtraction;
use App\Service\Cms\VisualBlocks;
use App\Service\GoverningBodyName;
use App\Service\MeetEntries\AdminEntries;
use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\MeetEntries\MeetDetailsFromFile;
use App\Service\MeetEntries\MeetDocumentProposals;
use App\Service\MeetEntries\MeetDocumentText;
use App\Service\MeetEntries\MeetEventsImport;
use App\Service\MeetEntries\MeetFiles;
use App\Service\MeetEntries\MeetMatches;
use App\Service\MeetEntries\MeetPackage;
use App\Service\MeetEntries\PendingEventsFiles;
use App\Service\MeetFinanceService;
use App\Service\RequestThrottle;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\Log\Log;
use Cake\Mailer\MailerAwareTrait;
use Cake\ORM\Query\SelectQuery;
use DateTimeImmutable;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;

/**
 * Meets Controller
 *
 * @property \App\Model\Table\MeetsTable $Meets
 */
class MeetsController extends AppController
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
    protected MeetsTable $Meets;

    /**
     * How many meets the bulk screen will show for one search.
     *
     * A cap rather than pagination on purpose: the screen exists to tick a set of results and act
     * on them in one go, and a selection that silently spans pages is how somebody assigns a pool
     * to meets they never saw. Narrow the search instead, which is the natural move anyway.
     */
    private const BULK_ASSIGN_LIMIT = 200;

    /**
     * Which meet document types may be attached, by extension, and how each one's file begins.
     * `doc`/`xls` are OLE compound files and `docx`/`xlsx` are zips.
     */
    private const PACKAGE_SIGNATURES = MeetPackage::DOCUMENT_SIGNATURES;

    use MailerAwareTrait;

    public function initialize(): void
    {
        parent::initialize();
        $this->Meets = $this->fetchTable('Meets');
    }

    public function index()
    {
        $meets = $this->paginate($this->Meets->find()->contain(['PlaceTypes', 'Places']));

        $meetIds = array_map(fn($m) => $m->id, iterator_to_array($meets));
        [$entryCounts, $swimmerCounts] = $meetIds
            ? $this->_loadResultCounts($meetIds)
            : [[], []];

        // Said on the list rather than discovered one meet at a time. Nearly every meet here
        // arrived by import, and an import carries results, not venues -- so a club can sit on
        // ninety meets with no pool against them and never be told.
        $this->set('meetsWithoutPlace', $this->Meets->find()->where(['Meets.place_id IS' => null])->count());
        $this->set(compact('meets', 'entryCounts', 'swimmerCounts'));
    }

    /**
     * Put a pool against many meets at once.
     *
     * Meets repeat: the same invitational is held at the same pool every year, so the venue that is
     * missing from one is missing from ten with nearly the same name. Opening ten meets to type the
     * same answer is the kind of work a screen should do.
     *
     * Search by name, tick what matches, choose the pool once. The picker is the same one the
     * wizards use, so a pool that does not exist yet can be created here without leaving the page.
     *
     * Saved one entity at a time rather than through updateAll, deliberately: the change history is
     * built on ORM events, and "who put this pool against these forty meets" is exactly the kind of
     * bulk edit somebody will want to trace later.
     */
    public function assignPlaces(): ?Response
    {
        if ($this->request->is('post')) {
            return $this->_applyPlaceToMeets();
        }

        $search = trim((string)$this->request->getQuery('q'));
        $scope = $this->request->getQuery('scope') === 'all' ? 'all' : 'missing';

        $query = $this->Meets->find('translations')
            ->contain(['Places', 'PlaceTypes'])
            ->orderBy(['Meets.start_datetime' => 'DESC']);

        if ($scope === 'missing') {
            $query->where(['Meets.place_id IS' => null]);
        }
        if ($search !== '') {
            $query->where(['Meets_name_translation.content LIKE' => '%' . $search . '%']);
        }

        $this->set('meets', $query->limit(self::BULK_ASSIGN_LIMIT + 1)->all()->toList());
        $this->set('limit', self::BULK_ASSIGN_LIMIT);
        $this->set('missingCount', $this->Meets->find()->where(['Meets.place_id IS' => null])->count());
        $this->set('placeTypes', $this->fetchTable('PlaceTypes')->find('list')->toArray());
        $this->set('swimCourses', $this->fetchTable('SwimCourses')->find('list')->toArray());
        $this->set(compact('search', 'scope'));
        $this->set('title', __('Set the pool on several meets'));

        return null;
    }

    /** The POST half of {@see self::assignPlaces()}. */
    private function _applyPlaceToMeets(): Response
    {
        $back = ['action' => 'assignPlaces', '?' => array_filter([
            'q' => trim((string)$this->request->getData('q')),
            'scope' => $this->request->getData('scope') === 'all' ? 'all' : null,
        ])];

        $placeId = (int)$this->request->getData('place_id');
        $meetIds = array_values(array_filter(array_map('intval', (array)$this->request->getData('meet_ids'))));

        // Qualified: Places joins its translations, so a bare `id` here is ambiguous SQL.
        if ($placeId <= 0 || !$this->fetchTable('Places')->exists(['Places.id' => $placeId])) {
            $this->Flash->error(__('Choose a pool before assigning it.'));

            return $this->redirect($back);
        }
        if (!$meetIds) {
            $this->Flash->error(__('Tick at least one meet.'));

            return $this->redirect($back);
        }

        $meets = $this->Meets->find()->where(['Meets.id IN' => $meetIds])->all();
        $actor = $this->request->getAttribute('identity')?->get('id');
        $saved = 0;
        foreach ($meets as $meet) {
            $meet->set('place_id', $placeId);
            $meet->set('modified_by', $actor, ['guard' => false]);
            if ($this->Meets->save($meet, ['checkRules' => false])) {
                $saved++;
            }
        }

        $failed = count($meetIds) - $saved;
        if ($saved > 0) {
            $this->Flash->success(
                __n('The pool was set on one meet.', 'The pool was set on {0} meets.', $saved, $saved),
            );
        }
        if ($failed > 0) {
            $this->Flash->error(
                __n('One meet could not be changed.', '{0} meets could not be changed.', $failed, $failed),
            );
        }

        return $this->redirect($back);
    }

    private function _loadResultCounts(array $meetIds): array
    {
        return $this->fetchTable('SwimTimeEntries')->resultCountsByMeet($meetIds);
    }

    public function view($id = null)
    {
        $meet = $this->Meets->find('translations')->where(['Meets.id' => $id])->contain([
            // With their events: the meet's program, as the host's file or the wizard made it.
            'MeetSessions' => [
                'MeetSessionEvents' => fn($q) => $q
                    ->contain(['SwimEvents' => ['SwimEventDefinitions' => ['SwimStrokes'], 'SwimGenders']])
                    ->orderBy([
                        'MeetSessionEvents.display_order' => 'ASC',
                        'MeetSessionEvents.event_number' => 'ASC',
                        'MeetSessionEvents.id' => 'ASC',
                    ]),
            ],
            'MeetFees',
            'Places' => ['Locations'],
            'SwimCourses',
            'PlaceTypes',
        ])->firstOrFail();

        // Where this meet came from. All 88 of them were created by importing
        // results from Masters Swimming Ontario, and the service's own id is the
        // only way to tie a record here back to the source when something looks
        // wrong. A meet can hold more than one: the service sometimes splits what
        // the club runs as a single meet.
        $externalIds = $this->fetchTable('MeetExternalIds')->find()
            ->where(['meet_id' => $meet->id])
            ->orderBy(['service_identifier' => 'ASC', 'external_id' => 'ASC'])
            ->all()->toList();

        $this->set(compact('meet', 'externalIds'));
        $this->set($this->_meetResults((int)$meet->id));
        $this->set($this->hostedElsewhere($meet));
    }

    /**
     * What an externally hosted meet needs on its own page, so that nobody has to go through the
     * meet manager for it: who the club has entered and who owes it, for a meet the club enters;
     * and who is going and who needs or offers a ride, for any of them.
     *
     * @return array<string, mixed>
     */
    private function hostedElsewhere(EntityInterface $meet): array
    {
        if (!$meet->get('is_externally_hosted')) {
            return ['entered' => null, 'owing' => null, 'participants' => []];
        }
        assert($meet instanceof Meet);
        $clubEnters = (bool)$meet->get('has_club_registration');
        $payments = new ClubEntryPayments();

        return [
            'entered' => $clubEnters ? (new AdminEntries($meet))->entered() : null,
            'owing' => $clubEnters ? $payments->owing((int)$meet->get('id')) : null,
            'payments' => $payments,
            'emailIsOn' => $payments->emailIsOn(),
            'participants' => $this->fetchTable('MeetParticipants')->find()
                ->where(['MeetParticipants.meet_id' => $meet->get('id')])
                ->contain(['Users'])
                ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
                ->all()->toList(),
        ];
    }

    /**
     * Who swam this meet and what they did, grouped by event.
     *
     * In the conventional stroke sequence, shortest event first and fastest swim first. The
     * same shape the profile's meet history uses. Strokes are followed only as far as their
     * id: `swim_strokes` is translated, and joining it through the ORM fails.
     *
     * @return array<string, mixed>
     */
    private function _meetResults(int $meetId): array
    {
        /** @var \App\Model\Table\SwimTimeEntriesTable $entries */
        $entries = $this->fetchTable('SwimTimeEntries');
        $codes   = $this->fetchTable('SwimStrokes')->codesById();

        $query = $entries->unhydratedFind();
        $rows  = $query
            ->select([
                'distance'         => 'SwimEventDefinitions.distance',
                'stroke_id'        => 'SwimEventDefinitions.swim_stroke_id',
                'time'             => 'SwimTimeEntries.time',
                'place'            => 'SwimTimeEntries.place',
                'club_code'        => 'SwimTimeEntries.club_code',
                'is_personal_best' => 'SwimTimeEntries.is_personal_best',
                'sub_event_name'   => 'SwimTimeEntries.sub_event_name',
                'user_id'          => 'Users.id',
                'first_name'       => 'Users.first_name',
                'last_name'        => 'Users.last_name',
            ])
            ->innerJoinWith('SwimTimeEntrySwimmers.Users')
            ->innerJoinWith('SwimEvents.SwimEventDefinitions')
            ->where(['SwimTimeEntries.meet_id' => $meetId, 'SwimTimeEntries.is_valid' => true])
            ->orderBy($entries->wholeMetres($query))
            ->orderBy($entries->strokeOrder($query, $codes))
            ->orderBy(['SwimTimeEntries.time' => 'ASC'])
            ->all()
            ->toList();

        // Stroke names come from the reference table, which the club maintains in
        // both languages -- not from hardcoded English run through __().
        $strokeLabels = [];
        foreach ($this->fetchTable('SwimStrokes')->find('translations')->all() as $st) {
            $strokeLabels[(string)$st->code] = (string)($st->name ?? $st->code);
        }

        $ownCodes = $this->fetchTable('SwimServiceClubs')->ownClubCodes();

        $resultsByEvent = [];
        $swimmers       = [];
        foreach ($rows as $r) {
            $r['stroke_code'] = $codes[(int)$r['stroke_id']] ?? '';
            $key = ((int)$r['distance']) . '|' . $r['stroke_code'] . '|' . ($r['sub_event_name'] ?? '');
            if (!isset($resultsByEvent[$key])) {
                $resultsByEvent[$key] = [
                    'distance' => (int)$r['distance'],
                    'stroke'   => $strokeLabels[$r['stroke_code']] ?? $r['stroke_code'],
                    'sub_name' => $r['sub_event_name'] ?: null,
                    'entries'  => [],
                ];
            }
            $resultsByEvent[$key]['entries'][] = $r + [
                'is_own_club' => $this->fetchTable('SwimServiceClubs')
                    ->isOwnClubCode($r['club_code'], null, $ownCodes),
            ];
            $swimmers[$r['user_id']] = trim($r['first_name'] . ' ' . $r['last_name']);
        }

        return [
            'resultsByEvent' => $resultsByEvent,
            'resultSwimmers' => $swimmers,
        ];
    }

    /**
     * The fields of the meet record the quick editor and the add form take; the rest of a meet is the
     * wizard's.
     */
    private const RECORD_FIELDS = [
        '_translations', 'start_datetime', 'end_datetime', 'registration_deadline',
        'registration_change_deadline', 'is_externally_hosted', 'has_club_registration',
        'place_type_id', 'place_id', 'swim_course_id', 'age_rule', 'age_rule_date',
        'manager_name', 'manager_email', 'per_meet_sanction_fee', 'per_swimmer_fee', 'is_published',
    ];

    /**
     * A meet typed in by hand, without the wizard: its record alone.
     *
     * @return \Cake\Http\Response|null
     */
    public function add(): ?Response
    {
        $meet = $this->Meets->newEmptyEntity();
        if ($this->request->is('post')) {
            $meet = $this->Meets->patchEntity($meet, $this->request->getData(), ['fields' => self::RECORD_FIELDS]);
            $userId = $this->request->getAttribute('identity')->id ?? null;
            $meet->set('created_by', $userId);
            $meet->set('modified_by', $userId);
            if ($this->Meets->save($meet)) {
                (new MeetFinanceService())->syncSanctionFeeExpense($meet, $userId);
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'view', $meet->get('id')]);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->setRecordOptions();
        $this->set(compact('meet'));

        return null;
    }

    /**
     * The quick editor: the meet record's own fields, in one page. Sessions, events, rules, fees by
     * type, volunteering and the store stay with the wizard.
     *
     * @param string|null $id Meet id.
     * @return \Cake\Http\Response|null
     */
    public function edit(?string $id = null): ?Response
    {
        $meet = $this->Meets->find('translations')->where(['Meets.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meet = $this->Meets->patchEntity($meet, $this->request->getData(), ['fields' => self::RECORD_FIELDS]);
            $userId = $this->request->getAttribute('identity')->id ?? null;
            $meet->set('modified_by', $userId);
            if ($this->Meets->save($meet)) {
                (new MeetFinanceService())->syncSanctionFeeExpense($meet, $userId);
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect(['action' => 'view', $meet->get('id')]);
            }
            $this->Flash->error(__('The form could not be saved because error(s) were found.'));
        }
        $this->setRecordOptions();
        $this->set(compact('meet'));

        return null;
    }

    /**
     * Publish a meet: it stops being tentative ("details to follow") on the home page, gets its
     * public page, and opens to the members. Offered once the host's events are in.
     *
     * POST /admin/meet/meets/publish/{id}
     *
     * @param string|null $id Meet id.
     */
    public function publish(?string $id = null): Response
    {
        $this->request->allowMethod(['post']);
        $meet = $this->Meets->get($id);
        $meet->set('is_published', true);
        $meet->set('modified_by', $this->request->getAttribute('identity')->id ?? null);
        if ($this->Meets->save($meet)) {
            $this->Flash->success(__('The meet is published: it is no longer tentative.'));
        } else {
            $this->Flash->error(__('The meet could not be published. Please try again.'));
        }

        return $this->redirect(['action' => 'view', $meet->get('id')]);
    }

    /** The lists the meet record's form chooses from. */
    private function setRecordOptions(): void
    {
        $this->set('courses', $this->fetchTable('SwimCourses')->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')->toArray());
        $this->set('placeTypes', $this->fetchTable('PlaceTypes')
            ->find('list', keyField: 'id', valueField: 'name')->toArray());
        $this->set('places', $this->fetchTable('Places')->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['Places_name_translation.content' => 'ASC'])->toArray());
    }

    public function delete($id = null)
    {
        $this->request->allowMethod(['post', 'delete']);
        $meet = $this->Meets->get($id);

        // Same line as practices and events. The dependants counted here are the
        // ones that represent people and results -- swimmers, participants,
        // volunteers, recorded times. Sessions, fees and rule groups are the
        // meet's own configuration and travel with it.
        $guard = new \App\Service\ScheduleDeleteGuard();
        if (!$guard->isExempt($this->request->getAttribute('identity'))) {
            if ($guard->isPast($meet->start_datetime)) {
                $this->Flash->error(__('That meet has already started, so it can no longer be deleted.'));

                return $this->redirect(['action' => 'index']);
            }
            $attached = array_sum($guard->dependents([
                'meet_swimmers'     => 'meet_id',
                'meet_participants' => 'meet_id',
                'meet_volunteers'   => 'meet_id',
                'swim_time_entries' => 'meet_id',
            ], $meet->id));
            if ($attached > 0) {
                $this->Flash->error(__n(
                    'Someone is already registered for that meet, so it cannot be deleted.',
                    '{0} registrations are already attached to that meet, so it cannot be deleted.',
                    $attached,
                    $attached
                ));

                return $this->redirect(['action' => 'index']);
            }
        }

        if ($this->Meets->delete($meet)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }
        return $this->redirect(['action' => 'index']);
    }

    /**
     * Meet Organizer Wizard — 8-step guided setup.
     *
     * Step 1: Basic Info (name, dates, deadlines, manager, age rule, costs)
     * Step 2: Sessions (1+ sessions each with course, facility, lanes, times)
     * Step 3: Events (assign swim_events to sessions + combos)
     * Step 4: Registration Rules (meet_rule_groups / meet_rule_items)
     * Step 5: Volunteering (role requirements per session)
     * Step 6: Store Products (products available during swimmer registration)
     * Step 7: Fees (fee rules)
     * Step 8: Review & Create
     */
    /**
     * Returns the ordered list of active wizard steps based on hosting type.
     * External meets skip sessions/events/rules/volunteering/products (steps 2–6).
     */
    private function _getActiveSteps(array $wizardData, bool $eventsFromFile = false): array
    {
        $s1         = $wizardData['step1'] ?? [];
        $isExternal = !empty($s1['is_externally_hosted']) && $s1['is_externally_hosted'] !== '0';
        $isClubReg  = !empty($s1['has_club_registration']) && $s1['has_club_registration'] !== '0';

        if (!$isExternal) {
            return [1, 2, 3, 4, 5, 6, 7, 8];
        }
        if ($isClubReg && $eventsFromFile) {
            return [1, 4, 6, 8]; // sessions and events come from the host's file
        }
        if ($isClubReg) {
            return [1, 2, 3, 4, 6, 8]; // skip Volunteering (5) and Financials (7)
        }
        return [1]; // individual external: step 1 only (inline save)
    }

    public function wizard(int $step = 1): ?\Cake\Http\Response
    {
        $session    = $this->request->getSession();
        $wizardData = $session->read('MeetWizard') ?? [];
        $wizardBase = '/admin/meet/meets/wizard';

        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action   = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action']);

            // Never serialize UploadedFile objects into the session.
            unset($postData['meet_package_file']);

            $wizardData["step{$step}"] = $postData;
            if (in_array($action, ['ai_apply', 'ai_dismiss'], true)) {
                // The meet document's proposals for this step: merged beside what is there, or put
                // away. Either way the step shows again, to be reviewed and saved with Next.
                if ($action === 'ai_apply' && $this->documentReading($wizardData) !== null) {
                    $wizardData = (new MeetDocumentProposals($wizardData['ai']['reading']))->apply($step, $wizardData);
                }
                $wizardData['ai']['done'][$step] = $action;
                $session->write('MeetWizard', $wizardData);

                return $this->redirect($wizardBase . '/' . $step);
            }
            $eventsFile = $this->wizardEventsFile($wizardData);
            if ($step === 1 && $eventsFile !== null && !isset($wizardData['step4'])) {
                // The host's limits, as rules the next steps show and can change.
                $wizardData['step4'] = ['rules' => MeetDetailsFromFile::wizardRules(
                    (new MeetDetailsFromFile())->proposal($eventsFile),
                )];
            }
            $session->write('MeetWizard', $wizardData);

            // Recompute after possibly changing step1 hosting-type radios.
            $activeSteps = $this->_getActiveSteps($wizardData, $eventsFile !== null);
            $stepPos     = array_search($step, $activeSteps);
            $isLastStep  = $stepPos !== false && $stepPos === count($activeSteps) - 1;

            if ($action === 'back' && $stepPos > 0) {
                return $this->redirect($wizardBase . '/' . $activeSteps[$stepPos - 1]);
            } elseif ($action === 'create' || $isLastStep) {
                return $this->_finalizeMeetWizard($wizardData);
            } else {
                $nextStep = $activeSteps[($stepPos !== false ? $stepPos + 1 : 0)] ?? $step;
                return $this->redirect($wizardBase . '/' . $nextStep);
            }
        }

        $activeSteps = $this->_getActiveSteps($wizardData, $this->wizardEventsFile($wizardData) !== null);
        $totalSteps  = count($activeSteps);

        $swimCourses = $this->fetchTable('SwimCourses')
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();

        $placeTypes = $this->fetchTable('PlaceTypes')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();

        $placesTable = $this->fetchTable('Places');

        $places = $placesTable
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['Places_name_translation.content' => 'ASC'])
            ->toArray();

        $placesWithLanes = $placesTable
            ->find()
            ->contain(['SwimCourses', 'Locations'])
            ->all();

        $swimEvents = $this->fetchTable('SwimEvents')
            ->find()
            ->contain([
                'SwimEventDefinitions' => [
                    'SwimStrokes'    => fn($q) => $q->find('translations'),
                    'SwimEventTypes' => fn($q) => $q->find('translations'),
                ],
                'SwimGenders' => fn($q) => $q->find('translations'),
            ])
            ->orderBy([
                'SwimEventDefinitions.is_relay'      => 'ASC',
                'SwimEventDefinitions.swim_stroke_id' => 'ASC',
                'SwimEventDefinitions.distance'       => 'ASC',
                'SwimEvents.swim_gender_id'           => 'ASC',
            ])
            ->all();

        $storeProducts = $this->fetchTable('StoreProducts')
            ->find('translations')
            ->contain(['StoreProductVariants', 'StoreProductPhotos'])
            ->where(['StoreProducts.is_active' => true])
            ->orderBy(['StoreProducts.id' => 'ASC'])
            ->all();

        $meetRoles = $this->fetchTable('MeetRoles')
            ->find('translations')
            ->orderBy(['MeetRoles.is_core_official' => 'DESC', 'MeetRoles.id' => 'ASC'])
            ->all();

        $swimStrokes = $this->fetchTable('SwimStrokes')
            ->find('translations')
            ->orderBy(['SwimStrokes.id' => 'ASC'])
            ->all();

        $swimGenders = $this->fetchTable('SwimGenders')
            ->find('translations')
            ->orderBy(['SwimGenders.id' => 'ASC'])
            ->all();

        $documentProposals = $this->documentProposals($wizardData, $step);

        $this->set(compact(
            'step',
            'totalSteps',
            'activeSteps',
            'wizardData',
            'wizardBase',
            'swimCourses',
            'placeTypes',
            'places',
            'placesWithLanes',
            'swimEvents',
            'swimStrokes',
            'swimGenders',
            'storeProducts',
            'meetRoles',
            'documentProposals',
        ));

        return null;
    }

    /**
     * AJAX: find-or-create a swim event definition + swim events for given genders.
     * POST /admin/meet/meets/wizard-event-create
     */
    public function wizardEventCreate(): \Cake\Http\Response
    {
        $this->request->allowMethod('post');

        $strokeId    = (int)$this->request->getData('stroke_id');
        $distance    = (float)$this->request->getData('distance');
        $isRelay     = !empty($this->request->getData('is_relay'));
        $relaySizeId = (int)($this->request->getData('relay_size_id') ?: 1);
        $genderIds   = array_filter(array_map('intval', (array)$this->request->getData('gender_ids')));
        $eventTypeId = (int)($this->request->getData('event_type_id') ?: 1); // 1=Pool, 2=OW

        // Custom distance fields (OW only): original value + unit, converted metres already in $distance
        $rawOriginal       = $this->request->getData('custom_distance_original');
        $customDistOrig    = ($rawOriginal !== null && $rawOriginal !== '') ? (float)$rawOriginal : null;
        $customDistUnit    = $this->request->getData('custom_distance_unit') ?: null;
        $isCustomDist      = ($customDistOrig !== null && $customDistUnit !== null);

        if (!$strokeId || !$distance || empty($genderIds)) {
            return $this->response
                ->withType('application/json')
                ->withStringBody(json_encode(['error' => 'Missing required fields']));
        }

        $defsTable    = $this->fetchTable('SwimEventDefinitions');
        $eventsTable  = $this->fetchTable('SwimEvents');
        $strokesTable = $this->fetchTable('SwimStrokes');
        $gendersTable = $this->fetchTable('SwimGenders');

        // Find or create definition
        $defWhere = [
            'swim_event_type_id' => $eventTypeId,
            'swim_stroke_id'     => $strokeId,
            'distance'           => $distance,
            'is_relay'           => (int)$isRelay,
        ];
        $def = $defsTable->find()->where($defWhere)->first();
        if (!$def) {
            $defData = $defWhere;
            if ($isRelay) {
                $defData['swim_relay_size_id'] = $relaySizeId;
            }
            if ($isCustomDist) {
                $defData['is_custom_distance'] = true;
            }
            $def = $defsTable->newEntity($defData);
            if (!$defsTable->save($def)) {
                return $this->response
                    ->withType('application/json')
                    ->withStringBody(json_encode(['error' => 'Could not save event definition']));
            }
        }

        $stroke  = $strokesTable->find('translations')->where(['SwimStrokes.id' => $strokeId])->first();
        $genders = $gendersTable->find('translations')->where(['SwimGenders.id IN' => $genderIds])
            ->all()->indexBy('id')->toArray();

        $result = [];
        foreach ($genderIds as $genderId) {
            $event = $eventsTable->find()
                ->where(['swim_event_definition_id' => $def->id, 'swim_gender_id' => $genderId])
                ->first();
            if (!$event) {
                $eventData = [
                    'swim_event_definition_id' => $def->id,
                    'swim_gender_id'           => $genderId,
                ];
                if ($isCustomDist) {
                    $eventData['custom_distance_original']  = $customDistOrig;
                    $eventData['custom_distance_unit']      = $customDistUnit;
                    $eventData['custom_distance_in_metres'] = $distance;
                }
                $event = $eventsTable->newEntity($eventData);
                if (!$eventsTable->save($event)) {
                    continue;
                }
            }
            $gender     = $genders[$genderId] ?? null;
            $strokeName = $stroke->name ?? '';
            $genderName = $gender->name ?? '';
            $dist       = (int)$distance;
            // OW: show original distance+unit in label; Pool: include stroke name
            if ($eventTypeId === 2) {
                $displayDist = ($isCustomDist && $customDistUnit !== 'm')
                    ? rtrim(rtrim((string)$customDistOrig, '0'), '.') . ' ' . $customDistUnit
                    : $dist . 'm';
                $label = $displayDist . ' — ' . $genderName;
            } else {
                $label = $dist . 'm ' . $strokeName . ($isRelay ? ' (' . __('Relay') . ')' : '') . ' — ' . $genderName;
            }
            $result[]   = [
                'id'          => $event->id,
                'defId'       => $def->id,
                'strokeId'    => $strokeId,
                'stroke'      => $strokeName,
                'distance'    => $dist,
                'isRelay'     => $isRelay,
                'genderId'    => $genderId,
                'gender'      => $genderName,
                'label'       => $label,
                'eventTypeId' => $eventTypeId,
            ];
        }

        return $this->response
            ->withType('application/json')
            ->withStringBody(json_encode(['events' => $result]));
    }

    /**
     * Finalize wizard: persist meet, sessions, session events, combos,
     * role requirements, store products, fees, and optionally a jumbotron widget.
     */
    private function _finalizeMeetWizard(array $data): \Cake\Http\Response
    {
        $s1 = $data['step1'] ?? [];
        $s2 = $data['step2'] ?? [];
        $s3 = $data['step3'] ?? [];
        $s4 = $data['step4'] ?? [];   // Registration Rules
        $s5 = $data['step5'] ?? [];   // Volunteering
        $s6 = $data['step6'] ?? [];   // Store Products
        $s7 = $data['step7'] ?? [];   // Fees
        $s8 = $data['step8'] ?? [];   // Widget
        if ($this->wizardEventsFile($data) !== null) {
            // Steps 2 and 3 were skipped: the sessions and events are the host's file's.
            $s2 = $s3 = [];
        }

        $userId = $this->request->getAttribute('identity')?->id ?? null;

        $meetsTable         = $this->fetchTable('Meets');
        $sessionsTable      = $this->fetchTable('MeetSessions');
        $sessionEventsTable = $this->fetchTable('MeetSessionEvents');
        $feesTable          = $this->fetchTable('MeetFees');

        $isExternal       = !empty($s1['is_externally_hosted']) && $s1['is_externally_hosted'] !== '0';
        $isClubReg        = !empty($s1['has_club_registration']) && $s1['has_club_registration'] !== '0';
        $needsSessionSteps = !$isExternal || $isClubReg; // steps 2–4, 6

        // Guard: facility_type_id is required; redirect to step 1 if missing.
        if (empty($s1['place_type_id'])) {
            $this->Flash->warning(__('Please select a meet type (Pool or Open Water) before saving.'));
            return $this->redirect('/admin/meet/meets/wizard/1');
        }

        // --- Step 1: Create the Meet ---
        $meet = $meetsTable->newEntity([
            '_translations'                => $s1['_translations'] ?? [],
            'start_datetime'               => $s1['start_datetime'] ?: null,
            'end_datetime'                 => $s1['end_datetime'] ?: null,
            'registration_deadline'        => $s1['registration_deadline'] ?: null,
            'registration_change_deadline' => $s1['registration_change_deadline'] ?: null,
            'manager_name'                 => $s1['manager_name'] ?: null,
            'manager_email'                => $s1['manager_email'] ?: null,
            'age_rule'                     => $s1['age_rule'] ?: 'age_on_dec31',
            'age_rule_date'                => $s1['age_rule_date'] ?: null,
            'place_id'                  => ($s1['place_id'] ?? null) ?: null,
            'swim_course_id'               => ($s1['swim_course_id'] ?? null) ?: null,
            'is_externally_hosted'         => $isExternal ? 1 : 0,
            'has_club_registration'        => !empty($s1['has_club_registration']) && $s1['has_club_registration'] !== '0' ? 1 : 0,
            'per_meet_sanction_fee'        => ($s7['per_meet_sanction_fee'] ?? null) ?: null,
            'per_swimmer_fee'              => ($s7['per_swimmer_fee']       ?? null) ?: null,
            'is_published'                 => !empty($s1['is_published']) ? 1 : 0,
            'place_type_id'             => ($s1['place_type_id'] ?? null) ?: null,
        ]);
        // Set rather than marshalled: Proffer takes neither from request data (packageFromWizard()).
        [$pkgFile, $pkgDir] = $this->packageFromWizard($s1);
        $meet->set('meet_package_file', $pkgFile);
        $meet->set('meet_package_dir', $pkgDir);
        $meet->created_by  = $userId;
        $meet->modified_by = $userId;

        if (!$meetsTable->save($meet)) {
            $this->Flash->error(__('Could not create the meet. Please try again.'));
            return $this->redirect('/admin/meet/meets/wizard/1');
        }

        $meetId = $meet->id;

        // The sanction fee is a real cost the club owes the moment the meet is
        // set up, so it is filed as an expense rather than left for a treasurer
        // to remember. Upserted, so re-running the wizard corrects it.
        (new MeetFinanceService())->syncSanctionFeeExpense($meet, $userId);

        // --- Step 2: Create Sessions ---
        // Pre-group pauses and event_notes from step3 by session index
        $pausesBySession = [];
        foreach ($s3['pauses'] ?? [] as $p) {
            $pIdx = $p['session_index'] ?? null;
            if ($pIdx !== null) {
                $pausesBySession[$pIdx][] = [
                    'sort_order'       => (int)($p['sort_order'] ?? 0),
                    'duration_minutes' => (int)($p['duration_minutes'] ?? 0),
                ];
            }
        }
        $eventNotesBySession = $s3['event_notes'] ?? [];

        $sessionIds = [];
        if ($needsSessionSteps) {
        foreach ($s2['sessions'] ?? [] as $idx => $sd) {
            $hasName = false;
            foreach ($sd['_translations'] ?? [] as $t) {
                if (!empty($t['name'])) { $hasName = true; break; }
            }
            if (!$hasName && empty($sd['date'])) {
                continue;
            }
            // Merge event_notes translations into session translations
            $sessionTranslations = $sd['_translations'] ?? [];
            foreach ($eventNotesBySession[$idx] ?? [] as $locale => $noteContent) {
                if (!isset($sessionTranslations[$locale])) {
                    $sessionTranslations[$locale] = [];
                }
                $sessionTranslations[$locale]['event_notes'] = $noteContent;
            }
            // Merge tech meeting translations (additional_instructions) into session translations
            $techData = $s5['tech_meeting'][$idx] ?? [];
            foreach ($techData['_translations'] ?? [] as $locale => $techTrans) {
                if (!empty($techTrans['additional_instructions'])) {
                    if (!isset($sessionTranslations[$locale])) {
                        $sessionTranslations[$locale] = [];
                    }
                    $sessionTranslations[$locale]['additional_instructions'] = $techTrans['additional_instructions'];
                }
            }
            $session = $sessionsTable->newEntity([
                'meet_id'                   => $meetId,
                '_translations'             => $sessionTranslations,
                'swim_course_id'            => $sd['swim_course_id'] ?: 1,
                'date'                      => $sd['date'] ?: null,
                'start_time'                => $sd['start_time'] ?: null,
                'end_time'                  => $sd['end_time'] ?: null,
                'warm_up_start_time'        => $sd['warm_up_start_time'] ?: null,
                'warm_up_end_time'          => $sd['warm_up_end_time'] ?: null,
                'place_id'               => $sd['place_id'] ?: null,
                'place_hourly_cost'      => $s7['place_costs'][$idx] ?? null,
                'tech_meeting_place_id'  => ($techData['place_id'] ?? null) ?: null,
                'tech_meeting_datetime'     => ($techData['datetime'] ?? null) ?: null,
                'lanes'                     => $sd['lanes'] ?: null,
                'pauses'                    => !empty($pausesBySession[$idx])
                    ? json_encode(array_values($pausesBySession[$idx]))
                    : null,
            ]);
            $session->created_by  = $userId;
            $session->modified_by = $userId;
            if ($sessionsTable->save($session)) {
                $sessionIds[$idx] = $session->id;
            }
        }
        } // end $needsSessionSteps sessions

        // --- Steps 3–6: session events, rules, volunteering, products ---
        if ($needsSessionSteps) {

        // --- Step 3: Create Session Events ---
        // $sessionEventIdMap[$sessionIdx][$swimEventId] = meet_session_event_id
        // Needed by the combo step to link combo items to session events.
        $sessionEventIdMap = [];
        foreach ($s3['assignments'] ?? [] as $a) {
            $sessionIdx  = $a['session_index'] ?? null;
            $swimEventId = $a['swim_event_id'] ?? null;
            if (!$swimEventId || !isset($sessionIds[$sessionIdx])) {
                continue;
            }
            $se = $sessionEventsTable->newEntity([
                'meet_session_id' => $sessionIds[$sessionIdx],
                'swim_event_id'   => $swimEventId,
                'event_number'  => $a['event_number'] ?: null,
                'is_open'       => !empty($a['is_open']) ? 1 : 0,
                'display_order' => (int)($a['sort_order'] ?? 0),
            ]);
            $se->created_by  = $userId;
            $se->modified_by = $userId;
            if ($sessionEventsTable->save($se)) {
                $sessionEventIdMap[$sessionIdx][$swimEventId] = $se->id;
            }
        }

        // --- Step 3 (Combos): Create Event Combos ---
        $combosTable     = $this->fetchTable('MeetEventCombos');
        $comboItemsTable = $this->fetchTable('MeetEventComboItems');
        foreach ($s3['combos'] ?? [] as $comboData) {
            $sessionIdx = $comboData['session_index'] ?? null;
            if (!isset($sessionIds[$sessionIdx])) {
                continue;
            }
            // Require at least one locale name
            $hasName = false;
            foreach ($comboData['_translations'] ?? [] as $t) {
                if (!empty($t['name'])) { $hasName = true; break; }
            }
            if (!$hasName) {
                continue;
            }
            $combo = $combosTable->newEntity([
                '_translations'   => $comboData['_translations'] ?? [],
                'meet_session_id' => $sessionIds[$sessionIdx],
                'fee'             => $comboData['fee'] ?: null,
                'event_number'    => $comboData['event_number'] ?: null,
            ]);
            $combo->created_by  = $userId;
            $combo->modified_by = $userId;
            if (!$combosTable->save($combo)) {
                continue;
            }
            foreach ($comboData['swim_event_ids'] ?? [] as $swimEventId) {
                $mseId = $sessionEventIdMap[$sessionIdx][$swimEventId] ?? null;
                if (!$mseId) {
                    continue; // event not assigned to this session — skip
                }
                $item = $comboItemsTable->newEntity([
                    'combo_id'              => $combo->id,
                    'meet_session_event_id' => $mseId,
                ]);
                $comboItemsTable->save($item);
            }
        }

        // --- Step 4: Create Registration Rules ---
        $ruleGroupsTable = $this->fetchTable('MeetRuleGroups');
        $ruleItemsTable  = $this->fetchTable('MeetRuleItems');
        foreach ($s4['rules'] ?? [] as $ruleData) {
            if (empty($ruleData['rule_type'])) {
                continue;
            }
            $scope      = $ruleData['scope'] ?? 'meet';
            $sessionIdx = isset($ruleData['session_idx']) ? (int)$ruleData['session_idx'] : null;
            $sessionId  = ($scope === 'session' && $sessionIdx !== null)
                ? ($sessionIds[$sessionIdx] ?? null)
                : null;
            $validCategories = ['all', 'individual', 'relay'];
            $category        = in_array($ruleData['event_category'] ?? '', $validCategories, true)
                ? $ruleData['event_category']
                : null;
            $group = $ruleGroupsTable->newEntity([
                'meet_id'        => $meetId,
                'session_id'     => $sessionId,
                'rule_type'      => $ruleData['rule_type'],
                'scope'          => $scope,
                'logic'          => $ruleData['logic'] ?? 'OR',
                'event_category' => $category,
                'min_required'   => !empty($ruleData['min_required']) ? (int)$ruleData['min_required'] : null,
                'max_allowed'    => !empty($ruleData['max_allowed'])  ? (int)$ruleData['max_allowed']  : null,
                'description'    => $ruleData['description'] ?: null,
            ]);
            $group->created_by  = $userId;
            $group->modified_by = $userId;
            if (!$ruleGroupsTable->save($group)) {
                continue;
            }
            foreach ($ruleData['items'] ?? [] as $item) {
                if (empty($item['item_type'])) {
                    continue;
                }
                $ruleItem = $ruleItemsTable->newEntity([
                    'meet_rule_group_id' => $group->id,
                    'item_type'          => $item['item_type'],
                    'item_id'            => isset($item['item_id']) ? (int)$item['item_id'] : null,
                ]);
                $ruleItemsTable->save($ruleItem);
            }
        }

        // --- Step 5: Create Session Role Requirements (internal only) ---
        if (!$isExternal) {
            $requirementsTable = $this->fetchTable('MeetSessionRoleRequirements');
            foreach ($s5['requirements'] ?? [] as $sessionIdx => $roleMap) {
                if (!isset($sessionIds[$sessionIdx])) {
                    continue;
                }
                foreach ($roleMap as $roleId => $r) {
                    if (empty($r['enabled'])) {
                        continue;
                    }
                    $count = (int)($r['count'] ?? 1);
                    if ($count < 1) {
                        continue;
                    }
                    $req = $requirementsTable->newEntity([
                        'meet_session_id' => $sessionIds[$sessionIdx],
                        'meet_role_id'    => (int)$roleId,
                        'required_count'  => $count,
                    ]);
                    $requirementsTable->save($req);
                }
            }
        }

        // --- Step 6: Link regular store products + create group order ---
        $regularIds = array_filter($s6['regular_product_ids'] ?? []);
        if (!empty($regularIds)) {
            $meetsTable->StoreProducts->link(
                $meet,
                array_filter(
                    array_map(
                        fn($id) => $this->fetchTable('StoreProducts')->find()->where(['StoreProducts.id' => $id])->first(),
                        $regularIds
                    ),
                    fn($p) => $p !== null
                )
            );
        }
        $this->_saveGroupOrder($meetId, $s6, $userId);

        } // end $needsSessionSteps steps 3–6

        // --- Step 7: Create Fees ---
        // Save base fee from step 1 as a 'base' fee record
        $baseFee = $s1['base_swimmer_fee'] ?? '';
        if ($baseFee !== '' && $baseFee !== null) {
            $fee = $feesTable->newEntity([
                'meet_id'  => $meetId,
                'fee_type' => 'base',
                'amount'   => (float)$baseFee,
                'label'    => null,
            ]);
            $fee->created_by  = $userId;
            $fee->modified_by = $userId;
            $feesTable->save($fee);
        }
        // Additional fee rules from step 7
        foreach ($s7['fees'] ?? [] as $feeData) {
            if (empty($feeData['fee_type'])) {
                continue;
            }
            $fee = $feesTable->newEntity([
                'meet_id'  => $meetId,
                'fee_type' => $feeData['fee_type'],
                'amount'   => $feeData['amount'] ?? 0,
                'label'    => $feeData['label'] ?: null,
            ]);
            $fee->created_by  = $userId;
            $fee->modified_by = $userId;
            $feesTable->save($fee);
        }

        // --- Step 8: Optionally create a jumbotron widget linked to this meet ---
        if (!empty($s8['create_widget'])) {
            $this->_createMeetJumbotron($meet, $s8);
        }

        $this->request->getSession()->delete('MeetWizard');
        $this->Flash->success(__('The meet has been created successfully.'));

        $this->filesFromWizard((int)$meetId, $data);

        return $this->eventsFromWizardFile($meet, $data) ?? $this->redirect(['action' => 'view', $meetId]);
    }

    /**
     * Create a jumbotron CmsWidget linked to the given meet.
     *
     * The widget HTML uses {{meet.*}} token placeholders that are resolved live
     * from the meet record at render time — no CMS token duplication.
     */
    private function _createMeetJumbotron(\App\Model\Entity\Meet $meet, array $s7): void
    {
        $isActive   = !empty($s7['widget_is_active']);
        $widgetName = trim($s7['widget_name'] ?? '') ?: $meet->name ?? ('Meet #' . $meet->id);

        // Sort order: append after existing active widgets
        $maxOrder = 0;
        if ($isActive) {
            $maxOrder = (int)($this->fetchTable('CmsWidgets')->find()
                ->where(['is_active' => true])
                ->select(['sort_order'])
                ->orderBy(['sort_order' => 'DESC'])
                ->first()?->sort_order ?? 0);
        }

        // A hero built from {{meet.*}} placeholders, which AppController resolves live from the
        // meet at render time -- so the banner follows the meet when its name or dates change. It
        // is a visual-editor widget like any other: the wording around the placeholders can be
        // changed there, in both languages, without touching markup.
        $linked = fn(string $key): array => ['key' => $key, 'linked' => true];
        (new VisualBlocks())->createWidget('jumbotron', [
            'name'       => $widgetName,
            'meet_id'    => $meet->id,
            'is_active'  => $isActive,
            'sort_order' => $isActive ? $maxOrder + 1 : 0,
        ], [
            'settings' => [
                'heading'   => $linked('meet.name'),
                'lead'      => ['values' => ['en' => '{{meet.start_date}} – {{meet.end_date}}']],
                'note'      => ['values' => ['en' => '{{meet.register_by_label}} {{meet.registration_deadline}}']],
                'note_icon' => 'bi-calendar-check',
            ],
            'items' => [
                ['type' => 'button', 'fields' => [
                    'label' => $linked('meet.register_label'),
                    'url'   => $linked('meet.register_url'),
                    'style' => 'warning',
                    'icon'  => 'bi-pencil-square',
                ]],
                ['type' => 'button', 'fields' => [
                    'label' => $linked('meet.volunteer_label'),
                    'url'   => $linked('meet.volunteer_url'),
                    'style' => 'success',
                    'icon'  => 'bi-hand-thumbs-up',
                ]],
            ],
        ], array_values((array)Configure::read('App.configuredLocales', ['en'])));
    }

    // =========================================================================
    // Edit Wizard
    // =========================================================================

    /**
     * Re-uses the 8-step wizard UI to edit an existing meet.
     *
     * The meet is copied into the session the first time the editor opens it, and the steps edit
     * that copy until it is saved (which discards it). A copy the meet has moved on from -- see
     * _meetFingerprint() -- is replaced on the next page, and refused if it is posted.
     * Submitting step 8 with _wizard_action='save' calls _updateMeetWizard.
     */
    public function editWizard(int $meetId, int $step = 1): ?\Cake\Http\Response
    {
        $sessionKey = 'MeetWizardEdit.' . $meetId;
        $cakeSession = $this->request->getSession();
        $wizardData  = $cakeSession->read($sessionKey) ?? [];
        $wizardBase  = '/admin/meet/meets/edit-wizard/' . $meetId;

        // Reload from DB when the session is missing or was created by an older
        // version of this wizard. Bump this string to force all existing
        // sessions to be discarded and re-populated from the database.
        $wizardFormat = 'v5-facility';
        $needsReload  = empty($wizardData)
            || ($wizardData['_format'] ?? '') !== $wizardFormat;

        // The copy is the meet as it was when the editor opened it, and saving rebuilds every
        // session and event from it. If the meet has changed since -- its events read from the
        // host's file, or another administrator's edit -- saving that copy would put the meet back
        // as it was and delete what was added: a meet package read nineteen events into a meet,
        // and the next save of the editor, opened earlier, left it with none. So a copy that no
        // longer matches the meet is replaced, and never saved.
        $fingerprint = $this->_meetFingerprint($meetId);
        $stale = !$needsReload && ($wizardData['_fingerprint'] ?? null) !== $fingerprint;
        if ($stale) {
            $wizardData = $this->_loadMeetIntoWizard($meetId);
            $wizardData['_format'] = $wizardFormat;
            $wizardData['_fingerprint'] = $fingerprint;
            $cakeSession->write($sessionKey, $wizardData);
            if ($this->request->is(['post', 'put'])) {
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                $this->Flash->error(__('This meet was changed somewhere else after you opened it here, so your changes were not saved. It is shown again as it is now; make them again.'));

                return $this->redirect($wizardBase . '/1');
            }
            $this->Flash->warning(__(
                'This meet was changed somewhere else after you opened it here, so it is shown again as it is now.',
            ));
        }

        if ($this->request->is('get') && $needsReload) {
            $wizardData              = $this->_loadMeetIntoWizard($meetId);
            $wizardData['_format']   = $wizardFormat;
            $wizardData['_fingerprint'] = $fingerprint;
            $cakeSession->write($sessionKey, $wizardData);
        }

        if ($this->request->is(['post', 'put'])) {
            $postData = $this->request->getData();
            $action   = $postData['_wizard_action'] ?? 'next';
            unset($postData['_wizard_action']);

            if ($action === 'back') {
                // Don't overwrite session on back — form data may be incomplete.
                $activeSteps = $this->_getActiveSteps($wizardData);
                $stepPos     = array_search($step, $activeSteps);
                $prevStep    = ($stepPos !== false && $stepPos > 0) ? $activeSteps[$stepPos - 1] : $step;
                return $this->redirect($wizardBase . '/' . $prevStep);
            }

            // Never serialize UploadedFile objects into the session.
            unset($postData['meet_package_file']);

            $wizardData["step{$step}"] = $postData;
            if (in_array($action, ['ai_apply', 'ai_dismiss'], true)) {
                // As in the new-meet wizard: the document's proposals merged beside what is there,
                // or put away, and the step shown again to be reviewed and saved.
                if ($action === 'ai_apply' && $this->documentReading($wizardData) !== null) {
                    $wizardData = (new MeetDocumentProposals($wizardData['ai']['reading']))->apply($step, $wizardData);
                }
                $wizardData['ai']['done'][$step] = $action;
                $cakeSession->write($sessionKey, $wizardData);

                return $this->redirect($wizardBase . '/' . $step);
            }
            $cakeSession->write($sessionKey, $wizardData);

            // Recompute after possibly changing step1 hosting-type radios.
            $activeSteps = $this->_getActiveSteps($wizardData);
            $stepPos     = array_search($step, $activeSteps);
            $isLastStep  = $stepPos !== false && $stepPos === count($activeSteps) - 1;

            if ($action === 'save' || $isLastStep) {
                return $this->_updateMeetWizard($meetId, $wizardData, $sessionKey);
            } else {
                $nextStep = $activeSteps[($stepPos !== false ? $stepPos + 1 : 0)] ?? $step;
                return $this->redirect($wizardBase . '/' . $nextStep);
            }
        }

        $activeSteps = $this->_getActiveSteps($wizardData);
        $totalSteps  = count($activeSteps);

        $editMeet = $this->fetchTable('Meets')
            ->find('translations')
            ->where(['Meets.id' => $meetId])
            ->firstOrFail();

        $swimCourses = $this->fetchTable('SwimCourses')
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();

        $placeTypes = $this->fetchTable('PlaceTypes')
            ->find('list', keyField: 'id', valueField: 'name')
            ->toArray();

        $placesTable = $this->fetchTable('Places');

        $places = $placesTable
            ->find('translations')
            ->find('list', keyField: 'id', valueField: 'name')
            ->orderBy(['Places_name_translation.content' => 'ASC'])
            ->toArray();

        $placesWithLanes = $placesTable
            ->find()
            ->contain(['SwimCourses', 'Locations'])
            ->all();

        $swimEvents = $this->fetchTable('SwimEvents')
            ->find()
            ->contain([
                'SwimEventDefinitions' => [
                    'SwimStrokes'    => fn($q) => $q->find('translations'),
                    'SwimEventTypes' => fn($q) => $q->find('translations'),
                ],
                'SwimGenders' => fn($q) => $q->find('translations'),
            ])
            ->orderBy([
                'SwimEventDefinitions.is_relay'       => 'ASC',
                'SwimEventDefinitions.swim_stroke_id' => 'ASC',
                'SwimEventDefinitions.distance'       => 'ASC',
                'SwimEvents.swim_gender_id'           => 'ASC',
            ])
            ->all();

        $storeProducts = $this->fetchTable('StoreProducts')
            ->find('translations')
            ->contain(['StoreProductVariants', 'StoreProductPhotos'])
            ->where(['StoreProducts.is_active' => true])
            ->orderBy(['StoreProducts.id' => 'ASC'])
            ->all();

        $meetRoles = $this->fetchTable('MeetRoles')
            ->find('translations')
            ->orderBy(['MeetRoles.is_core_official' => 'DESC', 'MeetRoles.id' => 'ASC'])
            ->all();

        $swimStrokes = $this->fetchTable('SwimStrokes')
            ->find('translations')
            ->orderBy(['SwimStrokes.id' => 'ASC'])
            ->all();

        $swimGenders = $this->fetchTable('SwimGenders')
            ->find('translations')
            ->orderBy(['SwimGenders.id' => 'ASC'])
            ->all();

        $isEditWizard = true;

        // Compute locks fresh (never stale from session)
        $locks = $this->_computeLocks($meetId);
        $wizardData['_locks'] = $locks;
        $documentProposals = $this->documentProposals($wizardData, $step);
        $meetFiles = $step === 1 ? (new MeetFiles())->current($meetId) : [];

        $this->set(compact(
            'step',
            'totalSteps',
            'activeSteps',
            'wizardData',
            'wizardBase',
            'swimCourses',
            'placeTypes',
            'places',
            'placesWithLanes',
            'swimEvents',
            'swimStrokes',
            'swimGenders',
            'storeProducts',
            'meetRoles',
            'editMeet',
            'meetId',
            'meetFiles',
            'isEditWizard',
            'locks',
            'documentProposals',
        ));

        $this->viewBuilder()->setTemplate('edit_wizard');

        return null;
    }

    /**
     * AJAX: read the host's meet package -- the zip as downloaded, a bare `.ev3`/`.hyv` (`.txt`
     * or not), or its PDF -- for step 1 of either wizard.
     *
     * The meet's document, if the package has one, is stored as an uploaded one is. The events file
     * is kept for the save (PendingEventsFiles), and what it says about the meet comes back as step
     * 1's own field values, for the page to fill the blanks with and offer where they differ.
     *
     * Returns JSON: {fields, summary, token, dir, file, ignored} or {error}.
     * POST /admin/meet/meets/wizard-read-package
     */
    public function wizardReadPackage(): Response
    {
        $this->request->allowMethod('post');
        $this->autoRender = false;
        $json = fn(array $body): Response => $this->response->withType('application/json')
            ->withStringBody((string)json_encode($body, JSON_UNESCAPED_UNICODE));

        $upload = $this->request->getData('meet_package');
        if (!$upload instanceof UploadedFileInterface || $upload->getError() !== UPLOAD_ERR_OK) {
            return $json(['error' => __('No file uploaded or upload error.')]);
        }
        try {
            $package = MeetPackage::open((string)$upload->getStream(), (string)$upload->getClientFilename());
        } catch (RuntimeException $e) {
            return $json(['error' => $e->getMessage()]);
        }

        $body = [
            'fields' => [], 'summary' => null, 'token' => null, 'dir' => null, 'file' => null,
            'ignored' => $package['ignored'], 'docs' => [], 'events' => [], 'duplicates' => [], 'hashes' => [],
        ];
        // An identical file is refused: one this page has already taken (`seen`, the fingerprints it
        // holds), or, in the meet's editor, one the meet was ever given.
        $seen = array_filter(explode(',', (string)$this->request->getData('seen')));
        $meetId = (int)$this->request->getData('meet_id');
        $files = new MeetFiles();
        $pending = new PendingEventsFiles($this->request->getSession());
        $locales = $this->viewBuilder()->getVar('configuredLocales') ?? ['en'];
        foreach ($package['files'] as $item) {
            $sha = hash('sha256', $item['bytes']);
            $earlier = $meetId > 0 ? $files->duplicateOf($meetId, $sha) : null;
            if (in_array($sha, $seen, true) || $earlier !== null) {
                $body['duplicates'][] = $earlier !== null
                    ? __('{0} is not taken: the meet was given it before, as {1}.', $item['name'], $earlier->name)
                    : __('{0} is not taken: it is a file already chosen here.', $item['name']);
                continue;
            }
            $seen[] = $sha;
            $body['hashes'][] = $sha;
            if ($item['kind'] === MeetFilesTable::DOCUMENT) {
                $extension = strtolower(pathinfo($item['name'], PATHINFO_EXTENSION));
                $stored = $this->storePackageDocument($item['name'], $extension, $item['bytes']);
                if ($stored !== null) {
                    $body['docs'][] = [
                        'dir' => $stored[0], 'file' => $stored[1], 'name' => $item['name'], 'sha256' => $sha,
                    ];
                }
                continue;
            }
            $token = $pending->put($item['name'], $item['bytes']);
            $file = $pending->read($token);
            if ($file === null) {
                $pending->forget($token);
                continue;
            }
            $proposal = (new MeetDetailsFromFile())->proposal($file);
            $body['events'][] = [
                'token' => $token,
                'name' => $item['name'],
                'sha256' => $sha,
                'fields' => MeetDetailsFromFile::wizardFields($proposal, $locales),
                'summary' => $this->packageSummary($proposal),
            ];
        }
        // The first of each, as the page has always read them.
        if ($body['docs'] !== []) {
            ['dir' => $body['dir'], 'file' => $body['file']] = $body['docs'][0];
        }
        if ($body['events'] !== []) {
            $first = $body['events'][0];
            $body['token'] = $first['token'];
            $body['fields'] = $first['fields'];
            $body['summary'] = $first['summary'];
        }

        return $json($body);
    }

    /**
     * The meet document's proposals for a step, for the panel above it; null when there are none.
     *
     * @param array<string, mixed> $wizardData
     * @return array<string, mixed>|null
     */
    private function documentProposals(array $wizardData, int $step): ?array
    {
        if (
            $this->documentReading($wizardData) === null
            || !in_array($step, MeetDocumentProposals::STEPS, true)
            || isset($wizardData['ai']['done'][$step])
        ) {
            return null;
        }
        $panel = (new MeetDocumentProposals($wizardData['ai']['reading']))->panel($step, $wizardData);
        if ($panel['items'] === [] && $panel['warnings'] === []) {
            return null;
        }

        return $panel + [
            'document' => (string)($wizardData['ai']['document'] ?? ''),
            'scanned' => !empty($wizardData['ai']['scanned']),
        ];
    }

    /**
     * The meet document's reading, while step 1 still holds that document. The wizard's session
     * outlives a meet left unfinished, so a reading must not follow its document out of the form.
     *
     * @param array<string, mixed> $wizardData
     * @return array<string, mixed>|null
     */
    private function documentReading(array $wizardData): ?array
    {
        $ai = (array)($wizardData['ai'] ?? []);
        $s1 = (array)($wizardData['step1'] ?? []);
        if (!isset($ai['reading'], $ai['dir']) || ($s1['_pkg_dir'] ?? null) !== $ai['dir']) {
            return null;
        }

        return (array)$ai['reading'];
    }

    /**
     * AJAX: have a model read the meet document step 1 holds (Docs/ai-assistance.md, section 6).
     *
     * Called by the page once the document is stored, by the package or its own upload. The
     * reading is kept with the wizard (`MeetWizard.ai`) for the later steps' proposals; step 1's
     * values come back for the page to fill blanks with, and offer where a field says otherwise,
     * the events file's values winning.
     *
     * Returns JSON: {ai: off|ok|unavailable, fields, quotes, notes, steps, scanned, dropped, error}.
     * POST /admin/meet/meets/wizard-read-document
     */
    public function wizardReadDocument(): Response
    {
        $this->request->allowMethod('post');
        $this->autoRender = false;
        $json = fn(array $body): Response => $this->response->withType('application/json')
            ->withStringBody((string)json_encode($body, JSON_UNESCAPED_UNICODE));

        $client = AiClient::fromSettings();
        if (!$client->isEnabled('extraction')) {
            return $json(['ai' => 'off']);
        }
        // From the edit wizard, the meet's own document counts as this page's, and the reading is
        // kept with that meet's copy of the wizard.
        $meetId = (int)$this->request->getData('meet_id');
        $currentDir = null;
        $sessionKey = 'MeetWizard';
        if ($meetId > 0) {
            $currentDir = (string)$this->fetchTable('Meets')->get($meetId)->get('meet_package_dir');
            $sessionKey = 'MeetWizardEdit.' . $meetId;
        }
        [$file, $dir] = $this->packageFromWizard([
            '_pkg_dir' => (string)$this->request->getData('dir'),
            '_pkg_file' => (string)$this->request->getData('file'),
        ], $currentDir);
        if ($file === null || $dir === null) {
            return $json(['ai' => 'unavailable', 'error' => __('That document is not one this page uploaded.')]);
        }
        $identity = $this->request->getAttribute('identity');
        $userId = $identity !== null ? (string)$identity->get('id') : null;
        if (RequestThrottle::forAi()->hit($this->request, $userId)) {
            return $json([
                'ai' => 'unavailable',
                'error' => __('Too many requests to the model in a short time. Wait a few minutes, then try again.'),
            ]);
        }

        $path = WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $dir . DS . $file;
        $task = new MeetDocumentExtraction($client);
        try {
            $document = MeetDocumentText::read($path);
            $pages = $document['scanned'] ? MeetDocumentText::pageImages($path) : [];
        } catch (RuntimeException $e) {
            return $json(['ai' => 'unavailable', 'error' => $e->getMessage()]);
        }
        $failed = $document['scanned']
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            ? __('The document is a scan, and the model could not read it. It needs a connection whose model reads images.')
            : __('The model did not read the document. Fill in the steps as usual, or try again later.');
        try {
            $text = $document['text'];
            if ($document['scanned']) {
                $text = $task->transcribe($pages, $userId);
                if (mb_strlen($text) < 200) {
                    return $json(['ai' => 'unavailable', 'error' => $failed]);
                }
            }
            $reading = $task->read($text, $userId);
        } catch (AiUnavailableException) {
            return $json(['ai' => 'unavailable', 'error' => $failed]);
        }

        $session = $this->request->getSession();
        $wizardData = (array)($session->read($sessionKey) ?? []);
        $wizardData['ai'] = [
            'document' => $file,
            'dir' => $dir,
            'scanned' => $document['scanned'],
            'reading' => $reading,
            'done' => [],
        ];
        $session->write($sessionKey, $wizardData);

        $locales = $this->viewBuilder()->getVar('configuredLocales') ?? ['en'];
        $step1 = (new MeetDocumentProposals($reading))->step1($locales);
        $steps = [];
        foreach (['sessions' => 2, 'events' => 3, 'limits' => 4, 'fees' => 7] as $part => $step) {
            if ($reading[$part] !== []) {
                $steps[] = $step;
            }
        }

        return $json([
            'ai' => 'ok',
            'fields' => $step1['fields'],
            'quotes' => $step1['quotes'],
            'notes' => array_merge(
                $step1['notes'],
                array_map(fn(array $n): string => $n['text'] . ' (“' . $n['quote'] . '”)', $reading['notes']),
            ),
            'steps' => $steps,
            'scanned' => $document['scanned'],
            'dropped' => $reading['dropped'],
        ]);
    }

    /**
     * What the file brings that step 1 has no field for, in sentences for the page.
     *
     * @param array<string, mixed> $proposal MeetDetailsFromFile::proposal()
     * @return array{events: string, place: string|null, deadline: string|null, limits: list<string>}
     */
    private function packageSummary(array $proposal): array
    {
        $limits = array_map(
            fn(array $rule): string => (string)$rule['description'],
            MeetDetailsFromFile::wizardRules($proposal),
        );

        return [
            'events' => __n(
                '{0} events in one session. They are created from the file when the meet is saved.',
                '{0} events in {1} sessions. They are created from the file when the meet is saved.',
                $proposal['sessions'],
                $proposal['events'],
                $proposal['sessions'],
            ),
            'place' => $proposal['placeId'] === null && $proposal['facility'] !== ''
                ? __(
                    'The file’s pool, {0} ({1}), is not one of the club’s places yet. Choose it, or add it with +.',
                    $proposal['facility'],
                    $proposal['address'] ?: '—',
                )
                : null,
            'deadline' => $proposal['deadline'] !== null
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                ? __('The deadline is the host’s, as it was when the file was made. Check the meet’s page, and leave the club time to send its entries.')
                : null,
            'limits' => $limits,
        ];
    }

    /**
     * The step 1 data's events file, if the wizard read one and another club hosts the meet.
     *
     * Whether the club enters its swimmers or each swimmer enters with the host, the host's file is
     * the meet's program, so its sessions and events are the meet's either way.
     *
     * @param array<string, mixed> $wizardData
     * @return array{meet: array<string, mixed>, events: list<array<string, mixed>>, format: string}|null
     */
    private function wizardEventsFile(array $wizardData): ?array
    {
        $s1 = $wizardData['step1'] ?? [];
        $hostedElsewhere = (string)($s1['is_externally_hosted'] ?? '0') === '1';
        $token = (string)($s1['_events_token'] ?? '');
        if (!$hostedElsewhere || $token === '') {
            return null;
        }

        return (new PendingEventsFiles($this->request->getSession()))->read($token);
    }

    /**
     * After a wizard has saved the meet: its events from the host's file, if one was read; then
     * Entry Files, if the file still says something the meet does not, or null to go on as usual.
     *
     * @param array<string, mixed> $wizardData
     */
    private function eventsFromWizardFile(EntityInterface $saved, array $wizardData): ?Response
    {
        $file = $this->wizardEventsFile($wizardData);
        if ($file === null) {
            return null;
        }
        $token = (string)$wizardData['step1']['_events_token'];
        $pending = new PendingEventsFiles($this->request->getSession());
        $meet = $this->fetchTable('Meets')->get($saved->get('id'));
        assert($meet instanceof Meet);
        $details = new MeetDetailsFromFile();
        if (!MeetMatches::datesFit($meet, $details->proposal($file))) {
            // A file for other dates is another meet's: its events are not this one's to take.
            $pending->forget($token);
            $this->Flash->warning(
                __('The host’s file is for other dates than this meet’s, so its events were not read in.'),
            );

            return null;
        }

        $summary = MeetEventsImport::summary($file, (new MeetEventsImport($meet))->apply($file));
        $this->Flash->success($summary['done']);
        foreach ($summary['warnings'] as $warning) {
            $this->Flash->warning($warning);
        }

        // Entry Files is where the club sends its entries; a meet each swimmer enters themselves has
        // none, and the file's limits and fees are the host's business with each swimmer.
        if (
            !$meet->has_club_registration
            || $details->differences($this->fetchTable('Meets')->get($meet->id), $details->proposal($file)) === []
        ) {
            $pending->forget($token);

            return null;
        }
        $pending->compareLater((int)$meet->id, $token);

        return $this->redirect(['controller' => 'EntryFiles', 'action' => 'index', $meet->id]);
    }

    /**
     * Store a meet document where the wizard's documents live, as [dir, file]; null if it cannot be.
     *
     * @return array{0: string, 1: string}|null
     */
    private function storePackageDocument(string $original, string $extension, string $bytes): ?array
    {
        $stored = MeetPackage::storeDocument($original, $extension, $bytes);
        if ($stored === null) {
            return null;
        }
        [$uuid] = $stored;
        // Only folders uploaded in this session (or the meet's own) are taken at save, see packageFromWizard().
        $session = $this->request->getSession();
        $uploaded = (array)$session->read('MeetPackageUploads');
        $uploaded[] = $uuid;
        $session->write('MeetPackageUploads', array_slice($uploaded, -20));
        // The name it was uploaded under, for the meet's list of files (MeetFiles::adopt()).
        $names = array_slice((array)$session->read('MeetPackageNames'), -20, null, true);
        $names[$uuid] = $original;
        $session->write('MeetPackageNames', $names);

        return $stored;
    }

    /**
     * AJAX: upload a meet package file (PDF / document) and save it to the
     * Proffer directory structure: webroot/files/meets/meet_package_file/{uuid}/{filename}
     *
     * Returns JSON: {dir, file} on success, {error} on failure.
     * POST /admin/meet/meets/wizard-upload-package
     */
    public function wizardUploadPackage(): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $this->autoRender = false;

        /** @var \Psr\Http\Message\UploadedFileInterface|null $uploadedFile */
        $uploadedFile = $this->request->getUploadedFiles()['meet_package_file'] ?? null;

        if (!$uploadedFile || $uploadedFile->getError() !== UPLOAD_ERR_OK) {
            return $this->response
                ->withType('application/json')
                ->withStringBody(json_encode(['error' => __('No file uploaded or upload error.')]));
        }

        // What it is comes from its first bytes, and the name keeps only the client's stem: meet
        // documents are public under webroot, where a `.php` would have run and an `.html` would have
        // carried script onto this site's origin. Letters stay letters (`/u`), so `compétition`
        // keeps its accent.
        $original = (string)($uploadedFile->getClientFilename() ?? 'package');
        $extension = self::packageExtension($uploadedFile, $original);
        if ($extension === null) {
            return $this->response
                ->withType('application/json')
                ->withStringBody(json_encode(['error' => __('Only PDF, Word and Excel files can be attached.')]));
        }
        $stem = preg_replace('/[^\p{L}\p{N}\-_]+/u', '_', pathinfo($original, PATHINFO_FILENAME)) ?: 'package';
        $safeName = mb_substr($stem, 0, 120) . '.' . $extension;

        // Proffer path: {root}/meets/meet_package_file/{uuid}/{filename}
        $uuid    = \Cake\Utility\Text::uuid();
        $destDir = WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $uuid;

        if (!is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }

        try {
            $uploadedFile->moveTo($destDir . DS . $safeName);
        } catch (\Exception $e) {
            return $this->response
                ->withType('application/json')
                ->withStringBody(json_encode(['error' => __('Could not save the uploaded file.')]));
        }

        // The wizard hands the folder back through a hidden field; only the ones uploaded in this
        // session (or the meet's own) are taken from it at save, see packageFromWizard().
        $session = $this->request->getSession();
        $uploaded = (array)$session->read('MeetPackageUploads');
        $uploaded[] = $uuid;
        $session->write('MeetPackageUploads', array_slice($uploaded, -20));

        return $this->response
            ->withType('application/json')
            ->withStringBody(json_encode(['dir' => $uuid, 'file' => $safeName]));
    }

    /**
     * The extension to store an uploaded meet document under, or null if it is not one: the name
     * must say one of the allowed types and the bytes must agree with it.
     */
    private static function packageExtension(UploadedFileInterface $file, string $name): ?string
    {
        $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        $signature = self::PACKAGE_SIGNATURES[$extension] ?? null;
        if ($signature === null) {
            return null;
        }
        $stream = $file->getStream();
        $stream->rewind();
        $head = $stream->read(strlen($signature));
        $stream->rewind();

        return $head === $signature ? $extension : null;
    }

    /**
     * The meet document the wizard's step 1 names, as [file, dir], or [null, null].
     *
     * Both values travel through hidden fields, and the folder is the one Proffer empties when the
     * meet is deleted: taken as posted, `../../../media` emptied the site's images and another
     * meet's folder took that meet's document with it. So the folder must be one this session
     * uploaded, or the one the meet already has, and the file must be in it.
     *
     * @param array<string, mixed> $s1 Step 1 of the wizard.
     * @param string|null $currentDir The meet's stored folder, when editing.
     * @return array{0: ?string, 1: ?string}
     */
    private function packageFromWizard(array $s1, ?string $currentDir = null): array
    {
        $dir = (string)($s1['_pkg_dir'] ?? '');
        $file = (string)($s1['_pkg_file'] ?? '');

        return $this->wizardDocument($dir, $file, $currentDir) ? [$file, $dir] : [null, null];
    }

    /**
     * Whether a document the page names is one it may: uploaded in this session (or the meet's
     * own folder), and on disk where documents live.
     */
    private function wizardDocument(string $dir, string $file, ?string $currentDir = null): bool
    {
        if ($dir === '' || $file === '') {
            return false;
        }
        $ours = $dir === $currentDir
            || in_array($dir, (array)$this->request->getSession()->read('MeetPackageUploads'), true);

        return $ours
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $dir) === 1
            && $file === basename($file)
            && isset(self::PACKAGE_SIGNATURES[strtolower(pathinfo($file, PATHINFO_EXTENSION))])
            && is_file(WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $dir . DS . $file);
    }

    /**
     * After a wizard has saved the meet: every host's file step 1 took, kept with the meet
     * (MeetFiles). Its documents; its events files, the first of which eventsFromWizardFile()
     * reads in as before, and each further one (another day's, say) read in here.
     *
     * @param array<string, mixed> $wizardData
     */
    private function filesFromWizard(int $meetId, array $wizardData): void
    {
        $s1 = (array)($wizardData['step1'] ?? []);
        $files = new MeetFiles();
        $outcomes = [];
        $documents = [[(string)($s1['_pkg_dir'] ?? ''), (string)($s1['_pkg_file'] ?? '')]];
        foreach (array_filter(explode('|', (string)($s1['_extra_docs'] ?? ''))) as $pair) {
            $documents[] = explode('/', $pair, 2) + [1 => ''];
        }
        $meet = $this->fetchTable('Meets')->get($meetId);
        assert($meet instanceof Meet);
        $names = (array)$this->request->getSession()->read('MeetPackageNames');
        foreach ($documents as [$dir, $file]) {
            if ($this->wizardDocument($dir, $file, $meet->meet_package_dir)) {
                $name = (string)($names[$dir] ?? $file);
                $outcomes[] = [$name, $files->adopt($meetId, $dir, $file, $name)];
            }
        }

        $hostedElsewhere = (string)($s1['is_externally_hosted'] ?? '0') === '1';
        $pending = new PendingEventsFiles($this->request->getSession());
        $main = (string)($s1['_events_token'] ?? '');
        $more = array_values(array_filter(explode(',', (string)($s1['_events_more'] ?? ''))));
        foreach ($hostedElsewhere ? array_merge([$main], $more) : [] as $token) {
            $bytes = $pending->bytes($token);
            if ($bytes === null) {
                continue;
            }
            $isMain = $token === $main;
            $read = null;
            if (!$isMain) {
                $read = $pending->read($token);
                $pending->forget($token);
                if ($read === null || !MeetMatches::datesFit($meet, (new MeetDetailsFromFile())->proposal($read))) {
                    // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                    $this->Flash->warning(__('{0} is for other dates than this meet’s, so its events were not read in.', $bytes['name']));
                    continue;
                }
            }
            $outcome = $files->add($meetId, MeetFilesTable::EVENTS, $bytes['name'], $bytes['bytes']);
            $outcomes[] = [$bytes['name'], $outcome];
            if ($read !== null && $outcome['file'] !== null) {
                $summary = MeetEventsImport::summary($read, (new MeetEventsImport($meet))->apply($read));
                $this->Flash->success(__('{0}: {1}', $bytes['name'], $summary['done']));
                foreach ($summary['warnings'] as $warning) {
                    $this->Flash->warning($warning);
                }
            }
        }
        $files->syncDocument($meetId);

        foreach ($outcomes as [$name, $outcome]) {
            if ($outcome['duplicate'] !== null) {
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                $this->Flash->warning(__('{0} is not taken: the meet was given it before, as {1}.', $name, $outcome['duplicate']->name));
            } elseif ($outcome['suggests'] !== null) {
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                $this->Flash->warning(__('{0} looks like a new version of {1}. Say whether it replaces it in the meet’s files, on Entry Files or the first step of the meet’s editor: both are kept until you do.', $name, $outcome['suggests']->name));
            }
        }
    }

    /**
     * Load an existing meet and all its wizard-relevant associations into
     * the same array structure that the wizard session uses.
     */

    /**
     * Upsert the meet's StoreGroupOrder from step 6 wizard data, NON-DESTRUCTIVELY.
     *
     * One group order per meet; one catalog item per variant of each selected
     * product. The order is reused (not deleted + recreated) so member purchase
     * history — including cancelled/refunded user items — survives a wizard
     * re-save. Catalog items are reconciled, and an offered variant is only
     * removed when nobody has ordered it.
     */
    private function _saveGroupOrder(int $meetId, array $s6, string $userId): void
    {
        $productIds = array_filter($s6['group_product_ids'] ?? []);
        $deadline   = trim($s6['deadline'] ?? '');

        $groupOrdersTable = $this->fetchTable('StoreGroupOrders');
        $itemsTable       = $this->fetchTable('StoreGroupOrderItems');
        $variantsTable    = $this->fetchTable('StoreProductVariants');
        $userItemsTable   = $this->fetchTable('StoreGroupOrderUserItems');

        $existing = $groupOrdersTable->find()->where(['meet_id' => $meetId])->first();

        if (empty($productIds)) {
            // No products configured. Only remove the order if nobody has ordered
            // from it; otherwise keep it to preserve the purchase history.
            if ($existing && !$userItemsTable->exists(['store_group_order_id' => $existing->id])) {
                $groupOrdersTable->delete($existing);
            }
            return;
        }

        $groupOrder = $existing ?? $groupOrdersTable->newEntity([
            'id'                    => \Cake\Utility\Text::uuid(),
            'meet_id'               => $meetId,
            'store_order_status_id' => $this->fetchTable('StoreOrderStatuses')->idForCode('pending'),
        ]);
        $groupOrder->set('deadline', $deadline !== '' ? $deadline : null);
        if ($groupOrder->isNew()) {
            $groupOrder->set('created_by', $userId, ['guard' => false]);
        }
        $groupOrder->set('modified_by', $userId, ['guard' => false]);
        if (!$groupOrdersTable->save($groupOrder)) {
            return;
        }

        // Desired catalog variants from the selected products.
        $desired = [];
        foreach ($productIds as $productId) {
            foreach ($variantsTable->find()->where(['store_product_id' => (int)$productId])->all() as $variant) {
                $desired[(int)$variant->id] = true;
            }
        }
        // Current catalog items for this order.
        $current = [];
        foreach ($itemsTable->find()->where(['store_group_order_id' => $groupOrder->id])->all() as $it) {
            $current[(int)$it->store_product_variant_id] = $it;
        }
        // Add newly-offered variants.
        foreach (array_keys($desired) as $vid) {
            if (!isset($current[$vid])) {
                $itemsTable->save($itemsTable->newEntity([
                    'store_group_order_id'     => $groupOrder->id,
                    'store_product_variant_id' => $vid,
                ]));
            }
        }
        // Remove variants no longer offered — but only if nobody has ordered them.
        foreach ($current as $vid => $itemEntity) {
            if (isset($desired[$vid])) {
                continue;
            }
            $ordered = $userItemsTable->exists([
                'store_group_order_id'     => $groupOrder->id,
                'store_product_variant_id' => $vid,
            ]);
            if (!$ordered) {
                $itemsTable->delete($itemEntity);
            }
        }
    }

    /**
     * What the meet is now, as one string: the meet's own stamp, and every session and event with
     * theirs. The edit wizard keeps the one it opened with, and a copy whose fingerprint no longer
     * matches is out of date (see editWizard()).
     *
     * Ids as well as stamps, so an event added or deleted shows even within the same second.
     */
    private function _meetFingerprint(int $meetId): string
    {
        $meet = $this->fetchTable('Meets')->find()
            ->select(['Meets.id', 'Meets.modified'])
            ->where(['Meets.id' => $meetId])
            ->firstOrFail();
        $sessions = $this->fetchTable('MeetSessions')->unhydratedFind()
            ->select(['MeetSessions.id', 'MeetSessions.modified'])
            ->where(['MeetSessions.meet_id' => $meetId])
            ->orderBy(['MeetSessions.id' => 'ASC'])
            ->all()
            ->toList();
        $sessionIds = array_column($sessions, 'id');
        $events = $sessionIds === [] ? [] : $this->fetchTable('MeetSessionEvents')->unhydratedFind()
            ->select(['MeetSessionEvents.id', 'MeetSessionEvents.modified'])
            ->where(['MeetSessionEvents.meet_session_id IN' => $sessionIds])
            ->orderBy(['MeetSessionEvents.id' => 'ASC'])
            ->all()
            ->toList();

        return sha1((string)json_encode([$meet->get('modified'), $sessions, $events]));
    }

    private function _loadMeetIntoWizard(int $meetId): array
    {
        $meet = $this->fetchTable('Meets')
            ->find('translations')
            ->where(['Meets.id' => $meetId])
            ->contain([
                'MeetSessions' => fn($q) => $q
                    ->find('translations')
                    ->contain([
                        'MeetSessionEvents' => fn($q2) => $q2->orderBy([
                            'MeetSessionEvents.display_order' => 'ASC',
                            'MeetSessionEvents.event_number' => 'ASC',
                            'MeetSessionEvents.event_letter' => 'ASC',
                        ]),
                        'MeetSessionRoleRequirements',
                        'MeetEventCombos' => fn($q2) => $q2
                            ->find('translations')
                            ->contain(['MeetEventComboItems' => ['MeetSessionEvents']]),
                    ]),
                'MeetRuleGroups' => ['MeetRuleItems'],
                'MeetFees',
                'StoreProducts',
                'Places' => ['Locations'],
            ])
            ->firstOrFail();

        // ── Step 1: Basic meet info ───────────────────────────────────────────
        $allTrans = $meet->get('_translations') ?? [];
        $translations = [];
        foreach ($allTrans as $locale => $t) {
            $translations[$locale] = [
                'name'        => $t->name        ?? '',
                'description' => $t->description ?? '',
                'url'         => $t->url         ?? '',
            ];
        }

        // Base swimmer fee: load from meet_fees record with fee_type = 'base'
        $baseFeeRecord = null;
        foreach ($meet->meet_fees as $mf) {
            if ($mf->fee_type === 'base') {
                $baseFeeRecord = $mf;
                break;
            }
        }

        $step1 = [
            '_translations'                => $translations,
            'start_datetime'               => $meet->start_datetime               ? $meet->start_datetime->format('Y-m-d H:i:s')               : '',
            'end_datetime'                 => $meet->end_datetime                 ? $meet->end_datetime->format('Y-m-d H:i:s')                 : '',
            'registration_deadline'        => $meet->registration_deadline        ? $meet->registration_deadline->format('Y-m-d H:i:s')        : '',
            'registration_change_deadline' => $meet->registration_change_deadline ? $meet->registration_change_deadline->format('Y-m-d H:i:s') : '',
            'manager_name'                 => $meet->manager_name  ?? '',
            'manager_email'                => $meet->manager_email ?? '',
            'age_rule'                     => $meet->age_rule      ?? 'age_on_dec31',
            'age_rule_date'                => $meet->age_rule_date ? $meet->age_rule_date->format('Y-m-d') : '',
            'place_id'                  => $meet->place_id ?? '',
            '_place_name'               => $meet->place ? ($meet->place->name ?? '') : '',
            'swim_course_id'               => $meet->swim_course_id ?? '',
            'is_externally_hosted'         => $meet->is_externally_hosted ? '1' : '0',
            'has_club_registration'        => $meet->has_club_registration ? '1' : '0',
            'base_swimmer_fee'             => $baseFeeRecord ? (string)$baseFeeRecord->amount : '',
            'is_published'                 => $meet->is_published ? '1' : '0',
            'place_type_id'             => $meet->place_type_id ?? '',
            '_pkg_file'                    => $meet->meet_package_file ?? '',
            '_pkg_dir'                     => $meet->meet_package_dir  ?? '',
        ];

        // ── Step 2: Sessions ─────────────────────────────────────────────────
        $sessions = [];
        foreach ($meet->meet_sessions as $idx => $s) {
            $sTrans = $s->get('_translations') ?? [];
            $sessionTrans = [];
            foreach ($sTrans as $locale => $t) {
                $sessionTrans[$locale] = [
                    'name'        => $t->name        ?? '',
                    'event_notes' => $t->event_notes ?? '',
                ];
            }
            $sessions[$idx] = [
                '_db_id'              => $s->id,
                '_translations'       => $sessionTrans,
                'swim_course_id'      => $s->swim_course_id ?? 1,
                'date'                => $s->date       ? $s->date->format('Y-m-d') : '',
                'start_time'          => $s->start_time ? $s->start_time->format('H:i') : '',
                'end_time'            => $s->end_time   ? $s->end_time->format('H:i') : '',
                'warm_up_start_time'  => $s->warm_up_start_time ? $s->warm_up_start_time->format('H:i') : '',
                'warm_up_end_time'    => $s->warm_up_end_time   ? $s->warm_up_end_time->format('H:i')   : '',
                'place_id'         => $s->place_id         ?? '',
                'place_hourly_cost' => $s->place_hourly_cost ?? '',
                'lanes'               => $s->lanes ?? '[]',
            ];
        }
        $step2 = ['sessions' => $sessions];

        // ── Step 3: Assignments, pauses, event notes, combos ─────────────────
        $assignments  = [];
        $pauses       = [];
        $eventNotes   = [];
        $combos       = [];
        $pauseCounter = 0;
        $comboCounter = 0;

        foreach ($meet->meet_sessions as $idx => $s) {
            // Assignments
            foreach ($s->meet_session_events as $mse) {
                $key = $idx . '_' . $mse->swim_event_id;
                $assignments[$key] = [
                    'session_index' => (string)$idx,
                    'swim_event_id' => (string)$mse->swim_event_id,
                    'event_number'  => (string)($mse->event_number ?? ''),
                    'is_open'       => !empty($mse->is_open) ? '1' : '',
                    'sort_order'    => (string)($mse->display_order ?? $mse->event_number ?? 0),
                ];
            }

            // Pauses (stored as JSON in the session column)
            $pauseData = json_decode($s->pauses ?? '[]', true) ?? [];
            foreach ($pauseData as $p) {
                $pKey = $idx . '_p' . $pauseCounter;
                $pauses[$pKey] = [
                    'session_index'    => (string)$idx,
                    'sort_order'       => (string)($p['sort_order'] ?? 0),
                    'duration_minutes' => (string)($p['duration_minutes'] ?? 5),
                ];
                $pauseCounter++;
            }

            // Event notes from session translations
            $sTrans = $s->get('_translations') ?? [];
            foreach ($sTrans as $locale => $t) {
                if (!empty($t->event_notes)) {
                    $eventNotes[$idx][$locale] = $t->event_notes;
                }
            }

            // Combos
            foreach ($s->meet_event_combos as $combo) {
                $ci        = $comboCounter++;
                $cTrans    = $combo->get('_translations') ?? [];
                $comboTrans = [];
                foreach ($cTrans as $locale => $t) {
                    $comboTrans[$locale] = ['name' => $t->name ?? ''];
                }
                $swimEventIds = array_map(
                    fn($item) => $item->meet_session_event->swim_event_id ?? null,
                    $combo->meet_event_combo_items ?? []
                );
                $swimEventIds = array_filter($swimEventIds);

                $combos[$ci] = [
                    '_translations'  => $comboTrans,
                    'session_index'  => (string)$idx,
                    'fee'            => $combo->fee            ?? '',
                    'event_number'   => $combo->event_number   ?? '',
                    'swim_event_ids' => array_values($swimEventIds),
                ];
            }
        }

        $step3 = [
            'assignments' => $assignments,
            'pauses'      => $pauses,
            'event_notes' => $eventNotes,
            'combos'      => $combos,
        ];

        // ── Step 4: Registration rules ───────────────────────────────────────
        // Build a map of DB session ID → wizard session index
        $sessionDbIdToIdx = [];
        foreach ($meet->meet_sessions as $idx => $s) {
            $sessionDbIdToIdx[$s->id] = $idx;
        }

        $rules = [];
        foreach ($meet->meet_rule_groups as $rIdx => $group) {
            $items = [];
            foreach ($group->meet_rule_items as $item) {
                $items[] = [
                    'item_type' => $item->item_type,
                    'item_id'   => $item->item_id,
                ];
            }
            $rules[$rIdx] = [
                'rule_type'      => $group->rule_type      ?? '',
                'scope'          => $group->scope          ?? 'meet',
                'session_idx'    => $group->session_id ? ($sessionDbIdToIdx[$group->session_id] ?? null) : null,
                'logic'          => $group->logic          ?? 'OR',
                'event_category' => $group->event_category ?? null,
                'min_required'   => $group->min_required   ?? '',
                'max_allowed'    => $group->max_allowed    ?? '',
                'description'    => $group->description    ?? '',
                'items'          => $items,
            ];
        }
        $step4 = ['rules' => $rules];

        // ── Step 5: Volunteering + Tech Meeting ──────────────────────────────
        $requirements = [];
        $techMeeting  = [];
        foreach ($meet->meet_sessions as $idx => $s) {
            foreach ($s->meet_session_role_requirements as $req) {
                $requirements[$idx][$req->meet_role_id] = [
                    'enabled' => '1',
                    'count'   => (string)$req->required_count,
                ];
            }

            // Tech meeting data per session
            $tmTrans = [];
            $sTrans  = $s->get('_translations') ?? [];
            foreach ($sTrans as $locale => $t) {
                if (!empty($t->additional_instructions)) {
                    $tmTrans[$locale] = ['additional_instructions' => $t->additional_instructions];
                }
            }
            $techMeeting[$idx] = [
                'place_id'    => $s->tech_meeting_place_id ?? '',
                'datetime'       => $s->tech_meeting_datetime
                    ? $s->tech_meeting_datetime->format('Y-m-d H:i:s')
                    : '',
                '_translations'  => $tmTrans,
            ];
        }
        $step5 = ['requirements' => $requirements, 'tech_meeting' => $techMeeting];

        // ── Step 6: Store products + group order ─────────────────────────────
        // Regular products come from the meets_store_products join table
        $regularProductIds = array_map(fn($p) => $p->id, $meet->store_products ?? []);

        // Group order products: find distinct store_product_id values via join
        $groupOrder = $this->fetchTable('StoreGroupOrders')
            ->find()
            ->where(['meet_id' => $meetId])
            ->first();
        $groupProductIds = [];
        if ($groupOrder) {
            // Collect variant IDs for this group order, then map to product IDs
            $variantIds = $this->fetchTable('StoreGroupOrderItems')
                ->unhydratedFind()
                ->select(['store_product_variant_id'])
                ->where(['store_group_order_id' => $groupOrder->id])
                ->all()
                ->map(fn($r) => $r['store_product_variant_id'])
                ->toArray();

            if (!empty($variantIds)) {
                $groupProductIds = $this->fetchTable('StoreProductVariants')
                    ->unhydratedFind()
                    ->select(['store_product_id'])
                    ->where(['StoreProductVariants.id IN' => $variantIds])
                    ->all()
                    ->reduce(function (array $carry, array $row): array {
                        $pid = $row['store_product_id'];
                        if (!in_array($pid, $carry, true)) {
                            $carry[] = $pid;
                        }
                        return $carry;
                    }, []);
            }
        }
        $step6 = [
            'regular_product_ids' => $regularProductIds,
            'group_product_ids'   => $groupProductIds,
            'deadline'            => $groupOrder?->deadline?->format('Y-m-d\TH:i') ?? '',
        ];

        // ── Step 7: Financials ───────────────────────────────────────────────
        // Load additional fees (exclude 'base' — that lives in step1.base_swimmer_fee)
        $fees = [];
        foreach ($meet->meet_fees as $fee) {
            if ($fee->fee_type === 'base') {
                continue;
            }
            $fees[] = [
                'fee_type' => $fee->fee_type,
                'amount'   => $fee->amount,
                'label'    => $fee->label ?? '',
            ];
        }

        // Load per-session facility costs indexed by wizard session index
        $placeCosts = [];
        foreach ($meet->meet_sessions as $idx => $s) {
            if ($s->place_hourly_cost !== null) {
                $placeCosts[$idx] = (string)$s->place_hourly_cost;
            }
        }

        $step7 = [
            'fees'                  => $fees,
            'per_meet_sanction_fee' => $meet->per_meet_sanction_fee ?? '',
            'per_swimmer_fee'       => $meet->per_swimmer_fee       ?? '',
            'place_costs'        => $placeCosts,
        ];

        return compact('step1', 'step2', 'step3', 'step4', 'step5', 'step6', 'step7');
    }

    /**
     * Persist wizard edits to an existing meet.
     *
     * Strategy: replace all child records (sessions, fees, rules, products)
     * with the data from the wizard, then update the meet itself.
     */
    private function _updateMeetWizard(int $meetId, array $data, string $sessionKey): \Cake\Http\Response
    {
        $s1 = $data['step1'] ?? [];
        $s2 = $data['step2'] ?? [];
        $s3 = $data['step3'] ?? [];
        $s4 = $data['step4'] ?? [];
        $s5 = $data['step5'] ?? [];
        $s6 = $data['step6'] ?? [];
        $s7 = $data['step7'] ?? [];

        $userId = $this->request->getAttribute('identity')?->id ?? null;

        $meetsTable          = $this->fetchTable('Meets');
        $sessionsTable       = $this->fetchTable('MeetSessions');
        $sessionEventsTable  = $this->fetchTable('MeetSessionEvents');
        $feesTable           = $this->fetchTable('MeetFees');
        $ruleGroupsTable     = $this->fetchTable('MeetRuleGroups');
        $requirementsTable   = $this->fetchTable('MeetSessionRoleRequirements');

        $isExternal       = !empty($s1['is_externally_hosted']) && $s1['is_externally_hosted'] !== '0';
        $isClubReg        = !empty($s1['has_club_registration']) && $s1['has_club_registration'] !== '0';
        $needsSessionSteps = !$isExternal || $isClubReg;

        // Guard: facility_type_id is required; redirect to step 1 if missing.
        if (empty($s1['place_type_id'])) {
            $this->Flash->warning(__('Please select a meet type (Pool or Open Water) before saving.'));

            return $this->redirect('/admin/meet/meets/edit-wizard/' . $meetId . '/1');
        }

        // --- Update meet (Step 1) ---
        $meet = $meetsTable->find('translations')->where(['Meets.id' => $meetId])->firstOrFail();
        [$pkgFile, $pkgDir] = $this->packageFromWizard($s1, $meet->get('meet_package_dir'));
        $meet = $meetsTable->patchEntity($meet, [
            '_translations'                => $s1['_translations'] ?? [],
            'start_datetime'               => $s1['start_datetime']               ?: null,
            'end_datetime'                 => $s1['end_datetime']                 ?: null,
            'registration_deadline'        => $s1['registration_deadline']        ?: null,
            'registration_change_deadline' => $s1['registration_change_deadline'] ?: null,
            'manager_name'                 => $s1['manager_name']  ?: null,
            'manager_email'                => $s1['manager_email'] ?: null,
            'age_rule'                     => $s1['age_rule']      ?: 'age_on_dec31',
            'age_rule_date'                => $s1['age_rule_date'] ?: null,
            'place_id'                  => ($s1['place_id'] ?? null) ?: null,
            'swim_course_id'               => ($s1['swim_course_id'] ?? null) ?: null,
            'is_externally_hosted'         => $isExternal ? 1 : 0,
            'has_club_registration'        => !empty($s1['has_club_registration']) && $s1['has_club_registration'] !== '0' ? 1 : 0,
            'per_meet_sanction_fee'        => ($s7['per_meet_sanction_fee'] ?? null) ?: null,
            'per_swimmer_fee'              => ($s7['per_swimmer_fee']       ?? null) ?: null,
            'is_published'                 => !empty($s1['is_published']) ? 1 : 0,
            'place_type_id'             => ($s1['place_type_id'] ?? null) ?: null,
        ]);
        $meet->set('meet_package_file', $pkgFile);
        $meet->set('meet_package_dir', $pkgDir);
        $meet->modified_by = $userId;

        if (!$meetsTable->save($meet)) {
            $this->Flash->error(__('Could not update the meet. Please try again.'));
            return $this->redirect('/admin/meet/meets/edit-wizard/' . $meetId . '/1');
        }

        (new MeetFinanceService())->syncSanctionFeeExpense($meet, $userId);

        // Compute locks: skip destructive operations when data would be lost.
        $locks = $this->_computeLocks($meetId);

        // --- Clear existing child data, then selectively recreate ---
        // The ages each event is open to, and the letter of its age group, are not on the wizard's
        // screens: they come from the host's meet events file (Entry Files). Kept by event number
        // and swim event, so rebuilding the sessions below does not forget them. (A meet with two
        // age groups of one swim event in a session never gets here: see _eventsBeyondWizard().)
        $agesByEvent = [];
        $oldSessionIds = $locks['sessions'] ? [] : $sessionsTable->find()
            ->select(['MeetSessions.id'])->where(['MeetSessions.meet_id' => $meetId])->all()->extract('id')->toList();
        if ($oldSessionIds) {
            foreach (
                $sessionEventsTable->find()
                    ->select(['event_number', 'event_letter', 'swim_event_id', 'age_min', 'age_max'])
                    ->where([
                        'meet_session_id IN' => $oldSessionIds,
                        'OR' => ['age_min IS NOT' => null, 'age_max IS NOT' => null, 'event_letter IS NOT' => null],
                    ])
                    ->all() as $old
            ) {
                $key = $old->get('event_number') . ':' . $old->get('swim_event_id');
                $agesByEvent[$key] = [$old->get('age_min'), $old->get('age_max'), $old->get('event_letter')];
            }
        }
        $agesFor = function (array $a, mixed $swimEventId) use ($agesByEvent): array {
            return $agesByEvent[($a['event_number'] ?: '') . ':' . $swimEventId] ?? [null, null, null];
        };
        if (!$locks['sessions']) {
            // A meet each swimmer enters with its host has no session steps to rebuild its sessions
            // from: they are the host's file's (eventsFromWizardFile()), and are kept.
            if ($needsSessionSteps) {
            // 1. Role requirements (no ORM cascade from sessions)
            $existingSessionIds = $sessionsTable->find()
                ->select(['id'])
                ->where(['meet_id' => $meetId])
                ->all()
                ->extract('id')
                ->toArray();
            if (!empty($existingSessionIds)) {
                $requirementsTable->deleteAll(['meet_session_id IN' => $existingSessionIds]);
            }

            // 2. Sessions — ORM delete cascades to session events, combos, combo items
            $existingSessions = $sessionsTable->find()->where(['meet_id' => $meetId])->all();
            foreach ($existingSessions as $s) {
                $sessionsTable->delete($s);
            }
            } // end $needsSessionSteps

            // 3. Fees
            $feesTable->deleteAll(['meet_id' => $meetId]);

            // 4. Rule groups — ORM delete cascades to rule items
            $existingGroups = $ruleGroupsTable->find()->where(['meet_id' => $meetId])->all();
            foreach ($existingGroups as $g) {
                $ruleGroupsTable->delete($g);
            }
        }

        if (!$locks['store']) {
            // 5. Unlink regular store products (re-linked below from step 6). The
            // group order itself is NOT deleted here — _saveGroupOrder() upserts it
            // non-destructively so any purchase history (including cancelled/refunded
            // user items) is preserved rather than cascade-deleted on a re-save.
            $meetWithProducts = $meetsTable->find()->contain(['StoreProducts'])->where(['Meets.id' => $meetId])->first();
            if ($meetWithProducts && !empty($meetWithProducts->store_products)) {
                $meetsTable->StoreProducts->unlink($meetWithProducts, $meetWithProducts->store_products);
            }
        }

        // --- Recreate child data (Steps 2–6 where applicable) ---
        $sessionIds = [];
        if ($needsSessionSteps) {
            if (!$locks['sessions']) {
            $pausesBySession     = [];
            foreach ($s3['pauses'] ?? [] as $p) {
                $pIdx = $p['session_index'] ?? null;
                if ($pIdx !== null) {
                    $pausesBySession[$pIdx][] = [
                        'sort_order'       => (int)($p['sort_order'] ?? 0),
                        'duration_minutes' => (int)($p['duration_minutes'] ?? 0),
                    ];
                }
            }
            $eventNotesBySession = $s3['event_notes'] ?? [];

            foreach ($s2['sessions'] ?? [] as $idx => $sd) {
                $hasName = false;
                foreach ($sd['_translations'] ?? [] as $t) {
                    if (!empty($t['name'])) { $hasName = true; break; }
                }
                if (!$hasName && empty($sd['date'])) {
                    continue;
                }
                $sessionTranslations = $sd['_translations'] ?? [];
                foreach ($eventNotesBySession[$idx] ?? [] as $locale => $noteContent) {
                    $sessionTranslations[$locale]['event_notes'] = $noteContent;
                }
                $techData = $s5['tech_meeting'][$idx] ?? [];
                foreach ($techData['_translations'] ?? [] as $locale => $techTrans) {
                    if (!empty($techTrans['additional_instructions'])) {
                        $sessionTranslations[$locale]['additional_instructions'] = $techTrans['additional_instructions'];
                    }
                }
                $session = $sessionsTable->newEntity([
                    'meet_id'                  => $meetId,
                    '_translations'            => $sessionTranslations,
                    'swim_course_id'           => $sd['swim_course_id'] ?: 1,
                    'date'                     => $sd['date'] ?: null,
                    'start_time'               => $sd['start_time'] ?: null,
                    'end_time'                 => $sd['end_time'] ?: null,
                    'warm_up_start_time'       => $sd['warm_up_start_time'] ?: null,
                    'warm_up_end_time'         => $sd['warm_up_end_time'] ?: null,
                    'place_id'              => $sd['place_id'] ?: null,
                    'place_hourly_cost'     => $s7['place_costs'][$idx] ?? null,
                    'lanes'                    => $sd['lanes'] ?: null,
                    'pauses'                   => !empty($pausesBySession[$idx])
                        ? json_encode(array_values($pausesBySession[$idx]))
                        : null,
                    'tech_meeting_place_id' => ($techData['place_id'] ?? null) ?: null,
                    'tech_meeting_datetime'    => ($techData['datetime'] ?? null) ?: null,
                ]);
                $session->created_by  = $userId;
                $session->modified_by = $userId;
                if ($sessionsTable->save($session)) {
                    $sessionIds[$idx] = $session->id;
                }
            }

            $sessionEventIdMap = [];
            foreach ($s3['assignments'] ?? [] as $a) {
                $sessionIdx  = $a['session_index'] ?? null;
                $swimEventId = $a['swim_event_id'] ?? null;
                if (!$swimEventId || !isset($sessionIds[$sessionIdx])) continue;
                $se = $sessionEventsTable->newEntity([
                    'meet_session_id' => $sessionIds[$sessionIdx],
                    'swim_event_id'   => $swimEventId,
                    'event_number'  => $a['event_number'] ?: null,
                    'age_min'       => $agesFor($a, $swimEventId)[0],
                    'age_max'       => $agesFor($a, $swimEventId)[1],
                    'event_letter'  => $agesFor($a, $swimEventId)[2],
                    'is_open'       => !empty($a['is_open']) ? 1 : 0,
                    'display_order' => (int)($a['sort_order'] ?? 0),
                ]);
                $se->created_by  = $userId;
                $se->modified_by = $userId;
                if ($sessionEventsTable->save($se)) {
                    $sessionEventIdMap[$sessionIdx][$swimEventId] = $se->id;
                }
            }

            $combosTable     = $this->fetchTable('MeetEventCombos');
            $comboItemsTable = $this->fetchTable('MeetEventComboItems');
            foreach ($s3['combos'] ?? [] as $comboData) {
                $sessionIdx = $comboData['session_index'] ?? null;
                if (!isset($sessionIds[$sessionIdx])) continue;
                $hasName = false;
                foreach ($comboData['_translations'] ?? [] as $t) {
                    if (!empty($t['name'])) { $hasName = true; break; }
                }
                if (!$hasName) continue;
                $combo = $combosTable->newEntity([
                    '_translations'   => $comboData['_translations'] ?? [],
                    'meet_session_id' => $sessionIds[$sessionIdx],
                    'fee'             => $comboData['fee'] ?: null,
                    'event_number'    => $comboData['event_number'] ?: null,
                ]);
                $combo->created_by  = $userId;
                $combo->modified_by = $userId;
                if (!$combosTable->save($combo)) continue;
                foreach ($comboData['swim_event_ids'] ?? [] as $swimEventId) {
                    $mseId = $sessionEventIdMap[$sessionIdx][$swimEventId] ?? null;
                    if (!$mseId) continue;
                    $comboItemsTable->save($comboItemsTable->newEntity([
                        'combo_id'              => $combo->id,
                        'meet_session_event_id' => $mseId,
                    ]));
                }
            }

            $ruleItemsTable = $this->fetchTable('MeetRuleItems');
            foreach ($s4['rules'] ?? [] as $ruleData) {
                if (empty($ruleData['rule_type'])) continue;
                $scope      = $ruleData['scope'] ?? 'meet';
                $sessionIdx = isset($ruleData['session_idx']) ? (int)$ruleData['session_idx'] : null;
                $sessionId  = ($scope === 'session' && $sessionIdx !== null) ? ($sessionIds[$sessionIdx] ?? null) : null;
                $validCategories = ['all', 'individual', 'relay'];
                $category        = in_array($ruleData['event_category'] ?? '', $validCategories, true)
                    ? $ruleData['event_category']
                    : null;
                $group = $ruleGroupsTable->newEntity([
                    'meet_id'        => $meetId,
                    'session_id'     => $sessionId,
                    'rule_type'      => $ruleData['rule_type'],
                    'scope'          => $scope,
                    'logic'          => $ruleData['logic']        ?? 'OR',
                    'event_category' => $category,
                    'min_required'   => !empty($ruleData['min_required']) ? (int)$ruleData['min_required'] : null,
                    'max_allowed'    => !empty($ruleData['max_allowed'])  ? (int)$ruleData['max_allowed']  : null,
                    'description'    => $ruleData['description'] ?: null,
                ]);
                $group->created_by  = $userId;
                $group->modified_by = $userId;
                if (!$ruleGroupsTable->save($group)) continue;
                foreach ($ruleData['items'] ?? [] as $item) {
                    if (empty($item['item_type'])) continue;
                    $ruleItemsTable->save($ruleItemsTable->newEntity([
                        'meet_rule_group_id' => $group->id,
                        'item_type'          => $item['item_type'],
                        'item_id'            => isset($item['item_id']) ? (int)$item['item_id'] : null,
                    ]));
                }
            }

            // Step 5: Volunteering — internal meets only
            if (!$isExternal) {
                foreach ($s5['requirements'] ?? [] as $sessionIdx => $roleMap) {
                    if (!isset($sessionIds[$sessionIdx])) continue;
                    foreach ($roleMap as $roleId => $r) {
                        if (empty($r['enabled'])) continue;
                        $count = (int)($r['count'] ?? 1);
                        if ($count < 1) continue;
                        $requirementsTable->save($requirementsTable->newEntity([
                            'meet_session_id' => $sessionIds[$sessionIdx],
                            'meet_role_id'    => (int)$roleId,
                            'required_count'  => $count,
                        ]));
                    }
                }
            }

            } // end !$locks['sessions']

            // Store products and group orders — locked separately
            if (!$locks['store']) {
                // Reload meet with fresh store_products state for linking
                $meetForLink = $meetsTable->get($meetId);
                $regularIds  = array_filter($s6['regular_product_ids'] ?? []);
                if (!empty($regularIds)) {
                    $meetsTable->StoreProducts->link(
                        $meetForLink,
                        array_filter(
                            array_map(
                                fn($id) => $this->fetchTable('StoreProducts')->find()->where(['StoreProducts.id' => $id])->first(),
                                $regularIds
                            ),
                            fn($p) => $p !== null
                        )
                    );
                }
                $this->_saveGroupOrder($meetId, $s6, $userId);
            } // end !$locks['store']
        } // end $needsSessionSteps steps 2–6

        // --- Step 7: Fees (locked when registrations exist) ---
        if (!$locks['sessions']) {
            $baseFee = $s1['base_swimmer_fee'] ?? '';
            if ($baseFee !== '' && $baseFee !== null) {
                $fee = $feesTable->newEntity([
                    'meet_id'  => $meetId,
                    'fee_type' => 'base',
                    'amount'   => (float)$baseFee,
                    'label'    => null,
                ]);
                $fee->created_by  = $userId;
                $fee->modified_by = $userId;
                $feesTable->save($fee);
            }
            foreach ($s7['fees'] ?? [] as $feeData) {
                if (empty($feeData['fee_type'])) continue;
                $fee = $feesTable->newEntity([
                    'meet_id'  => $meetId,
                    'fee_type' => $feeData['fee_type'],
                    'amount'   => $feeData['amount'] ?? 0,
                    'label'    => $feeData['label'] ?: null,
                ]);
                $fee->created_by  = $userId;
                $fee->modified_by = $userId;
                $feesTable->save($fee);
            }
        } // end !$locks['sessions']

        $this->request->getSession()->delete($sessionKey);
        $this->Flash->success(__('The meet has been updated successfully.'));

        $this->filesFromWizard((int)$meetId, $data);

        return $this->eventsFromWizardFile($meet, $data) ?? $this->redirect(['action' => 'view', $meetId]);
    }

    // =========================================================================
    // Edit-wizard lock helpers
    // =========================================================================

    /**
     * Compute which wizard sections are locked due to existing data.
     *
     * 'sessions' — true when any swimmer registration exists (locks sessions,
     *              events, rules, and fees — anything impacting registrations).
     * 'store'    — true when any store group order exists (locks store product
     *              offerings and group orders).
     *
     * 'sessionsReason' — 'registrations', 'events_file' (see _eventsBeyondWizard()) or null.
     *
     * @return array{sessions: bool, sessionsReason: string|null, store: bool}
     */
    private function _computeLocks(int $meetId): array
    {
        $hasRegistrations = $this->fetchTable('MeetSwimmers')
            ->exists(['meet_id' => $meetId]);

        // Store is locked when there are active (non-cancelled, non-refunded) group order items,
        // or any registration still has active regular store selections.
        $groupOrder = $this->fetchTable('StoreGroupOrders')
            ->find()
            ->select(['id'])
            ->where(['meet_id' => $meetId])
            ->first();

        $hasActiveGroupItems = $groupOrder
            ? $this->fetchTable('StoreGroupOrderUserItems')
                ->exists(['store_group_order_id' => $groupOrder->id, 'status' => 'active'])
            : false;

        $hasActiveRegularItems = $this->fetchTable('StoreOrders')
            ->find()
            ->innerJoinWith('MeetSwimmerRegistrations.MeetSwimmers')
            ->where(['MeetSwimmers.meet_id' => $meetId])
            ->count() > 0;

        $beyondWizard = !$hasRegistrations && $this->_eventsBeyondWizard($meetId);

        return [
            'sessions' => $hasRegistrations || $beyondWizard,
            // Why sessions are locked, for the screens to say: members have registered, or the
            // events came from the host's file in a shape these screens cannot show.
            'sessionsReason' => $hasRegistrations ? 'registrations' : ($beyondWizard ? 'events_file' : null),
            'store'    => $hasActiveGroupItems || $hasActiveRegularItems,
        ];
    }

    /**
     * Whether the meet has events the wizard's event screen cannot hold.
     *
     * That screen keeps one event per swim event in each session, and saving rebuilds the sessions
     * from it. A meet read from the host's events file can have several -- the 25 fly for girls 8
     * and under (1A) and for girls 9-10 (1C) are one swim event in two age groups -- and a save
     * would keep one of them and lose the rest. Such a meet's events are changed by reading the
     * file again, on Entry Files.
     */
    private function _eventsBeyondWizard(int $meetId): bool
    {
        $sessionEvents = $this->fetchTable('MeetSessionEvents');
        $sessionIds = $this->fetchTable('MeetSessions')->find()
            ->select(['MeetSessions.id'])
            ->where(['MeetSessions.meet_id' => $meetId]);
        $query = $sessionEvents->find();

        return $query
            ->select(['meet_session_id', 'swim_event_id', 'n' => $query->func()->count('*')])
            ->where(['meet_session_id IN' => $sessionIds])
            ->groupBy(['meet_session_id', 'swim_event_id'])
            ->having(['n >' => 1])
            ->first() !== null;
    }

    // =========================================================================
    // Meet Management Hub
    // =========================================================================

    /**
     * Management hub: overview with registration and store stats.
     */
    public function manage(int $id): ?Response
    {
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['MeetSessions', 'PlaceTypes'])
            ->firstOrFail();
        // A meet another club hosts is run from its own page, which has what the manager would.
        if ($meet->get('is_externally_hosted')) {
            return $this->redirect(['action' => 'view', $id]);
        }

        $regTable = $this->fetchTable('MeetSwimmerRegistrations');

        $meetFilter = fn($q) => $q->where(['MeetSwimmers.meet_id' => $id]);
        $totalRegs     = $regTable->find()->matching('MeetSwimmers', $meetFilter)->count();
        $confirmedRegs = $regTable->find()->matching('MeetSwimmers', $meetFilter)->where(['MeetSwimmerRegistrations.registration_status' => 'confirmed'])->count();
        $paidRegs      = $regTable->find()->matching('MeetSwimmers', $meetFilter)->where(['MeetSwimmerRegistrations.payment_status' => 'paid'])->count();
        $pendingRegs   = $regTable->find()->matching('MeetSwimmers', $meetFilter)->where(['MeetSwimmerRegistrations.registration_status' => 'pending'])->count();

        $groupOrders = $this->fetchTable('StoreGroupOrders')
            ->find()
            ->contain(['StoreOrderStatuses'])
            ->where(['meet_id' => $id])
            ->all()->toList();

        $volunteerCount = $this->fetchTable('MeetVolunteers')
            ->find()->where(['meet_id' => $id])->count();

        $clubStats = $this->fetchTable('MeetSwimmers')
            ->unhydratedFind()
            ->select(fn(SelectQuery $q) => [
                'club_code',
                'club_name',
                'swimmer_count' => $q->func()->count('*'),
            ])
            ->where(['meet_id' => $id])
            ->groupBy(['club_code', 'club_name'])
            ->orderBy(['swimmer_count' => 'DESC', 'club_code' => 'ASC'])
            ->all()->toList();

        // Gender acronym map: gender_id → 'M'/'F'/'X'
        // SwimGenders translates `acronym` through TranslateBehavior, so read it
        // through the ORM rather than querying content_translations by hand.
        $genderMap = $this->fetchTable('SwimGenders')->find('translations')
            ->all()
            ->combine(
                'id',
                fn($gender) => ($gender->get('_translations')['en'] ?? null)?->acronym ?? $gender->acronym ?? ''
            )
            ->toArray();

        [$ageGenderStats, $genderTotals] = $this->_ageGenderBreakdown((int)$id);

        $this->set(compact(
            'meet',
            'totalRegs',
            'confirmedRegs',
            'paidRegs',
            'pendingRegs',
            'groupOrders',
            'volunteerCount',
            'clubStats',
            'genderMap',
            'ageGenderStats',
            'genderTotals',
        ));
        $this->set('title', __('Manage: {0}', hd($meet->name ?? '')));

        return null;
    }

    /**
     * Swimmers coming to a meet, by age group and gender, and by gender alone.
     *
     * Age is on 31 December of this year, the rule SwimAgeGroupsTable::idForDateOfBirth()
     * applies. A swimmer is counted in every group their age falls in -- groups are not meant
     * to overlap, and if they do, both say so -- and a swimmer with no date of birth, or
     * outside every group, in none.
     *
     * @return array{0: array<string, array<int|string, int>>, 1: array<int|string, int>}
     */
    private function _ageGenderBreakdown(int $meetId): array
    {
        $groups = $this->fetchTable('SwimAgeGroups')->find()
            ->orderBy(['SwimAgeGroups.min_age' => 'ASC'])
            ->all();
        $swimmers = $this->fetchTable('MeetSwimmers')->unhydratedFind()
            ->select(['date_of_birth', 'swim_gender_id'])
            ->where(['MeetSwimmers.meet_id' => $meetId, 'MeetSwimmers.date_of_birth IS NOT' => null])
            ->all();

        $refDate = new DateTimeImmutable(date('Y') . '-12-31');
        $ages = [];
        foreach ($swimmers as $swimmer) {
            // Whole years to the reference date, as TIMESTAMPDIFF(YEAR, …) counts them.
            $diff = (new DateTimeImmutable($swimmer['date_of_birth']->format('Y-m-d')))->diff($refDate);
            $ages[] = [$diff->invert ? -$diff->y : $diff->y, $swimmer['swim_gender_id']];
        }

        $ageGenderStats = [];
        foreach ($groups as $group) {
            $min = $group->get('min_age');
            $max = $group->get('max_age');
            $label = $min === null ? '' : ($max === null ? $min . '+' : $min . '-' . $max);
            $counts = [];
            foreach ($ages as [$age, $genderId]) {
                if ($age >= (int)$min && ($max === null || $age <= $max)) {
                    $counts[$genderId ?? ''] = ($counts[$genderId ?? ''] ?? 0) + 1;
                }
            }
            ksort($counts);
            foreach ($counts as $genderId => $n) {
                $ageGenderStats[$label][$genderId] = ($ageGenderStats[$label][$genderId] ?? 0) + $n;
            }
        }

        $genderTotals = [];
        foreach ($ageGenderStats as $counts) {
            foreach ($counts as $genderId => $n) {
                $genderTotals[$genderId] = ($genderTotals[$genderId] ?? 0) + $n;
            }
        }

        return [$ageGenderStats, $genderTotals];
    }

    /**
     * Registrations & payments status.
     */
    public function registrations(int $id): void
    {
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

        $registrations = $this->fetchTable('MeetSwimmerRegistrations')
            ->find()
            ->contain(['MeetSwimmers'])
            ->matching('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $id]))
            ->orderBy(['MeetSwimmers.last_name' => 'ASC', 'MeetSwimmers.first_name' => 'ASC'])
            ->all()->toList();

        // Count events per registration
        $regIds = array_map(fn($r) => $r->id, $registrations);
        $eventCounts = [];
        if (!empty($regIds)) {
            $counts = $this->fetchTable('MeetRegistrationEvents')
                ->unhydratedFind()
                ->select(fn(SelectQuery $q) => [
                    'meet_swimmer_registration_id',
                    'event_count' => $q->func()->count('*'),
                ])
                ->where(['meet_swimmer_registration_id IN' => $regIds])
                ->groupBy('meet_swimmer_registration_id')
                ->all()->toList();
            foreach ($counts as $row) {
                $eventCounts[$row['meet_swimmer_registration_id']] = $row['event_count'];
            }
        }

        // Stripe's cut on each registration, and on the meet as a whole. Card
        // payments never delivered their full face value and this screen was
        // reporting the gross as though they had.
        $paymentFees = [];
        $feeTotal    = 0.0;
        $feeUnknown  = 0;
        if (!empty($regIds)) {
            $rows = $this->fetchTable('PaymentItems')->unhydratedFind()
                ->innerJoinWith('Payments')
                ->where([
                    'PaymentItems.model'          => 'MeetSwimmerRegistrations',
                    'PaymentItems.foreign_key IN' => $regIds,
                    'Payments.direction'          => 'inbound',
                    'Payments.status'             => 'succeeded',
                ])
                ->select([
                    'reg' => 'PaymentItems.foreign_key',
                    'fee' => 'Payments.fee',
                ])
                ->all();

            foreach ($rows as $row) {
                if ($row['fee'] === null) {
                    $feeUnknown++;
                    continue;
                }
                $fee = (float)$row['fee'];
                $paymentFees[$row['reg']] = ($paymentFees[$row['reg']] ?? 0) + $fee;
                $feeTotal += $fee;
            }
        }
        $feeTotal = round($feeTotal, 2);

        $this->set(compact('meet', 'registrations', 'eventCounts', 'paymentFees', 'feeTotal', 'feeUnknown'));
        $this->set('title', __('Registrations: {0}', hd($meet->name ?? '')));
    }

    /**
     * A meet's own books.
     *
     * A hosted meet is a small business: it owes the governing body a sanction
     * fee and a fee per swimmer, rents a pool, buys medals, feeds its officials
     * -- and it takes entry money. Two of those figures are not typed in by
     * anyone. Entry money already sits in the payment ledger, and the
     * per-swimmer fee follows the headcount, so both are read rather than
     * entered. The rest are ordinary expense and revenue rows the meet owns.
     */
    public function finances(int $id): void
    {
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

        $finance = new MeetFinanceService();
        $summary = $finance->summary($meet);

        $expenses = $this->fetchTable('ClubExpenses')->find('translations')
            ->find('forOwner', model: \App\Service\MeetFinanceService::MODEL, foreignKey: (string)$meet->id)
            ->contain(['ClubExpenseTypes'])
            ->orderBy(['ClubExpenses.date' => 'DESC'])
            ->all();

        $revenues = $this->fetchTable('ClubRevenues')->find('translations')
            ->find('forOwner', model: \App\Service\MeetFinanceService::MODEL, foreignKey: (string)$meet->id)
            ->contain(['ClubRevenueTypes'])
            ->orderBy(['ClubRevenues.date' => 'DESC'])
            ->all();

        // The season these figures will be reported against, if any. A meet
        // falling between seasons keeps its own books and rolls up nowhere,
        // which is what makes an off-season one-off meet possible at all.
        $season = $meet->start_datetime === null ? null : $this->fetchTable('Seasons')->find()
            ->where([
                'Seasons.start_date <=' => $meet->start_datetime->format('Y-m-d'),
                'Seasons.end_date >='   => $meet->start_datetime->format('Y-m-d'),
            ])
            ->first();

        $lockState = (new \App\Service\FinancialLockService())->forMeet($meet);

        // The per-swimmer fee is owed to a body with a name; "Governing body" is what the schema
        // calls it. FB-0026.
        $govBodyName = GoverningBodyName::forSeasonOrClub(
            $season ? (int)$season->get('id') : null,
        );

        $this->set(compact('meet', 'summary', 'expenses', 'revenues', 'season', 'lockState', 'govBodyName'));
        $this->set('title', __('Finances: {0}', hd($meet->name ?? '')));
    }

    /**
     * Mark a meet financially complete, or reopen it.
     *
     * A meet is finished long before its season is, so the club can draw a line
     * under it without closing the whole year. Superuser only and never silent:
     * reopening records when it happened, so a settled meet that was edited says
     * so afterwards.
     *
     * A meet inside a closed season cannot be reopened from here -- its season is
     * what is closed, and that is where it must be reopened, so nobody edits
     * settled accounts through a side door.
     */
    public function setFinancialLock(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $meet = $this->Meets->get($id);

        $identity = $this->request->getAttribute('identity');
        if (!$identity?->get('is_superuser')) {
            $this->Flash->error(__('Only an administrator can close or reopen a meet’s accounts.'));

            return $this->redirect(['action' => 'finances', $id]);
        }

        $open = $this->request->getData('action') === 'unlock';
        $now  = \Cake\I18n\DateTime::now();

        if ($open) {
            $meet->set('financials_locked_at', null, ['guard' => false]);
            $meet->set('financials_unlocked_at', $now, ['guard' => false]);
        } else {
            $meet->set('financials_locked_at', $now, ['guard' => false]);
        }
        $meet->set('modified_by', $identity->get('id'), ['guard' => false]);
        $this->Meets->saveOrFail($meet);

        if ($open) {
            // The season may still be closed over the top of it, in which case
            // reopening the meet changed nothing that matters.
            $state = (new \App\Service\FinancialLockService())->forMeet($meet);
            $this->Flash->success($state['locked']
                ? __('The meet is reopened, but its season’s accounts are still closed, so its money cannot be changed until the season is reopened too.')
                : __('This meet’s accounts are open again. Close them once the correction is made.'));
        } else {
            $this->Flash->success(__('This meet is marked financially complete. Its money can no longer be changed.'));
        }

        return $this->redirect(['action' => 'finances', $id]);
    }

    /**
     * Store orders organized by swimmer.
     */
    public function storeOrders(int $id): void
    {
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

        // All confirmed registrations (with or without active store selections — cancelled ones still shown)
        $registrations = $this->fetchTable('MeetSwimmerRegistrations')
            ->find()
            ->contain(['MeetSwimmers'])
            ->matching('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $id]))
            ->where(['MeetSwimmerRegistrations.registration_status' => 'confirmed'])
            ->orderBy(['MeetSwimmers.last_name' => 'ASC', 'MeetSwimmers.first_name' => 'ASC'])
            ->all()->toList();

        // Group order for this meet (if any)
        $groupOrder = $this->fetchTable('StoreGroupOrders')
            ->find()
            ->where(['meet_id' => $id])
            ->first();

        // Group order user items (per registration) with product info
        $groupItemsByReg = [];
        if ($groupOrder) {
            $items = $this->fetchTable('StoreGroupOrderUserItems')
                ->find()
                ->contain([
                    'StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')],
                ])
                ->where(['store_group_order_id' => $groupOrder->id])
                ->all()->toList();

            foreach ($items as $item) {
                $groupItemsByReg[$item->meet_swimmer_registration_id][] = $item;
            }
        }

        // Regular (in-stock) items: a store order named after the entry. Each
        // line carries its own received and cancelled counts, which is how the
        // booth hands things over one at a time.
        $regularItemsByReg = [];
        $storeOrders = $this->fetchTable('StoreOrders')->find()
            ->contain([
                'StoreOrderItems' => [
                    'StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')],
                ],
            ])
            ->where(['StoreOrders.meet_swimmer_registration_id IN' => array_map(
                fn($reg) => (string)$reg->id,
                $registrations
            ) ?: ['']])
            ->all();

        foreach ($storeOrders as $order) {
            $regId  = (string)$order->meet_swimmer_registration_id;
            $isPaid = in_array(
                $this->_registrationById($registrations, $regId)?->payment_status,
                ['paid', 'not_required'],
                true
            );

            foreach ($order->store_order_items ?? [] as $item) {
                $variant = $item->store_product_variant;
                if (!$variant) {
                    continue;
                }
                // One display row per state the line is in, so a partly
                // cancelled line still shows what is left to hand over.
                foreach ([
                    ['qty' => (int)$item->quantity - (int)$item->quantity_cancelled - (int)$item->quantity_received,
                     'cancelled' => false, 'received' => false],
                    ['qty' => (int)$item->quantity_received,  'cancelled' => false, 'received' => true],
                    ['qty' => (int)$item->quantity_cancelled, 'cancelled' => true,  'received' => false],
                ] as $row) {
                    if ($row['qty'] <= 0) {
                        continue;
                    }
                    $regularItemsByReg[$regId][] = [
                        'variant_id'  => (int)$item->store_product_variant_id,
                        'variant'     => $variant,
                        'quantity'    => $row['qty'],
                        'cancelled'   => $row['cancelled'],
                        'is_paid'     => $isPaid,
                        'is_received' => $row['received'],
                    ];
                }
            }
        }

        // Build totals summary for ACTIVE items only.
        $totals = [];
        foreach ($groupItemsByReg as $items) {
            foreach ($items as $item) {
                if ($item->status !== 'active') continue;
                $vid = $item->store_product_variant_id;
                if (!isset($totals[$vid])) {
                    $totals[$vid] = ['variant' => $item->store_product_variant, 'qty' => 0, 'type' => 'group'];
                }
                $totals[$vid]['qty'] += (int)$item->quantity;
            }
        }
        foreach ($regularItemsByReg as $items) {
            foreach ($items as $item) {
                if ($item['cancelled']) continue;
                $vid = $item['variant']->id;
                if (!isset($totals[$vid])) {
                    $totals[$vid] = ['variant' => $item['variant'], 'qty' => 0, 'type' => 'regular'];
                }
                $totals[$vid]['qty'] += $item['quantity'];
            }
        }

        $this->set(compact('meet', 'registrations', 'groupOrder', 'groupItemsByReg', 'regularItemsByReg', 'totals'));
        $this->set('title', __('Store Orders: {0}', hd($meet->name ?? '')));
    }

    /**
     * The store order a meet entry's in-stock items were bought as.
     *
     * Always returns something to work with: an entry that ordered nothing
     * still gets asked about by screens that do not know that yet.
     */
    private function _meetStoreOrder(string $registrationId): \Cake\Datasource\EntityInterface
    {
        $orders = $this->fetchTable('StoreOrders');

        return $orders->find()
            ->contain(['StoreOrderItems' => [
                'StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')],
            ]])
            ->where(['StoreOrders.meet_swimmer_registration_id' => $registrationId])
            ->first()
            ?? $orders->newEmptyEntity();
    }

    /**
     * What an entry is still owed, by variant.
     *
     * @return array<int, int>
     */
    private function _outstandingByVariant(?\Cake\Datasource\EntityInterface $order): array
    {
        $outstanding = [];
        foreach ($order?->get('store_order_items') ?? [] as $item) {
            if ($item->quantity_outstanding > 0) {
                $outstanding[(int)$item->store_product_variant_id] = (int)$item->quantity_outstanding;
            }
        }

        return $outstanding;
    }

    /** Cancel everything still owed on an order, and close it. */
    private function _cancelOutstanding(\Cake\Datasource\EntityInterface $order): void
    {
        $items = $this->fetchTable('StoreOrderItems');
        foreach ($order->get('store_order_items') ?? [] as $item) {
            $outstanding = (int)$item->quantity_outstanding;
            if ($outstanding > 0) {
                $item->set('quantity_cancelled', (int)$item->quantity_cancelled + $outstanding);
                $items->save($item);
            }
        }

        $this->_closeMeetOrderIfSettled($order);
    }

    /**
     * Move the order to a finished status once nothing is outstanding.
     *
     * The lines are the truth -- the booth works one item at a time -- and the
     * status is what the store screens and reserved stock read, so it follows
     * them rather than being set by hand.
     */
    private function _closeMeetOrderIfSettled(\Cake\Datasource\EntityInterface $order): void
    {
        if ($order->isNew()) {
            return;
        }

        $received = 0;
        foreach ($order->get('store_order_items') ?? [] as $item) {
            if ((int)$item->quantity_outstanding > 0) {
                return;
            }
            $received += (int)$item->quantity_received;
        }

        $statuses = $this->fetchTable('StoreOrderStatuses');
        $order->set('store_order_status_id', $statuses->idForCode($received > 0 ? 'fulfilled' : 'cancelled'));
        $this->fetchTable('StoreOrders')->save($order);
    }

    /** The registration with this id, out of the ones already loaded. */
    private function _registrationById(array $registrations, string $id): ?object
    {
        foreach ($registrations as $registration) {
            if ((string)$registration->id === $id) {
                return $registration;
            }
        }

        return null;
    }

    /**
     * Cancel a single group order item (POST).
     * Sends a cancellation notification email to the swimmer.
     */
    /**
     * Cancel (and refund if paid) a single group order item (POST).
     *
     * Status is set to 'refunded' when the item was paid, 'cancelled' otherwise.
     * A single notification email is sent using the appropriate template.
     */
    public function cancelGroupItem(int $id, int $itemId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $meet       = $this->Meets->find('translations')->where(['Meets.id' => $id])->firstOrFail();
        $itemsTable = $this->fetchTable('StoreGroupOrderUserItems');

        $item = $itemsTable->find()
            ->contain([
                'StoreGroupOrders',
                'StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')],
                'MeetSwimmerRegistrations' => ['MeetSwimmers'],
            ])
            ->where(['StoreGroupOrderUserItems.id' => $itemId, 'StoreGroupOrders.meet_id' => $id])
            ->firstOrFail();

        if ($item->status !== 'active') {
            $this->Flash->warning(__('This item is already {0}.', $item->status));
            return $this->redirect(['action' => 'storeOrders', $id]);
        }

        if ($item->is_received) {
            $this->Flash->error(__('This item has already been fulfilled and cannot be cancelled.'));
            return $this->redirect(['action' => 'storeOrders', $id]);
        }

        $notes  = trim($this->request->getData('notes') ?? '');
        $status = $item->is_paid ? 'refunded' : 'cancelled';

        // Issue real Stripe refund before persisting the status change.
        $stripeRefundId = null;
        if ($item->is_paid) {
            $registrationId = $item->meet_swimmer_registration_id;
            $amount         = $this->_variantRefundAmount(
                $item->store_product_variant,
                (int)$item->quantity
            );
            $stripeRefundId = $this->_issueStripeRefundForRegistration(
                $registrationId,
                $amount,
                [[
                    'model'       => 'StoreGroupOrders',
                    'foreign_key' => (string)$item->store_group_order_id,
                    'amount'      => $amount,
                ]],
                __('your {0} group order', $meet->name ?? __('meet')),
                $this->_refundMethodChoice(),
            );
            if ($stripeRefundId === null) {
                $this->Flash->error(__(
                    'The refund could not be issued, so the item has not been cancelled. '
                        . 'If this was not paid by card, choose how the club is paying it back.',
                ));
                return $this->redirect(['action' => 'storeOrders', $id]);
            }
        }

        $item->status            = $status;
        $item->status_changed_at = new \Cake\I18n\DateTime();
        $item->status_notes      = $notes ?: null;
        $itemsTable->save($item);

        $this->_sendStoreNotification($status, $meet, $item, [$item], $notes);

        $msg = $item->is_paid
            ? __('Item cancelled and refunded via Stripe (refund ID: {0}). A notification has been sent to the swimmer.', $stripeRefundId)
            : __('Item cancelled. A notification has been sent to the swimmer.');
        $this->Flash->success($msg);
        return $this->redirect(['action' => 'storeOrders', $id]);
    }

    /**
     * Cancel (and refund if paid) all store items for a swimmer registration (POST).
     *
     * Group items paid → status 'refunded'; unpaid → 'cancelled'.
     * Regular items are cancelled on the store order the entry was bought with.
     * A single notification email is sent; the template used depends on whether
     * any items were paid (refunded template takes priority).
     */
    public function cancelSwimmerStoreOrder(int $id, string $registrationId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $meet  = $this->Meets->find('translations')->where(['Meets.id' => $id])->firstOrFail();
        $notes = trim($this->request->getData('notes') ?? '');

        $regTable   = $this->fetchTable('MeetSwimmerRegistrations');
        $itemsTable = $this->fetchTable('StoreGroupOrderUserItems');

        $registration = $regTable->find()
            ->contain(['MeetSwimmers'])
            ->where(['MeetSwimmerRegistrations.id' => $registrationId])
            ->firstOrFail();

        // Cancel/refund active, non-fulfilled group order items
        $groupItems = $itemsTable->find()
            ->contain(['StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')]])
            ->where(['meet_swimmer_registration_id' => $registrationId, 'status' => 'active'])
            ->all()->toList();

        $anySkipped     = false;
        $cancelledItems = [];
        $refundablePaidItems = []; // group items that are paid and not fulfilled
        foreach ($groupItems as $item) {
            if ($item->is_received) {
                $anySkipped = true;
                continue; // fulfilled items cannot be cancelled
            }
            if ($item->is_paid) {
                $refundablePaidItems[] = $item;
            }
            $cancelledItems[] = $item;
        }

        // Also gather paid regular items for refund calculation.
        $isPaidRegistration    = in_array($registration->payment_status, ['paid', 'not_required'], true);
        $storeOrder            = $this->_meetStoreOrder($registrationId);
        $outstanding           = $this->_outstandingByVariant($storeOrder);
        $hasActiveRegularItems = !empty($outstanding);

        // --- Issue Stripe refund for all paid items (one combined call) ---
        $anyRefunded    = false;
        $stripeRefundId = null;
        $totalRefundAmount = 0.0;

        // One Stripe call covers the lot, but the ledger still has to say which
        // part of the original charge each dollar came back out of -- the group
        // order and the regular variants were charged as separate payment_items.
        $refundItems = [];

        if (!empty($refundablePaidItems) || ($isPaidRegistration && $hasActiveRegularItems)) {
            // Sum group item refund amounts
            foreach ($refundablePaidItems as $item) {
                $itemAmount = $this->_variantRefundAmount(
                    $item->store_product_variant,
                    (int)$item->quantity
                );
                $totalRefundAmount += $itemAmount;
                if ($itemAmount > 0) {
                    $key = 'StoreGroupOrders:' . $item->store_group_order_id;
                    $refundItems[$key] = [
                        'model'       => 'StoreGroupOrders',
                        'foreign_key' => (string)$item->store_group_order_id,
                        'amount'      => ($refundItems[$key]['amount'] ?? 0) + $itemAmount,
                    ];
                }
            }

            // Sum regular item refund amounts if registration is paid. The
            // money came in against the order, so it goes back out against the
            // order too -- a variant is a product, not a purchase.
            if ($isPaidRegistration && $hasActiveRegularItems) {
                $regularRefund = 0.0;
                foreach ($storeOrder->store_order_items ?? [] as $item) {
                    $qty = (int)($outstanding[(int)$item->store_product_variant_id] ?? 0);
                    $regularRefund += round((float)$item->unit_price * $qty, 2);
                }
                if ($regularRefund > 0) {
                    $totalRefundAmount += $regularRefund;
                    $refundItems['StoreOrders:' . $storeOrder->id] = [
                        'model'       => 'StoreOrders',
                        'foreign_key' => (string)$storeOrder->id,
                        'amount'      => $regularRefund,
                    ];
                }
            }

            if ($totalRefundAmount > 0) {
                $stripeRefundId = $this->_issueStripeRefundForRegistration(
                    $registrationId,
                    $totalRefundAmount,
                    array_values($refundItems),
                    __('your {0} order', $meet->name ?? __('meet')),
                    $this->_refundMethodChoice(),
                );
                if ($stripeRefundId === null) {
                    $this->Flash->error(__(
                        'The refund could not be issued, so nothing has been cancelled. '
                            . 'If this was not paid by card, choose how the club is paying it back.',
                    ));
                    return $this->redirect(['action' => 'storeOrders', $id]);
                }
                $anyRefunded = true;
            }
        }

        // Persist cancellation status on group items
        foreach ($cancelledItems as $item) {
            $item->status            = $item->is_paid ? 'refunded' : 'cancelled';
            $item->status_changed_at = new \Cake\I18n\DateTime();
            $item->status_notes      = $notes ?: null;
            $itemsTable->save($item);
        }

        // Cancel everything still owed on the order, and close it.
        if ($hasActiveRegularItems) {
            $this->_cancelOutstanding($storeOrder);
        }

        if (!empty($cancelledItems) || $hasActiveRegularItems) {
            $notifType = $anyRefunded ? 'refunded' : 'cancelled';
            $this->_sendStoreNotification($notifType, $meet, null, $cancelledItems, $notes, $registration->meet_swimmer);
        }

        if ($anySkipped && empty($cancelledItems) && !$hasActiveRegularItems) {
            $this->Flash->warning(__('No items were cancelled — all active items have already been fulfilled.'));
        } elseif ($anySkipped) {
            $msg = $anyRefunded
                ? __('Some items cancelled and refunded via Stripe (refund ID: {0}). Fulfilled items were skipped. A notification has been sent.', $stripeRefundId)
                : __('Some items cancelled. Fulfilled items were skipped. A notification has been sent.');
            $this->Flash->warning($msg);
        } else {
            $msg = $anyRefunded
                ? __('All store items cancelled and refunded via Stripe (refund ID: {0}). A notification has been sent.', $stripeRefundId)
                : __('All store items cancelled. A notification has been sent.');
            $this->Flash->success($msg);
        }
        return $this->redirect(['action' => 'storeOrders', $id]);
    }

    /**
     * Cancel (and refund if paid) a single regular (in-stock) store item for a
     * swimmer registration (POST).
     *
     * Only what is still owed can be cancelled -- an item already handed over
     * at the booth is a return, not a cancellation. Payment is determined by
     * the registration's payment_status field.
     */
    public function cancelRegularItem(int $id, string $registrationId, int $variantId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $meet     = $this->Meets->find('translations')->where(['Meets.id' => $id])->firstOrFail();
        $notes    = trim($this->request->getData('notes') ?? '');
        $regTable = $this->fetchTable('MeetSwimmerRegistrations');

        $registration = $regTable->find()
            ->contain(['MeetSwimmers'])
            ->where(['MeetSwimmerRegistrations.id' => $registrationId])
            ->firstOrFail();

        $storeOrder = $this->_meetStoreOrder($registrationId);
        $orderItem  = null;
        foreach ($storeOrder->store_order_items ?? [] as $line) {
            if ((int)$line->store_product_variant_id === $variantId && $line->quantity_outstanding > 0) {
                $orderItem = $line;
                break;
            }
        }

        if (!$orderItem) {
            $this->Flash->warning(__('This item is not in the active order.'));
            return $this->redirect(['action' => 'storeOrders', $id]);
        }

        $qty     = (int)$orderItem->quantity_outstanding;
        $isPaid  = in_array($registration->payment_status, ['paid', 'not_required'], true);
        $status  = $isPaid ? 'refunded' : 'cancelled';

        // Load variant early so we can compute the refund amount.
        $variant = $this->fetchTable('StoreProductVariants')
            ->find()
            ->contain(['StoreProducts' => fn($q) => $q->find('translations')])
            ->where(['StoreProductVariants.id' => $variantId])
            ->first();

        // Issue Stripe refund before persisting any changes.
        $stripeRefundId = null;
        if ($isPaid && $variant) {
            // What was actually charged for this line, not the shelf price it
            // might carry today.
            $amount = round((float)$orderItem->unit_price * $qty, 2);
            $stripeRefundId = $this->_issueStripeRefundForRegistration(
                $registrationId,
                $amount,
                [[
                    'model'       => 'StoreOrders',
                    'foreign_key' => (string)$storeOrder->id,
                    'amount'      => $amount,
                ]],
                __('your {0} order', $meet->name ?? __('meet')),
                $this->_refundMethodChoice(),
            );
            if ($stripeRefundId === null) {
                $this->Flash->error(__(
                    'The refund could not be issued, so the item has not been cancelled. '
                        . 'If this was not paid by card, choose how the club is paying it back.',
                ));
                return $this->redirect(['action' => 'storeOrders', $id]);
            }
        }

        $orderItem->set('quantity_cancelled', (int)$orderItem->quantity_cancelled + $qty);
        $this->fetchTable('StoreOrderItems')->save($orderItem);
        $this->_closeMeetOrderIfSettled($storeOrder);

        $swimmer = $registration->meet_swimmer;
        if ($variant && $swimmer && !empty($swimmer->email)) {
            $itemLines = [[
                'product'    => $variant->store_product?->name ?? '—',
                'variant'    => $variant->variant_name ?? '',
                'qty'        => $qty,
                'variant_id' => (int)$variant->id,
            ]];
            $this->_dispatchStoreTrigger('store_order.' . $status, $registration,
                $swimmer->email, $swimmer->first_name ?? '', null, $meet->name ?? '', $itemLines, $notes);
        }

        $msg = $isPaid
            ? __('Item cancelled and refunded via Stripe (refund ID: {0}). A notification has been sent to the swimmer.', $stripeRefundId)
            : __('Item cancelled. A notification has been sent to the swimmer.');
        $this->Flash->success($msg);
        return $this->redirect(['action' => 'storeOrders', $id]);
    }

    /**
     * Mark a single group order item as fulfilled/received at the booth (AJAX POST).
     * Returns JSON {ok: true} or {ok: false, error: '...'}.
     */
    public function fulfillGroupItem(int $id, int $itemId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $this->viewBuilder()->disableAutoLayout();

        $itemsTable = $this->fetchTable('StoreGroupOrderUserItems');
        $item = $itemsTable->find()
            ->contain([
                'StoreGroupOrders',
                'StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')],
                'MeetSwimmerRegistrations' => ['MeetSwimmers'],
            ])
            ->where(['StoreGroupOrderUserItems.id' => $itemId, 'StoreGroupOrders.meet_id' => $id])
            ->first();

        if (!$item) {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode(['ok' => false, 'error' => 'Item not found']));
        }
        if ($item->status !== 'active') {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode(['ok' => false, 'error' => 'Item is not active']));
        }

        $wasReceived = (bool)$item->is_received;
        $item->is_received  = true;
        $item->received_at  = new \Cake\I18n\DateTime();
        $itemsTable->save($item);

        // Handing it over is what takes it off the shelf; until now it was only
        // reserved for this swimmer.
        if (!$wasReceived) {
            (new \App\Service\StoreStockService())->recordSale(
                [(int)$item->store_product_variant_id => (int)$item->quantity],
                $this->request->getAttribute('identity')?->id
            );
        }

        $meet = $this->Meets->find('translations')->where(['Meets.id' => $id])->first();
        if ($meet) {
            $this->_sendStoreNotification('fulfilled', $meet, $item, [$item]);
        }

        return $this->response->withType('application/json')
            ->withStringBody(json_encode(['ok' => true]));
    }

    /**
     * Mark a single regular item as fulfilled/received at the booth (AJAX POST).
     * Receipt is counted on the store order line, and the goods leave the shelf.
     * Returns JSON {ok: true} or {ok: false, error: '...'}.
     */
    public function fulfillRegularItem(int $id, string $registrationId, int $variantId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $this->viewBuilder()->disableAutoLayout();

        $regTable = $this->fetchTable('MeetSwimmerRegistrations');
        $reg = $regTable->find()
            ->contain(['MeetSwimmers'])
            ->where(['MeetSwimmerRegistrations.id' => $registrationId])
            ->first();

        if (!$reg) {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode(['ok' => false, 'error' => 'Registration not found']));
        }

        $storeOrder = $this->_meetStoreOrder($registrationId);
        $orderItem  = null;
        foreach ($storeOrder->store_order_items ?? [] as $line) {
            if ((int)$line->store_product_variant_id === $variantId && $line->quantity_outstanding > 0) {
                $orderItem = $line;
                break;
            }
        }
        if (!$orderItem) {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode(['ok' => false, 'error' => 'Item not in active order']));
        }

        $qty = (int)$orderItem->quantity_outstanding;
        $orderItem->set('quantity_received', (int)$orderItem->quantity_received + $qty);
        $this->fetchTable('StoreOrderItems')->save($orderItem);
        $this->_closeMeetOrderIfSettled($storeOrder);

        (new \App\Service\StoreStockService())->recordSale(
            [(int)$variantId => $qty],
            $this->request->getAttribute('identity')?->id
        );

        // Send fulfilled notification
        $swimmer = $reg->meet_swimmer;
        $meet    = $this->Meets->find('translations')->where(['Meets.id' => $id])->first();
        if ($meet && $swimmer && !empty($swimmer->email)) {
            $variant = $this->fetchTable('StoreProductVariants')
                ->find()
                ->contain(['StoreProducts' => fn($q) => $q->find('translations')])
                ->where(['StoreProductVariants.id' => $variantId])
                ->first();
            if ($variant) {
                $itemLines = [[
                    'product'    => $variant->store_product?->name ?? '—',
                    'variant'    => $variant->variant_name ?? '',
                    'qty'        => $qty,
                    'variant_id' => (int)$variant->id,
                ]];
                $this->_dispatchStoreTrigger('store_order.fulfilled', $reg,
                    $swimmer->email, $swimmer->first_name ?? '', null, $meet->name ?? '', $itemLines);
            }
        }

        return $this->response->withType('application/json')
            ->withStringBody(json_encode(['ok' => true]));
    }

    /**
     * Mark all active, non-fulfilled items for a swimmer as fulfilled (AJAX POST).
     * Returns JSON {ok: true, groupCount: N, regularCount: N}.
     */
    public function fulfillSwimmerOrder(int $id, string $registrationId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $this->viewBuilder()->disableAutoLayout();

        $regTable   = $this->fetchTable('MeetSwimmerRegistrations');
        $itemsTable = $this->fetchTable('StoreGroupOrderUserItems');

        $reg = $regTable->find()
            ->where(['MeetSwimmerRegistrations.id' => $registrationId])
            ->first();

        if (!$reg) {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode(['ok' => false, 'error' => 'Registration not found']));
        }

        // Fulfill unfulfilled active group items
        $groupItems = $itemsTable->find()
            ->matching('StoreGroupOrders', fn($q) => $q->where(['StoreGroupOrders.meet_id' => $id]))
            ->where([
                'StoreGroupOrderUserItems.meet_swimmer_registration_id' => $registrationId,
                'StoreGroupOrderUserItems.status' => 'active',
                'StoreGroupOrderUserItems.is_received' => false,
            ])
            ->all()->toList();

        $groupCount = 0;
        $now   = new \Cake\I18n\DateTime();
        $stock = new \App\Service\StoreStockService();
        $sold  = [];
        foreach ($groupItems as $item) {
            $item->is_received = true;
            $item->received_at = $now;
            $itemsTable->save($item);
            $sold[(int)$item->store_product_variant_id] =
                ($sold[(int)$item->store_product_variant_id] ?? 0) + (int)$item->quantity;
            $groupCount++;
        }

        // Fulfill regular items: everything still owed on the entry's order
        $regularCount = 0;
        $storeOrder     = $this->_meetStoreOrder($registrationId);
        $orderItemTable = $this->fetchTable('StoreOrderItems');
        foreach ($storeOrder->store_order_items ?? [] as $item) {
            // Only what is still owed leaves the shelf: an item collected
            // earlier has already been taken off it.
            $outstanding = (int)$item->quantity_outstanding;
            if ($outstanding <= 0) {
                continue;
            }
            $item->set('quantity_received', (int)$item->quantity_received + $outstanding);
            $orderItemTable->save($item);
            $sold[(int)$item->store_product_variant_id] =
                ($sold[(int)$item->store_product_variant_id] ?? 0) + $outstanding;
            $regularCount++;
        }
        if ($regularCount > 0) {
            $this->_closeMeetOrderIfSettled($storeOrder);
        }

        // One movement per variant for everything this swimmer just collected.
        $stock->recordSale($sold, $this->request->getAttribute('identity')?->id);

        // Send a combined fulfilled notification when at least one item was fulfilled
        if ($groupCount > 0 || $regularCount > 0) {
            $meet = $this->Meets->find('translations')->where(['Meets.id' => $id])->first();
            $regWithSwimmer = $regTable->find()->contain(['MeetSwimmers'])->where(['MeetSwimmerRegistrations.id' => $registrationId])->first();
            $swimmer = $regWithSwimmer?->meet_swimmer;
            if ($meet && $swimmer && !empty($swimmer->email)) {
                // Build item lines from fulfilled group items + regular items
                $allGroupItems = $itemsTable->find()
                    ->contain(['StoreProductVariants' => ['StoreProducts' => fn($q) => $q->find('translations')]])
                    ->matching('StoreGroupOrders', fn($q) => $q->where(['StoreGroupOrders.meet_id' => $id]))
                    ->where(['StoreGroupOrderUserItems.meet_swimmer_registration_id' => $registrationId, 'StoreGroupOrderUserItems.is_received' => true])
                    ->all()->toList();
                $itemLines = [];
                foreach ($allGroupItems as $gi) {
                    $itemLines[] = [
                        'product'    => $gi->store_product_variant?->store_product?->name ?? '—',
                        'variant'    => $gi->store_product_variant->variant_name ?? '',
                        'qty'        => (int)$gi->quantity,
                        'variant_id' => (int)$gi->store_product_variant_id,
                    ];
                }
                // Add the regular items just handed over.
                if (!empty($sold)) {
                    $variants = $this->fetchTable('StoreProductVariants')
                        ->find()
                        ->contain(['StoreProducts' => fn($q) => $q->find('translations')])
                        ->where(['StoreProductVariants.id IN' => array_keys($sold)])
                        ->all()->indexBy('id')->toArray();
                    foreach ($sold as $vid => $qty) {
                        $v = $variants[(int)$vid] ?? null;
                        $itemLines[] = [
                            'product'    => $v?->store_product?->name ?? '—',
                            'variant'    => (string)$v?->get('variant_name'),
                            'qty'        => (int)$qty,
                            'variant_id' => (int)$vid,
                        ];
                    }
                }
                if (!empty($itemLines)) {
                    $this->_dispatchStoreTrigger('store_order.fulfilled', $regWithSwimmer,
                        $swimmer->email, $swimmer->first_name ?? '', null, $meet->name ?? '', $itemLines);
                }
            }
        }

        return $this->response->withType('application/json')
            ->withStringBody(json_encode(['ok' => true, 'groupCount' => $groupCount, 'regularCount' => $regularCount]));
    }

    /**
     * Send a store order status notification email.
     *
     * @param string      $type       'cancelled' | 'refunded' | 'fulfilled'
     * @param object      $meet       Meet entity with translated name
     * @param object|null $singleItem Single group order item (for per-item actions; provides swimmer)
     * @param object[]    $items      Group order items with product/variant associations
     * @param string      $notes      Admin notes to include in the email
     * @param object|null $swimmer    MeetSwimmer entity (used when $singleItem is null)
     */
    private function _sendStoreNotification(
        string $type,
        object $meet,
        ?object $singleItem,
        array $items,
        string $notes = '',
        ?object $swimmer = null
    ): void {
        if ($singleItem !== null) {
            $reg     = $singleItem->meet_swimmer_registration ?? null;
            $swimmer = $reg?->meet_swimmer ?? null;
        }
        if (!$swimmer || empty($swimmer->email)) {
            return;
        }

        $meetName  = $meet->name ?? '';
        $itemLines = [];
        foreach ($items as $item) {
            $variant     = $item->store_product_variant ?? null;
            $product     = $variant?->store_product ?? null;
            $itemLines[] = [
                'variant_id' => (int)($item->store_product_variant_id ?? 0),
                'product' => $product?->name ?? '—',
                'variant' => $variant->variant_name ?? '',
                'qty'     => (int)($item->quantity ?? 1),
            ];
        }

        $entity = $singleItem ?? $items[0] ?? null;
        if ($entity instanceof \Cake\Datasource\EntityInterface) {
            $this->_dispatchStoreTrigger('store_order.' . $type, $entity,
                $swimmer->email, $swimmer->first_name ?? '', null, $meetName, $itemLines, $notes);
        }
    }

    /**
     * Fire a configurable store email trigger for a meet store action. The buyer
     * and their specific items are passed via context since the store_order.*
     * token builder is context-driven (the entity is only used for dedupe).
     */
    private function _dispatchStoreTrigger(
        string $event, \Cake\Datasource\EntityInterface $entity,
        ?string $email, string $firstName, ?string $locale,
        string $contextName, array $itemLines, string $notes = ''
    ): void {
        if (empty($email)) {
            return;
        }
        try {
            (new \App\Service\Email\EmailDispatcher())->dispatch($event, $entity, [
                'subject' => ['email' => $email, 'name' => $firstName ?: $email, 'locale' => $locale],
                'tokens'  => [
                    'user.first_name' => $firstName,
                    'context.name'    => $contextName !== '' ? ' for ' . $contextName : '',
                    'order.items'     => \App\Service\Email\EmailTokenBuilder::itemsHtml($itemLines),
                    'order.notes'     => $notes !== '' ? '<p style="color:#6c757d"><em>' . h($notes) . '</em></p>' : '',
                ],
            ]);
        } catch (\Throwable $e) {
            Log::warning('[Store] trigger dispatch failed for ' . $event . ': ' . $e->getMessage());
        }
    }

    /**
     * Volunteer assignments — session-aware tabs.
     */
    public function volunteers(int $id): void
    {
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

        // Sessions with their role requirements (needed counts per role)
        $sessions = $this->fetchTable('MeetSessions')
            ->find('translations')
            ->contain([
                'MeetSessionRoleRequirements' => fn($q) => $q
                    ->contain(['MeetRoles' => fn($q2) => $q2->find('translations')]),
            ])
            ->where(['MeetSessions.meet_id' => $id])
            ->orderBy(['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC'])
            ->all()->toList();

        // All volunteers with their session+role assignments
        $volunteers = $this->fetchTable('MeetVolunteers')
            ->find()
            ->contain([
                'MeetVolunteerAssignments' => fn($q) => $q
                    ->contain(['MeetRoles' => fn($q2) => $q2->find('translations')]),
            ])
            ->where(['MeetVolunteers.meet_id' => $id])
            ->orderBy(['MeetVolunteers.last_name' => 'ASC', 'MeetVolunteers.first_name' => 'ASC'])
            ->all()->toList();

        // Build: [session_id][role_id] => [MeetVolunteer, ...]  (ordered alphabetically)
        // Also collect volunteers not assigned to any specific session
        $bySessionRole  = [];
        $unassigned     = [];
        foreach ($volunteers as $vol) {
            $hasSession = false;
            foreach ($vol->meet_volunteer_assignments ?? [] as $asgn) {
                if ($asgn->meet_session_id && $asgn->meet_role_id) {
                    $bySessionRole[$asgn->meet_session_id][$asgn->meet_role_id][] = $vol;
                    $hasSession = true;
                }
            }
            if (!$hasSession) {
                $unassigned[] = $vol;
            }
        }

        // Sort role requirements alphabetically by translated name (can't ORDER BY a translated field in SQL)
        foreach ($sessions as $sess) {
            if (!empty($sess->meet_session_role_requirements)) {
                usort($sess->meet_session_role_requirements, fn($a, $b) =>
                    strcasecmp($a->meet_role?->name ?? '', $b->meet_role?->name ?? '')
                );
            }
        }

        $this->set(compact('meet', 'sessions', 'volunteers', 'bySessionRole', 'unassigned'));
        $this->set('title', __('Volunteers: {0}', hd($meet->name ?? '')));
    }

    /**
     * Psych sheet: each swimmer with all their events grouped by session.
     */
    public function psychSheet(int $id): void
    {
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

        $meetDate = $meet->start_datetime?->format('Y-m-d') ?? date('Y-m-d');

        // Sessions (ordered) for section headers in each swimmer card
        $sessions = $this->fetchTable('MeetSessions')
            ->find('translations')
            ->where(['MeetSessions.meet_id' => $id])
            ->orderBy(['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC'])
            ->all()->indexBy('id')->toArray();

        // Load all age groups (translated labels) ordered by min_age
        $ageGroups = $this->fetchTable('SwimAgeGroups')
            ->find('translations')
            ->orderBy(['SwimAgeGroups.min_age' => 'ASC'])
            ->all()->toList();

        // Load registrations with swimmer info and their events (+ session info)
        $registrations = $this->fetchTable('MeetSwimmerRegistrations')
            ->find()
            ->contain([
                'MeetSwimmers' => ['SwimGenders'],
                'MeetRegistrationEvents' => fn($q) => $q->contain([
                    'MeetSessionEvents' => fn($q2) => $q2->contain([
                        'MeetSessions' => fn($q3) => $q3->find('translations'),
                        'SwimEvents' => [
                            'SwimEventDefinitions' => ['SwimStrokes'],
                            'SwimGenders',
                        ],
                    ]),
                ]),
            ])
            ->matching('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $id]))
            ->orderBy(['MeetSwimmers.last_name' => 'ASC', 'MeetSwimmers.first_name' => 'ASC'])
            ->all()->toList();

        // Sort each swimmer's events by session order, then display_order, then event_number
        $sessionOrder = array_values(array_keys($sessions)); // ordered IDs
        foreach ($registrations as $reg) {
            usort($reg->meet_registration_events, function ($a, $b) use ($sessionOrder) {
                $aSessId = $a->meet_session_event?->meet_session_id ?? null;
                $bSessId = $b->meet_session_event?->meet_session_id ?? null;
                $aSessPos = $aSessId !== null ? (array_search($aSessId, $sessionOrder) ?: 999) : 999;
                $bSessPos = $bSessId !== null ? (array_search($bSessId, $sessionOrder) ?: 999) : 999;
                if ($aSessPos !== $bSessPos) return $aSessPos - $bSessPos;
                $aOrd = $a->meet_session_event?->display_order ?? 9999;
                $bOrd = $b->meet_session_event?->display_order ?? 9999;
                if ($aOrd !== $bOrd) return $aOrd - $bOrd;
                // Number, then age-group letter: 1A before 1B before 2.
                return strnatcmp(
                    (string)($a->meet_session_event->event_code ?? '9999'),
                    (string)($b->meet_session_event->event_code ?? '9999'),
                );
            });
        }

        // Build per-registration age data
        $meetDt = new \Cake\I18n\DateTime($meetDate);
        $swimmerAgeData = [];
        foreach ($registrations as $reg) {
            $dob = $reg->meet_swimmer?->date_of_birth;
            $age = $dob
                ? (int)(new \Cake\I18n\DateTime($dob->format('Y-m-d')))->diff($meetDt)->y
                : null;

            $ageGroupLabel = '—';
            if ($age !== null) {
                foreach ($ageGroups as $ag) {
                    $min = $ag->min_age ?? 0;
                    $max = $ag->max_age;
                    if ($age >= $min && ($max === null || $age <= $max)) {
                        $ageGroupLabel = $ag->label ?? '—';
                        break;
                    }
                }
            }

            $swimmerAgeData[$reg->id] = ['age' => $age, 'age_group' => $ageGroupLabel];
        }

        $this->set(compact('meet', 'sessions', 'registrations', 'swimmerAgeData'));
        $this->set('title', __('Psych Sheet: {0}', hd($meet->name ?? '')));
    }

    /**
     * Heat sheet — session-aware with JSON storage.
     *
     * GET:  Show saved sheet (if any) or config form.
     * POST: Generate, save to each session's heat_sheet_json, then display.
     */
    public function heatSheet(int $id): void
    {
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

        $isPool = (int)($meet->place_type_id ?? 0) === 1;

        // Load all non-relay events for NT-time config form
        $meetEvents = $isPool
            ? $this->fetchTable('MeetSessionEvents')
                ->find()
                ->contain(['SwimEvents' => ['SwimEventDefinitions' => ['SwimStrokes'], 'SwimGenders']])
                ->matching('MeetSessions', fn($q) => $q->where(['MeetSessions.meet_id' => $id]))
                ->orderBy([
                    'MeetSessionEvents.display_order' => 'ASC',
                    'MeetSessionEvents.event_number' => 'ASC',
                    'MeetSessionEvents.event_letter' => 'ASC',
                ])
                ->all()->toList()
            : [];

        $defaultConfig = [
            'optimization'        => 'time',
            'break_between_heats' => 30,
            'break_between_events'=> 120,
            'nt_buffer_percent'   => 20,
            'nt_event_times'      => [],
        ];

        $config    = $defaultConfig;
        $generated = false;
        $fromSaved = false;
        $sessions  = [];
        $staleSessionIds = [];

        if ($isPool && $this->request->is('post')) {
            // Parse config from POST
            $posted = $this->request->getData();
            $config['optimization']         = in_array($posted['optimization'] ?? '', ['time', 'age_group']) ? $posted['optimization'] : 'time';
            $config['break_between_heats']  = max(0, (int)($posted['break_between_heats']  ?? 30));
            $config['break_between_events'] = max(0, (int)($posted['break_between_events'] ?? 120));
            $config['nt_buffer_percent']    = max(0, min(200, (int)($posted['nt_buffer_percent'] ?? 20)));
            $ntTimes = [];
            foreach ((array)($posted['nt_event_times'] ?? []) as $evtId => $parts) {
                $min   = max(0, (int)($parts['min'] ?? 0));
                $sec   = max(0, min(59, (int)($parts['sec'] ?? 0)));
                $total = $min * 60 + $sec;
                if ($total > 0) $ntTimes[(int)$evtId] = $total;
            }
            $config['nt_event_times'] = $ntTimes;

            // Generate and immediately save to DB
            $sessions = $this->_buildNormalizedHeatSheet($id, $meet, $config);
            if (!empty($sessions)) {
                $this->_saveHeatSheetJson($sessions, $config, $id);
            }
            $generated = true;

        } elseif ($isPool) {
            // Load saved sheets from DB
            $rawSessions = $this->fetchTable('MeetSessions')
                ->find()
                ->select(['id', 'heat_sheet_json'])
                ->where(['meet_id' => $id])
                ->all()->toList();

            $anySaved = false;
            foreach ($rawSessions as $rs) {
                if (!empty($rs->heat_sheet_json)) {
                    $anySaved = true;
                    break;
                }
            }

            if ($anySaved) {
                // Decode saved JSON; one entry per session that has data
                $currentRegCount = $this->_getMeetRegCount($id);
                foreach ($rawSessions as $rs) {
                    if (empty($rs->heat_sheet_json)) continue;
                    $decoded = json_decode($rs->heat_sheet_json, true);
                    if (!$decoded) continue;
                    $sessions[] = $decoded;
                    // Staleness: compare stored reg count against current
                    $storedCount = $decoded['meta']['reg_count_at_gen'] ?? null;
                    if ($storedCount !== null && $storedCount !== $currentRegCount) {
                        $staleSessionIds[] = $rs->id;
                    }
                }
                if (!empty($sessions)) {
                    $generated = true;
                    $fromSaved = true;
                    // Restore config from first session's metadata for the form
                    $config = array_merge($defaultConfig, $sessions[0]['meta']['config'] ?? []);
                }
            }
        }

        $this->set(compact('meet', 'isPool', 'config', 'generated', 'fromSaved',
                           'sessions', 'meetEvents', 'staleSessionIds'));
        $this->set('title', __('Heat Sheet: {0}', hd($meet->name ?? '')));
    }

    /**
     * GET /admin/meet/meets/heat-sheet-pdf/{id}
     * Renders the saved heat sheet as a 2-column PDF via mPDF.
     */
    public function heatSheetPdf(int $id): ?Response
    {
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

        $isPool = (int)($meet->place_type_id ?? 0) === 1;
        if (!$isPool) {
            $this->Flash->error(__('Heat sheets are only available for pool meets.'));

            return $this->redirect(['action' => 'heatSheet', $id]);
        }

        // Load saved sessions from DB
        $rawSessions = $this->fetchTable('MeetSessions')
            ->find()
            ->select(['id', 'heat_sheet_json'])
            ->where(['meet_id' => $id])
            ->all()->toList();

        $sessions = [];
        foreach ($rawSessions as $rs) {
            if (empty($rs->heat_sheet_json)) continue;
            $decoded = json_decode($rs->heat_sheet_json, true);
            if ($decoded) $sessions[] = $decoded;
        }

        if (empty($sessions)) {
            $this->Flash->error(__('No saved heat sheet found. Please generate it first.'));

            return $this->redirect(['action' => 'heatSheet', $id]);
        }

        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $meet->name ?? 'heat-sheet');
        $filename  = 'heat-sheet-' . $safeName . '-' . date('Ymd') . '.pdf';

        $this->viewBuilder()
            ->setClassName('CakePdf.Pdf')
            ->setLayout('default')
            ->setOption('pdfConfig', [
                'download' => true,
                'filename' => $filename,
                'engine'   => [
                    'className' => 'CakePdf.DomPdf',
                    'options'   => [
                        'isPhpEnabled'      => false,
                        'isRemoteEnabled'   => false,
                        'defaultPaperSize'  => 'letter',
                        'defaultPaperOrientation' => 'portrait',
                        'dpi'               => 150,
                    ],
                ],
            ]);

        $this->set(compact('meet', 'sessions'));
        $this->set('title', $meet->name ?? '');

        return null;
    }

    /**
     * GET /admin/meet/meets/timer-sheet-pdf/{id}?session_id={sid}
     * Renders per-lane timer sheets as a PDF for one session (one page per lane).
     * Timekeepers-per-lane and split config come from MeetSession.timekeeper_json.
     */
    public function timerSheetPdf(int $id): ?Response
    {
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

        $isPool = (int)($meet->place_type_id ?? 0) === 1;
        if (!$isPool) {
            $this->Flash->error(__('Timer sheets are only available for pool meets.'));

            return $this->redirect(['action' => 'times', $id]);
        }

        $sessionId = (int)($this->request->getQuery('session_id') ?? 0);

        $sessQuery = $this->fetchTable('MeetSessions')
            ->find()
            ->select(['id', 'heat_sheet_json', 'timekeeper_json'])
            ->where(['meet_id' => $id]);
        if ($sessionId) {
            $sessQuery->where(['MeetSessions.id' => $sessionId]);
        }
        $rawSessions = $sessQuery->all()->toList();

        // Build per-lane data per session, carrying timekeeper config alongside
        $laneData = []; // [lane_num => [entry, ...]]
        $tkConfig  = []; // the timekeeper config for this download (first session found)

        foreach ($rawSessions as $rs) {
            if (empty($rs->heat_sheet_json)) continue;
            $heatData = json_decode($rs->heat_sheet_json, true);
            if (!$heatData) continue;
            $sessionTk = !empty($rs->timekeeper_json) ? (json_decode($rs->timekeeper_json, true) ?? []) : [];
            if (empty($tkConfig)) $tkConfig = $sessionTk;

            $timekeepersPerLane = max(1, min(6, (int)($sessionTk['timekeepers_per_lane'] ?? 2)));
            $splitsConfig       = $sessionTk['splits'] ?? [];

            $sessionLaneNums = $heatData['lane_nums'] ?? [];

            foreach ($heatData['events'] as $evt) {
                $evtId     = $evt['id'] ?? null;
                $evtSplits = ($evtId && !empty($splitsConfig[$evtId]['enabled']))
                    ? (int)($splitsConfig[$evtId]['interval'] ?? 50)
                    : 0;

                foreach ($evt['heats'] as $heat) {
                    // Index present lane rows by lane number
                    $laneMap = [];
                    foreach ($heat['lanes'] as $laneRow) {
                        $ln = $laneRow['lane'] ?? null;
                        if ($ln !== null) $laneMap[$ln] = $laneRow;
                    }

                    // Emit one entry per session lane — synthesise empty rows for absent lanes
                    foreach ($sessionLaneNums as $ln) {
                        $laneRow = $laneMap[$ln] ?? ['lane' => $ln, 'empty' => true];
                        $laneData[$ln][] = [
                            'session'        => $heatData,
                            'event'          => $evt,
                            'heat'           => $heat,
                            'lane_entry'     => $laneRow,
                            'empty'          => $laneRow['empty'] ?? true,
                            'timekeepers'    => $timekeepersPerLane,
                            'split_interval' => $evtSplits,
                        ];
                    }
                }
            }
        }

        if (empty($laneData)) {
            $this->Flash->error(__('No saved heat sheet found. Please generate and save a heat sheet first.'));

            return $this->redirect(['action' => 'times', $id]);
        }

        ksort($laneData);

        $safeName = preg_replace('/[^a-zA-Z0-9_\-]/', '_', $meet->name ?? 'timer-sheet');
        $filename  = 'timer-sheet-' . $safeName . '-' . date('Ymd') . '.pdf';

        $this->viewBuilder()
            ->setClassName('CakePdf.Pdf')
            ->setLayout('default')
            ->setOption('pdfConfig', [
                'download' => true,
                'filename' => $filename,
                'engine'   => [
                    'className' => 'CakePdf.DomPdf',
                    'options'   => [
                        'isPhpEnabled'      => false,
                        'isRemoteEnabled'   => false,
                        'defaultPaperSize'  => 'letter',
                        'defaultPaperOrientation' => 'portrait',
                        'dpi'               => 150,
                    ],
                ],
            ]);

        $this->set(compact('meet', 'laneData'));
        $this->set('title', $meet->name ?? '');

        return null;
    }

    /**
     * Relay management — create/assign relay teams per session event.
     */
    public function relayManagement(int $id): void
    {
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

        // Sessions with their relay events and existing teams
        $sessions = $this->fetchTable('MeetSessions')
            ->find('translations')
            ->contain([
                'MeetSessionEvents' => fn($q) => $q
                    ->contain([
                        'SwimEvents' => [
                            'SwimEventDefinitions' => ['SwimStrokes', 'SwimRelaySizes'],
                            'SwimGenders',
                        ],
                        'MeetRelayTeams' => fn($q2) => $q2->contain([
                            'MeetRelayTeamMembers' => ['MeetSwimmers' => ['SwimGenders']],
                        ]),
                    ])
                    ->orderBy(['MeetSessionEvents.event_number' => 'ASC', 'MeetSessionEvents.event_letter' => 'ASC']),
            ])
            ->where(['MeetSessions.meet_id' => $id])
            ->orderBy(['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC'])
            ->all()->toList();

        // Filter sessions to only those with relay events
        $sessionsWithRelays = array_filter($sessions, function ($sess) {
            foreach ($sess->meet_session_events ?? [] as $evt) {
                if (!empty($evt->swim_event?->swim_event_definition?->is_relay)) return true;
            }
            return false;
        });

        // Only swimmers with confirmed + paid (or not_required) registrations
        $regsTable = $this->fetchTable('MeetSwimmerRegistrations');
        $eligibleSwimmerIds = $regsTable->find()
            ->select(['MeetSwimmerRegistrations.meet_swimmer_id'])
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $id]))
            ->where([
                'MeetSwimmerRegistrations.registration_status' => 'confirmed',
                'MeetSwimmerRegistrations.payment_status IN'   => ['paid', 'not_required'],
            ])
            ->all()
            ->map(fn($r) => $r->meet_swimmer_id)
            ->toList();

        $swimmers = empty($eligibleSwimmerIds) ? [] : $this->fetchTable('MeetSwimmers')
            ->find()
            ->contain(['SwimGenders'])
            ->where(['MeetSwimmers.id IN' => $eligibleSwimmerIds])
            ->orderBy(['last_name' => 'ASC', 'first_name' => 'ASC'])
            ->all()->toList();

        $this->set(compact('meet', 'sessions', 'sessionsWithRelays', 'swimmers'));
        $this->set('title', __('Relay Management: {0}', hd($meet->name ?? '')));
    }

    /**
     * AJAX: Save (create or update) a relay team.
     * POST /admin/meet/meets/save-relay-team
     * Returns JSON {success, team_id, team_name}
     */
    public function saveRelayTeam(): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $data       = $this->request->getData();
        $teamId     = !empty($data['id']) ? (int)$data['id'] : null;
        $seId       = (int)($data['meet_session_event_id'] ?? 0);
        $teamName   = trim($data['team_name'] ?? '');
        $clubCode   = trim($data['club_code']  ?? '');
        $seed       = SwimTime::parse((string)($data['seed_time'] ?? ''));

        if (!$seId) {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode(['success' => false, 'error' => 'Missing event ID']));
        }

        $table = $this->fetchTable('MeetRelayTeams');
        $team  = $teamId ? $table->get($teamId) : $table->newEmptyEntity();
        $team  = $table->patchEntity($team, [
            'meet_session_event_id' => $seId,
            'team_name'   => $teamName ?: null,
            'club_code'   => $clubCode ?: null,
            'seed_time'   => $seed,
        ]);

        if ($table->save($team)) {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode(['success' => true, 'team_id' => $team->id, 'team_name' => $team->team_name]));
        }
        return $this->response->withType('application/json')
            ->withStringBody(json_encode(['success' => false, 'error' => 'Could not save team', 'errors' => $team->getErrors()]));
    }

    /**
     * AJAX: Delete a relay team.
     * POST /admin/meet/meets/delete-relay-team
     */
    public function deleteRelayTeam(): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $teamId = (int)($this->request->getData('team_id') ?? 0);
        $table  = $this->fetchTable('MeetRelayTeams');

        try {
            $team = $table->get($teamId);
            $table->delete($team);
            return $this->response->withType('application/json')->withStringBody(json_encode(['success' => true]));
        } catch (\Exception $e) {
            return $this->response->withType('application/json')->withStringBody(json_encode(['success' => false, 'error' => $e->getMessage()]));
        }
    }

    /**
     * AJAX: Set a swimmer in a relay team position (upsert).
     * POST /admin/meet/meets/set-relay-member
     * Body: team_id, position, meet_swimmer_id (or empty to remove)
     */
    public function setRelayMember(): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        $data       = $this->request->getData();
        $teamId     = (int)($data['team_id']        ?? 0);
        $position   = (int)($data['position']       ?? 0);
        $swimmerId  = trim($data['meet_swimmer_id'] ?? '');

        if (!$teamId || !$position) {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode(['success' => false, 'error' => 'Missing params']));
        }

        $table   = $this->fetchTable('MeetRelayTeamMembers');
        $existing = $table->find()->where(['meet_relay_team_id' => $teamId, 'position' => $position])->first();

        if (!$swimmerId) {
            // Remove the member from this slot
            if ($existing) $table->delete($existing);
            return $this->response->withType('application/json')->withStringBody(json_encode(['success' => true]));
        }

        // Gender validation against the event
        $team      = $this->fetchTable('MeetRelayTeams')->get($teamId, contain: ['MeetSessionEvents' => ['SwimEvents' => ['SwimGenders']]]);
        $eventGender = strtolower($team->meet_session_event?->swim_event?->swim_gender?->name ?? '');
        if ($eventGender !== 'mixed' && $eventGender !== '') {
            $swimmer = $this->fetchTable('MeetSwimmers')->get($swimmerId, contain: ['SwimGenders']);
            $swimmerGender = strtolower($swimmer->swim_gender?->name ?? '');
            if ($swimmerGender && $swimmerGender !== $eventGender) {
                return $this->response->withType('application/json')
                    ->withStringBody(json_encode(['success' => false,
                        'error' => __('Swimmer gender ({0}) does not match event gender ({1}).',
                            ucfirst($swimmerGender), ucfirst($eventGender))]));
            }
        }

        $member = $existing ?? $table->newEmptyEntity();
        $member = $table->patchEntity($member, [
            'meet_relay_team_id' => $teamId,
            'meet_swimmer_id'    => $swimmerId,
            'position'           => $position,
        ]);

        if ($table->save($member)) {
            $swimmer  = $this->fetchTable('MeetSwimmers')->get($swimmerId);
            $fullName = trim(($swimmer->first_name ?? '') . ' ' . ($swimmer->last_name ?? ''));
            return $this->response->withType('application/json')
                ->withStringBody(json_encode(['success' => true, 'swimmer_name' => $fullName]));
        }
        return $this->response->withType('application/json')
            ->withStringBody(json_encode(['success' => false, 'errors' => $member->getErrors()]));
    }

    /**
     * Times — timekeeper sheet configuration and time entry per session.
     *
     * GET:  Show config form + sheet (if saved config exists).
     * POST: Save config and render sheet.
     */
    public function times(int $id): ?\Cake\Http\Response
    {
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

        $sessionsTable = $this->fetchTable('MeetSessions');

        // On POST: save config for the submitted session then redirect back
        if ($this->request->is('post')) {
            $posted    = $this->request->getData();
            $sessionId = (int)($posted['session_id'] ?? 0);
            if ($sessionId) {
                $sess   = $sessionsTable->get($sessionId);
                $config = [
                    'timekeepers_per_lane' => max(1, min(5, (int)($posted['timekeepers_per_lane'] ?? 3))),
                    'has_automatic_timing' => !empty($posted['has_automatic_timing']),
                    'splits'               => [],
                ];
                foreach ((array)($posted['splits'] ?? []) as $seId => $sc) {
                    $config['splits'][(int)$seId] = [
                        'enabled'  => !empty($sc['enabled']),
                        'interval' => max(1, (int)($sc['interval'] ?? 50)),
                    ];
                }
                $sess->timekeeper_json = json_encode($config);
                $sessionsTable->save($sess);
                $this->Flash->success(__('Timekeeper configuration saved.'));
            }
            return $this->redirect('/admin/meet/meets/times/' . $id);
        }

        // Load sessions with their heat_sheet_json and timekeeper_json
        $sessions = $sessionsTable
            ->find('translations')
            ->contain(['SwimCourses'])
            ->where(['meet_id' => $id])
            ->orderBy(['date' => 'ASC', 'start_time' => 'ASC'])
            ->all()->toList();

        $this->set(compact('meet', 'sessions'));
        $this->set('title', __('Times: {0}', hd($meet->name ?? '')));
        return null;
    }

    /**
     * AJAX: Save time entries from the online timekeeper sheet.
     * POST /admin/meet/meets/save-time-entries/{id}
     * Expects: entries[] each with meet_session_event_id, heat, lane, swimmer_id, times[], splits[]
     */
    public function saveTimeEntries(int $id): \Cake\Http\Response
    {
        $this->request->allowMethod('post');
        $this->disableAutoRender();

        // Accepts both application/json and form-encoded bodies
        $raw     = $this->request->getData();
        if (empty($raw) && ($body = $this->request->getBody()->getContents())) {
            $raw = json_decode($body, true) ?? [];
        }
        $entries = $raw['entries'] ?? [];

        if (empty($entries)) {
            return $this->response->withType('application/json')
                ->withStringBody(json_encode(['success' => true, 'saved' => 0]));
        }

        $meet = $this->Meets->find()->where(['Meets.id' => $id])->contain(['MeetSessions'])->firstOrFail();

        $timeEntriesTable  = $this->fetchTable('SwimTimeEntries');
        $splitsTable       = $this->fetchTable('SwimTimeEntrySplits');
        $swimmersTable     = $this->fetchTable('MeetSwimmers');
        $ageGroupsTable    = $this->fetchTable('SwimAgeGroups');

        $meetDate  = $meet->start_datetime?->format('Y-m-d') ?? date('Y-m-d');
        $meetDt    = new \Cake\I18n\DateTime($meetDate);
        $ageGroups = $ageGroupsTable->find('translations')->orderBy(['min_age' => 'ASC'])->all()->toList();

        $saved = 0;
        foreach ($entries as $entry) {
            $swimmerId   = $entry['swimmer_id'] ?? null;
            $seId        = (int)($entry['meet_session_event_id'] ?? 0);
            $invalidCode = isset($entry['invalid_reason_code'])
                ? strtoupper(trim((string)$entry['invalid_reason_code']))
                : null;
            $invalidCode = $invalidCode ?: null;
            $isValid     = $invalidCode === null;
            $timeMs      = $isValid ? $this->_computeOfficialTime($entry) : null;

            if (!$swimmerId || !$seId) continue;
            if ($isValid && $timeMs === null) continue; // skip entries with no time and no DQ code

            // Load session event to get swim_event_id and meet_id date
            $se = $this->fetchTable('MeetSessionEvents')
                ->find()->contain(['MeetSessions', 'SwimEvents'])->where(['MeetSessionEvents.id' => $seId])->first();
            if (!$se) continue;

            $swimmer = $swimmersTable->find()->contain(['SwimGenders'])->where(['id' => $swimmerId])->first();
            if (!$swimmer) continue;

            // Resolve age / age group
            $dob = $swimmer->date_of_birth;
            $age = $dob ? (int)(new \Cake\I18n\DateTime($dob->format('Y-m-d')))->diff($meetDt)->y : null;
            $ageGroupId = null;
            if ($age !== null) {
                foreach ($ageGroups as $ag) {
                    if ($age >= ($ag->min_age ?? 0) && ($ag->max_age === null || $age <= $ag->max_age)) {
                        $ageGroupId = $ag->id;
                        break;
                    }
                }
            }

            // The timekeeper sheet works in milliseconds, but swim_time_entries.time is
            // centiseconds -- what MsoService::parseTime() produces and what the club
            // records board and SwimmerStats::fmtTime() read. Storing milliseconds here
            // made a 31.00 s swim ten times too slow to ever be a record.
            $timeEntry = $timeEntriesTable->newEntity([
                'swim_event_id'       => $se->swim_event_id,
                'meet_id'             => $id,
                'date'                => $se->meet_session?->date?->format('Y-m-d') ?? $meetDate,
                'time'                => $timeMs === null ? null : intdiv($timeMs, 10),
                'is_valid'            => $isValid,
                'invalid_reason_code' => $invalidCode,
                'swim_gender_id'      => $swimmer->swim_gender_id ?? 1,
                'swim_age_group_id'   => $ageGroupId ?? 1,
                'club_code'           => $swimmer->club_code ?? null,
                'is_editable'         => true,
            ]);

            if ($timeEntriesTable->save($timeEntry)) {
                // Save swimmers link
                $this->fetchTable('SwimTimeEntrySwimmers')->save(
                    $this->fetchTable('SwimTimeEntrySwimmers')->newEntity([
                        'swim_time_entry_id' => $timeEntry->id,
                        'meet_swimmer_id'    => $swimmerId,
                    ])
                );

                /*
                 * Save splits. The sheet's "Split @ 50m" box is the clock at that wall, so each
                 * value is the cumulative time; the lap is the difference from the one before.
                 * Both columns used to get the clock reading, so every lap read as the running
                 * total. Centiseconds, as above, to match the imported splits in this table.
                 */
                $splitTimes = [];
                foreach ($entry['splits'] ?? [] as $dist => $splitMs) {
                    $splitMs = $this->_cleanMs($splitMs);
                    if ($splitMs !== null) {
                        $splitTimes[$dist] = intdiv($splitMs, 10);
                    }
                }
                foreach (SwimTime::splits($splitTimes) as $dist => $split) {
                    $splitsTable->save($splitsTable->newEntity([
                        'swim_time_entry_id' => $timeEntry->id,
                        'distance'           => (float)$dist,
                        'lap_time'           => $split['lap'],
                        'cumulative_time'    => $split['cumulative'],
                    ]));
                }
                $saved++;
            }
        }

        return $this->response->withType('application/json')
            ->withStringBody(json_encode(['success' => true, 'saved' => $saved]));
    }

    // ─── Heat sheet helpers ───────────────────────────────────────────────────

    /**
     * Return the current total registration-event count for staleness detection.
     */
    private function _getMeetRegCount(int $meetId): int
    {
        return (int)$this->fetchTable('MeetRegistrationEvents')
            ->find()
            ->matching('MeetSessionEvents', fn($q) => $q
                ->matching('MeetSessions', fn($q2) => $q2->where(['meet_id' => $meetId])))
            ->count();
    }

    /**
     * Build a normalized (JSON-serializable) heat sheet.
     * Same logic as _buildHeatSheet() but returns plain arrays instead of entities.
     */
    private function _buildNormalizedHeatSheet(int $meetId, \App\Model\Entity\Meet $meet, array $cfg): array
    {
        $entitySessions = $this->_buildHeatSheet($meetId, $meet, $cfg);

        $result       = [];
        $totalRegCount = $this->_getMeetRegCount($meetId);
        $now           = (new \DateTimeImmutable())->format(\DateTime::ATOM);

        foreach ($entitySessions as $sd) {
            $session = $sd['session'];
            $events  = $sd['events'];

            $indHeatCount   = 0;
            $relayHeatCount = 0;
            $normEvents     = [];

            foreach ($events as $evtData) {
                $evt      = $evtData['event'];
                $isRelay  = !empty($evt->swim_event?->swim_event_definition?->is_relay);
                $normHeats = [];

                foreach ($evtData['heats'] as $heat) {
                    $normLanes = [];
                    foreach ($heat['lanes'] as $lane) {
                        if ($isRelay && isset($lane['team'])) {
                            $team = $lane['team'];
                            $members = [];
                            foreach ($team->meet_relay_team_members ?? [] as $m) {
                                $members[] = [
                                    'position'   => $m->position,
                                    'swimmer_id' => $m->meet_swimmer_id,
                                    'name'       => trim(($m->meet_swimmer?->first_name ?? '') . ' ' . ($m->meet_swimmer?->last_name ?? '')),
                                ];
                            }
                            $normLanes[] = [
                                'lane'        => $lane['lane'],
                                'empty'       => false,
                                'team_id'     => $team->id,
                                'team_name'   => $team->team_name,
                                'club_code'   => $team->club_code,
                                'seed_time'   => $team->seed_time,
                                'team_members'=> $members,
                            ];
                        } else {
                            $swimmer = $lane['swimmer'] ?? null;
                            $normLanes[] = [
                                'lane'        => $lane['lane'],
                                'empty'       => ($swimmer === null),
                                'swimmer_id'  => $swimmer?->id,
                                'first_name'  => $swimmer?->first_name ?? '',
                                'last_name'   => $swimmer?->last_name  ?? '',
                                'club_code'   => $lane['club_code'] ?? null,
                                'age_group'   => $lane['age_group'] ?? '—',
                                'gender'      => $lane['gender']    ?? null,
                                'seed_time'   => $lane['seed_time'] ?? null,
                                'team_id'     => null,
                                'team_name'   => null,
                                'team_members'=> null,
                            ];
                        }
                    }

                    $normHeats[] = [
                        'heat_number' => $heat['heat_number'],
                        'start_time'  => $heat['start_time'],
                        'start_sec'   => $heat['start_sec'],
                        'lanes'       => $normLanes,
                    ];

                    if ($isRelay) $relayHeatCount++;
                    else          $indHeatCount++;
                }

                $normEvents[] = [
                    'id'           => $evt->id,
                    'event_number' => $evt->event_code,
                    'label'        => $this->_heatEventLabel($evt),
                    'is_relay'     => $isRelay,
                    'is_mixed'     => $evtData['is_mixed'],
                    'lane_nums'    => $evtData['lane_nums'],
                    'heats'        => $normHeats,
                ];
            }

            $result[] = [
                'session_id'    => $session->id,
                'session_name'  => $session->name ?? '',
                'session_date'  => $session->date?->format('Y-m-d'),
                'session_start' => $session->start_time?->i18nFormat(\IntlDateFormatter::SHORT),
                'lane_nums'     => $sd['lane_nums'],
                'events'        => $normEvents,
                'meta'          => [
                    'generated_at'          => $now,
                    'config'                => $cfg,
                    'swimmer_count'         => $totalRegCount,
                    'individual_heat_count' => $indHeatCount,
                    'relay_heat_count'      => $relayHeatCount,
                    'reg_count_at_gen'      => $totalRegCount,
                    // Every seed_time in the lanes below; sheets saved before it was said were
                    // converted by the SeedTimesInCentiseconds migration.
                    'seed_unit'             => 'cs',
                ],
            ];
        }

        return $result;
    }

    /**
     * Persist normalized session data into each session's heat_sheet_json column.
     */
    private function _saveHeatSheetJson(array $normalizedSessions, array $config, int $meetId): void
    {
        $sessionsTable = $this->fetchTable('MeetSessions');
        foreach ($normalizedSessions as $sd) {
            try {
                $sess = $sessionsTable->get($sd['session_id']);
                $sess->heat_sheet_json = json_encode($sd, JSON_UNESCAPED_UNICODE);
                $sessionsTable->save($sess);
            } catch (\Exception $e) {
                // best-effort; don't let a save failure kill the response
            }
        }
    }

    /**
     * Build a human-readable event label from a MeetSessionEvent entity.
     */
    private function _heatEventLabel(\App\Model\Entity\MeetSessionEvent $evt): string
    {
        $def    = $evt->swim_event?->swim_event_definition;
        $stroke = $def?->swim_stroke?->name ?? '';
        $gender = $evt->swim_event?->swim_gender?->name ?? '';
        $dist   = $def?->distance !== null ? ((int)$def->distance) . 'm' : '';
        $parts  = array_filter([$dist, $stroke]);
        $label  = implode(' ', $parts);
        if ($gender && strtolower($gender) !== 'mixed') $label .= ' (' . $gender . ')';
        elseif (strtolower($gender) === 'mixed')        $label .= ' (Mixed)';
        return $label ?: 'Event';
    }

    /**
     * Compute the official time from a timekeeper entry array.
     * Rules (in priority order):
     *  a) Automatic timing present → use it.
     *  b) 3 manual times → median.
     *  c) 2 manual times → average.
     *  d) 1 manual time → use it.
     */
    private function _computeOfficialTime(array $entry): ?int
    {
        $auto   = $this->_cleanMs($entry['auto_time'] ?? null);
        if ($auto !== null) return $auto;

        $manual = [];
        foreach ((array)($entry['times'] ?? []) as $t) {
            $ms = $this->_cleanMs($t);
            if ($ms !== null) $manual[] = $ms;
        }

        $count = count($manual);
        if ($count === 0) return null;
        if ($count === 1) return $manual[0];
        sort($manual);
        if ($count === 2) return (int)round(($manual[0] + $manual[1]) / 2);
        // 3 or more: return median
        return $manual[(int)floor($count / 2)];
    }

    /**
     * Parse a "M:SS.HH" or "SS.HH" time string (or raw ms integer) to milliseconds.
     * Returns null for empty/invalid inputs.
     */
    private function _cleanMs(mixed $val): ?int
    {
        if ($val === null || $val === '') return null;
        if (is_int($val))   return $val;
        if (is_float($val)) return (int)round($val * 1000);
        $s = trim((string)$val);
        if ($s === '' || $s === '0') return null;
        // Accept raw integer ms strings
        if (ctype_digit($s)) return (int)$s;
        // M:SS.HH or SS.HH
        if (preg_match('/^(?:(\d+):)?(\d+)\.(\d{1,2})$/', $s, $m)) {
            $min = isset($m[1]) ? (int)$m[1] : 0;
            $sec = (int)$m[2];
            $hun = (int)str_pad($m[3], 2, '0');
            return ($min * 60 + $sec) * 1000 + $hun * 10;
        }
        return null;
    }

    /**
     * Build the full heat-sheet data structure for a meet.
     * Returns an array of sessions, each containing events, each containing heats,
     * each containing lane assignments.
     *
     * Lane count is derived per session from meet_sessions.lanes (JSON array of lane
     * numbers in use). Falls back to facilities.lanes (total lanes, using 1..N) if the
     * session has no lane list set.
     */
    private function _buildHeatSheet(int $meetId, \App\Model\Entity\Meet $meet, array $cfg): array
    {
        $ageMode   = $cfg['optimization'] === 'age_group';
        $meetDate  = $meet->start_datetime?->format('Y-m-d') ?? date('Y-m-d');
        $ageGroups = $this->fetchTable('SwimAgeGroups')
            ->find('translations')
            ->orderBy(['SwimAgeGroups.min_age' => 'ASC'])
            ->all()->toList();

        $rawSessions = $this->fetchTable('MeetSessions')
            ->find('translations')
            ->contain([
                'Places',   // needed to fall back on facility lane count
                'MeetSessionEvents' => fn($q) => $q
                    ->contain([
                        'SwimEvents' => [
                            'SwimEventDefinitions' => ['SwimStrokes', 'SwimEventTypes'],
                            'SwimGenders',
                        ],
                        'MeetRegistrationEvents' => fn($q2) => $q2
                            ->contain(['MeetSwimmerRegistrations' => ['MeetSwimmers' => ['SwimGenders']]]),
                        'MeetRelayTeams' => fn($q3) => $q3
                            ->contain(['MeetRelayTeamMembers' => ['MeetSwimmers' => ['SwimGenders']]]),
                    ])
                    ->orderBy(['MeetSessionEvents.event_number' => 'ASC', 'MeetSessionEvents.event_letter' => 'ASC']),
            ])
            ->where(['MeetSessions.meet_id' => $meetId])
            ->orderBy(['MeetSessions.date' => 'ASC', 'MeetSessions.start_time' => 'ASC'])
            ->all()->toList();

        $sessions = [];
        foreach ($rawSessions as $session) {
            // ── Resolve lane numbers for this session ─────────────────────────
            $laneNums = $this->_resolveLanesForSession($session);
            if (empty($laneNums)) {
                continue; // can't build heats without lane info
            }
            $laneOrder = $this->_centerOutLanes($laneNums);
            $laneCount = count($laneNums);

            // ── Calculate session start in seconds from midnight ──────────────
            $currentSec = 0;
            if ($session->start_time) {
                $t = $session->start_time;
                $currentSec = (int)$t->format('H') * 3600
                            + (int)$t->format('i') * 60
                            + (int)$t->format('s');
            }

            // ── Build merged list of events + pauses, sorted by display/sort order ──
            $pauseData = json_decode($session->pauses ?? '[]', true) ?? [];
            $items = [];
            foreach ($session->meet_session_events as $evt) {
                $items[] = [
                    'type'       => 'event',
                    'sort_order' => (int)($evt->display_order ?? $evt->event_number ?? 0),
                    'evt'        => $evt,
                ];
            }
            foreach ($pauseData as $p) {
                $items[] = [
                    'type'             => 'pause',
                    'sort_order'       => (int)($p['sort_order'] ?? 0),
                    'duration_minutes' => (int)($p['duration_minutes'] ?? 5),
                ];
            }
            usort($items, fn($a, $b) => $a['sort_order'] <=> $b['sort_order']);

            $builtEvents = [];
            foreach ($items as $item) {
                // Pauses add their duration on top of the normal between-events gap
                if ($item['type'] === 'pause') {
                    $currentSec += $item['duration_minutes'] * 60;
                    continue;
                }

                $evt     = $item['evt'];
                $isRelay = !empty($evt->swim_event?->swim_event_definition?->is_relay);
                $isMixed = strtolower($evt->swim_event?->swim_gender?->name ?? '') === 'mixed';

                if ($isRelay) {
                    $teams = $evt->meet_relay_teams ?? [];
                    if (empty($teams)) {
                        continue;
                    }
                    $heats = $this->_splitRelayTeamsIntoHeats($teams, $laneCount, $laneOrder);
                } else {
                    $entries = $evt->meet_registration_events ?? [];
                    if (empty($entries)) {
                        continue;
                    }

                    // Sort entries for seeding
                    $sorted = $this->_sortEntriesForSeeding($entries, $ageMode, $meetDate, $ageGroups);

                    // Split into heats (short heat first if not evenly divisible)
                    $heats = $this->_splitIntoHeats($sorted, $laneCount, $laneOrder);
                }

                // Assign start times
                foreach ($heats as &$heat) {
                    $heat['start_time'] = $this->_formatSeconds($currentSec);
                    $heat['start_sec']  = $currentSec;

                    // Find slowest (max) seed time among timed swimmers in this heat
                    $maxSeed = null;
                    foreach ($heat['lanes'] as $row) {
                        if ($row['seed_time'] !== null && ($maxSeed === null || $row['seed_time'] > $maxSeed)) {
                            $maxSeed = $row['seed_time'];
                        }
                    }

                    if ($maxSeed !== null) {
                        // At least one timed swimmer: slowest seed (centiseconds) + NT buffer %
                        $heatDurSec = (int)ceil($maxSeed / 100 * (1 + $cfg['nt_buffer_percent'] / 100));
                    } else {
                        // All-NT heat: use per-event NT time if provided
                        $heatDurSec = $cfg['nt_event_times'][$evt->id] ?? 0;
                        if ($heatDurSec === 0) {
                            // No NT time provided — start time is unreliable from here on
                            $heat['start_time'] = null;
                        }
                    }

                    $currentSec += $heatDurSec > 0
                        ? $heatDurSec + $cfg['break_between_heats']
                        : $cfg['break_between_heats'];
                }
                unset($heat);

                // After all heats of this event: swap last between_heats for between_events
                $currentSec += $cfg['break_between_events'] - $cfg['break_between_heats'];

                $builtEvents[] = [
                    'event'    => $evt,
                    'is_mixed' => $isMixed,
                    'heats'    => $heats,
                    'lane_nums'=> $laneNums,
                ];
            }

            if (!empty($builtEvents)) {
                $sessions[] = [
                    'session'   => $session,
                    'events'    => $builtEvents,
                    'lane_nums' => $laneNums,
                ];
            }
        }

        return $sessions;
    }

    /**
     * Resolve the ordered list of lane numbers in use for a session.
     *
     * Priority:
     * 1. meet_sessions.lanes — JSON array of specific lane numbers (e.g. [2,3,4,5,6,7])
     * 2. facilities.lanes    — total lane count; assume lanes 1..N are all in use
     *
     * Returns a sorted array of integers, e.g. [1,2,3,4,5,6,7,8].
     * Returns [] if neither source is available.
     */
    private function _resolveLanesForSession(\App\Model\Entity\MeetSession $session): array
    {
        // Try session-level JSON lane list first
        $raw = $session->lanes ?? null;
        if ($raw !== null && $raw !== '') {
            $decoded = is_array($raw) ? $raw : json_decode($raw, true);
            if (is_array($decoded) && !empty($decoded)) {
                $nums = array_values(array_filter(array_map('intval', $decoded)));
                sort($nums);
                return $nums;
            }
        }

        // Fall back to facility total lane count
        $totalLanes = (int)($session->place?->lanes ?? 0);
        if ($totalLanes > 0) {
            return range(1, $totalLanes);
        }

        return [];
    }

    /**
     * Sort registration entries for seeding.
     * Returns array of wrapped rows: ['entry'=>..., 'age'=>N, 'age_group'=>'...', 'seed_time'=>N|null]
     * - 'time' mode: NT last, then slowest→fastest (largest seed_time first)
     * - 'age_group' mode: youngest age group first, then slowest→fastest within group
     */
    private function _sortEntriesForSeeding(array $entries, bool $ageMode, string $meetDate, array $ageGroups = []): array
    {
        $wrapped = array_map(function ($entry) use ($meetDate, $ageGroups) {
            $dob = $entry->meet_swimmer_registration?->meet_swimmer?->date_of_birth;
            $age = null;
            if ($dob) {
                $meetDt = new \Cake\I18n\DateTime($meetDate);
                $dobDt  = new \Cake\I18n\DateTime($dob->format('Y-m-d'));
                $age    = (int)$dobDt->diff($meetDt)->y;
            }
            $ageGroupLabel = '—';
            if ($age !== null) {
                foreach ($ageGroups as $ag) {
                    $min = $ag->min_age ?? 0;
                    $max = $ag->max_age;
                    if ($age >= $min && ($max === null || $age <= $max)) {
                        $ageGroupLabel = $ag->label ?? '—';
                        break;
                    }
                }
            }
            return [
                'entry'     => $entry,
                'age'       => $age,
                'age_group' => $ageGroupLabel,
                'seed_time' => $entry->seed_time,
            ];
        }, $entries);

        // No time last (the slowest heat), otherwise slowest first; in age mode, by age group first.
        $bySeed = function (array $a, array $b): int {
            return [$a['seed_time'] === null, $b['seed_time'] ?? 0]
                <=> [$b['seed_time'] === null, $a['seed_time'] ?? 0];
        };
        if ($ageMode) {
            usort($wrapped, function (array $a, array $b) use ($bySeed): int {
                return strcmp($a['age_group'], $b['age_group']) ?: $bySeed($a, $b);
            });
        } else {
            usort($wrapped, $bySeed);
        }

        return $wrapped;
    }

    /**
     * Split relay teams into heats using center-out lane assignment.
     * Teams are sorted by seed_time (slowest first, NT last).
     */
    private function _splitRelayTeamsIntoHeats(array $teams, int $laneCount, array $laneOrder): array
    {
        // Sort: timed teams slowest first, NT teams at the end
        usort($teams, function ($a, $b): int {
            return [$a->seed_time === null, $b->seed_time ?? 0] <=> [$b->seed_time === null, $a->seed_time ?? 0];
        });

        $n         = count($teams);
        $heatCount = (int)ceil($n / $laneCount);
        $remainder = $n % $laneCount;
        $chunks    = [];
        $offset    = 0;
        for ($h = 0; $h < $heatCount; $h++) {
            $size     = $h === 0 && $remainder > 0 ? $remainder : $laneCount;
            $chunks[] = array_slice($teams, $offset, $size);
            $offset  += $size;
        }

        $heats = [];
        foreach ($chunks as $hIdx => $chunk) {
            $reversed = array_reverse($chunk);
            $lanes    = [];
            foreach ($reversed as $pos => $team) {
                $lanes[] = [
                    'lane'      => $laneOrder[$pos] ?? ($pos + 1),
                    'team'      => $team,
                    'seed_time' => $team->seed_time,
                ];
            }
            usort($lanes, fn($a, $b) => $a['lane'] - $b['lane']);

            $heats[] = [
                'heat_number' => $hIdx + 1,
                'lanes'       => $lanes,
                'start_time'  => null,
                'start_sec'   => 0,
            ];
        }
        return $heats;
    }

    /**
     * Split sorted wrapped entries into heats, assign center-out lanes.
     * Returns array of heats, each: ['heat_number' => N, 'lanes' => [...row...]]
     */
    private function _splitIntoHeats(array $sorted, int $laneCount, array $laneOrder): array
    {
        $n         = count($sorted);
        $heatCount = (int)ceil($n / $laneCount);
        $remainder = $n % $laneCount;

        // Build chunks: short heat first (remainder swimmers), then full heats
        $chunks = [];
        $offset = 0;
        for ($h = 0; $h < $heatCount; $h++) {
            $size     = ($h === 0 && $remainder > 0) ? $remainder : $laneCount;
            $chunks[] = array_slice($sorted, $offset, $size);
            $offset  += $size;
        }

        $heats = [];
        foreach ($chunks as $hIdx => $chunk) {
            // Within heat: fastest swimmers get center lanes → reverse so fastest is first
            $reversed = array_reverse($chunk);
            $lanes    = [];
            foreach ($reversed as $pos => $item) {
                $entry   = $item['entry'];
                $swimmer = $entry->meet_swimmer_registration?->meet_swimmer ?? null;
                $lanes[] = [
                    'lane'      => $laneOrder[$pos] ?? ($pos + 1),
                    'entry'     => $entry,
                    'swimmer'   => $swimmer,
                    'seed_time' => $item['seed_time'],
                    'age'       => $item['age'],
                    'age_group' => $item['age_group'],
                    'gender'    => $swimmer?->swim_gender?->name ?? null,
                    'club_code' => $swimmer?->club_code ?? null,
                ];
            }
            // Sort by lane number for display
            usort($lanes, fn($a, $b) => $a['lane'] - $b['lane']);

            $heats[] = [
                'heat_number' => $hIdx + 1,
                'lanes'       => $lanes,
                'start_time'  => null,
                'start_sec'   => 0,
            ];
        }

        return $heats;
    }

    /**
     * Generate center-out lane assignment order from a sorted array of actual lane numbers.
     *
     * The fastest swimmer in a heat gets the center lane; subsequent assignments
     * alternate right then left from the center.
     *
     * Examples:
     *   [1,2,3,4,5,6,7,8] → [4,5,3,6,2,7,1,8]
     *   [2,3,4,5,6,7]     → [4,5,3,6,2,7]
     *   [1,3,5,7,9]       → [5,7,3,9,1]
     *
     * @param int[] $laneNums  Sorted array of lane numbers in use.
     * @return int[]           Lane numbers in center-out assignment order.
     */
    private function _centerOutLanes(array $laneNums): array
    {
        sort($laneNums);
        $n = count($laneNums);
        if ($n === 0) return [];

        // Left-center index (0-based): for N=8 → idx 3 (lane 4); for N=6 → idx 2 (lane 3)
        $centerIdx = (int)ceil($n / 2) - 1;
        $indices   = [$centerIdx];

        for ($i = 1; $i < $n; $i++) {
            $idx = ($i % 2 === 1)
                ? $centerIdx + (int)ceil($i / 2)    // step right first
                : $centerIdx - (int)floor($i / 2);  // then step left
            if ($idx >= 0 && $idx < $n) {
                $indices[] = $idx;
            }
        }

        return array_map(fn($idx) => $laneNums[$idx], $indices);
    }

    /**
     * Format seconds-from-midnight as H:MM AM/PM.
     */
    private function _formatSeconds(int $sec): string
    {
        $h   = (int)floor($sec / 3600);
        $m   = (int)floor(($sec % 3600) / 60);
        $ampm = $h >= 12 ? 'PM' : 'AM';
        $h12  = $h % 12 ?: 12;
        return sprintf('%d:%02d %s', $h12, $m, $ampm);
    }
}
