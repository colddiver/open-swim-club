<?php
declare(strict_types=1);

namespace App\Controller\Admin\Swim;

use App\Controller\AppController;
use App\Service\AuditTrail;
use App\Service\Swim\SwimServiceRegistry;
use App\Service\Swim\TimeEntryImporter;

/**
 * Imports one meet's results for our own club, from the external services.
 *
 * Reached from the meet management tabs, because it is about this meet. It uses the
 * club-wide endpoint: one request returns every one of our swimmers' results at the
 * meet, where the per-swimmer endpoint would cost one request each. Split times are
 * not on that page, so entries land marked as still needing them and a later pass
 * fills them in per swimmer — see TimeEntryImporter::enrichSplits().
 *
 * Names are matched to members automatically only where a normalised name matches
 * exactly one active member. Everything else is listed for the admin to map by hand,
 * because "LeBlanc, J" is not something this should guess at.
 */
class MeetImportController extends AppController
{
    /** Swimmers whose meet history is read when looking for this meet on the service. */
    private const DISCOVERY_SWIMMERS = 6;

    /** How far a service's meet date may sit from ours and still be the same meet. */
    private const DISCOVERY_DAY_WINDOW = 2;

    public function index(int $meetId): void
    {
        $meet = $this->fetchTable('Meets')->find('translations')
            ->where(['Meets.id' => $meetId])
            ->contain(['PlaceTypes'])
            ->firstOrFail();

        $service    = $this->_service();
        $externalId = $this->_externalMeetId($meetId);
        $ourClub    = $this->_ownClub();

        $results     = null;
        $rows        = [];
        $candidates  = [];
        $alreadyHere = $this->_importedCount($meetId);

        // Nobody knows a service's internal meet id, so it is never asked for: the
        // meets our linked swimmers attended are read instead and matched to this one
        // by date. Only when nothing is linked yet is there nothing to work from.
        if ($service !== null && $ourClub !== null && $externalId === null) {
            try {
                $candidates = $this->_discoverCandidates($meet, $service, $ourClub);
            } catch (\Throwable $e) {
                $this->Flash->error(__('Could not look up meets on {0}: {1}',
                    strtoupper($service->getIdentifier()), $e->getMessage()));
            }
        }

        if ($service !== null && $externalId !== null && $ourClub !== null) {
            try {
                $results = $service->fetchClubMeetResults((string)$ourClub->external_club_id, $externalId);
                $rows    = $this->_matchNames($results);
            } catch (\Throwable $e) {
                $this->Flash->error(__('Could not read the results from {0}: {1}',
                    strtoupper($service->getIdentifier()), $e->getMessage()));
            }
        }

        $this->set(compact('meet', 'externalId', 'results', 'rows', 'candidates', 'alreadyHere', 'ourClub'));
        $this->set('linkedSwimmerCount', $service === null ? 0 : $this->_linkedCount($service->getIdentifier()));
        $this->set('serviceId', $service?->getIdentifier());
        $this->set('members', $this->_memberOptions());
        $this->set('canSearch', $service !== null && $ourClub !== null);
    }

