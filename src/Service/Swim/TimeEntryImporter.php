<?php
declare(strict_types=1);

namespace App\Service\Swim;

use App\Service\Swim\Dto\ParsedClubMeetResults;
use App\Service\Swim\Dto\ParsedMeet;
use App\Service\Swim\Dto\ParsedTimeEntry;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;

/**
 * Handles importing parsed swim data into the database.
 *
 * For non-admin users: writes to staging tables (user_import_sessions,
 * staged_meets, staged_swim_time_entries, staged_swim_time_entry_splits).
 *
 * For admin users: writes directly to meets, swim_time_entries, etc.
 */
class TimeEntryImporter
{
    // ── Stroke code map: MSO name fragments → swim_strokes.code ──────────────
    private const STROKE_MAP = [
        'individual medley' => 'IM',
        'medley'            => 'IM',
        ' im'               => 'IM',
        'backstroke'        => 'BK',
        'back'              => 'BK',
        'breaststroke'      => 'BR',
        'breast'            => 'BR',
        'butterfly'         => 'FL',
        ' fly'              => 'FL',
        'freestyle'         => 'FR',
        'free'              => 'FR',
    ];

    private array $strokeIdByCode   = [];
    private array $eventDefByDistStroke = []; // "dist:strokeId" => def_id
    private array $swimEventByDefGender = []; // "def_id:gender_id" => swim_event_id
    private array $genderIdByAcronym = [];    // 'M' => 1, 'F' => 2
    private array $ageGroupByRange   = [];    // "min:max" => id

    /** Club codes whose times count towards club records, per service identifier. */
    private array $ownClubCodes = [];

    public function __construct()
    {
        $this->loadLookups();
    }

    /**
     * Whether a time swum under this club code counts towards club records.
     *
     * A member may compete for another club — three of the club's most prolific
     * swimmers have meets under other codes — and those times are still imported so
     * they count towards personal bests. They just must not become club records.
     */
    private function countsForClubRecords(?string $clubCode, string $serviceIdentifier): bool
    {
        if (!array_key_exists($serviceIdentifier, $this->ownClubCodes)) {
            $this->ownClubCodes[$serviceIdentifier] = TableRegistry::getTableLocator()
                ->get('SwimServiceClubs')
                ->ownClubCodes($serviceIdentifier);
        }

        return TableRegistry::getTableLocator()->get('SwimServiceClubs')->isOwnClubCode(
            $clubCode,
            $serviceIdentifier,
            $this->ownClubCodes[$serviceIdentifier]
        );
    }

    // ── Public API ────────────────────────────────────────────────────────────

    /**
     * Stage a full set of parsed meets for a non-admin user.
     *
     * @param ParsedMeet[] $meets
     * @return array{session_id: int, meets: int, entries: int}
     */
    public function stageForUser(string $userId, string $serviceIdentifier, string $externalId, array $meets): array
    {
        $sessions = TableRegistry::getTableLocator()->get('UserImportSessions');
        $session  = $sessions->newEntity([
            'user_id'            => $userId,
            'service_identifier' => $serviceIdentifier,
            'external_id'        => $externalId,
            'status'             => 'pending_review',
            'summary'            => null,
        ]);
        $sessions->saveOrFail($session);

        $stagedMeets   = TableRegistry::getTableLocator()->get('StagedMeets');
        $stagedEntries = TableRegistry::getTableLocator()->get('StagedSwimTimeEntries');
        $stagedSplits  = TableRegistry::getTableLocator()->get('StagedSwimTimeEntrySplits');

        $existingExtIds = $this->loadExistingExternalMeetIds($serviceIdentifier);
        $entryCount = 0;

        foreach ($meets as $parsedMeet) {
            $matchedId = $existingExtIds[$parsedMeet->externalId] ?? null;
            $fuzzyId   = $matchedId === null ? $this->fuzzyMatchMeet($parsedMeet) : null;

            $status = 'unmatched';
            $resolvedMatchId = null;
            if ($matchedId !== null) {
                $status = 'matched';
                $resolvedMatchId = $matchedId;
            } elseif ($fuzzyId !== null) {
                $status = 'matched';
                $resolvedMatchId = $fuzzyId;
            }

            $stagedMeet = $stagedMeets->newEntity([
                'import_session_id'  => $session->id,
                'service_identifier' => $serviceIdentifier,
                'external_meet_id'   => $parsedMeet->externalId,
                'proposed_name'      => $parsedMeet->name,
                'proposed_location'  => $parsedMeet->location,
                'start_date'         => $parsedMeet->startDate?->format('Y-m-d'),
                'club_code'          => $parsedMeet->clubCode,
                'status'             => $status,
                'matched_meet_id'    => $resolvedMatchId,
            ]);
            $stagedMeets->saveOrFail($stagedMeet);

            foreach ($parsedMeet->entries as $entry) {
                $row = $this->entryToStagedRow($session->id, $stagedMeet->id, $entry);
                $stagedEntry = $stagedEntries->saveOrFail($stagedEntries->newEntity($row));
                $entryCount++;

                foreach ($entry->splits as $split) {
                    $stagedSplits->saveOrFail($stagedSplits->newEntity([
                        'staged_swim_time_entry_id' => $stagedEntry->id,
                        'distance'        => $split->distance,
                        'lap_time'        => $split->lapTime,
                        'cumulative_time' => $split->cumulativeTime,
                    ]));
                }
            }
        }

        return ['session_id' => $session->id, 'meets' => count($meets), 'entries' => $entryCount];
    }

