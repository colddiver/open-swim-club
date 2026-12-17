<?php
declare(strict_types=1);

namespace App\Service\Swim;

use App\Lib\ClockTime;
use App\Model\Entity\Meet;
use App\Model\Entity\MeetSession;
use App\Model\Entity\MeetSessionEvent;
use App\Model\Table\SwimAgeGroupsTable;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;
use DateTime;
use DateTimeImmutable;

/**
 * A meet's heat sheet: who swims in which heat, in which lane, and about when.
 */
final class HeatSheetBuilder
{
    use LocatorAwareTrait;

    /**
     * Build a normalized (JSON-serializable) heat sheet.
     * Same logic as sessions() but returns plain arrays instead of entities.
     */
    public function build(int $meetId, Meet $meet, array $cfg): array
    {
        $entitySessions = $this->sessions($meetId, $meet, $cfg);

        $result       = [];
        $totalRegCount = $this->entriesCount($meetId);
        $entries       = $this->fingerprint($meetId);
        $now           = (new DateTimeImmutable())->format(DateTime::ATOM);

        foreach ($entitySessions as $sd) {
            $session = $sd['session'];
            $events  = $sd['events'];

            $indHeatCount   = 0;
            $relayHeatCount = 0;
            $normEvents     = [];

            foreach ($events as $evtData) {
                $evt      = $evtData['event'];
                $isRelay  = !empty($evt->swim_event->swim_event_definition->is_relay);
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
                                    'name'       => trim(
                                        ($m->meet_swimmer->first_name ?? '') . ' '
                                        . ($m->meet_swimmer->last_name ?? ''),
                                    ),
                                ];
                            }
                            $normLanes[] = [
                                'lane'        => $lane['lane'],
                                'empty'       => false,
                                'team_id'     => $team->id,
                                'team_name'   => $team->team_name,
                                'club_code'   => $team->club_code,
                                'seed_time'   => $team->seed_time,
                                'team_members' => $members,
                            ];
                        } else {
                            $swimmer = $lane['swimmer'] ?? null;
                            $normLanes[] = [
                                'lane'        => $lane['lane'],
                                'empty'       => ($swimmer === null),
                                'swimmer_id'  => $swimmer?->id,
                                'first_name'  => $swimmer->first_name ?? '',
                                'last_name'   => $swimmer->last_name  ?? '',
                                'club_code'   => $lane['club_code'] ?? null,
                                'age_group'   => $lane['age_group'] ?? '—',
                                'gender'      => $lane['gender']    ?? null,
                                'seed_time'   => $lane['seed_time'] ?? null,
                                'team_id'     => null,
                                'team_name'   => null,
                                'team_members' => null,
                            ];
                        }
                    }

                    $normHeats[] = [
                        'heat_number' => $heat['heat_number'],
                        'start_time'  => $heat['start_time'],
                        'start_sec'   => $heat['start_sec'],
                        'lanes'       => $normLanes,
                    ];

                    if ($isRelay) {
                        $relayHeatCount++;
                    } else {
                        $indHeatCount++;
                    }
                }

                $normEvents[] = [
                    'id'           => $evt->id,
                    'event_number' => $evt->event_code,
                    'label'        => $this->label($evt),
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
                'session_start' => $session->start_time?->format('H:i'),
                'lane_nums'     => $sd['lane_nums'],
                'events'        => $normEvents,
                'meta'          => [
                    'generated_at'          => $now,
                    'config'                => $cfg,
                    'swimmer_count'         => $totalRegCount,
                    'individual_heat_count' => $indHeatCount,
                    'relay_heat_count'      => $relayHeatCount,
                    'reg_count_at_gen'      => $totalRegCount,
                    'entries_at_gen'        => $entries,
                    // Every seed_time in the lanes below; sheets saved before it was said were
                    // converted by the SeedTimesInCentiseconds migration.
                    'seed_unit'             => 'cs',
                ],
            ];
        }

        return $result;
    }

    /** Changes when an entry or a relay team comes, goes or has another time, however many there are. */
    public function fingerprint(int $meetId): string
    {
        $entries = $this->entriesToSeed($meetId)
            ->select(['id', 'meet_session_event_id', 'meet_swimmer_registration_id', 'seed_time'], true)
            ->orderBy(['MeetRegistrationEvents.id' => 'ASC'])
            ->disableAutoFields()
            ->all()
            ->map(fn($e) => [$e->meet_session_event_id, $e->meet_swimmer_registration_id, $e->seed_time])
            ->toList();
        $teams = $this->fetchTable('MeetRelayTeams')->find()
            ->select(['MeetRelayTeams.id', 'MeetRelayTeams.meet_session_event_id', 'MeetRelayTeams.seed_time'])
            ->innerJoinWith('MeetSessionEvents.MeetSessions', fn($q) => $q->where(['MeetSessions.meet_id' => $meetId]))
            ->orderBy(['MeetRelayTeams.id' => 'ASC'])
            ->all()
            ->map(fn($t) => [$t->id, $t->meet_session_event_id, $t->seed_time])
            ->toList();

        return md5((string)json_encode([$entries, $teams]));
    }

    /** How many entries there are to seed. */
    public function entriesCount(int $meetId): int
    {
        return $this->entriesToSeed($meetId)->count();
    }

    /** The meet's entries that get a lane: those of a confirmed registration. */
    private function entriesToSeed(int $meetId): SelectQuery
    {
        return $this->fetchTable('MeetRegistrationEvents')->find()
            ->innerJoinWith('MeetSessionEvents.MeetSessions', fn($q) => $q->where(['MeetSessions.meet_id' => $meetId]))
            ->innerJoinWith('MeetSwimmerRegistrations', fn($q) => $q->where([
                'MeetSwimmerRegistrations.registration_status' => 'confirmed',
            ]));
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
    private function sessions(int $meetId, Meet $meet, array $cfg): array
    {
        $ageMode   = $cfg['optimization'] === 'age_group';
        $ageGroups = $this->fetchTable('SwimAgeGroups')
            ->find('translations')
            ->orderBy(['SwimAgeGroups.min_age' => 'ASC'])
            ->all()->toList();

        /** @var list<\App\Model\Entity\MeetSession> $rawSessions */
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
                            ->contain(['MeetSwimmerRegistrations' => ['MeetSwimmers' => ['SwimGenders']]])
                            ->where(['MeetSwimmerRegistrations.registration_status' => 'confirmed']),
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
            $laneNums = $this->lanesOf($session);
            if (empty($laneNums)) {
                continue; // can't build heats without lane info
            }
            $laneOrder = $this->centreOut($laneNums);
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
                $isRelay = !empty($evt->swim_event->swim_event_definition->is_relay);
                $isMixed = (bool)$evt->swim_event?->swim_gender?->isForEverybody();

                if ($isRelay) {
                    $teams = $evt->meet_relay_teams ?? [];
                    if (empty($teams)) {
                        continue;
                    }
                    $heats = $this->relayHeats($teams, $laneCount, $laneOrder);
                } else {
                    $entries = $evt->meet_registration_events ?? [];
                    if (empty($entries)) {
                        continue;
                    }

                    // Sort entries for seeding
                    $sorted = $this->seeded($entries, $ageMode, $meet, $ageGroups);

                    // Split into heats (short heat first if not evenly divisible)
                    $heats = $this->heats($sorted, $laneCount, $laneOrder);
                }

                // Assign start times
                foreach ($heats as &$heat) {
                    $heat['start_time'] = ClockTime::fromSeconds($currentSec);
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
                    'lane_nums' => $laneNums,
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
     * Build a human-readable event label from a MeetSessionEvent entity.
     */
    private function label(MeetSessionEvent $evt): string
    {
        $def    = $evt->swim_event?->swim_event_definition;
        $stroke = $def->swim_stroke->name ?? '';
        $gender = $evt->swim_event->swim_gender->name ?? '';
        $dist   = $def?->distance !== null ? ((int)$def->distance) . 'm' : '';
        $parts  = array_filter([$dist, $stroke]);
        $label  = implode(' ', $parts);
        if ($gender !== '') {
            $label .= ' (' . $gender . ')';
        }

        return $label ?: __('Event');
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
    private function lanesOf(MeetSession $session): array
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
        $totalLanes = (int)($session->place->lanes ?? 0);
        if ($totalLanes > 0) {
            return range(1, $totalLanes);
        }

        return [];
    }

    /**
     * Sort registration entries for seeding.
     * Returns array of wrapped rows: ['entry'=>..., 'age'=>N, 'age_group'=>'...', 'seed_time'=>N|null]
     * - 'time' mode: slowest→fastest, and no time is the slowest there is
     * - 'age_group' mode: youngest age group first, then slowest→fastest within group
     */
    private function seeded(array $entries, bool $ageMode, Meet $meet, array $ageGroups): array
    {
        $wrapped = array_map(function ($entry) use ($meet, $ageGroups) {
            $age = $meet->ageOn($entry->meet_swimmer_registration?->meet_swimmer?->date_of_birth);
            $group = SwimAgeGroupsTable::groupOf($ageGroups, $age);

            return [
                'entry'     => $entry,
                'age'       => $age,
                'age_group' => $group?->get('label') ?? '—',
                // Nobody's group comes after all of them.
                'from_age'  => $group === null ? PHP_INT_MAX : (int)$group->get('min_age'),
                'seed_time' => $entry->seed_time,
            ];
        }, $entries);

        // Heats are cut from the front, so the slowest come first, and no time before any.
        usort($wrapped, function (array $a, array $b) use ($ageMode): int {
            $byAge = $ageMode ? $a['from_age'] <=> $b['from_age'] : 0;

            return $byAge ?: ($b['seed_time'] ?? PHP_INT_MAX) <=> ($a['seed_time'] ?? PHP_INT_MAX);
        });

        return $wrapped;
    }

    /**
     * Split relay teams into heats using center-out lane assignment.
     * Teams are sorted by seed_time, slowest first, and no time is the slowest there is.
     */
    private function relayHeats(array $teams, int $laneCount, array $laneOrder): array
    {
        usort($teams, fn($a, $b): int => ($b->seed_time ?? PHP_INT_MAX) <=> ($a->seed_time ?? PHP_INT_MAX));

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
                    'lane'      => $laneOrder[$pos] ?? $pos + 1,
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
    private function heats(array $sorted, int $laneCount, array $laneOrder): array
    {
        $n         = count($sorted);
        $heatCount = (int)ceil($n / $laneCount);
        $remainder = $n % $laneCount;

        // Build chunks: short heat first (remainder swimmers), then full heats
        $chunks = [];
        $offset = 0;
        for ($h = 0; $h < $heatCount; $h++) {
            $size     = $h === 0 && $remainder > 0 ? $remainder : $laneCount;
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
                $swimmer = $entry->meet_swimmer_registration->meet_swimmer ?? null;
                $lanes[] = [
                    'lane'      => $laneOrder[$pos] ?? $pos + 1,
                    'entry'     => $entry,
                    'swimmer'   => $swimmer,
                    'seed_time' => $item['seed_time'],
                    'age'       => $item['age'],
                    'age_group' => $item['age_group'],
                    'gender'    => $swimmer->swim_gender->name ?? null,
                    'club_code' => $swimmer->club_code ?? null,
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
     * @param array<int> $laneNums Sorted array of lane numbers in use.
     * @return array<int> Lane numbers in center-out assignment order.
     */
    private function centreOut(array $laneNums): array
    {
        sort($laneNums);
        $n = count($laneNums);
        if ($n === 0) {
            return [];
        }

        // Left-center index (0-based): for N=8 → idx 3 (lane 4); for N=6 → idx 2 (lane 3)
        $centerIdx = (int)ceil($n / 2) - 1;
        $indices   = [$centerIdx];

        for ($i = 1; $i < $n; $i++) {
            $idx = $i % 2 === 1
                ? $centerIdx + (int)ceil($i / 2)    // step right first
                : $centerIdx - (int)floor($i / 2);  // then step left
            if ($idx >= 0 && $idx < $n) {
                $indices[] = $idx;
            }
        }

        return array_map(fn($idx) => $laneNums[$idx], $indices);
    }
}