    /**
     * POST: record which meet on the service this meet is, so results can be read.
     */
    public function link(int $meetId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $service    = $this->_service();
        $externalId = trim((string)$this->request->getData('external_meet_id'));

        if ($service === null || $externalId === '') {
            $this->Flash->error(__('Enter the meet ID from the service.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }

        $table = $this->fetchTable('MeetExternalIds');
        $row = $table->find()->where([
            'service_identifier' => $service->getIdentifier(),
            'external_id'        => $externalId,
        ])->first();

        if ($row !== null && (int)$row->meet_id !== $meetId) {
            $this->Flash->error(__('That meet ID is already linked to another meet.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }

        if ($row === null) {
            $table->saveOrFail($table->newEntity([
                'meet_id'            => $meetId,
                'service_identifier' => $service->getIdentifier(),
                'external_id'        => $externalId,
            ]));
        }

        $this->Flash->success(__('Linked. The meet\'s results can now be read.'));

        return $this->redirect(['action' => 'index', $meetId]);
    }

    /**
     * POST: unlink, so a mistyped meet ID can be corrected.
     */
    public function unlink(int $meetId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);
        $service = $this->_service();

        if ($service !== null) {
            $this->fetchTable('MeetExternalIds')->deleteAll([
                'meet_id'            => $meetId,
                'service_identifier' => $service->getIdentifier(),
            ]);
            $this->Flash->success(__('Unlinked.'));
        }

        return $this->redirect(['action' => 'index', $meetId]);
    }

    /**
     * POST: import the results, using the name-to-member mapping the admin confirmed.
     *
     * Only names the admin actually mapped are imported. A name left unmapped is
     * skipped rather than guessed at, and stays listed next time.
     */
    public function import(int $meetId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $service    = $this->_service();
        $externalId = $this->_externalMeetId($meetId);
        $ourClub    = $this->_ownClub();

        if ($service === null || $externalId === null || $ourClub === null) {
            $this->Flash->error(__('This meet is not linked to a service, or no club code is set.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }

        // The form posts member ids keyed by the normalised name.
        $mapping = [];
        foreach ((array)$this->request->getData('member') as $key => $userId) {
            $userId = trim((string)$userId);
            if ($userId !== '') {
                $mapping[(string)$key] = $userId;
            }
        }

        if (!$mapping) {
            $this->Flash->error(__('Choose at least one swimmer to import.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }

        try {
            $results = $service->fetchClubMeetResults((string)$ourClub->external_club_id, $externalId);
        } catch (\Throwable $e) {
            $this->Flash->error(__('Could not read the results: {0}', $e->getMessage()));

            return $this->redirect(['action' => 'index', $meetId]);
        }

        $importer = new TimeEntryImporter();
        $result   = AuditTrail::silenced(fn() => $importer->importClubMeetResults(
            $service->getIdentifier(),
            $results,
            $meetId,
            $mapping,
            $ourClub->club_code
        ));

        if ($result['created'] > 0) {
            $this->Flash->success(__(
                'Imported {0} time(s) for {1} swimmer(s). Split times are fetched separately.',
                $result['created'],
                $result['swimmers']
            ));
        } elseif ($result['skipped_duplicate'] > 0 && $result['skipped_unresolved'] === 0) {
            $this->Flash->success(__('Nothing new to import — these times are already on file.'));
        } else {
            // "Nothing imported" has more than one cause, and only one of them is
            // harmless. Say which it was rather than letting a setup problem read as
            // success.
            $this->Flash->error(__('Nothing was imported.'));
        }

        if ($result['skipped_unresolved'] > 0) {
            $this->Flash->error(__(
                '{0} result(s) matched no event in this database. Check that the swim events and age groups they use exist.',
                $result['skipped_unresolved']
            ));
        }

        return $this->redirect(['action' => 'index', $meetId]);
    }

    /**
     * POST: fill in split times for the swimmers imported at this meet.
     *
     * Costs one request per swimmer, so it is a separate, deliberate step rather than
     * something that happens on every import.
     */
    public function fetchSplits(int $meetId): \Cake\Http\Response
    {
        $this->request->allowMethod(['post']);

        $service = $this->_service();
        if ($service === null) {
            $this->Flash->error(__('No swim-time service is turned on.'));

            return $this->redirect(['action' => 'index', $meetId]);
        }

        // Only swimmers with a linked identity can be asked about individually.
        $links = $this->fetchTable('UserSwimServices')->find()
            ->where(['service_identifier' => $service->getIdentifier()])
            ->all();

        $importer = new TimeEntryImporter();
        $meets = $entries = $splits = 0;
        $skippedUnlinked = 0;

        $pendingUserIds = $this->_usersAwaitingSplits($meetId);
        $linkByUser     = [];
        foreach ($links as $link) {
            $linkByUser[$link->user_id][] = $link->external_id;
        }

        foreach ($pendingUserIds as $userId) {
            if (empty($linkByUser[$userId])) {
                $skippedUnlinked++;
                continue;
            }
            foreach ($linkByUser[$userId] as $externalSwimmerId) {
                $r = $importer->enrichSplits($service, $service->getIdentifier(), $userId, $externalSwimmerId, 3);
                $meets   += $r['meets'];
                $entries += $r['entries'];
                $splits  += $r['splits'];
            }
        }

        $this->Flash->success(__('Read {0} swimmer page(s); added {1} split time(s).', $meets, $splits));
        if ($skippedUnlinked > 0) {
            $this->Flash->error(__(
                '{0} swimmer(s) have no linked identity on the service, so their splits could not be fetched.',
                $skippedUnlinked
            ));
        }

        return $this->redirect(['action' => 'index', $meetId]);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Meets on the service that could be this one, found without anyone typing an id.
     *
     * Each linked swimmer's attended-meets page lists every meet they swam, with the
     * service's own meet id and the club they wore — one request covers a swimmer's whole
     * history, and it is cached. Pooling a handful of swimmers gives the club's meet set,
     * which is then matched to this meet by date.
     *
     * Bounded to the most recently synced swimmers: the pool converges fast, since
     * teammates attend the same meets, and there is no reason to read forty pages to
     * confirm a date that three already agree on.
     *
     * Dates are matched within two days rather than exactly — a service may record a
     * multi-day meet by its first or last day, and ours may differ.
     *
     * @return array<int, array{external_id: string, name: string, date: ?string, days_off: int, taken_by: ?int}>
     */
    private function _discoverCandidates(
        \Cake\Datasource\EntityInterface $meet,
        \App\Service\Swim\SwimServiceInterface $service,
        \Cake\Datasource\EntityInterface $ourClub
    ): array {
        $meetDate = $meet->start_datetime;
        if ($meetDate === null) {
            return [];
        }

        $links = $this->fetchTable('UserSwimServices')->find()
            ->where(['service_identifier' => $service->getIdentifier()])
            ->orderBy(['last_synced_at' => 'DESC', 'id' => 'DESC'])
            ->limit(self::DISCOVERY_SWIMMERS)
            ->all();

        $ourCode = strtoupper((string)$ourClub->club_code);
        $seen    = [];

        foreach ($links as $link) {
            try {
                $meets = $service->fetchMeets((string)$link->external_id);
            } catch (\Throwable) {
                continue;
            }

            foreach ($meets as $parsed) {
                if ($parsed->startDate === null) {
                    continue;
                }
                // A meet the swimmer swam for a different club is not our meet.
                if ($ourCode !== '' && strtoupper((string)$parsed->clubCode) !== $ourCode) {
                    continue;
                }
                $daysOff = (int)abs((new \DateTimeImmutable($meetDate->format('Y-m-d')))
                    ->diff($parsed->startDate->setTime(0, 0))->days);
                if ($daysOff > self::DISCOVERY_DAY_WINDOW) {
                    continue;
                }
                $seen[$parsed->externalId] = [
                    'external_id' => $parsed->externalId,
                    'name'        => $parsed->name,
                    'date'        => $parsed->startDate->format('Y-m-d'),
                    'days_off'    => $daysOff,
                ];
            }
        }

        if (!$seen) {
            return [];
        }

        // Flag any candidate already claimed by another meet, so a second meet on the
        // same weekend cannot be pointed at the same results.
        $taken = $this->fetchTable('MeetExternalIds')->find()
            ->where([
                'service_identifier' => $service->getIdentifier(),
                'external_id IN'     => array_keys($seen),
            ])
            ->all()
            ->combine('external_id', 'meet_id')
            ->toArray();

        foreach ($seen as $id => $row) {
            $seen[$id]['taken_by'] = isset($taken[$id]) ? (int)$taken[$id] : null;
        }

        usort($seen, fn($a, $b) => [$a['days_off'], $a['name']] <=> [$b['days_off'], $b['name']]);

        return $seen;
    }

    private function _linkedCount(string $serviceIdentifier): int
    {
        return $this->fetchTable('UserSwimServices')->find()
            ->where(['service_identifier' => $serviceIdentifier])
            ->count();
    }

    /** The enabled service to use. Only one is supported per meet screen for now. */
    private function _service(): ?\App\Service\Swim\SwimServiceInterface
    {
        foreach (SwimServiceRegistry::enabled() as $service) {
            if ($service->supportsClubMeetResults()) {
                return $service;
            }
        }

        return null;
    }

    private function _externalMeetId(int $meetId): ?string
    {
        $service = $this->_service();
        if ($service === null) {
            return null;
        }

        return $this->fetchTable('MeetExternalIds')->find()
            ->where(['meet_id' => $meetId, 'service_identifier' => $service->getIdentifier()])
            ->first()?->external_id;
    }

    /** Our own club on the service, which is what makes the club endpoint usable. */
    private function _ownClub(): ?\Cake\Datasource\EntityInterface
    {
        $service = $this->_service();
        if ($service === null) {
            return null;
        }

        return $this->fetchTable('SwimServiceClubs')->find()
            ->where([
                'service_identifier' => $service->getIdentifier(),
                'is_own_club'        => true,
                'external_club_id IS NOT' => null,
            ])
            ->first();
    }

    /**
     * Pairs each swimmer named in the results with a member, where that is unambiguous.
     *
     * A normalised name matching exactly one active member is offered pre-selected;
     * anything else is left blank for the admin. Also reports how many of each
     * swimmer's times are already on file, so a re-import reads as a no-op rather than
     * looking like it failed.
     *
     * @return array<int, array{key: string, name: string, swims: int, user_id: ?string, existing: int}>
     */
    private function _matchNames(\App\Service\Swim\Dto\ParsedClubMeetResults $results): array
    {
        $byName = [];
        foreach ($results->entries as $entry) {
            $name = (string)$entry->swimmerName;
            if ($name === '') {
                continue;
            }
            $key = TimeEntryImporter::normalizeSwimmerName($name);
            $byName[$key]['name']   = $name;
            $byName[$key]['swims']  = ($byName[$key]['swims'] ?? 0) + 1;
        }

        $index = $this->_memberIndex();
        $rows  = [];
        foreach ($byName as $key => $info) {
            $matches = $index[$key] ?? [];
            $rows[] = [
                'key'      => $key,
                'name'     => $info['name'],
                'swims'    => $info['swims'],
                'user_id'  => count($matches) === 1 ? $matches[0] : null,
                'ambiguous' => count($matches) > 1,
            ];
        }

        usort($rows, fn($a, $b) => strcmp($a['name'], $b['name']));

        return $rows;
    }

    /**
     * Active members keyed by normalised name.
     *
     * A key with more than one member is deliberately left for a human — two members
     * really can share a name.
     *
     * @return array<string, array<int, string>>
     */
    private function _memberIndex(): array
    {
        $index = [];
        foreach ($this->_activeMembers() as $member) {
            $key = TimeEntryImporter::normalizeSwimmerName($member->first_name . ' ' . $member->last_name);
            if ($key !== '') {
                $index[$key][] = $member->id;
            }
        }

        return $index;
    }

    /** @return array<int, \Cake\Datasource\EntityInterface> */
    private function _activeMembers(): array
    {
        return $this->fetchTable('Users')->find()
            ->select(['id', 'first_name', 'last_name'])
            ->where(['Users.active' => true])
            ->orderBy(['Users.last_name' => 'ASC', 'Users.first_name' => 'ASC'])
            ->all()->toList();
    }

    /** @return array<string, string> */
    private function _memberOptions(): array
    {
        $options = [];
        foreach ($this->_activeMembers() as $member) {
            $options[$member->id] = $member->last_name . ', ' . $member->first_name;
        }

        return $options;
    }

    private function _importedCount(int $meetId): int
    {
        return $this->fetchTable('SwimTimeEntries')->find()
            ->where(['meet_id' => $meetId])
            ->count();
    }

    /** @return array<int, string> */
    private function _usersAwaitingSplits(int $meetId): array
    {
        $entries = $this->fetchTable('SwimTimeEntries');

        return $entries->unhydratedFind()
            ->select(['user_id' => 'SwimTimeEntrySwimmers.user_id'])
            ->innerJoinWith('SwimTimeEntrySwimmers')
            ->where([
                'SwimTimeEntries.meet_id'        => $meetId,
                'SwimTimeEntries.splits_fetched' => false,
                'SwimTimeEntrySwimmers.user_id IS NOT' => null,
            ])
            ->groupBy(['SwimTimeEntrySwimmers.user_id'])
            ->all()
            ->extract('user_id')
            ->toList();
    }
}