    /**
     * Write a parsed meet directly to production tables (admin flow).
     * Creates new meets for anything unmatched.
     *
     * @param ParsedMeet[] $meets
     * @return array{created: int, skipped: int}
     */
    public function importDirect(string $userId, string $serviceIdentifier, array $meets): array
    {
        $created = 0;
        $skipped = 0;

        $meetsTable  = TableRegistry::getTableLocator()->get('Meets');
        $extIdsTable = TableRegistry::getTableLocator()->get('MeetExternalIds');

        $existingExtIds = $this->loadExistingExternalMeetIds($serviceIdentifier);

        foreach ($meets as $parsedMeet) {
            $meetId = $existingExtIds[$parsedMeet->externalId] ?? $this->fuzzyMatchMeet($parsedMeet);

            if ($meetId === null) {
                $meet = $meetsTable->newEntity([
                    'start_datetime'       => $parsedMeet->startDate?->format('Y-m-d H:i:s'),
                    'swim_course_id'       => $this->deriveCourseId($parsedMeet),
                    'is_externally_hosted' => true,
                    'is_published'         => true,
                ]);
                $this->nameInEveryLocale($meet, (string)$parsedMeet->name);
                $meetsTable->saveOrFail($meet);
                $meetId = $meet->id;
            } else {
                $this->backfillCourseId($meetsTable, $meetId, $parsedMeet);
            }

            if (!isset($existingExtIds[$parsedMeet->externalId])) {
                $extIdsTable->saveOrFail($extIdsTable->newEntity([
                    'meet_id'            => $meetId,
                    'service_identifier' => $serviceIdentifier,
                    'external_id'        => $parsedMeet->externalId,
                ]));
                $existingExtIds[$parsedMeet->externalId] = $meetId;
            }

            [$c, $s] = $this->writeEntries($parsedMeet, $meetId, $userId, null, $serviceIdentifier);
            $created += $c;
            $skipped += $s;
        }

        return compact('created', 'skipped');
    }

    /**
     * For matched meets: import directly. For unmatched: stage for admin review.
     * Used for non-admin users — skips the staging queue whenever a meet is known.
     *
     * @param ParsedMeet[] $meets
     * @return array{direct_meets: int, direct_created: int, direct_skipped: int,
     *               staged_meets: int, staged_entries: int, session_id: int|null}
     */
    public function importAndStageUnmatched(string $userId, string $serviceIdentifier, string $externalId, array $meets): array
    {
        $extIdsTable    = TableRegistry::getTableLocator()->get('MeetExternalIds');
        $existingExtIds = $this->loadExistingExternalMeetIds($serviceIdentifier);

        $toImport = []; // [[ParsedMeet, meetId]]
        $toStage  = [];

        foreach ($meets as $parsedMeet) {
            $meetId = $existingExtIds[$parsedMeet->externalId] ?? $this->fuzzyMatchMeet($parsedMeet);
            if ($meetId !== null) {
                $toImport[] = [$parsedMeet, $meetId];
            } else {
                $toStage[] = $parsedMeet;
            }
        }

        $created = 0;
        $skipped = 0;
        $meetsTable = TableRegistry::getTableLocator()->get('Meets');
        foreach ($toImport as [$parsedMeet, $meetId]) {
            // Persist the external-ID mapping if this was a fuzzy match
            if (!isset($existingExtIds[$parsedMeet->externalId])) {
                $extIdsTable->saveOrFail($extIdsTable->newEntity([
                    'meet_id'            => $meetId,
                    'service_identifier' => $serviceIdentifier,
                    'external_id'        => $parsedMeet->externalId,
                ]));
                $existingExtIds[$parsedMeet->externalId] = $meetId;
            }
            $this->backfillCourseId($meetsTable, $meetId, $parsedMeet);
            [$c, $s] = $this->writeEntries($parsedMeet, $meetId, $userId, null, $serviceIdentifier);
            $created += $c;
            $skipped += $s;
        }

        $staged = null;
        if (!empty($toStage)) {
            $staged = $this->stageForUser($userId, $serviceIdentifier, $externalId, $toStage);
        }

        return [
            'direct_meets'   => count($toImport),
            'direct_created' => $created,
            'direct_skipped' => $skipped,
            'staged_meets'   => $staged['meets'] ?? 0,
            'staged_entries' => $staged['entries'] ?? 0,
            'session_id'     => $staged['session_id'] ?? null,
        ];
    }

