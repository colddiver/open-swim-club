<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Lib\PlainText;
use App\Model\Table\UserImportSessionsTable;
use App\Service\AuditTrail;
use App\Service\Swim\NewMeets;
use App\Service\Swim\SwimServiceRegistry;
use App\Service\Swim\TimeEntryImporter;
use Cake\Database\Expression\QueryExpression;
use Cake\Http\Response;
use Cake\Log\Log;

class ImportReviewController extends AppController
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
    protected UserImportSessionsTable $ImportSessions;

    public function initialize(): void
    {
        parent::initialize();
        $this->ImportSessions = $this->fetchTable('UserImportSessions');
    }

    public function index(): void
    {
        // Two panels, two addresses. They used to be client-side tabs on one URL, which
        // meant the workflow tab strip could not point at either of them directly.
        $view = $this->request->getQuery('view') === 'queue' ? 'queue' : 'swimmers';
        $this->set('view', $view);

        $sessions = $this->paginate(
            $this->ImportSessions->find()
                ->contain(['Users'])
                ->orderBy(['UserImportSessions.created' => 'DESC'])
        );

        $sessionIds = array_map(fn($s) => $s->id, iterator_to_array($sessions));

        $meetCounts = $sessionIds ? $this->fetchTable('StagedMeets')->find()
            ->select(['import_session_id', 'cnt' => $this->fetchTable('StagedMeets')->find()->func()->count('*')])
            ->where(['import_session_id IN' => $sessionIds])
            ->groupBy(['import_session_id'])
            ->all()->combine('import_session_id', 'cnt')->toArray() : [];

        $entryCounts = $sessionIds ? $this->fetchTable('StagedSwimTimeEntries')->find()
            ->select(['import_session_id', 'cnt' => $this->fetchTable('StagedSwimTimeEntries')->find()->func()->count('*')])
            ->where(['import_session_id IN' => $sessionIds])
            ->groupBy(['import_session_id'])
            ->all()->combine('import_session_id', 'cnt')->toArray() : [];

        // ── Swimmer service data for the Services tab ─────────────────────────
        $linkedServices = $this->fetchTable('UserSwimServices')->find()
            ->contain(['Users'])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all()->toList();

        $linkedUserIds = array_map(fn($s) => $s->user_id, $linkedServices);

        // Entry/meet counts per linked user (totals across all identities)
        $entriesTable   = $this->fetchTable('SwimTimeEntries');
        $swimmerCounts  = [];
        $identityCounts = [];
        if (!empty($linkedUserIds)) {
            $totals = $entriesTable->unhydratedFind();
            $rows = $totals
                ->select([
                    'user_id'     => 'SwimTimeEntrySwimmers.user_id',
                    'entry_count' => $totals->func()->count('SwimTimeEntries.id'),
                    'meet_count'  => $totals->func()->count(
                        $totals->expr('DISTINCT SwimTimeEntries.meet_id')
                    ),
                ])
                ->innerJoinWith('SwimTimeEntrySwimmers')
                ->where(['SwimTimeEntrySwimmers.user_id IN' => $linkedUserIds])
                ->groupBy('SwimTimeEntrySwimmers.user_id')
                ->all();
            foreach ($rows as $r) {
                $swimmerCounts[$r['user_id']] = ['entries' => (int)$r['entry_count'], 'meets' => (int)$r['meet_count']];
            }

            // Entry/meet counts per (user_id, service_identifier).
            // Joins through meet_external_ids to get the service dimension without
            // multiplying rows for users with multiple identities on the same service.
            // meet_external_ids is joined explicitly rather than through Meets:
            // that leg is a hasMany, which innerJoinWith tries to eager-load.
            // Basing the query on SwimTimeEntries keeps it in FROM, so the ON
            // clause resolves whatever order the joins are emitted in.
            $byService = $entriesTable->unhydratedFind();
            $iRows = $byService
                ->select([
                    'user_id'            => 'SwimTimeEntrySwimmers.user_id',
                    'service_identifier' => 'MeetExternalIds.service_identifier',
                    'entry_count'        => $byService->func()->count('SwimTimeEntries.id'),
                    'meet_count'         => $byService->func()->count(
                        $byService->expr('DISTINCT SwimTimeEntries.meet_id')
                    ),
                ])
                ->innerJoinWith('SwimTimeEntrySwimmers')
                ->innerJoin(
                    ['MeetExternalIds' => $this->fetchTable('MeetExternalIds')->getTable()],
                    fn(QueryExpression $on): QueryExpression => $on
                        ->equalFields('MeetExternalIds.meet_id', 'SwimTimeEntries.meet_id'),
                )
                ->where(['SwimTimeEntrySwimmers.user_id IN' => $linkedUserIds])
                ->groupBy(['SwimTimeEntrySwimmers.user_id', 'MeetExternalIds.service_identifier'])
                ->all();
            foreach ($iRows as $r) {
                $identityCounts[$r['user_id']][$r['service_identifier']] = [
                    'entries' => (int)$r['entry_count'],
                    'meets'   => (int)$r['meet_count'],
                ];
            }
        }

        // All active members — shown in the "add identity" dropdown
        $allMembers = $this->fetchTable('Users')->find()
            ->where(['Users.active' => true])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all()->toList();

        $availableServices = \App\Service\Swim\SwimServiceRegistry::enabled();
        $this->set(compact('sessions', 'meetCounts', 'entryCounts', 'linkedServices', 'swimmerCounts', 'identityCounts', 'allMembers', 'availableServices'));
    }

    public function review(int $id): void
    {
        $session = $this->ImportSessions->get($id, contain: ['Users']);
        $stagedMeets = $this->fetchTable('StagedMeets')
            ->find()
            ->where(['import_session_id' => $id])
            ->contain(['StagedSwimTimeEntries'])
            ->orderBy(['StagedMeets.start_date' => 'ASC'])
            ->all();

        // For each unmatched staged meet, load nearby DB meets (±3 days), and pick out any
        // that is plainly the same meet.
        //
        // Staging decides what to match when the times are fetched; by the time anyone
        // reviews them the database has usually moved on — most often because another of
        // our swimmers at the same meet was approved first, creating it. Asking again for
        // a meet with the same name on the same day is just busywork, so it is preselected.
        $nearbyMeets = [];
        $autoMatched = [];
        $meetsTable  = $this->fetchTable('Meets');
        foreach ($stagedMeets as $sm) {
            if ($sm->status !== 'unmatched' || $sm->start_date === null) {
                continue;
            }
            $dateMinus = $sm->start_date->modify('-3 days')->format('Y-m-d 00:00:00');
            $datePlus  = $sm->start_date->modify('+3 days')->format('Y-m-d 23:59:59');
            $nearby = $meetsTable->find()
                ->where(['start_datetime >=' => $dateMinus, 'start_datetime <=' => $datePlus])
                ->all()->toList();
            $nearbyMeets[$sm->id] = $nearby;

            $wanted = PlainText::fold((string)$sm->proposed_name);
            $sameDay = $sm->start_date->format('Y-m-d');
            foreach ($nearby as $candidate) {
                if ($candidate->start_datetime?->format('Y-m-d') !== $sameDay) {
                    continue;
                }
                if (PlainText::fold((string)$candidate->name) === $wanted) {
                    $autoMatched[$sm->id] = $candidate->id;
                    break;
                }
            }
        }

        // Which club codes count as ours, from swim_service_clubs. This used to read the
        // legacy swim.<service>.club_id setting and the template compared a meet's club
        // CODE against that club's NAME -- so every meet came out a mismatch, our own
        // included. Codes are what imported entries carry, so codes are what to compare.
        $ownClubCodes = $this->fetchTable('SwimServiceClubs')
            ->ownClubCodes($session->service_identifier);

        $availableServices = SwimServiceRegistry::enabled();

        $this->set(compact(
            'session', 'stagedMeets', 'nearbyMeets', 'autoMatched', 'ownClubCodes', 'availableServices'
        ));
    }

    /**
     * POST: update staged meet decisions (match or create_new) then approve session.
     */
    public function approve(int $id): Response
    {
        $this->request->allowMethod(['post']);

        if ($this->ImportSessions->get($id)->get('status') !== 'pending_review') {
            return $this->_alreadyReviewed();
        }
        $stagedMeets = $this->fetchTable('StagedMeets');

        // The decisions first, and all of them, before anything is written: a meet deleted since
        // the page was opened is for the person to choose again.
        $decided = [];
        $byId = $stagedMeets->find()->where(['import_session_id' => $id])->all()->indexBy('id')->toArray();
        foreach ((array)$this->request->getData('meet') as $stagedMeetId => $data) {
            $sm = $byId[(int)$stagedMeetId] ?? null;
            $action = $data['action'] ?? 'unmatched';
            if ($sm === null) {
                continue;
            }
            if ($action === 'create_new') {
                $sm->patch(['status' => 'create_new', 'matched_meet_id' => null], ['guard' => false]);
            } elseif ($action === 'match' && !empty($data['meet_id'])) {
                if (!$this->fetchTable('Meets')->exists(['Meets.id' => (int)$data['meet_id']])) {
                    $this->Flash->error(__(
                        'The meet chosen for {0} is no longer there. Choose another; nothing was imported.',
                        $sm->get('proposed_name'),
                    ));

                    return $this->redirect(['action' => 'review', $id]);
                }
                $sm->patch(['status' => 'matched', 'matched_meet_id' => (int)$data['meet_id']], ['guard' => false]);
            }
            $decided[] = $sm;
        }

        // The form posts the times to import, not the ones to drop: on an import review a
        // ticked box has to mean "import this". So anything in this session that was not
        // ticked is a skip, and a previously skipped time that is now ticked comes back —
        // both directions are written, or a decision could never be reversed.
        $stagedEntries = $this->fetchTable('StagedSwimTimeEntries');
        $keepIds = array_map('intval', array_keys(array_filter((array)$this->request->getData('import', []))));

        $sessionEntryIds = $stagedEntries->find()
            ->matching('StagedMeets', fn($q) => $q->where(['StagedMeets.import_session_id' => $id]))
            ->all()
            ->map(fn($e) => (int)$e->id)
            ->toList();

        $keep = array_values(array_intersect($sessionEntryIds, $keepIds));
        $drop = array_values(array_diff($sessionEntryIds, $keep));

        // A fetch waiting to be reviewed is not in Change History.
        if ($keep) {
            $stagedEntries->updateAll(['is_rejected' => false], ['id IN' => $keep]);
        }
        if ($drop) {
            $stagedEntries->updateAll(['is_rejected' => true], ['id IN' => $drop]);
        }

        foreach ($decided as $sm) {
            $stagedMeets->saveOrFail($sm);
        }

        // Cast: the fallback used to be int 0, which fails approveSession()'s string
        // parameter outright rather than degrading.
        $adminId  = (string)($this->request->getAttribute('identity')?->id ?? '');
        $importer = new TimeEntryImporter();
        $result   = AuditTrail::silenced(fn() => $importer->approveSession($id, $adminId));

        if ($result === null) {
            return $this->_alreadyReviewed();
        }

        $this->Flash->success(__(
            'Session approved: {0} entries created, {1} skipped.',
            $result['created'],
            $result['skipped']
        ));

        return $this->redirect(['action' => 'index']);
    }

    public function reject(int $id): Response
    {
        $this->request->allowMethod(['post']);

        // The status is in the condition: one being approved at this moment is not rejected under it.
        // A fetch waiting to be reviewed is not in Change History.
        $rejected = $this->ImportSessions->updateAll(
            ['status' => 'rejected'],
            ['id' => $id, 'status' => 'pending_review'],
        );
        if ($rejected === 0) {
            return $this->_alreadyReviewed();
        }

        $this->Flash->success(__('Import session rejected.'));

        return $this->redirect(['action' => 'index']);
    }

    private function _alreadyReviewed(): Response
    {
        $this->Flash->error(__('That import was approved or rejected already, so nothing was changed.'));

        return $this->redirect(['action' => 'index']);
    }

    /**
     * POST: link a club member to an external swim service ID.
     * Body: user_id, service_identifier, external_id, display_name
     */
    public function linkSwimmer(): Response
    {
        $this->request->allowMethod(['post']);

        $userId      = (string)$this->request->getData('user_id');
        $serviceId   = (string)$this->request->getData('service_identifier');
        $externalId  = trim((string)$this->request->getData('external_id'));
        $displayName = trim((string)$this->request->getData('display_name'));

        if ($userId === '' || $serviceId === '' || $externalId === '') {
            return $this->_jsonError('Missing required fields', 400);
        }

        /** @var \App\Model\Table\UserSwimServicesTable $links */
        $links = $this->fetchTable('UserSwimServices');
        $refused = $links->claim($userId, $serviceId, $externalId, $displayName);

        return $refused === null ? $this->_json(['success' => true]) : $this->_jsonError($refused, 409);
    }

    /**
     * POST: remove one of a swimmer's identities, and the times it brought: this is the screen for
     * an identity that turns out to be somebody else's. The Swimmers screen removes one and keeps them.
     * Body: user_id, service_identifier, external_id
     */
    public function unlinkSwimmer(): Response
    {
        $this->request->allowMethod(['post']);

        $userId     = (string)$this->request->getData('user_id');
        $serviceId  = (string)$this->request->getData('service_identifier');
        $externalId = trim((string)$this->request->getData('external_id'));

        if ($userId === '' || $serviceId === '' || $externalId === '') {
            return $this->_jsonError('Missing required fields', 400);
        }

        /** @var \App\Model\Table\UserSwimServicesTable $links */
        $links = $this->fetchTable('UserSwimServices');

        return $links->release($userId, $serviceId, $externalId, true)
            ? $this->_json(['success' => true])
            : $this->_jsonError(__('That identity was not found.'), 404);
    }

    /**
     * POST: fetch and import swim times for a single linked swimmer.
     * Body: user_id
     */
    public function fetchSwimmerTimes(): Response
    {
        $this->request->allowMethod(['post']);
        set_time_limit(300);

        $userId = (string)$this->request->getData('user_id');
        if ($userId === '') {
            return $this->_jsonError('Missing user_id', 400);
        }

        $serviceLinks = $this->fetchTable('UserSwimServices')->find()
            ->where(['user_id' => $userId])
            ->all()->toList();

        if (empty($serviceLinks)) {
            return $this->_jsonError('No service links found for this user', 404);
        }

        try {
            $totalCreated = 0;
            $totalSkipped = 0;
            $totalMeets   = 0;
            $totalStaged  = 0;
            $lastSessionId = null;
            $fetchErrors   = [];
            $importer = new TimeEntryImporter();
            $newMeets = new NewMeets();

            foreach ($serviceLinks as $serviceLink) {
                $serviceId = (string)$serviceLink->get('service_identifier');
                // Each identity is its own service's: another one's id there is another swimmer.
                $service = SwimServiceRegistry::getEnabled($serviceId);
                if ($service === null) {
                    $fetchErrors[] = strtoupper($serviceId) . ': '
                        . __('That swim-time service is turned off.');
                    continue;
                }
                ['meets' => $meets, 'notRead' => $notRead] = $newMeets
                    ->of($service, $userId, (string)$serviceLink->external_id);
                foreach ($notRead as $name) {
                    $fetchErrors[] = __('{0} could not be read.', $name);
                }

                if ($meets === []) {
                    continue;
                }

                $result = AuditTrail::silenced(fn(): array => $importer->importAndStageUnmatched(
                    $userId,
                    $serviceId,
                    $serviceLink->external_id,
                    $meets,
                ));

                $totalCreated += $result['direct_created'];
                $totalSkipped += $result['direct_skipped'];
                $totalMeets   += $result['direct_meets'];
                $totalStaged  += $result['staged_meets'];
                if ($result['session_id'] !== null) $lastSessionId = $result['session_id'];
            }

            return $this->_json([
                'success'        => true,
                'created'        => $totalCreated,
                'skipped'        => $totalSkipped,
                'meets'          => $totalMeets,
                'staged_meets'   => $totalStaged,
                'staged_entries' => 0,
                'session_id'     => $lastSessionId,
                'external_id'    => $serviceLinks[0]->external_id,
                'service'        => strtoupper((string)$serviceLinks[0]->get('service_identifier')),
                'fetch_errors'   => $fetchErrors,
            ]);
        } catch (\Throwable $e) {
            return $this->_jsonError($e->getMessage(), 502);
        }
    }

    /**
     * GET /admin/swim/import-review/search-clubs?service=mso&q=<query>
     * Returns JSON array of {id, name, city}.
     */
    public function searchClubs(): Response
    {
        $serviceId = trim((string)$this->request->getQuery('service', 'mso'));
        $query     = trim((string)$this->request->getQuery('q', ''));

        $service = SwimServiceRegistry::getEnabled($serviceId);
        if ($service === null || !$service->supportsClubSearch() || $query === '') {
            return $this->_json(['clubs' => []]);
        }

        try {
            $clubs = $service->searchClubs($query);

            return $this->_json([
                'clubs' => array_map(fn($c) => [
                    'id'   => $c->externalId,
                    'name' => $c->name,
                    'city' => $c->city,
                ], $clubs),
            ]);
        } catch (\Throwable $e) {
            Log::error('[Import review] clubs could not be searched: ' . $e->getMessage(), ['exception' => $e]);

            return $this->_jsonError(__('The service did not answer as expected. Try again later.'), 502);
        }
    }
}
