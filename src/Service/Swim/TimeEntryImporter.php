<?php
declare(strict_types=1);

namespace App\Service\Swim;

use App\Lib\PlainText;
use App\Model\Entity\SwimGender;
use App\Model\Table\SwimCoursesTable;
use App\Service\MeetEntries\MeetMatches;
use App\Service\Swim\Dto\ParsedClubMeetResults;
use App\Service\Swim\Dto\ParsedMeet;
use App\Service\Swim\Dto\ParsedTimeEntry;
use Cake\Chronos\ChronosDate;
use Cake\ORM\TableRegistry;
use DateTimeInterface;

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
        'im'                => 'IM',
        'backstroke'        => 'BK',
        'back'              => 'BK',
        'breaststroke'      => 'BR',
        'breast'            => 'BR',
        'butterfly'         => 'FL',
        'fly'               => 'FL',
        'freestyle'         => 'FR',
        'free'              => 'FR',
    ];

    /** The seeded event type of everything a results service has: a pool event. */
    private const POOL = 1;

    private array $strokeIdByCode   = [];
    private array $eventDefByDistStroke = []; // "dist:strokeId" => def_id
    private array $swimEventByDefGender = []; // "def_id:gender_id" => swim_event_id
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
        return $this->transactional(fn(): array => $this->stage($userId, $serviceIdentifier, $externalId, $meets));
    }

    /**
     * @param array<\App\Service\Swim\Dto\ParsedMeet> $meets
     * @return array{session_id: int, meets: int, entries: int}
     */
    private function stage(string $userId, string $serviceIdentifier, string $externalId, array $meets): array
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

        $entryCount = 0;

        foreach ($meets as $parsedMeet) {
            $resolvedMatchId = $this->knownMeet($serviceIdentifier, $parsedMeet);
            $status = $resolvedMatchId === null ? 'unmatched' : 'matched';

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
     * @param array<\App\Service\Swim\Dto\ParsedMeet> $meets
     * @param string|null $externalId The swimmer's identity on the service, kept with each time.
     * @return array{created: int, skipped: int}
     */
    public function importDirect(
        string $userId,
        string $serviceIdentifier,
        array $meets,
        ?string $externalId = null,
    ): array {
        $created = 0;
        $skipped = 0;
        foreach ($meets as $parsedMeet) {
            // Meet by meet: one that fails leaves the others, and nothing half-written.
            [$c, $s] = $this->transactional(function () use ($userId, $serviceIdentifier, $parsedMeet, $externalId) {
                $meetId = $this->knownMeet($serviceIdentifier, $parsedMeet)
                    ?? $this->createMeet(
                        $parsedMeet->name,
                        $parsedMeet->startDate,
                        $this->deriveCourseId($parsedMeet->entries),
                    );

                return $this->writeMeet($parsedMeet, $meetId, $userId, $serviceIdentifier, $externalId);
            });
            $created += $c;
            $skipped += $s;
        }

        return compact('created', 'skipped');
    }

    /**
     * For matched meets: import directly. For unmatched: stage for admin review.
     * Used for non-admin users — skips the staging queue whenever a meet is known.
     *
     * @param array<\App\Service\Swim\Dto\ParsedMeet> $meets
     * @return array{direct_meets: int, direct_created: int, direct_skipped: int,
     *               staged_meets: int, staged_entries: int, session_id: int|null}
     */
    public function importAndStageUnmatched(
        string $userId,
        string $serviceIdentifier,
        string $externalId,
        array $meets,
    ): array {
        $direct = 0;
        $created = 0;
        $skipped = 0;
        $toStage = [];
        foreach ($meets as $parsedMeet) {
            $meetId = $this->knownMeet($serviceIdentifier, $parsedMeet);
            if ($meetId === null) {
                $toStage[] = $parsedMeet;
                continue;
            }
            [$c, $s] = $this->transactional(
                fn(): array => $this->writeMeet($parsedMeet, $meetId, $userId, $serviceIdentifier, $externalId),
            );
            $direct++;
            $created += $c;
            $skipped += $s;
        }
        $staged = $toStage ? $this->stageForUser($userId, $serviceIdentifier, $externalId, $toStage) : null;

        return [
            'direct_meets'   => $direct,
            'direct_created' => $created,
            'direct_skipped' => $skipped,
            'staged_meets'   => $staged['meets'] ?? 0,
            'staged_entries' => $staged['entries'] ?? 0,
            'session_id'     => $staged['session_id'] ?? null,
        ];
    }

    /**
     * Approve a staged session: write all staged meets/entries to production, or none of it.
     *
     * @param string $adminUserId Who approved it. Accepted but not yet stored —
     *   user_import_sessions has no column for it, so approvals are not attributable.
     * @return array{created: int, skipped: int}|null Null when it is not waiting for review: it was
     *   approved or rejected already.
     */
    public function approveSession(int $sessionId, string $adminUserId): ?array
    {
        return $this->transactional(fn(): ?array => $this->approve($sessionId));
    }

    /**
     * @return array{created: int, skipped: int}|null
     */
    private function approve(int $sessionId): ?array
    {
        $locator = TableRegistry::getTableLocator();
        $sessions = $locator->get('UserImportSessions');
        // Locked, so that of two presses the second waits, and then finds it done.
        $session = $sessions->find()->where(['id' => $sessionId])->epilog('FOR UPDATE')->firstOrFail();
        if ($session->get('status') !== 'pending_review') {
            return null;
        }
        $stagedEntries = $locator->get('StagedSwimTimeEntries');
        $stagedSplits = $locator->get('StagedSwimTimeEntrySplits');
        $service = (string)$session->get('service_identifier');
        $created = 0;
        $skipped = 0;

        $meets = $locator->get('StagedMeets')->find()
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

            $courseId = $this->deriveCourseId($sm->staged_swim_time_entries ?? []);
            $meetId = $sm->status === 'create_new' ? null : $sm->matched_meet_id;
            // A teammate's session may have made this meet since the times were fetched.
            $meetId ??= $this->mappedMeet((string)$sm->service_identifier, (string)$sm->external_meet_id);
            $meetId ??= $this->createMeet((string)$sm->proposed_name, $sm->start_date, $courseId);
            $this->backfillCourseId((int)$meetId, $courseId);
            $this->rememberMeet((string)$sm->service_identifier, (string)$sm->external_meet_id, (int)$meetId);

            foreach ($writable as ['entry' => $se, 'event_id' => $eventId]) {
                $splits = [];
                foreach ($stagedSplits->find()->where(['staged_swim_time_entry_id' => $se->id]) as $split) {
                    $splits[] = [
                        'distance' => (int)$split->get('distance'),
                        'lap_time' => $split->get('lap_time'),
                        'cumulative_time' => $split->get('cumulative_time'),
                    ];
                }
                $wrote = $this->writeSwim((string)$session->get('user_id'), [
                    'meet_id' => (int)$meetId,
                    'swim_event_id' => $eventId,
                    'swim_gender_id' => $se->swim_gender_id,
                    'swim_age_group_id' => $se->swim_age_group_id,
                    'date' => $sm->start_date?->format('Y-m-d') ?? $this->meetDate((int)$meetId),
                    'time' => $se->time,
                    'seed_time' => $se->seed_time,
                    'place' => $se->place,
                    'club_code' => $sm->club_code,
                    'invalid_reason_code' => $se->get('invalid_reason_code'),
                    'counts_for_club_records' => $this->countsForClubRecords($sm->club_code, $service),
                    'splits_fetched' => true,
                    'source_service' => $service,
                    'source_external_id' => $session->get('external_id'),
                ], $splits);
                $wrote ? $created++ : $skipped++;
            }
        }

        $session->set('status', 'imported');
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

            $wrote = $this->writeSwim($userId, $resolved + [
                'meet_id'             => $meetId,
                'date'                => $this->meetDate($meetId),
                'time'                => $entry->time,
                'place'               => $entry->place,
                'club_code'           => $clubCode,
                'invalid_reason_code' => $entry->invalidReasonCode,
                'counts_for_club_records' => $countsForRecords,
                // This page has no splits; enrichSplits() can add them later.
                'splits_fetched'      => false,
                // Matched by name, by a person: no identity brought it.
                'source_service'      => $serviceIdentifier,
            ]);
            if (!$wrote) {
                $duplicate++;
                continue;
            }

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
     * @param int|null $meetId Only this meet, or whichever are waiting.
     * @return array{meets: int, entries: int, splits: int}
     */
    public function enrichSplits(
        SwimServiceInterface $service,
        string $serviceIdentifier,
        string $userId,
        string $externalSwimmerId,
        int $maxMeets = 10,
        ?int $meetId = null,
    ): array {
        $entriesTable = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        $splitsTable  = TableRegistry::getTableLocator()->get('SwimTimeEntrySplits');
        $extIdsTable  = TableRegistry::getTableLocator()->get('MeetExternalIds');

        // Meets where this swimmer has entries still awaiting splits, newest first —
        // recent swims are the ones anyone is looking at.
        $query = $entriesTable->unhydratedFind();
        $pending = $query
            ->select(['meet_id'])
            ->innerJoinWith('SwimTimeEntrySwimmers', fn($q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $userId]))
            ->where(['SwimTimeEntries.splits_fetched' => false, 'SwimTimeEntries.meet_id IS NOT' => null])
            ->where($meetId === null ? [] : ['SwimTimeEntries.meet_id' => $meetId])
            ->groupBy(['SwimTimeEntries.meet_id'])
            ->orderByDesc($query->func()->max('SwimTimeEntries.date'))
            ->limit($maxMeets)
            ->all()
            ->extract('meet_id')
            ->toList();

        $meetsDone = 0;
        $touched   = 0;
        $splitRows = 0;

        foreach ($pending as $pendingId) {
            $externalMeetId = $extIdsTable->find()
                ->where(['meet_id' => $pendingId, 'service_identifier' => $serviceIdentifier])
                ->first()?->external_id;

            if ($externalMeetId === null) {
                // Nothing to ask the service about; do not keep looking at it.
                $this->splitsAskedFor($userId, (int)$pendingId);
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
                $resolved = $this->resolveEntry($entry, (int)$pendingId);
                if ($resolved === null) {
                    continue;
                }

                $target = $entriesTable->find()
                    ->where([
                        'SwimTimeEntries.meet_id'       => $pendingId,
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
            $this->splitsAskedFor($userId, (int)$pendingId);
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

        // Drop single letters: our records carry middle initials the services do not.
        $parts = array_values(array_filter(
            explode(' ', PlainText::fold($name)),
            fn(string $part): bool => strlen($part) > 1,
        ));

        return implode(' ', $parts);
    }

    /** This swimmer's times at this meet need no further look for splits. */
    private function splitsAskedFor(string $userId, int $meetId): void
    {
        $entries = TableRegistry::getTableLocator()->get('SwimTimeEntries');
        $ids = $entries->unhydratedFind()
            ->select(['SwimTimeEntries.id'])
            ->innerJoinWith('SwimTimeEntrySwimmers', fn($q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $userId]))
            ->where(['SwimTimeEntries.meet_id' => $meetId, 'SwimTimeEntries.splits_fetched' => false])
            ->all()
            ->extract('id')
            ->toList();
        if ($ids) {
            // Marks what was looked at, not an edit: not in Change History.
            $entries->updateAll(['splits_fetched' => true], ['id IN' => $ids]);
        }
    }

    /**
     * Write one swim, unless this swimmer has it already.
     *
     * A swim with no time and no reason is one whose status the service wrote in a way nobody here
     * knows. It is kept as no time ('NT'), never as a valid swim of nothing.
     *
     * @param array<string, mixed> $row The columns of the entry.
     * @param list<array{distance: int, lap_time: int|null, cumulative_time: int|null}> $splits
     * @return bool False when it was already on file.
     */
    private function writeSwim(string $userId, array $row, array $splits = []): bool
    {
        $locator = TableRegistry::getTableLocator();
        $entries = $locator->get('SwimTimeEntries');
        $code = $row['invalid_reason_code'] ?? null;
        if (!$code) {
            $code = $row['time'] === null ? 'NT' : null;
        }

        $same = [
            'SwimTimeEntries.meet_id' => $row['meet_id'],
            'SwimTimeEntries.swim_event_id' => $row['swim_event_id'],
            'SwimTimeEntries.swim_age_group_id' => $row['swim_age_group_id'],
            'SwimTimeEntries.swim_gender_id' => $row['swim_gender_id'],
        ] + ($code !== null
            ? ['SwimTimeEntries.invalid_reason_code' => $code, 'SwimTimeEntries.is_valid' => false]
            : ['SwimTimeEntries.time' => $row['time']]);
        $there = $entries->find()
            ->where($same)
            ->innerJoinWith('SwimTimeEntrySwimmers', fn($q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $userId]))
            ->count() > 0;
        if ($there) {
            return false;
        }

        $entry = $entries->saveOrFail($entries->newEntity([
            'is_valid' => $code === null,
            'invalid_reason_code' => $code,
            'is_personal_best' => false,
            'is_editable' => true,
        ] + $row));
        $swimmers = $locator->get('SwimTimeEntrySwimmers');
        $swimmers->saveOrFail($swimmers->newEntity([
            'swim_time_entry_id' => $entry->get('id'),
            'user_id' => $userId,
        ]));
        $splitsTable = $locator->get('SwimTimeEntrySplits');
        foreach ($splits as $split) {
            $splitsTable->saveOrFail($splitsTable->newEntity(['swim_time_entry_id' => $entry->get('id')] + $split));
        }

        return true;
    }

    /**
     * Everything or nothing: a failure half-way leaves no meet, mapping or time behind it.
     *
     * @template T
     * @param callable(): T $work
     * @return T
     */
    private function transactional(callable $work): mixed
    {
        return TableRegistry::getTableLocator()->get('SwimTimeEntries')->getConnection()->transactional($work);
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

    /** The meet a service's meet was linked to, by an earlier import or by a person. */
    private function mappedMeet(string $serviceIdentifier, string $externalMeetId): ?int
    {
        $row = TableRegistry::getTableLocator()->get('MeetExternalIds')->find()
            ->where(['service_identifier' => $serviceIdentifier, 'external_id' => $externalMeetId])
            ->first();

        return $row === null ? null : (int)$row->get('meet_id');
    }

    /** The meet here that a fetched meet certainly is, or null when a person has to say. */
    private function knownMeet(string $serviceIdentifier, ParsedMeet $parsedMeet): ?int
    {
        return $this->mappedMeet($serviceIdentifier, $parsedMeet->externalId) ?? $this->fuzzyMatchMeet($parsedMeet);
    }

    private function rememberMeet(string $serviceIdentifier, string $externalMeetId, int $meetId): void
    {
        if ($this->mappedMeet($serviceIdentifier, $externalMeetId) === null) {
            $table = TableRegistry::getTableLocator()->get('MeetExternalIds');
            $table->saveOrFail($table->newEntity([
                'meet_id' => $meetId,
                'service_identifier' => $serviceIdentifier,
                'external_id' => $externalMeetId,
            ]));
        }
    }

    /**
     * A meet held elsewhere that a member swam in. A service gives its day and no hour.
     */
    private function createMeet(string $name, DateTimeInterface|ChronosDate|null $day, ?int $courseId): int
    {
        $meets = TableRegistry::getTableLocator()->get('Meets');
        $meet = $meets->newEntity([
            'start_datetime' => $day === null ? null : $day->format('Y-m-d') . ' 00:00:00',
            'swim_course_id' => $courseId,
            'is_externally_hosted' => true,
            'is_published' => true,
        ]);
        $this->nameInEveryLocale($meet, $name);

        return (int)$meets->saveOrFail($meet)->get('id');
    }

    /**
     * A meet here on the same day, in the same pool length, whose name says it is the same meet in
     * either language. Two such meets, or none, is for a person to settle: times put in the wrong
     * meet look right, and can show as club records nobody swam.
     */
    private function fuzzyMatchMeet(ParsedMeet $parsedMeet): ?int
    {
        if ($parsedMeet->startDate === null) {
            return null;
        }
        $day = $parsedMeet->startDate->format('Y-m-d');
        $candidates = TableRegistry::getTableLocator()->get('Meets')->find('translations')
            ->where(['start_datetime >=' => $day . ' 00:00:00', 'start_datetime <=' => $day . ' 23:59:59'])
            ->all();

        $courseId = $this->deriveCourseId($parsedMeet->entries);
        $same = [];
        foreach ($candidates as $meet) {
            $meetCourse = $meet->get('swim_course_id');
            if ($courseId !== null && $meetCourse !== null && (int)$meetCourse !== $courseId) {
                continue;
            }
            foreach ((array)$meet->get('_translations') as $translation) {
                if (MeetMatches::sameName((string)$translation->get('name'), $parsedMeet->name)) {
                    $same[(int)$meet->get('id')] = true;
                }
            }
        }

        return count($same) === 1 ? array_key_first($same) : null;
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
            return SwimGender::MALE;
        }
        if (in_array($upper, ['W', 'F', 'FEMALE', 'WOMEN', 'WOMAN'])) {
            return SwimGender::FEMALE;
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
        if (str_contains($lower, 'relay')) {
            // A team's time is nobody's own, and "Free Relay" reads as freestyle below.
            return null;
        }
        foreach (self::STROKE_MAP as $fragment => $code) {
            if (str_contains($lower, $fragment)) {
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
        // Pool ones only, for the same reason: 1500 m free is an open-water event too.
        $pool = ['is_relay' => false, 'swim_event_type_id' => self::POOL];
        foreach ($loc->get('SwimEventDefinitions')->find()->where($pool)->all() as $def) {
            $dist = (int)$def->distance;
            $key  = "{$dist}:{$def->swim_stroke_id}";
            $this->eventDefByDistStroke[$key] = $def->id;
        }

        // Swim events: "def_id:gender_id" → swim_event_id
        foreach ($loc->get('SwimEvents')->find()->all() as $ev) {
            $key = "{$ev->swim_event_definition_id}:{$ev->swim_gender_id}";
            $this->swimEventByDefGender[$key] = $ev->id;
        }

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
                ->where([
                    'swim_event_type_id' => self::POOL,
                    'distance' => $distance,
                    'swim_stroke_id' => $strokeId,
                    'is_relay' => false,
                ])
                ->first();

            if ($def === null) {
                $def = $defsTable->saveOrFail($defsTable->newEntity([
                    'swim_event_type_id'  => self::POOL,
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
     * One fetched meet's times, into the meet here that it is. Skips entries that can't be
     * resolved or are on file already.
     *
     * @return array{int, int}  [created, skipped]
     */
    private function writeMeet(
        ParsedMeet $parsedMeet,
        int $meetId,
        string $userId,
        string $serviceIdentifier,
        ?string $externalId,
    ): array {
        $this->backfillCourseId($meetId, $this->deriveCourseId($parsedMeet->entries));
        $this->rememberMeet($serviceIdentifier, $parsedMeet->externalId, $meetId);

        $created = 0;
        $skipped = 0;
        $countsForRecords = $this->countsForClubRecords($parsedMeet->clubCode, $serviceIdentifier);
        foreach ($parsedMeet->entries as $entry) {
            $resolved = $this->resolveEntry($entry, $meetId);
            if ($resolved === null) {
                $skipped++;
                continue;
            }
            $wrote = $this->writeSwim($userId, $resolved + [
                'meet_id' => $meetId,
                'date' => $parsedMeet->startDate?->format('Y-m-d') ?? $this->meetDate($meetId),
                'time' => $entry->time,
                'seed_time' => $entry->seedTime,
                'place' => $entry->place,
                'club_code' => $parsedMeet->clubCode,
                'invalid_reason_code' => $entry->invalidReasonCode,
                'counts_for_club_records' => $countsForRecords,
                // The per-swimmer pages carry splits, so there is nothing to go back for.
                'splits_fetched' => true,
                'source_service' => $serviceIdentifier,
                'source_external_id' => $externalId,
            ], array_map(fn($split): array => [
                'distance' => $split->distance,
                'lap_time' => $split->lapTime,
                'cumulative_time' => $split->cumulativeTime,
            ], array_values($entry->splits)));
            $wrote ? $created++ : $skipped++;
        }

        return [$created, $skipped];
    }

    /**
     * The course most of these swims say they were swum in: SC, a 25 m pool, or LC, a 50 m one.
     *
     * @param iterable<\App\Service\Swim\Dto\ParsedTimeEntry|\Cake\Datasource\EntityInterface> $entries
     */
    private function deriveCourseId(iterable $entries): ?int
    {
        $counts = [];
        foreach ($entries as $entry) {
            $course = strtoupper((string)$entry->course);
            if ($course !== '') {
                $counts[$course] = ($counts[$course] ?? 0) + 1;
            }
        }
        if ($counts === []) {
            return null;
        }
        $courses = TableRegistry::getTableLocator()->get('SwimCourses');
        assert($courses instanceof SwimCoursesTable);

        return $courses->idForLength(['SC' => 25, 'LC' => 50][array_search(max($counts), $counts)] ?? null);
    }

    /** The pool length, where the meet has none. */
    private function backfillCourseId(int $meetId, ?int $courseId): void
    {
        $meets = TableRegistry::getTableLocator()->get('Meets');
        $meet = $courseId === null ? null : $meets->get($meetId);
        if ($meet !== null && $meet->get('swim_course_id') === null) {
            $meet->set('swim_course_id', $courseId);
            $meets->saveOrFail($meet);
        }
    }
}