    /**
     * Approve a staged session: write all staged meets/entries to production.
     *
     * @return array{created: int, skipped: int}
     */
    /**
     * @param string $adminUserId Who approved it. Accepted but not yet stored —
     *   user_import_sessions has no column for it, so approvals are not attributable.
     */
    public function approveSession(int $sessionId, string $adminUserId): array
    {
        $sessions = TableRegistry::getTableLocator()->get('UserImportSessions');
        $session  = $sessions->get($sessionId);

        $stagedMeets   = TableRegistry::getTableLocator()->get('StagedMeets');
        $stagedEntries = TableRegistry::getTableLocator()->get('StagedSwimTimeEntries');
        $stagedSplits  = TableRegistry::getTableLocator()->get('StagedSwimTimeEntrySplits');
        $meetsTable    = TableRegistry::getTableLocator()->get('Meets');
        $extIdsTable   = TableRegistry::getTableLocator()->get('MeetExternalIds');
        $entriesTable  = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        $swimmersTable = TableRegistry::getTableLocator()->get('SwimTimeEntrySwimmers');
        $splitsTable   = TableRegistry::getTableLocator()->get('SwimTimeEntrySplits');

        $created = 0;
        $skipped = 0;

        $meets = $stagedMeets->find()
            ->where(['import_session_id' => $sessionId])
            ->contain(['StagedSwimTimeEntries'])
            ->all();
        foreach ($meets as $sm) {
            // Work out what would actually be written before touching the meet. Rejecting
            // every time in a meet used to still create the meet -- and its external-id
            // mapping -- leaving an empty meet in the database that nobody asked for.
            $writable = [];
            foreach ($stagedEntries->find()->where(['staged_meet_id' => $sm->id])->all() as $se) {
                if (!empty($se->is_rejected)) {
                    $skipped++;
                    continue;
                }

                // Pre-resolved at staging time; a null event means the event does not
                // exist yet, and admin approval is the gate for creating one.
                $eventId = $se->swim_event_id;
                if ($eventId === null && $se->swim_gender_id !== null && !empty($se->raw_event_string)) {
                    $eventId = $this->resolveOrCreateSwimEvent($se->raw_event_string, (int)$se->swim_gender_id);
                }
                if ($eventId === null || $se->swim_gender_id === null || $se->swim_age_group_id === null) {
                    $skipped++;
                    continue;
                }

                $writable[] = ['entry' => $se, 'event_id' => $eventId];
            }

            // Nothing survived: no meet, no mapping. The staged rows stay as the record
            // that this meet was reviewed and turned down.
            if (!$writable) {
                continue;
            }

            $meetId = $sm->matched_meet_id;
            $courseId = $this->deriveCourseIdFromStagedEntries($sm->staged_swim_time_entries ?? []);

            if ($sm->status === 'create_new' || $meetId === null) {
                $meet = $meetsTable->newEntity([
                    'start_datetime'       => $sm->start_date?->format('Y-m-d H:i:s'),
                    'swim_course_id'       => $courseId,
                    'is_externally_hosted' => true,
                    'is_published'         => true,
                ]);
                $this->nameInEveryLocale($meet, (string)$sm->proposed_name);
                $meetsTable->saveOrFail($meet);
                $meetId = $meet->id;
            } elseif ($courseId !== null) {
                $existingMeet = $meetsTable->get($meetId);
                if ($existingMeet->swim_course_id === null) {
                    $existingMeet->swim_course_id = $courseId;
                    $meetsTable->saveOrFail($existingMeet);
                }
            }

            // Ensure external ID mapping exists
            $exists = $extIdsTable->find()->where([
                'service_identifier' => $sm->service_identifier,
                'external_id'        => $sm->external_meet_id,
            ])->first();

            if ($exists === null) {
                $extIdsTable->saveOrFail($extIdsTable->newEntity([
                    'meet_id'            => $meetId,
                    'service_identifier' => $sm->service_identifier,
                    'external_id'        => $sm->external_meet_id,
                ]));
            }

            foreach ($writable as $resolved) {
                $se      = $resolved['entry'];
                $eventId = $resolved['event_id'];

                $isValid = empty($se->invalid_reason_code);
                $swimEntry = $entriesTable->saveOrFail($entriesTable->newEntity([
                    'meet_id'             => $meetId,
                    'swim_event_id'       => $eventId,
                    'swim_gender_id'      => $se->swim_gender_id,
                    'swim_age_group_id'   => $se->swim_age_group_id,
                    'date'                => $sm->start_date?->format('Y-m-d') ?? date('Y-m-d'),
                    'time'                => $se->time,
                    'seed_time'           => $se->seed_time,
                    'place'               => $se->place,
                    'club_code'           => $sm->club_code,
                    'is_valid'            => $isValid,
                    'invalid_reason_code' => $isValid ? null : $se->invalid_reason_code,
                    'is_personal_best'    => false,
                    'is_editable'         => true,
                    'counts_for_club_records' => $this->countsForClubRecords(
                        $sm->club_code,
                        (string)$session->service_identifier
                    ),
                    'splits_fetched'      => true,
                ]));

                $swimmersTable->saveOrFail($swimmersTable->newEntity([
                    'swim_time_entry_id' => $swimEntry->id,
                    'user_id'            => $session->user_id,
                ]));

                $splits = $stagedSplits->find()->where(['staged_swim_time_entry_id' => $se->id])->all();
                foreach ($splits as $ss) {
                    $splitsTable->saveOrFail($splitsTable->newEntity([
                        'swim_time_entry_id' => $swimEntry->id,
                        'distance'           => $ss->distance,
                        'lap_time'           => $ss->lap_time,
                        'cumulative_time'    => $ss->cumulative_time,
                    ]));
                }

                $created++;
            }
        }

        $session->status = 'imported';
        $sessions->saveOrFail($session);

        return compact('created', 'skipped');
    }

    // ── Meet matching ─────────────────────────────────────────────────────────

