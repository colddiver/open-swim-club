<?php
declare(strict_types=1);

namespace App\Controller\Admin\Meet;

use App\Auth\Staff;
use App\Controller\AppController;
use App\Lib\SwimTime;
use App\Model\Entity\Meet;
use App\Model\Table\MeetFilesTable;
use App\Model\Table\MeetsTable;
use App\Model\Table\SwimAgeGroupsTable;
use App\Service\Ai\AiClient;
use App\Service\Ai\AiUnavailableException;
use App\Service\Ai\Task\MeetDocumentExtraction;
use App\Service\Cms\VisualBlocks;
use App\Service\Email\StoreNotices;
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
use App\Service\MeetRuleEngineService;
use App\Service\MeetWizardLoader;
use App\Service\MeetWizardRefused;
use App\Service\MeetWizardSaver;
use App\Service\RequestThrottle;
use App\Service\StoreStockService;
use App\Service\Swim\HeatSheetBuilder;
use Cake\Core\Configure;
use Cake\Datasource\EntityInterface;
use Cake\Http\Response;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\Mailer\MailerAwareTrait;
use Cake\ORM\Query\SelectQuery;
use Cake\Utility\Text;
use Exception;
use Psr\Http\Message\UploadedFileInterface;
use RuntimeException;
use Throwable;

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

        // Remembered while somebody is on the meet's other pages, whose arrow leads here.
        $this->set('returnTo', $this->_wizardExit(
            '/admin/meet/meets/view/' . (int)$id,
            '/admin/meet/meets',
            '~/admin/(?:meet/[\w/-]+|swim/meet-import)/' . (int)$id . '(?![\w-])~',
        ));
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
                'entry_id'         => 'SwimTimeEntries.id',
                'is_relay'         => 'SwimEventDefinitions.is_relay',
                'team_name'        => 'MeetRelayTeams.team_name',
                'user_id'          => 'Users.id',
                'first_name'       => 'Users.first_name',
                'last_name'        => 'Users.last_name',
            ])
            ->innerJoinWith('SwimTimeEntrySwimmers.Users')
            ->innerJoinWith('SwimEvents.SwimEventDefinitions')
            ->leftJoinWith('MeetRelayTeams')
            ->where(['SwimTimeEntries.meet_id' => $meetId, 'SwimTimeEntries.is_valid' => true])
            ->orderBy($entries->wholeMetres($query))
            ->orderBy($entries->strokeOrder($query, $codes))
            ->orderBy(['SwimTimeEntries.time' => 'ASC', 'SwimTimeEntrySwimmers.id' => 'ASC'])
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
            // A relay's distance is the team's: without its own key a 4 × 50 would be among the 200s.
            $key = ((int)$r['distance']) . '|' . $r['stroke_code'] . '|' . ($r['sub_event_name'] ?? '')
                . ($r['is_relay'] ? '|relay' : '');
            if (!isset($resultsByEvent[$key])) {
                $resultsByEvent[$key] = [
                    'distance' => (int)$r['distance'],
                    'stroke'   => $strokeLabels[$r['stroke_code']] ?? $r['stroke_code'],
                    'sub_name' => $r['sub_event_name'] ?: null,
                    'is_relay' => (bool)$r['is_relay'],
                    'entries'  => [],
                ];
            }
            $name = trim($r['first_name'] . ' ' . $r['last_name']);
            $swimmers[$r['user_id']] = $name;
            // A swim has one line, whoever swam it: a relay has a row for each of its members here.
            $line = (int)$r['entry_id'];
            if (isset($resultsByEvent[$key]['entries'][$line])) {
                $resultsByEvent[$key]['entries'][$line]['swimmers'][$r['user_id']] = $name;
                continue;
            }
            $resultsByEvent[$key]['entries'][$line] = $r + [
                'swimmers' => [$r['user_id'] => $name],
                'is_own_club' => $this->fetchTable('SwimServiceClubs')
                    ->isOwnClubCode($r['club_code'], null, $ownCodes),
            ];
        }

        foreach ($resultsByEvent as $key => $event) {
            $resultsByEvent[$key]['entries'] = array_values($event['entries']);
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

                return $this->redirect($this->_safeRedirect(['action' => 'view', $meet->get('id')]));
            }
            $this->Flash->error(__('The form could not be saved because errors were found.'));
        }
        $this->setRecordOptions();
        $this->set(compact('meet'));

        return null;
    }

    /**
     * The quick editor: the meet record's own fields, in one page. Sessions, events, rules, fees by
     * type, volunteering and the store stay with the wizard.
     *
     * @param string $id Meet id.
     * @return \Cake\Http\Response|null
     */
    public function edit(string $id): ?Response
    {
        $meet = $this->Meets->find('translations')->where(['Meets.id' => $id])->firstOrFail();
        if ($this->request->is(['patch', 'post', 'put'])) {
            $meet = $this->Meets->patchEntity($meet, $this->request->getData(), ['fields' => self::RECORD_FIELDS]);
            $userId = $this->request->getAttribute('identity')->id ?? null;
            $meet->set('modified_by', $userId);
            if ($this->Meets->save($meet)) {
                (new MeetFinanceService())->syncSanctionFeeExpense($meet, $userId);
                $this->Flash->success(__('The form has been saved.'));

                return $this->redirect($this->_safeRedirect(['action' => 'view', $meet->get('id')]));
            }
            $this->Flash->error(__('The form could not be saved because errors were found.'));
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
     * @param string $id Meet id.
     */
    public function publish(string $id): Response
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

        return $this->redirect($this->_keepingReturn(['action' => 'view', $meet->get('id')]));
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

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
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

                return $this->redirect($this->_safeRedirect(['action' => 'index']));
            }
        }

        if ($this->Meets->delete($meet)) {
            $this->Flash->success(__('The record has been deleted.'));
        } else {
            $this->Flash->error(__('The record could not be deleted. Please, try again.'));
        }

        return $this->redirect($this->_safeRedirect(['action' => 'index']));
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
        $this->_stepExists($step, 8);
        $session    = $this->request->getSession();
        $wizardData = $session->read('MeetWizard') ?? [];
        $wizardBase = '/admin/meet/meets/wizard';
        $exit = $this->_wizardExit($wizardBase, '');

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
                return $this->_finalizeMeetWizard($wizardData, $exit);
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
                    'SwimRelaySizes',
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
            'exit',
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
        $relaySizeId = $isRelay ? (int)$this->request->getData('relay_size_id') : null;
        $genderIds   = array_filter(array_map('intval', (array)$this->request->getData('gender_ids')));
        $eventTypeId = (int)$this->request->getData('event_type_id'); // 1=Pool, 2=OW

        // The distance as it was typed (open water only); $distance is it in metres.
        $unit   = (string)$this->request->getData('custom_distance_unit');
        $typed  = (float)$this->request->getData('custom_distance_original');
        $custom = $typed > 0 && $unit !== '' ? [
            'custom_distance_original' => $typed,
            'custom_distance_unit' => $unit,
            'custom_distance_in_metres' => $distance,
        ] : [];

        $refuse = fn(string $why): Response => $this->_json(['error' => $why]);
        $size = $isRelay
            ? $this->fetchTable('SwimRelaySizes')->find()->where(['SwimRelaySizes.id' => $relaySizeId])->first()
            : null;
        if (!$strokeId || !$distance || empty($genderIds) || !$eventTypeId) {
            return $refuse(__('Choose a stroke, a distance and at least one gender.'));
        }
        if ($isRelay && $size === null) {
            return $refuse(__('Choose how many swim in the relay.'));
        }

        $defsTable    = $this->fetchTable('SwimEventDefinitions');
        $eventsTable  = $this->fetchTable('SwimEvents');
        $strokesTable = $this->fetchTable('SwimStrokes');
        $gendersTable = $this->fetchTable('SwimGenders');

        // Find or create definition. The catalogue holds one relay for a stroke and distance, whose size
        // is the one it was made with (four when it does not say): another size is not that event.
        $defWhere = [
            'swim_event_type_id' => $eventTypeId,
            'swim_stroke_id'     => $strokeId,
            'distance'           => $distance,
            'is_relay'           => (int)$isRelay,
        ];
        $def = $defsTable->find()->contain(['SwimRelaySizes'])->where($defWhere)->first();
        $swimmers = (int)($def?->get('swim_relay_size')?->get('team_size') ?? 4);
        if ($def && $size !== null && $swimmers !== (int)$size->get('team_size')) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $why = __('This site already has a relay over that distance and stroke, for {0} swimmers, and can hold only one.', $swimmers);

            return $refuse($why);
        }
        if (!$def) {
            $def = $defsTable->newEntity($defWhere + [
                'is_custom_distance' => $custom !== [],
                'swim_relay_size_id' => $relaySizeId,
            ]);
            if (!$defsTable->save($def)) {
                return $refuse(__('The event could not be saved.'));
            }
        }

        $stroke  = $strokesTable->find('translations')->where(['SwimStrokes.id' => $strokeId])->first();
        $genders = $gendersTable->find('translations')->where(['SwimGenders.id IN' => $genderIds])
            ->all()->indexBy('id')->toArray();

        $result = [];
        foreach ($genderIds as $genderId) {
            /** @var \App\Model\Entity\SwimEvent|null $event */
            $event = $eventsTable->find()
                ->where(['swim_event_definition_id' => $def->id, 'swim_gender_id' => $genderId])
                ->first();
            if (!$event) {
                /** @var \App\Model\Entity\SwimEvent $event */
                $event = $eventsTable->newEntity([
                    'swim_event_definition_id' => $def->id,
                    'swim_gender_id'           => $genderId,
                ]);
            }
            if ($custom !== [] && $event->custom_distance_original === null) {
                $event = $eventsTable->patchEntity($event, $custom);
            }
            if (!$eventsTable->save($event)) {
                continue;
            }
            $gender     = $genders[$genderId] ?? null;
            $strokeName = $stroke->name ?? '';
            $genderName = $gender->name ?? '';
            $dist       = (int)$distance;
            $def->set('swim_stroke', $stroke);
            $def->set('swim_relay_size', $size);
            $event->set('swim_event_definition', $def);
            $event->set('swim_gender', $gender);
            $event->clean();
            $label = $event->wizard_label;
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

        return $this->_json(['events' => $result]);
    }

    /**
     * Finalize wizard: persist meet, sessions, session events, combos,
     * role requirements, store products, fees, and optionally a jumbotron widget.
     */
    private function _finalizeMeetWizard(array $data, array|string $exit): Response
    {
        $s1 = $data['step1'] ?? [];
        $s2 = $data['step2'] ?? [];
        $s3 = $data['step3'] ?? [];
        $s8 = $data['step8'] ?? [];   // Widget
        if ($this->wizardEventsFile($data) !== null) {
            // Steps 2 and 3 were skipped: the sessions and events are the host's file's.
            $s2 = $s3 = [];
        }

        $userId = $this->request->getAttribute('identity')?->id ?? null;

        // Guard: facility_type_id is required; redirect to step 1 if missing.
        if (empty($s1['place_type_id'])) {
            $this->Flash->warning(__('Please select a meet type (Pool or Open Water) before saving.'));
            return $this->redirect('/admin/meet/meets/wizard/1');
        }

        /** @var \App\Model\Entity\Meet $meet */
        $meet = $this->fetchTable('Meets')->newEmptyEntity();
        $meet->created_by = $userId;
        try {
            (new MeetWizardSaver(['step2' => $s2, 'step3' => $s3] + $data, $userId))->save(
                $meet,
                $this->packageFromWizard($s1),
                // --- Step 8: Optionally create a jumbotron widget linked to this meet ---
                then: fn() => empty($s8['create_widget']) ? null : $this->_createMeetJumbotron($meet, $s8),
            );
        } catch (MeetWizardRefused $refused) {
            return $this->_wizardRefused($refused, '/admin/meet/meets/wizard');
        }
        $meetId = $meet->id;

        $this->request->getSession()->delete('MeetWizard');
        $this->Flash->success(__('The meet has been created successfully.'));

        $this->filesFromWizard((int)$meetId, $data);

        return $this->eventsFromWizardFile($meet, $data)
            ?? $this->redirect($exit === '' ? ['action' => 'view', $meetId] : $exit);
    }

    /**
     * Back to the step that could not be saved, with the reason. What was typed is still in the session.
     */
    private function _wizardRefused(MeetWizardRefused $refused, string $wizardBase): Response
    {
        $this->Flash->error($refused->getMessage());

        return $this->redirect($wizardBase . '/' . $refused->step);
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
     * MeetWizardLoader::fingerprint() -- is replaced on the next page, and refused if it is posted.
     * Submitting step 8 with _wizard_action='save' calls _updateMeetWizard.
     */
    public function editWizard(int $meetId, int $step = 1): ?Response
    {
        $this->_stepExists($step, 8);
        $sessionKey = 'MeetWizardEdit.' . $meetId;
        $cakeSession = $this->request->getSession();
        $wizardData  = $cakeSession->read($sessionKey) ?? [];
        $wizardBase  = '/admin/meet/meets/edit-wizard/' . $meetId;
        $exit        = $this->_wizardExit($wizardBase, ['action' => 'view', $meetId]);

        // Reload from DB when the session is missing or was created by an older
        // version of this wizard. Bump this string to force all existing
        // sessions to be discarded and re-populated from the database.
        $wizardFormat = 'v6-session-ids';
        $needsReload  = empty($wizardData)
            || ($wizardData['_format'] ?? '') !== $wizardFormat;

        // The copy is the meet as it was when the editor opened it, and saving rebuilds every
        // session and event from it. If the meet has changed since -- its events read from the
        // host's file, or another administrator's edit -- saving that copy would put the meet back
        // as it was and delete what was added: a meet package read nineteen events into a meet,
        // and the next save of the editor, opened earlier, left it with none. So a copy that no
        // longer matches the meet is replaced, and never saved.
        $fingerprint = (new MeetWizardLoader())->fingerprint($meetId);
        $stale = !$needsReload && ($wizardData['_fingerprint'] ?? null) !== $fingerprint;
        if ($stale) {
            $wizardData = (new MeetWizardLoader())->load($meetId);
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

        if ($needsReload) {
            $wizardData              = (new MeetWizardLoader())->load($meetId);
            $wizardData['_format']   = $wizardFormat;
            $wizardData['_fingerprint'] = $fingerprint;
            $cakeSession->write($sessionKey, $wizardData);
            if ($this->request->is(['post', 'put'])) {
                // The page outlived the sign-in it was opened in, or the meet was saved in another tab.
                // This one step is all that is known of the meet, and saving it would empty the rest.
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                $this->Flash->error(__('This page had been open too long, so your changes were not saved. The meet is shown again as it is now; make them again.'));

                return $this->redirect($wizardBase . '/' . $step);
            }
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
                return $this->_updateMeetWizard($meetId, $wizardData, $sessionKey, $exit);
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
                    'SwimRelaySizes',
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
            'exit',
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

        $upload = $this->request->getData('meet_package');
        if (!$upload instanceof UploadedFileInterface || $upload->getError() !== UPLOAD_ERR_OK) {
            return $this->_json(['error' => __('No file uploaded or upload error.')]);
        }
        try {
            $package = MeetPackage::open((string)$upload->getStream(), (string)$upload->getClientFilename());
        } catch (RuntimeException $e) {
            return $this->_json(['error' => $e->getMessage()]);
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

        return $this->_json($body);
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

        $client = AiClient::fromSettings();
        if (!$client->isEnabled('extraction')) {
            return $this->_json(['ai' => 'off']);
        }
        // From the edit wizard, the meet's own document counts as this page's, and the reading is
        // kept with that meet's copy of the wizard.
        $meetId = (int)$this->request->getData('meet_id');
        $meet = null;
        $sessionKey = 'MeetWizard';
        if ($meetId > 0) {
            /** @var \App\Model\Entity\Meet $meet */
            $meet = $this->fetchTable('Meets')->get($meetId);
            $sessionKey = 'MeetWizardEdit.' . $meetId;
        }
        [$file, $dir] = $this->packageFromWizard([
            '_pkg_dir' => (string)$this->request->getData('dir'),
            '_pkg_file' => (string)$this->request->getData('file'),
        ], $meet);
        if ($file === null || $dir === null) {
            return $this->_json(['ai' => 'unavailable', 'error' => __('That document is not one this page uploaded.')]);
        }
        $identity = $this->request->getAttribute('identity');
        $userId = $identity !== null ? (string)$identity->get('id') : null;
        if (RequestThrottle::forAi()->hit($this->request, $userId)) {
            return $this->_json([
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
            return $this->_json(['ai' => 'unavailable', 'error' => $e->getMessage()]);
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
                    return $this->_json(['ai' => 'unavailable', 'error' => $failed]);
                }
            }
            $reading = $task->read($text, $userId);
        } catch (AiUnavailableException) {
            return $this->_json(['ai' => 'unavailable', 'error' => $failed]);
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

        return $this->_json([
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
    public function wizardUploadPackage(): Response
    {
        $this->request->allowMethod('post');
        $this->autoRender = false;

        /** @var \Psr\Http\Message\UploadedFileInterface|null $uploadedFile */
        $uploadedFile = $this->request->getUploadedFiles()['meet_package_file'] ?? null;

        if (!$uploadedFile || $uploadedFile->getError() !== UPLOAD_ERR_OK) {
            return $this->_json(['error' => __('No file uploaded or upload error.')]);
        }

        // What it is comes from its first bytes, and the name keeps only the client's stem: meet
        // documents are public under webroot, where a `.php` would have run and an `.html` would have
        // carried script onto this site's origin. Letters stay letters (`/u`), so `compétition`
        // keeps its accent.
        $original = (string)($uploadedFile->getClientFilename() ?? 'package');
        $extension = self::packageExtension($uploadedFile, $original);
        if ($extension === null) {
            return $this->_json(['error' => __('Only PDF, Word and Excel files can be attached.')]);
        }
        $stem = preg_replace('/[^\p{L}\p{N}\-_]+/u', '_', pathinfo($original, PATHINFO_FILENAME)) ?: 'package';
        $safeName = mb_substr($stem, 0, 120) . '.' . $extension;

        // Proffer path: {root}/meets/meet_package_file/{uuid}/{filename}
        $uuid    = Text::uuid();
        $destDir = WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $uuid;

        if (!is_dir($destDir)) {
            mkdir($destDir, 0755, true);
        }

        try {
            $uploadedFile->moveTo($destDir . DS . $safeName);
        } catch (Exception $e) {
            return $this->_json(['error' => __('Could not save the uploaded file.')]);
        }

        // The wizard hands the folder back through a hidden field; only the ones uploaded in this
        // session (or the meet's own) are taken from it at save, see packageFromWizard().
        $session = $this->request->getSession();
        $uploaded = (array)$session->read('MeetPackageUploads');
        $uploaded[] = $uuid;
        $session->write('MeetPackageUploads', array_slice($uploaded, -20));

        return $this->_json(['dir' => $uuid, 'file' => $safeName]);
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
     * @param \App\Model\Entity\Meet|null $meet The meet being edited.
     * @return array{0: ?string, 1: ?string}
     */
    private function packageFromWizard(array $s1, ?Meet $meet = null): array
    {
        $dir = (string)($s1['_pkg_dir'] ?? '');
        $file = (string)($s1['_pkg_file'] ?? '');

        return $this->wizardDocument($dir, $file, $meet) ? [$file, $dir] : [null, null];
    }

    /**
     * Whether a document the page names is one it may: uploaded in this session (or the meet's
     * own folder), on disk where documents live, and no other meet's: a meet's folder goes with it
     * when it is deleted.
     */
    private function wizardDocument(string $dir, string $file, ?Meet $meet = null): bool
    {
        if ($dir === '' || $file === '' || $this->_isAnotherMeetsDocument($dir, $meet)) {
            return false;
        }
        $ours = $dir === $meet?->meet_package_dir
            || in_array($dir, (array)$this->request->getSession()->read('MeetPackageUploads'), true);

        return $ours
            && preg_match('/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/', $dir) === 1
            && $file === basename($file)
            && isset(self::PACKAGE_SIGNATURES[strtolower(pathinfo($file, PATHINFO_EXTENSION))])
            && is_file(WWW_ROOT . 'files' . DS . 'meets' . DS . 'meet_package_file' . DS . $dir . DS . $file);
    }

    private function _isAnotherMeetsDocument(string $dir, ?Meet $meet): bool
    {
        $other = fn(string $column): array => $meet?->id === null ? [] : [$column . ' !=' => $meet->id];

        return $this->fetchTable('Meets')->exists(['Meets.meet_package_dir' => $dir] + $other('Meets.id'))
            || $this->fetchTable('MeetFiles')->exists(['MeetFiles.dir' => $dir] + $other('MeetFiles.meet_id'));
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
            $name = (string)($names[$dir] ?? $file);
            if ($this->wizardDocument($dir, $file, $meet)) {
                $outcomes[] = [$name, $files->adopt($meetId, $dir, $file, $name)];
            } elseif ($dir !== '' && $this->_isAnotherMeetsDocument($dir, $meet)) {
                // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
                $this->Flash->warning(__('{0} was not attached: that copy belongs to another meet. Upload it again for this one.', basename($file)));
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
     * Persist wizard edits to an existing meet.
     *
     * Strategy (MeetWizardSaver): update the meet, then its sessions and their events in place, and
     * replace what nothing else points at (fees, rules, combos, role requirements,
     * products) with the data from the wizard. Sessions and events keep their ids:
     * volunteers sign up to the one and relay teams are entered in the other, and
     * the database deletes both with the row they are on.
     */
    private function _updateMeetWizard(
        int $meetId,
        array $data,
        string $sessionKey,
        array|string $exit,
    ): Response {
        $s1 = $data['step1'] ?? [];
        $userId = $this->request->getAttribute('identity')?->id ?? null;

        // Guard: facility_type_id is required; redirect to step 1 if missing.
        if (empty($s1['place_type_id'])) {
            $this->Flash->warning(__('Please select a meet type (Pool or Open Water) before saving.'));

            return $this->redirect('/admin/meet/meets/edit-wizard/' . $meetId . '/1');
        }

        /** @var \App\Model\Entity\Meet $meet */
        $meet = $this->fetchTable('Meets')->find('translations')->where(['Meets.id' => $meetId])->firstOrFail();
        try {
            $notRemoved = (new MeetWizardSaver($data, $userId))->save(
                $meet,
                $this->packageFromWizard($s1, $meet),
                // Skip what would lose data: entries already made, merchandise already ordered.
                $this->_computeLocks($meetId),
            );
        } catch (MeetWizardRefused $refused) {
            return $this->_wizardRefused($refused, '/admin/meet/meets/edit-wizard/' . $meetId);
        }

        $this->request->getSession()->delete($sessionKey);
        $this->Flash->success(__('The meet has been updated successfully.'));
        if ($notRemoved['sessions'] !== []) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $this->Flash->warning(__('Not removed, because volunteers have signed up or relay teams are entered: {0}. Move or remove those first.', implode(', ', $notRemoved['sessions'])));
        }
        if ($notRemoved['events'] > 0) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            $this->Flash->warning(__('Events not removed, because relay teams are entered in them: {0}. Remove the teams first.', $notRemoved['events']));
        }

        $this->filesFromWizard((int)$meetId, $data);

        return $this->eventsFromWizardFile($meet, $data) ?? $this->redirect($exit);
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
        /** @var \App\Model\Entity\Meet $meet */
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['MeetSessions', 'PlaceTypes'])
            ->firstOrFail();
        // A meet another club hosts is run from its own page, which has what the manager would.
        if ($meet->get('is_externally_hosted')) {
            return $this->redirect(['action' => 'view', $id]);
        }

        $regTable = $this->fetchTable('MeetSwimmerRegistrations');

        $regs = $regTable->unhydratedFind();
        $having = fn(string $field, string $value) => $regs->func()->count(
            $regs->expr()->case()->when(['MeetSwimmerRegistrations.' . $field => $value])->then(1),
        );
        $counts = $regs
            ->select([
                'total' => $regs->func()->count('*'),
                'confirmed' => $having('registration_status', 'confirmed'),
                'paid' => $having('payment_status', 'paid'),
                'pending' => $having('registration_status', 'pending_payment'),
            ])
            ->innerJoinWith('MeetSwimmers')
            ->where(['MeetSwimmers.meet_id' => $id])
            ->first();
        [$totalRegs, $confirmedRegs, $paidRegs, $pendingRegs] = array_map(intval(...), array_values($counts));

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

        [$ageGenderStats, $genderTotals] = $this->_ageGenderBreakdown($meet);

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
     * Age is by the meet's own rule (Meet::ageOn()). A swimmer is counted in every group their age falls in -- groups are not meant
     * to overlap, and if they do, both say so -- and a swimmer with no date of birth, or
     * outside every group, in none.
     *
     * @return array{0: array<string, array<int|string, int>>, 1: array<int|string, int>}
     */
    private function _ageGenderBreakdown(Meet $meet): array
    {
        $groups = $this->fetchTable('SwimAgeGroups')->find()
            ->orderBy(['SwimAgeGroups.min_age' => 'ASC'])
            ->all();
        $swimmers = $this->fetchTable('MeetSwimmers')->unhydratedFind()
            ->select(['date_of_birth', 'swim_gender_id'])
            ->where(['MeetSwimmers.meet_id' => $meet->id, 'MeetSwimmers.date_of_birth IS NOT' => null])
            ->all();

        $ages = [];
        foreach ($swimmers as $swimmer) {
            $ages[] = [$meet->ageOn($swimmer['date_of_birth']), $swimmer['swim_gender_id']];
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

        $brokenRules = (new MeetRuleEngineService())->brokenRules($id);

        $this->set(compact(
            'meet',
            'registrations',
            'eventCounts',
            'brokenRules',
            'paymentFees',
            'feeTotal',
            'feeUnknown',
        ));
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
        $season = $meet->start_datetime === null ? null : $this->fetchTable('Seasons')
            ->find('covering', day: $meet->start_datetime->format('Y-m-d'))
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
        if (!Staff::isSuperuser($identity)) {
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
                $groupItemsByReg[(string)$item->meet_swimmer_registration_id][] = $item;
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
                'Users',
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
        $result = $this->_cancelGroupItem($item, $notes, __('your {0} group order', $meet->name ?? __('meet')));
        if ($result['status'] === null) {
            $this->Flash->error((string)$result['error']);

            return $this->redirect(['action' => 'storeOrders', $id]);
        }

        $this->_sendStoreNotification($result['status'], $meet, $item, [$item], $notes);
        $this->Flash->success($result['status'] === 'refunded'
            ? __('Item cancelled and refunded. A notification has been sent.')
            : __('Item cancelled. A notification has been sent to the swimmer.'));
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

        $regTable = $this->fetchTable('MeetSwimmerRegistrations');
        $itemsTable = $this->fetchTable('StoreGroupOrderUserItems');

        $registration = $regTable->find()
            ->contain(['MeetSwimmers'])
            ->where(['MeetSwimmerRegistrations.id' => $registrationId, 'MeetSwimmers.meet_id' => $id])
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
                $itemAmount = $this->_groupItemPaid($item);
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
            $item->status            = $item->is_paid && $this->_groupItemPaid($item) > 0 ? 'refunded' : 'cancelled';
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
            ->where(['MeetSwimmerRegistrations.id' => $registrationId, 'MeetSwimmers.meet_id' => $id])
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
        // What was charged for this line, not the shelf price it might carry today.
        $amount  = round((float)$orderItem->unit_price * $qty, 2);
        // Nothing to give back for something free.
        $isPaid  = $amount > 0 && in_array($registration->payment_status, ['paid', 'not_required'], true);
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
            StoreNotices::send('store_order.' . $status, $registration, $swimmer, $itemLines, $meet, $notes);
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
                'Users',
            ])
            ->where(['StoreGroupOrderUserItems.id' => $itemId, 'StoreGroupOrders.meet_id' => $id])
            ->first();

        if (!$item) {
            return $this->_json(['ok' => false, 'error' => 'Item not found']);
        }
        if ($item->status !== 'active') {
            return $this->_json(['ok' => false, 'error' => 'Item is not active']);
        }

        // Handing it over is what takes it off the shelf; until now it was only
        // reserved for this swimmer. Once: pressed twice, it was handed over already.
        $handedOver = $itemsTable->getConnection()->transactional(function () use ($itemsTable, $item): bool {
            $now = $itemsTable->find()->where(['id' => $item->id])->epilog('FOR UPDATE')->firstOrFail();

            return !$now->get('is_received') && (new StoreStockService())
                ->handOverGroupItem($item, $this->request->getAttribute('identity')?->id);
        });
        if (!$handedOver) {
            return $this->_json(['ok' => true]);
        }

        $meet = $this->Meets->find('translations')->where(['Meets.id' => $id])->first();
        if ($meet) {
            $this->_sendStoreNotification('fulfilled', $meet, $item, [$item]);
        }

        return $this->_json(['ok' => true]);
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
            ->where(['MeetSwimmerRegistrations.id' => $registrationId, 'MeetSwimmers.meet_id' => $id])
            ->first();

        if (!$reg) {
            return $this->_json(['ok' => false, 'error' => 'Registration not found']);
        }

        // The entry is held while its order is read and changed, so that two presses at once do not
        // both find it still owed and sell it twice.
        $qty = $regTable->getConnection()->transactional(function () use ($registrationId, $variantId): int {
            $this->_holdRegistration($registrationId);
            $storeOrder = $this->_meetStoreOrder($registrationId);
            foreach ($storeOrder->store_order_items ?? [] as $line) {
                $qty = (int)$line->quantity_outstanding;
                if ((int)$line->store_product_variant_id !== $variantId || $qty <= 0) {
                    continue;
                }
                $line->set('quantity_received', (int)$line->quantity_received + $qty);
                $this->fetchTable('StoreOrderItems')->saveOrFail($line);
                $this->_closeMeetOrderIfSettled($storeOrder);
                (new StoreStockService())
                    ->recordSale([$variantId => $qty], $this->request->getAttribute('identity')?->id);

                return $qty;
            }

            return 0;
        });
        if ($qty === 0) {
            return $this->_json(['ok' => false, 'error' => 'Item not in active order']);
        }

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
                StoreNotices::send('store_order.fulfilled', $reg, $swimmer, $itemLines, $meet);
            }
        }

        return $this->_json(['ok' => true]);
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
        $reg = $regTable->find()
            ->contain(['MeetSwimmers'])
            ->where(['MeetSwimmerRegistrations.id' => $registrationId, 'MeetSwimmers.meet_id' => $id])
            ->first();

        if (!$reg) {
            return $this->_json(['ok' => false, 'error' => 'Registration not found']);
        }

        // All of it or none, and held meanwhile: see fulfillRegularItem().
        [$groupCount, $regularCount, $sold] = $regTable->getConnection()->transactional(
            fn(): array => $this->_handOverEverything($id, $registrationId),
        );

        // Send a combined fulfilled notification when at least one item was fulfilled
        if ($groupCount > 0 || $regularCount > 0) {
            $meet = $this->Meets->find('translations')->where(['Meets.id' => $id])->first();
            $regWithSwimmer = $regTable->find()
                ->contain(['MeetSwimmers'])
                ->where(['MeetSwimmerRegistrations.id' => $registrationId])
                ->first();
            $swimmer = $regWithSwimmer?->meet_swimmer;
            if ($meet && $swimmer && !empty($swimmer->email)) {
                // What was just handed over, from the group order and from stock: $sold has both.
                $itemLines = [];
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
                    StoreNotices::send('store_order.fulfilled', $regWithSwimmer, $swimmer, $itemLines, $meet);
                }
            }
        }

        return $this->_json(['ok' => true, 'groupCount' => $groupCount, 'regularCount' => $regularCount]);
    }

    /** Hold an entry until the transaction ends, for whoever would change its order in the same moment. */
    private function _holdRegistration(string $registrationId): void
    {
        $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->select(['id'])
            ->where(['id' => $registrationId])
            ->epilog('FOR UPDATE')
            ->firstOrFail();
    }

    /**
     * Everything an entry is still owed, handed over.
     *
     * @return array{0: int, 1: int, 2: array<int, int>} Group items, other items, and how many of each variant.
     */
    private function _handOverEverything(int $id, string $registrationId): array
    {
        $this->_holdRegistration($registrationId);

        // Group items not collected yet
        $itemsTable = $this->fetchTable('StoreGroupOrderUserItems');
        $groupItems = $itemsTable->find()
            ->matching('StoreGroupOrders', fn($q) => $q->where(['StoreGroupOrders.meet_id' => $id]))
            ->where([
                'StoreGroupOrderUserItems.meet_swimmer_registration_id' => $registrationId,
                'StoreGroupOrderUserItems.status' => 'active',
                'StoreGroupOrderUserItems.is_received' => false,
            ])
            ->all()->toList();

        $groupCount = 0;
        $now = new DateTime();
        $sold = [];
        foreach ($groupItems as $item) {
            $item->is_received = true;
            $item->received_at = $now;
            $itemsTable->saveOrFail($item);
            $sold[(int)$item->store_product_variant_id] =
                ($sold[(int)$item->store_product_variant_id] ?? 0) + (int)$item->quantity;
            $groupCount++;
        }

        // Fulfill regular items: everything still owed on the entry's order
        $regularCount = 0;
        $storeOrder = $this->_meetStoreOrder($registrationId);
        $orderItemTable = $this->fetchTable('StoreOrderItems');
        foreach ($storeOrder->store_order_items ?? [] as $item) {
            // Only what is still owed leaves the shelf: an item collected
            // earlier has already been taken off it.
            $outstanding = (int)$item->quantity_outstanding;
            if ($outstanding <= 0) {
                continue;
            }
            $item->set('quantity_received', (int)$item->quantity_received + $outstanding);
            $orderItemTable->saveOrFail($item);
            $sold[(int)$item->store_product_variant_id] =
                ($sold[(int)$item->store_product_variant_id] ?? 0) + $outstanding;
            $regularCount++;
        }
        if ($regularCount > 0) {
            $this->_closeMeetOrderIfSettled($storeOrder);
        }

        // One movement per variant for everything this swimmer just collected.
        (new StoreStockService())->recordSale($sold, $this->request->getAttribute('identity')?->id);

        return [$groupCount, $regularCount, $sold];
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
            // Somebody who ordered from the store rather than with an entry has an account instead.
            $swimmer = $reg?->meet_swimmer ?? $singleItem->user ?? null;
        }
        if (!$swimmer || empty($swimmer->email)) {
            return;
        }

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
            StoreNotices::send('store_order.' . $type, $entity, $swimmer, $itemLines, $meet, $notes);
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
        /** @var \App\Model\Entity\Meet $meet */
        $meet = $this->Meets->find('translations')
            ->where(['Meets.id' => $id])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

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
            ->where(['MeetSwimmerRegistrations.registration_status' => 'confirmed'])
            ->orderBy(['MeetSwimmers.last_name' => 'ASC', 'MeetSwimmers.first_name' => 'ASC'])
            ->all()->toList();

        // Sort each swimmer's events by session order, then display_order, then event_number
        $sessionOrder = array_flip(array_keys($sessions)); // position by id
        foreach ($registrations as $reg) {
            usort($reg->meet_registration_events, function ($a, $b) use ($sessionOrder) {
                $aSessPos = $sessionOrder[$a->meet_session_event?->meet_session_id] ?? 999;
                $bSessPos = $sessionOrder[$b->meet_session_event?->meet_session_id] ?? 999;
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
        $swimmerAgeData = [];
        foreach ($registrations as $reg) {
            $age = $meet->ageOn($reg->meet_swimmer?->date_of_birth);
            $swimmerAgeData[$reg->id] = [
                'age' => $age,
                'age_group' => SwimAgeGroupsTable::groupOf($ageGroups, $age)?->get('label') ?? '—',
            ];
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
    public function heatSheet(int $id): ?Response
    {
        /** @var \App\Model\Entity\Meet $meet */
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
            $sessions = (new HeatSheetBuilder())->build($id, $meet, $config);
            if (!$this->_saveHeatSheetJson($sessions, $id)) {
                $this->Flash->error(__('The heat sheet could not be saved, so the one before it still stands.'));

                return $this->redirect(['action' => 'heatSheet', $id]);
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
                $currentRegCount = (new HeatSheetBuilder())->entriesCount($id);
                $currentEntries = (new HeatSheetBuilder())->fingerprint($id);
                foreach ($rawSessions as $rs) {
                    if (empty($rs->heat_sheet_json)) continue;
                    $decoded = json_decode($rs->heat_sheet_json, true);
                    if (!$decoded) continue;
                    $sessions[] = $decoded;
                    // Staleness: who was entered then against who is now. An older sheet kept only
                    // how many there were.
                    $storedCount = $decoded['meta']['reg_count_at_gen'] ?? null;
                    $storedEntries = $decoded['meta']['entries_at_gen'] ?? null;
                    $isStale = $storedEntries === null
                        ? $storedCount !== null && $storedCount !== $currentRegCount
                        : $storedEntries !== $currentEntries;
                    if ($isStale) {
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

        return null;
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

        $this->_asPdf('heat-sheet', $meet->name ?? 'heat-sheet');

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

        $this->_asPdf('timer-sheet', $meet->name ?? 'timer-sheet');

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
        $eligibleSwimmerIds = $this->_relaySwimmerIds($id);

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
     * Who may swim a relay at this meet: those whose entry is confirmed, with nothing owed.
     *
     * @return list<string>
     */
    private function _relaySwimmerIds(int $meetId): array
    {
        return $this->fetchTable('MeetSwimmerRegistrations')->find()
            ->select(['MeetSwimmerRegistrations.meet_swimmer_id'])
            ->innerJoinWith('MeetSwimmers', fn($q) => $q->where(['MeetSwimmers.meet_id' => $meetId]))
            ->where([
                'MeetSwimmerRegistrations.registration_status' => 'confirmed',
                'MeetSwimmerRegistrations.payment_status IN' => ['paid', 'not_required'],
            ])
            ->all()
            ->extract('meet_swimmer_id')
            ->toList();
    }

    /** Refuse something asked by a script on the page, with the reason to show. */
    private function _refuse(string $why): Response
    {
        return $this->_json(['success' => false, 'error' => $why]);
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
            return $this->_json(['success' => false, 'error' => 'Missing event ID']);
        }

        /** @var \App\Model\Table\MeetRelayTeamsTable $table */
        $table = $this->fetchTable('MeetRelayTeams');
        $team  = $teamId ? $table->get($teamId) : $table->newEmptyEntity();
        $isRelay = $this->fetchTable('MeetSessionEvents')->find()
            ->innerJoinWith('SwimEvents.SwimEventDefinitions')
            ->where(['MeetSessionEvents.id' => $seId, 'SwimEventDefinitions.is_relay' => true])
            ->count() > 0;
        // A team stays with its event: its members were checked against that one.
        if (!$isRelay || ($teamId && (int)$team->get('meet_session_event_id') !== $seId)) {
            return $this->_refuse(__('That is not a relay of this meet.'));
        }
        $team  = $table->patchEntity($team, [
            'meet_session_event_id' => $seId,
            'team_name'   => $teamName ?: null,
            'club_code'   => $clubCode ?: null,
            'seed_time'   => $seed,
        ]);

        if ($table->save($team)) {
            $table->updateSavedTime((int)$team->id);

            return $this->_json(['success' => true, 'team_id' => $team->id, 'team_name' => $team->team_name]);
        }

        return $this->_json(['success' => false, 'error' => 'Could not save team', 'errors' => $team->getErrors()]);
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
            if ($this->fetchTable('SwimTimeEntries')->exists(['meet_relay_team_id' => $teamId])) {
                return $this->_json([
                    'success' => false, 'error' => __('This team has a time in the results, so it was not deleted.'),
                ]);
            }
            $table->delete($team);

            return $this->_json(['success' => true]);
        } catch (\Exception $e) {
            return $this->_json(['success' => false, 'error' => $e->getMessage()]);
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
            return $this->_json(['success' => false, 'error' => 'Missing params']);
        }

        /** @var \App\Model\Table\MeetRelayTeamsTable $teams */
        $teams   = $this->fetchTable('MeetRelayTeams');
        $table   = $this->fetchTable('MeetRelayTeamMembers');
        $existing = $table->find()->where(['meet_relay_team_id' => $teamId, 'position' => $position])->first();

        if (!$swimmerId) {
            // Remove the member from this slot
            if ($existing) {
                $table->delete($existing);
                $teams->updateSavedTime($teamId);
            }

            return $this->_json(['success' => true]);
        }

        $team = $teams->get($teamId, contain: [
            'MeetSessionEvents' => ['MeetSessions', 'SwimEvents' => ['SwimGenders']],
        ]);
        $meetId = (int)$team->get('meet_session_event')->get('meet_session')->get('meet_id');
        if (!in_array($swimmerId, $this->_relaySwimmerIds($meetId), true)) {
            return $this->_refuse(__('Only somebody whose entry in this meet is confirmed can swim a relay.'));
        }
        $elsewhere = ['meet_relay_team_id' => $teamId, 'meet_swimmer_id' => $swimmerId, 'position !=' => $position];
        if ($table->exists($elsewhere)) {
            return $this->_refuse(__('This swimmer is in the team already.'));
        }

        // Gender, against the event's
        $eventGender = $team->get('meet_session_event')->get('swim_event')?->get('swim_gender');
        if ($eventGender !== null && !$eventGender->isForEverybody()) {
            $swimmerGender = $this->fetchTable('MeetSwimmers')
                ->get($swimmerId, contain: ['SwimGenders'])
                ->get('swim_gender');
            if ($swimmerGender !== null && $swimmerGender->id !== $eventGender->id) {
                return $this->_refuse(__(
                    'Swimmer gender ({0}) does not match event gender ({1}).',
                    $swimmerGender->name,
                    $eventGender->name,
                ));
            }
        }

        $member = $existing ?? $table->newEmptyEntity();
        $member = $table->patchEntity($member, [
            'meet_relay_team_id' => $teamId,
            'meet_swimmer_id'    => $swimmerId,
            'position'           => $position,
        ]);

        if ($table->save($member)) {
            $teams->updateSavedTime($teamId);
            $swimmer  = $this->fetchTable('MeetSwimmers')->get($swimmerId);
            $fullName = trim(($swimmer->first_name ?? '') . ' ' . ($swimmer->last_name ?? ''));

            return $this->_json(['success' => true, 'swimmer_name' => $fullName]);
        }

        return $this->_json(['success' => false, 'errors' => $member->getErrors()]);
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
                $sess   = $sessionsTable->find()->where(['id' => $sessionId, 'meet_id' => $id])->firstOrFail();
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
                $sess->set('timekeeper_json', json_encode($config));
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

        $savedTimes = $this->_savedSheetTimes($id);
        $this->set(compact('meet', 'sessions', 'savedTimes'));
        $this->set('title', __('Times: {0}', hd($meet->name ?? '')));
        return null;
    }

    /**
     * The times already saved from the sheet, by the event of the program and who swam: the swimmer, or
     * `relay-` and the team's id.
     *
     * @return array<string, array{entry: \Cake\Datasource\EntityInterface, time: int|null, code: string|null, splits: array<int, int>}>
     */
    private function _savedSheetTimes(int $meetId): array
    {
        $entries = $this->fetchTable('SwimTimeEntries')->find()
            ->contain(['SwimTimeEntrySwimmers', 'SwimTimeEntrySplits'])
            ->where(['SwimTimeEntries.meet_id' => $meetId, 'SwimTimeEntries.meet_session_event_id IS NOT' => null])
            ->orderBy(['SwimTimeEntries.id' => 'ASC'])
            ->all();
        $saved = [];
        foreach ($entries as $entry) {
            $splits = [];
            foreach ($entry->get('swim_time_entry_splits') ?? [] as $split) {
                $splits[(int)$split->distance] = (int)$split->cumulative_time;
            }
            $teamId = $entry->get('meet_relay_team_id');
            $who = $teamId !== null
                ? ['relay-' . $teamId]
                : array_column($entry->get('swim_time_entry_swimmers') ?? [], 'meet_swimmer_id');
            foreach ($who as $swimmer) {
                $saved[$entry->get('meet_session_event_id') . ':' . $swimmer] = [
                    'entry' => $entry,
                    'time' => $entry->get('time'),
                    'code' => $entry->get('is_valid') ? null : $entry->get('invalid_reason_code'),
                    'splits' => $splits,
                ];
            }
        }

        return $saved;
    }

    /**
     * AJAX: Save time entries from the online timekeeper sheet. A swim that has a time already gets
     * the new one in its place.
     *
     * POST /admin/meet/meets/save-time-entries/{id}
     * Expects: entries[] each with meet_session_event_id, heat, lane, swimmer_id, times[], splits[]
     * For a relay, swimmer_id is `relay-` and the team's id.
     * Answers with the swims that were saved, as "event:swimmer", so the page knows which were not.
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
            return $this->_json(['success' => true, 'saved' => []]);
        }

        $saved = $this->Meets->getConnection()->transactional(fn(): array => $this->_saveSheetTimes($id, $entries));

        return $this->_json(['success' => true, 'saved' => $saved]);
    }

    /**
     * @param array<int|string, array<string, mixed>> $entries
     * @return list<string> The swims saved, as "event:swimmer".
     */
    private function _saveSheetTimes(int $id, array $entries): array
    {
        // Locked, so that two people saving at once do not both find a swim without its time.
        /** @var \App\Model\Entity\Meet $meet */
        $meet = $this->Meets->find()->where(['Meets.id' => $id])->epilog('FOR UPDATE')->firstOrFail();
        $existing = $this->_savedSheetTimes($id);
        $clubs = $this->fetchTable('SwimServiceClubs');
        $ownCodes = $clubs->ownClubCodes();

        $timeEntriesTable  = $this->fetchTable('SwimTimeEntries');
        $splitsTable       = $this->fetchTable('SwimTimeEntrySplits');
        $swimmersTable     = $this->fetchTable('MeetSwimmers');
        /** @var \App\Model\Table\MeetRelayTeamsTable $teams */
        $teams             = $this->fetchTable('MeetRelayTeams');
        $ageGroupsTable    = $this->fetchTable('SwimAgeGroups');

        $meetDate  = $meet->start_datetime?->format('Y-m-d') ?? date('Y-m-d');
        $ageGroups = $ageGroupsTable->find('translations')->orderBy(['min_age' => 'ASC'])->all()->toList();

        // What the sheet's rows name, read once: a sheet has a row for every lane of the meet.
        $asked = array_filter($entries, is_array(...));
        $named = fn(string $field, callable $as): array => array_map($as, array_column($asked, $field));
        $events = $this->fetchTable('MeetSessionEvents')->find()
            ->contain(['MeetSessions', 'SwimEvents'])
            ->where([
                'MeetSessionEvents.id IN' => $named('meet_session_event_id', intval(...)) ?: [0],
                'MeetSessions.meet_id' => $id,
            ])
            ->all()->indexBy('id')->toArray();
        $swimmers = $swimmersTable->find()
            ->where([
                'MeetSwimmers.id IN' => $named('swimmer_id', strval(...)) ?: [''],
                'MeetSwimmers.meet_id' => $id,
            ])
            ->all()->indexBy('id')->toArray();
        $relays = $events === [] ? [] : $teams->find()
            ->where(['MeetRelayTeams.meet_session_event_id IN' => array_keys($events)])
            ->all()->indexBy('id')->toArray();

        $saved = [];
        foreach ($asked as $entry) {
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

            $se = $events[$seId] ?? null;
            if (!$se) continue;

            $team = null;
            if (preg_match('/^relay-(\d+)$/', (string)$swimmerId, $m)) {
                $team = $relays[(int)$m[1]] ?? null;
                if (!$team || (int)$team->get('meet_session_event_id') !== $seId) {
                    continue;
                }
            }
            $swimmer = $team ?? $swimmers[(string)$swimmerId] ?? null;
            if (!$swimmer) {
                continue;
            }

            // By the meet's rule. A relay has no age group, and neither has somebody whose age is not known.
            $ageGroup = $team === null
                ? SwimAgeGroupsTable::groupOf($ageGroups, $meet->ageOn($swimmer->get('date_of_birth')))
                : null;

            // The timekeeper sheet works in milliseconds, but swim_time_entries.time is
            // centiseconds -- what MsoService::parseTime() produces and what the club
            // records board and SwimTime::format() read. Storing milliseconds here
            // made a 31.00 s swim ten times too slow to ever be a record.
            $key = $seId . ':' . $swimmerId;
            $timeEntry = $existing[$key]['entry'] ?? $timeEntriesTable->newEmptyEntity();
            $timeEntry = $timeEntriesTable->patchEntity($timeEntry, [
                'meet_session_event_id' => $seId,
                'meet_relay_team_id'  => $team?->get('id'),
                'swim_event_id'       => $se->swim_event_id,
                'meet_id'             => $id,
                'date'                => $se->meet_session?->date?->format('Y-m-d') ?? $meetDate,
                'time'                => $timeMs === null ? null : intdiv($timeMs, 10),
                'is_valid'            => $isValid,
                'invalid_reason_code' => $invalidCode,
                'swim_gender_id'      => $team === null
                    ? $swimmer->get('swim_gender_id') ?? $se->get('swim_event')->get('swim_gender_id')
                    : $se->get('swim_event')->get('swim_gender_id'),
                'swim_age_group_id'   => $ageGroup?->get('id'),
                'club_code'           => $swimmer->get('club_code'),
            ]);
            if (!$timeEntry->get('club_records_locked')) {
                $timeEntry->set(
                    'counts_for_club_records',
                    $clubs->isOwnClubCode($swimmer->get('club_code'), null, $ownCodes),
                );
            }

            if ($timeEntriesTable->save($timeEntry)) {
                if ($team !== null) {
                    $teams->updateSavedTime((int)$team->get('id'));
                } elseif (!isset($existing[$key])) {
                    // Results, personal bests and records are read by the account; a guest has none.
                    $links = $this->fetchTable('SwimTimeEntrySwimmers');
                    $links->saveOrFail($links->newEntity([
                        'swim_time_entry_id' => $timeEntry->get('id'),
                        'meet_swimmer_id'    => $swimmerId,
                        'user_id'            => $swimmer->get('user_id'),
                    ]));
                }
                $existing[$key] ??= ['entry' => $timeEntry, 'time' => null, 'code' => null, 'splits' => []];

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
                if ($splitTimes !== []) {
                    // Change History has the time, and the splits that replace these.
                    $splitsTable->deleteAll(['swim_time_entry_id' => $timeEntry->get('id')]);
                }
                foreach (SwimTime::splits($splitTimes) as $dist => $split) {
                    $splitsTable->save($splitsTable->newEntity([
                        'swim_time_entry_id' => $timeEntry->get('id'),
                        'distance'           => (float)$dist,
                        'lap_time'           => $split['lap'],
                        'cumulative_time'    => $split['cumulative'],
                    ]));
                }
                $saved[] = $key;
            }
        }

        return array_values(array_unique($saved));
    }

    // ─── Heat sheet helpers ───────────────────────────────────────────────────

    /**
     * Keep the sheets just made, and drop those of the meet's sessions that have nobody left to seed:
     * the page, the PDF and the timekeepers' sheets are all read from what is kept. All, or none.
     *
     * @param list<array<string, mixed>> $made
     */
    private function _saveHeatSheetJson(array $made, int $meetId): bool
    {
        $sheets = array_column($made, null, 'session_id');
        $table = $this->fetchTable('MeetSessions');
        try {
            $table->getConnection()->transactional(function () use ($table, $sheets, $meetId): void {
                foreach ($table->find()->where(['meet_id' => $meetId])->all() as $session) {
                    $sheet = $sheets[$session->get('id')] ?? null;
                    $session->set('heat_sheet_json', $sheet === null ? null : json_encode(
                        $sheet,
                        JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
                    ));
                    $table->saveOrFail($session);
                }
            });
        } catch (Throwable $e) {
            Log::error('[Meets] a heat sheet was not saved: ' . $e->getMessage(), ['exception' => $e]);

            return false;
        }

        return true;
    }

    /**
     * Compute the official time from a timekeeper entry array.
     * Rules (in priority order):
     *  a) Automatic timing present → use it.
     *  b) Several manual times → the middle one, or the average of the middle two.
     *  c) 1 manual time → use it.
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
        if ($count === 0) {
            return null;
        }
        sort($manual);
        $middle = intdiv($count, 2);

        return $count % 2 === 1 ? $manual[$middle] : (int)round(($manual[$middle - 1] + $manual[$middle]) / 2);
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
}