    /**
     * Imports a whole club's results for one meet, from one request's worth of data.
     *
     * The cheap path. fetchMeet() costs a request per swimmer per meet; the club page
     * covers every swimmer at once, so this is what a routine sync should use. What it
     * gives up is split times, which only appear on the per-swimmer pages — entries
     * written here are marked splits_fetched = false so enrichSplits() can fill them in
     * later for the swimmers that matter, without re-reading pages already seen.
     *
     * Identities are the caller's business, not this method's: club result pages name
     * swimmers without an id, and guessing which member "LeBlanc, J" is would be
     * exactly the ambiguity a human is supposed to resolve. Pass a map of normalised
     * name to user id; every name absent from it is returned in `unmatched` for review
     * and nothing is written for it.
     *
     * The skip counts are broken out on purpose. Without them a run where nothing could
     * be resolved — no age groups configured, say — reports the same "nothing new" as a
     * run where everything was already on file, and the admin has no way to tell.
     *
     * @param array<string, string> $userIdByName Keyed by normalizeSwimmerName().
     * @return array{created: int, skipped: int, unmatched: array<int, string>, swimmers: int,
     *               skipped_unmapped: int, skipped_unresolved: int, skipped_duplicate: int}
     */
    public function importClubMeetResults(
        string $serviceIdentifier,
        ParsedClubMeetResults $results,
        int $meetId,
        array $userIdByName,
        ?string $clubCode = null
    ): array {
        $entriesTable  = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        $swimmersTable = TableRegistry::getTableLocator()->get('SwimTimeEntrySwimmers');

        $created    = 0;
        $unmatched  = [];
        $matched    = [];
        $unmapped   = 0;
        $unresolved = 0;
        $duplicate  = 0;

        // The club was named in the request, so its code is known for every row here —
        // no need to consult the meet, and eligibility resolves the same way as always.
        $countsForRecords = $this->countsForClubRecords($clubCode, $serviceIdentifier);

        foreach ($results->entries as $entry) {
            $rawName = (string)$entry->swimmerName;
            $key     = self::normalizeSwimmerName($rawName);

            if ($key === '' || !isset($userIdByName[$key])) {
                if ($rawName !== '') {
                    $unmatched[$rawName] = $rawName;
                }
                $unmapped++;
                continue;
            }
            $userId = $userIdByName[$key];

            $resolved = $this->resolveEntry($entry, $meetId);
            if ($resolved === null) {
                // No matching event, gender or age group in this database.
                $unresolved++;
                continue;
            }

            if ($this->entryExists($resolved, $meetId, $entry, $userId)) {
                $duplicate++;
                continue;
            }

            $swimEntry = $entriesTable->saveOrFail($entriesTable->newEntity(array_merge($resolved, [
                'meet_id'             => $meetId,
                'date'                => $this->meetDate($meetId),
                'time'                => $entry->time,
                'place'               => $entry->place,
                'club_code'           => $clubCode,
                'is_valid'            => $entry->invalidReasonCode === null,
                'invalid_reason_code' => $entry->invalidReasonCode,
                'is_personal_best'    => false,
                'is_editable'         => true,
                'counts_for_club_records' => $countsForRecords,
                // This page has no splits; enrichSplits() can add them later.
                'splits_fetched'      => false,
            ])));

            $swimmersTable->saveOrFail($swimmersTable->newEntity([
                'swim_time_entry_id' => $swimEntry->id,
                'user_id'            => $userId,
            ]));

            $matched[$userId] = true;
            $created++;
        }

        return [
            'created'            => $created,
            'skipped'            => $unmapped + $unresolved + $duplicate,
            'unmatched'          => array_values($unmatched),
            'swimmers'           => count($matched),
            'skipped_unmapped'   => $unmapped,
            'skipped_unresolved' => $unresolved,
            'skipped_duplicate'  => $duplicate,
        ];
    }

    /**
     * Fills in split times for one swimmer's entries that were imported without them.
     *
     * Costs one request per meet, so it is bounded by $maxMeets and skips meets already
     * covered — the point of splits_fetched is that this never re-reads a page. Entries
     * are marked regardless of whether splits turned up: plenty of swims simply have
     * none recorded, and re-asking every run would be the hammering this avoids.
     *
     * @return array{meets: int, entries: int, splits: int}
     */
    public function enrichSplits(
        SwimServiceInterface $service,
        string $serviceIdentifier,
        string $userId,
        string $externalSwimmerId,
        int $maxMeets = 10
    ): array {
        $entriesTable = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        $splitsTable  = TableRegistry::getTableLocator()->get('SwimTimeEntrySplits');
        $extIdsTable  = TableRegistry::getTableLocator()->get('MeetExternalIds');

        // Meets where this swimmer has entries still awaiting splits, newest first —
        // recent swims are the ones anyone is looking at.
        $pending = $entriesTable->unhydratedFind()
            ->select(['meet_id'])
            ->innerJoinWith('SwimTimeEntrySwimmers', fn($q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $userId]))
            ->where(['SwimTimeEntries.splits_fetched' => false, 'SwimTimeEntries.meet_id IS NOT' => null])
            ->groupBy(['SwimTimeEntries.meet_id'])
            ->orderBy(['SwimTimeEntries.meet_id' => 'DESC'])
            ->limit($maxMeets)
            ->all()
            ->extract('meet_id')
            ->toList();

        $meetsDone = 0;
        $touched   = 0;
        $splitRows = 0;

        foreach ($pending as $meetId) {
            $externalMeetId = $extIdsTable->find()
                ->where(['meet_id' => $meetId, 'service_identifier' => $serviceIdentifier])
                ->first()?->external_id;

            if ($externalMeetId === null) {
                // Nothing to ask the service about; do not keep looking at it.
                $entriesTable->updateAll(
                    ['splits_fetched' => true],
                    ['meet_id' => $meetId, 'splits_fetched' => false]
                );
                continue;
            }

            try {
                $fetched = $service->fetchMeet($externalSwimmerId, (string)$externalMeetId);
            } catch (\Throwable) {
                // Leave the flag alone so a transient failure is retried next run.
                continue;
            }
            $meetsDone++;

            foreach ($fetched->entries as $entry) {
                $resolved = $this->resolveEntry($entry, (int)$meetId);
                if ($resolved === null) {
                    continue;
                }

                $target = $entriesTable->find()
                    ->where([
                        'SwimTimeEntries.meet_id'       => $meetId,
                        'SwimTimeEntries.swim_event_id' => $resolved['swim_event_id'],
                        'SwimTimeEntries.time'          => $entry->time,
                    ])
                    ->innerJoinWith('SwimTimeEntrySwimmers', fn($q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $userId]))
                    ->first();

                if ($target === null) {
                    continue;
                }

                foreach ($entry->splits as $split) {
                    $exists = $splitsTable->find()->where([
                        'swim_time_entry_id' => $target->id,
                        'distance'           => $split->distance,
                    ])->first();
                    if ($exists !== null) {
                        continue;
                    }
                    $splitsTable->saveOrFail($splitsTable->newEntity([
                        'swim_time_entry_id' => $target->id,
                        'distance'           => $split->distance,
                        'lap_time'           => $split->lapTime,
                        'cumulative_time'    => $split->cumulativeTime,
                    ]));
                    $splitRows++;
                }
                $touched++;
            }

            // One request covered every entry this swimmer has at this meet, whether or
            // not splits existed for each — so none of them needs asking again.
            $entriesTable->updateAll(
                ['splits_fetched' => true],
                [
                    'meet_id'        => $meetId,
                    'splits_fetched' => false,
                    'id IN' => $entriesTable->find()
                        ->select(['SwimTimeEntries.id'])
                        ->innerJoinWith('SwimTimeEntrySwimmers', fn($q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $userId]))
                        ->where(['SwimTimeEntries.meet_id' => $meetId]),
                ]
            );
        }

        return ['meets' => $meetsDone, 'entries' => $touched, 'splits' => $splitRows];
    }

    /**
     * A swimmer name reduced to something two spellings of the same person share.
     *
     * Handles both orders — club result pages give "Last, First" while our own records
     * and the autosuggest give "First Last" — then folds accents, drops punctuation and
     * middle initials, and lowercases. "Lefevre-Hart, Danielle" and "Danielle
     * Lefevre Hart" both land on "danielle lefevre hart".
     */
    public static function normalizeSwimmerName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            return '';
        }

        // "Last, First" → "First Last"
        if (str_contains($name, ',')) {
            [$last, $first] = array_map('trim', explode(',', $name, 2));
            $name = $first . ' ' . $last;
        }

        $folded = \Cake\Utility\Text::transliterate($name);
        $folded = strtolower($folded);
        // Anything that is not a letter, digit or space becomes a space — apostrophes,
        // hyphens and whatever transliterate() left behind.
        $folded = preg_replace('/[^a-z0-9 ]+/', ' ', $folded) ?? '';

        // Drop single letters: our records carry middle initials the services do not.
        $parts = array_values(array_filter(
            preg_split('/\s+/', $folded) ?: [],
            fn($p) => strlen($p) > 1
        ));

        return implode(' ', $parts);
    }

    /** Whether this exact swim is already recorded for this swimmer. */
    private function entryExists(array $resolved, int $meetId, ParsedTimeEntry $entry, string $userId): bool
    {
        $entriesTable = TableRegistry::getTableLocator()->get('SwimTimeEntries');

        $conditions = [
            'SwimTimeEntries.meet_id'           => $meetId,
            'SwimTimeEntries.swim_event_id'     => $resolved['swim_event_id'],
            'SwimTimeEntries.swim_age_group_id' => $resolved['swim_age_group_id'],
            'SwimTimeEntries.swim_gender_id'    => $resolved['swim_gender_id'],
        ];
        if ($entry->invalidReasonCode !== null) {
            $conditions['SwimTimeEntries.invalid_reason_code'] = $entry->invalidReasonCode;
            $conditions['SwimTimeEntries.is_valid']            = false;
        } else {
            $conditions['SwimTimeEntries.time'] = $entry->time;
        }

        return $entriesTable->find()
            ->where($conditions)
            ->innerJoinWith('SwimTimeEntrySwimmers', fn($q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $userId]))
            ->first() !== null;
    }

    /** The meet's date, for the entry's own date column. */
    private function meetDate(int $meetId): string
    {
        // Qualified: TranslateBehavior joins content_translations, which also has an id.
        $meet = TableRegistry::getTableLocator()->get('Meets')->unhydratedFind()
            ->select(['Meets.start_datetime'])
            ->where(['Meets.id' => $meetId])
            ->first();

        // A DateTime even unhydrated; never cast to text, which follows the locale (31/08/2026 in French).
        return !empty($meet['start_datetime'])
            ? $meet['start_datetime']->format('Y-m-d')
            : date('Y-m-d');
    }

    /**
     * Name a meet in every configured language.
     *
     * Meets have no name column -- it lives entirely in content_translations --
     * so writing the field once stored it under whichever locale the import
     * happened to run in, and the meet was nameless in the other. A meet's name
     * is a proper noun: it is the same string in both, and translating it would
     * be wrong rather than merely unnecessary.
     *
     * Both places this class creates a meet go through here, because the first
     * was fixed alone once already and the second kept the bug.
     */
    private function nameInEveryLocale(\Cake\Datasource\EntityInterface $meet, string $name): void
    {
        foreach ($this->configuredLocales() as $locale) {
            $meet->translation($locale)->set('name', $name);
        }
        $meet->setDirty('_translations', true);
    }

    /**
     * Languages the site publishes in, from site settings.
     *
     * @return array<int, string>
     */
    private function configuredLocales(): array
    {
        $raw = TableRegistry::getTableLocator()->get('SiteSettings')
            ->findAsKeyValue()['locales'] ?? '["en"]';
        $decoded = json_decode((string)$raw, true);

        return is_array($decoded) && $decoded ? $decoded : ['en'];
    }

    private function loadExistingExternalMeetIds(string $serviceIdentifier): array
    {
        return TableRegistry::getTableLocator()->get('MeetExternalIds')
            ->find()
            ->where(['service_identifier' => $serviceIdentifier])
            ->all()
            ->combine('external_id', 'meet_id')
            ->toArray();
    }

    private function fuzzyMatchMeet(ParsedMeet $parsedMeet): ?int
    {
        if ($parsedMeet->startDate === null) {
            return null;
        }

        // Full-day bounds: comparing a datetime column against a bare date made the
        // upper bound midnight, so a meet recorded at 09:00 the next day fell outside a
        // window that was supposed to include it.
        $dateMinus = $parsedMeet->startDate->modify('-1 day')->format('Y-m-d 00:00:00');
        $datePlus  = $parsedMeet->startDate->modify('+1 day')->format('Y-m-d 23:59:59');

        $candidates = TableRegistry::getTableLocator()->get('Meets')
            ->find()
            ->where(['start_datetime >=' => $dateMinus, 'start_datetime <=' => $datePlus])
            ->all();

        // Extract keywords from proposed name (words ≥ 4 chars)
        $keywords = array_filter(
            preg_split('/\W+/', strtolower($parsedMeet->name)),
            fn($w) => strlen($w) >= 4
        );

        foreach ($candidates as $meet) {
            $meetName = strtolower($meet->name ?? '');
            foreach ($keywords as $kw) {
                if (str_contains($meetName, $kw)) {
                    return $meet->id;
                }
            }
        }

        return null;
    }

    // ── Lookup resolution ─────────────────────────────────────────────────────

    private function resolveEntry(ParsedTimeEntry $entry, int $meetId): ?array
    {
        $genderId   = $this->resolveGender($entry->genderRaw ?? '');
        $ageGroupId = $this->resolveAgeGroup($entry->ageGroupRaw ?? '');
        $eventId    = $this->resolveSwimEvent($entry->distanceMetres, $entry->strokeName, $genderId);

        if ($eventId === null || $genderId === null || $ageGroupId === null) {
            return null;
        }

        return [
            'swim_event_id'    => $eventId,
            'swim_gender_id'   => $genderId,
            'swim_age_group_id' => $ageGroupId,
        ];
    }

    private function resolveGender(?string $raw): ?int
    {
        if ($raw === null || $raw === '') return null;
        $upper = strtoupper(trim($raw));
        // Accept 'M', 'F', 'MALE', 'FEMALE', 'MEN', 'WOMEN'
        if (in_array($upper, ['M', 'MALE', 'MEN'])) {
            return $this->genderIdByAcronym['M'] ?? null;
        }
        if (in_array($upper, ['W', 'F', 'FEMALE', 'WOMEN', 'WOMAN'])) {
            return $this->genderIdByAcronym['F'] ?? null;
        }
        return null;
    }

    private function resolveAgeGroup(?string $raw): ?int
    {
        if ($raw === null || $raw === '') return null;
        // Parse patterns like "40-44", "60+", "Open"
        if (preg_match('/(\d+)\s*-\s*(\d+)/', $raw, $m)) {
            return $this->ageGroupByRange["{$m[1]}:{$m[2]}"] ?? null;
        }
        if (preg_match('/(\d+)\s*\+/', $raw, $m)) {
            // Open-ended age group (e.g. 100+)
            return $this->ageGroupByRange["{$m[1]}:"] ?? null;
        }
        return null;
    }

    private function resolveSwimEvent(?int $distance, ?string $strokeName, ?int $genderId): ?int
    {
        if ($distance === null || $strokeName === null || $genderId === null) {
            return null;
        }

        $strokeCode = $this->normalizeStrokeName($strokeName);
        if ($strokeCode === null) return null;

        $strokeId = $this->strokeIdByCode[$strokeCode] ?? null;
        if ($strokeId === null) return null;

        $defId = $this->eventDefByDistStroke["{$distance}:{$strokeId}"] ?? null;
        if ($defId === null) return null;

        return $this->swimEventByDefGender["{$defId}:{$genderId}"] ?? null;
    }

    private function normalizeStrokeName(string $name): ?string
    {
        $lower = strtolower(trim($name));
        foreach (self::STROKE_MAP as $fragment => $code) {
            if (str_contains($lower, trim($fragment))) {
                return $code;
            }
        }
        return null;
    }

    // ── Lookup loading ────────────────────────────────────────────────────────

    private function loadLookups(): void
    {
        $loc = TableRegistry::getTableLocator();

        // Strokes: code → id
        foreach ($loc->get('SwimStrokes')->find()->all() as $row) {
            $this->strokeIdByCode[$row->code] = $row->id;
        }

        // Event definitions: "dist:strokeId" → def_id.
        //
        // Individual definitions only. The key cannot express a relay -- 200 Free and a
        // 4x50 Free relay are both "200:FR" -- so a relay in here is simply wrong, and it
        // was: this used to order relays last and then overwrite, which made the relay win
        // and quietly attached every individual 200, 400 and 800 free swim to a relay
        // definition. The club records board excludes relays, so those records showed as
        // blank. resolveOrCreateSwimEvent() reads this cache before going to the database,
        // where it does filter relays out, so it inherited the same wrong answer.
        foreach ($loc->get('SwimEventDefinitions')->find()->where(['is_relay' => false])->all() as $def) {
            $dist = (int)$def->distance;
            $key  = "{$dist}:{$def->swim_stroke_id}";
            $this->eventDefByDistStroke[$key] = $def->id;
        }

        // Swim events: "def_id:gender_id" → swim_event_id
        foreach ($loc->get('SwimEvents')->find()->all() as $ev) {
            $key = "{$ev->swim_event_definition_id}:{$ev->swim_gender_id}";
            $this->swimEventByDefGender[$key] = $ev->id;
        }

        // Genders: acronym → id (seeded: 1=M, 2=F)
        foreach ($loc->get('SwimGenders')->find()->all() as $g) {
            // Use seeded IDs directly (1=Male/M, 2=Female/F)
        }
        $this->genderIdByAcronym = ['M' => 1, 'F' => 2];

        // Age groups: "min:max" → id
        foreach ($loc->get('SwimAgeGroups')->find()->all() as $ag) {
            $max = $ag->max_age !== null ? (string)$ag->max_age : '';
            $this->ageGroupByRange["{$ag->min_age}:{$max}"] = $ag->id;
        }
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    private function entryToStagedRow(int $sessionId, int $stagedMeetId, ParsedTimeEntry $entry): array
    {
        $genderId   = $this->resolveGender($entry->genderRaw ?? '');
        $ageGroupId = $this->resolveAgeGroup($entry->ageGroupRaw ?? '');
        $eventId    = $this->resolveSwimEvent($entry->distanceMetres, $entry->strokeName, $genderId);

        return [
            'import_session_id'   => $sessionId,
            'staged_meet_id'      => $stagedMeetId,
            'swim_event_id'       => $eventId,
            'swim_gender_id'      => $genderId,
            'swim_age_group_id'   => $ageGroupId,
            'time'                => $entry->time,
            'seed_time'           => $entry->seedTime,
            'place'               => $entry->place,
            'course'              => $entry->course,
            'raw_event_string'    => $entry->rawEventString,
            'invalid_reason_code' => $entry->invalidReasonCode,
        ];
    }

    /**
     * Find or create the swim_event_definition + swim_event for a raw event string
     * like "25m Free" or "100m Backstroke" with the given gender.
     * Updates the local lookup caches so subsequent calls in the same run are fast.
     */
    private function resolveOrCreateSwimEvent(string $rawEventString, int $genderId): ?int
    {
        if (!preg_match('/^(\d+)m\s+(.+)$/i', trim($rawEventString), $m)) {
            return null;
        }
        $distance   = (int)$m[1];
        $strokeCode = $this->normalizeStrokeName($m[2]);
        if ($strokeCode === null) return null;

        $strokeId = $this->strokeIdByCode[$strokeCode] ?? null;
        if ($strokeId === null) return null;

        // Check local cache first (avoids repeat DB hits within the same approve run)
        $defId = $this->eventDefByDistStroke["{$distance}:{$strokeId}"] ?? null;

        if ($defId === null) {
            $defsTable = TableRegistry::getTableLocator()->get('SwimEventDefinitions');
            $def = $defsTable->find()
                ->where(['distance' => $distance, 'swim_stroke_id' => $strokeId, 'is_relay' => false])
                ->first();

            if ($def === null) {
                $def = $defsTable->saveOrFail($defsTable->newEntity([
                    'swim_event_type_id'  => 1, // Pool
                    'swim_stroke_id'      => $strokeId,
                    'distance'            => $distance,
                    'is_relay'            => false,
                    'is_custom_distance'  => false,
                ]));
            }

            $defId = $def->id;
            $this->eventDefByDistStroke["{$distance}:{$strokeId}"] = $defId;
        }

        $cacheKey = "{$defId}:{$genderId}";
        $eventId  = $this->swimEventByDefGender[$cacheKey] ?? null;

        if ($eventId === null) {
            $eventsTable = TableRegistry::getTableLocator()->get('SwimEvents');
            $event = $eventsTable->find()
                ->where(['swim_event_definition_id' => $defId, 'swim_gender_id' => $genderId])
                ->first();

            if ($event === null) {
                $event = $eventsTable->saveOrFail($eventsTable->newEntity([
                    'swim_event_definition_id' => $defId,
                    'swim_gender_id'           => $genderId,
                ]));
            }

            $eventId = $event->id;
            $this->swimEventByDefGender[$cacheKey] = $eventId;
        }

        return $eventId;
    }

    /**
     * Write all entries from a ParsedMeet into production tables for the given user.
     * Skips entries that can't be resolved or are duplicates.
     *
     * @return array{int, int}  [created, skipped]
     */
    private function writeEntries(
        ParsedMeet $parsedMeet,
        int $meetId,
        string $userId,
        ?string $clubCode = null,
        string $serviceIdentifier = ''
    ): array {
        $entriesTable  = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        $swimmersTable = TableRegistry::getTableLocator()->get('SwimTimeEntrySwimmers');
        $splitsTable   = TableRegistry::getTableLocator()->get('SwimTimeEntrySplits');

        $created = 0;
        $skipped = 0;
        $entryClubCode = $clubCode ?? $parsedMeet->clubCode;

        foreach ($parsedMeet->entries as $entry) {
            $resolved = $this->resolveEntry($entry, $meetId);
            if ($resolved === null) { $skipped++; continue; }

            $dupConditions = [
                'SwimTimeEntries.meet_id'           => $meetId,
                'SwimTimeEntries.swim_event_id'     => $resolved['swim_event_id'],
                'SwimTimeEntries.swim_age_group_id' => $resolved['swim_age_group_id'],
                'SwimTimeEntries.swim_gender_id'    => $resolved['swim_gender_id'],
            ];
            if ($entry->invalidReasonCode !== null) {
                $dupConditions['SwimTimeEntries.invalid_reason_code'] = $entry->invalidReasonCode;
                $dupConditions['SwimTimeEntries.is_valid']            = false;
            } else {
                $dupConditions['SwimTimeEntries.time'] = $entry->time;
            }

            $duplicate = $entriesTable->find()
                ->where($dupConditions)
                ->innerJoinWith('SwimTimeEntrySwimmers', fn($q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $userId]))
                ->first();

            if ($duplicate !== null) { $skipped++; continue; }

            $swimEntry = $entriesTable->saveOrFail($entriesTable->newEntity(array_merge($resolved, [
                'meet_id'             => $meetId,
                'date'                => $parsedMeet->startDate?->format('Y-m-d') ?? date('Y-m-d'),
                'time'                => $entry->time,
                'seed_time'           => $entry->seedTime,
                'place'               => $entry->place,
                'club_code'           => $entryClubCode,
                'is_valid'            => $entry->invalidReasonCode === null,
                'invalid_reason_code' => $entry->invalidReasonCode,
                'is_personal_best'    => false,
                'is_editable'         => true,
                'counts_for_club_records' => $this->countsForClubRecords($entryClubCode, $serviceIdentifier),
                // The per-swimmer pages carry splits, so there is nothing to go back for.
                'splits_fetched'      => true,
            ])));

            $swimmersTable->saveOrFail($swimmersTable->newEntity([
                'swim_time_entry_id' => $swimEntry->id,
                'user_id'            => $userId,
            ]));

            foreach ($entry->splits as $split) {
                $splitsTable->saveOrFail($splitsTable->newEntity([
                    'swim_time_entry_id' => $swimEntry->id,
                    'distance'           => $split->distance,
                    'lap_time'           => $split->lapTime,
                    'cumulative_time'    => $split->cumulativeTime,
                ]));
            }

            $created++;
        }

        return [$created, $skipped];
    }

    private function deriveCourseId(ParsedMeet $parsedMeet): ?int
    {
        $courses = array_filter(array_map(fn($e) => $e->course, $parsedMeet->entries));
        if (empty($courses)) return null;
        $dominant = array_search(max(array_count_values($courses)), array_count_values($courses));
        return match (strtoupper($dominant)) {
            'SC' => 1,
            'LC' => 2,
            default => null,
        };
    }

    private function deriveCourseIdFromStagedEntries(array $entries): ?int
    {
        $courses = array_filter(array_map(fn($e) => $e->course, $entries));
        if (empty($courses)) return null;
        $counts = array_count_values(array_map('strtoupper', $courses));
        $dominant = array_search(max($counts), $counts);
        return match ($dominant) {
            'SC' => 1,
            'LC' => 2,
            default => null,
        };
    }

    private function backfillCourseId(mixed $meetsTable, int $meetId, ParsedMeet $parsedMeet): void
    {
        $courseId = $this->deriveCourseId($parsedMeet);
        if ($courseId === null) return;
        $meet = $meetsTable->get($meetId);
        if ($meet->swim_course_id === null) {
            $meet->swim_course_id = $courseId;
            $meetsTable->saveOrFail($meet);
        }
    }

    private function stagedEntryToDto(mixed $se): ParsedTimeEntry
    {
        return new ParsedTimeEntry(
            rawEventString: $se->raw_event_string,
            course:         $se->course,
            time:           (int)$se->time,
            seedTime:       $se->seed_time !== null ? (int)$se->seed_time : null,
            place:          $se->place !== null ? (int)$se->place : null,
            distanceMetres: null,
            strokeName:     null,
            ageGroupRaw:    null,
            genderRaw:      null,
        );
    }
}
