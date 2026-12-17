<?php
declare(strict_types=1);

namespace App\Lib;

use App\Model\Entity\Season;
use App\Model\Table\SwimTimeEntriesTable;
use Cake\Database\Expression\QueryExpression;
use Cake\I18n\Date;
use Cake\ORM\Query\SelectQuery;
use Cake\ORM\TableRegistry;

/**
 * Shared swimmer statistics queries, used by UsersController (profile) and
 * CoachingController (swimmer view).
 *
 * Read-only reporting aggregates over a swimmer's entries. Two tables they read are
 * translated, and are reached the way such tables have to be: `swim_strokes` only as far
 * as its id, mapped to a code (SwimTimeEntriesTable::strokeCodes()), and `meets` joined by
 * table name rather than through the association.
 */
class SwimmerStats
{
    private static array $orderedEvents = [
        'FR' => [50, 100, 200, 400, 800, 1500],
        'BK' => [50, 100, 200],
        'BR' => [50, 100, 200],
        'FL' => [50, 100, 200],
        'IM' => [100, 200, 400],
    ];

    public static function orderedEvents(): array
    {
        return self::$orderedEvents;
    }

    /**
     * The four strokes plus the medley, in the order results are always shown,
     * labelled in the reader's language.
     *
     * The order is fixed here because it is a convention of the sport, not data.
     * The names are not: swim_strokes carries them in every configured locale,
     * and hardcoding them here left the personal-bests tables in English on a
     * French page. The English list is kept only as the fallback for a stroke
     * whose row is missing.
     *
     * @return array<string, string> code => localized name
     */
    public static function strokeOrder(): array
    {
        $fallback = [
            'FR' => 'Freestyle',
            'BK' => 'Backstroke',
            'BR' => 'Breaststroke',
            'FL' => 'Butterfly',
            'IM' => 'Individual Medley',
        ];

        try {
            $named = \Cake\ORM\TableRegistry::getTableLocator()
                ->get('SwimStrokes')
                ->find('translations')
                ->all()
                ->combine('code', 'name')
                ->toArray();
        } catch (\Throwable) {
            // Reporting screens must not die because a reference table is
            // unreadable; English names are still better than a blank column.
            return $fallback;
        }

        $out = [];
        foreach ($fallback as $code => $english) {
            $out[$code] = (string)($named[$code] ?? $english);
        }

        return $out;
    }

    /**
     * Meet-level swim stats: total meets, entries, swimming since, SCM/LCM split, fav stroke.
     */
    public static function loadMeetStats(string $uid): array
    {
        $entries = self::entries();
        $strokes = $entries->strokeCodes();

        // Short and long course counted in the same pass as the totals.
        $query = $entries->unhydratedFind();
        $onCourse = fn(int $courseId) => $query->func()->sum(
            $query->expr()->case()->when(['Meets.swim_course_id' => $courseId])->then(1)->else(0),
        );
        $statsRow = self::forSwimmer($query, $uid)
            ->select([
                'total_entries'  => $query->func()->count('SwimTimeEntries.id'),
                'total_meets'    => $query->func()->count($query->expr('DISTINCT SwimTimeEntries.meet_id')),
                'swimming_since' => $query->func()->min('Meets.start_datetime', ['datetime']),
                'scm_entries'    => $onCourse(1),
                'lcm_entries'    => $onCourse(2),
            ])
            ->innerJoin(['Meets' => 'meets'], ['Meets.id' => $query->identifier('SwimTimeEntries.meet_id')])
            ->where(['SwimTimeEntries.is_valid' => true])
            ->first() ?: [];

        // The single most-swum stroke. Practice times count: there is no meet here.
        $strokeRow = [];
        if ($strokes) {
            $query = $entries->unhydratedFind();
            $strokeRow = self::forSwimmer($query, $uid)
                ->select([
                    'stroke_id' => 'SwimEventDefinitions.swim_stroke_id',
                    'cnt'       => $query->func()->count('SwimTimeEntries.id'),
                ])
                ->innerJoinWith('SwimEvents.SwimEventDefinitions', fn(SelectQuery $q) => $q->where([
                    'SwimEventDefinitions.is_relay' => false,
                    'SwimEventDefinitions.swim_stroke_id IN' => array_keys($strokes),
                ]))
                ->where(['SwimTimeEntries.is_valid' => true])
                ->groupBy('SwimEventDefinitions.swim_stroke_id')
                ->orderBy(['cnt' => 'DESC'])
                ->limit(1)
                ->first() ?: [];
        }
        $favourite = isset($strokeRow['stroke_id']) ? $strokes[(int)$strokeRow['stroke_id']] : '';

        // Translated here so every caller gets localised labels — UsersController
        // used to translate these in its own inline copy of this method.
        $strokeLabels = [
            'FR' => __('Freestyle'), 'BK' => __('Backstroke'),
            'BR' => __('Breaststroke'), 'FL' => __('Butterfly'), 'IM' => __('Individual Medley'),
        ];
        return [
            'total_entries'  => (int)($statsRow['total_entries'] ?? 0),
            'total_meets'    => (int)($statsRow['total_meets'] ?? 0),
            'swimming_since' => isset($statsRow['swimming_since'])
                ? $statsRow['swimming_since']->format('Y') : null,
            'scm_entries'    => (int)($statsRow['scm_entries'] ?? 0),
            'lcm_entries'    => (int)($statsRow['lcm_entries'] ?? 0),
            'fav_stroke'     => $strokeLabels[$favourite] ?? null,
        ];
    }

    /**
     * Enhanced personal bests: best time, PB date, most recent time/date, count.
     * Returns: [stroke][distance][course_id] => [best_time, pb_date, recent_time, recent_date, count]
     */
    public static function loadPersonalBests(string $uid): array
    {
        $entries      = self::entries();
        $strokes      = $entries->strokeCodes();
        $allDistances = array_values(array_unique(array_merge(...array_values(self::$orderedEvents))));
        if (!$strokes) {
            return [];
        }

        // Every valid entry scanned once, newest first, and folded in PHP below -- best
        // time, its date, the most recent swim and a count, per stroke/distance/course.
        $query = $entries->unhydratedFind();
        $rows  = self::forSwimmer($query, $uid)
            ->select([
                'stroke_id' => 'SwimEventDefinitions.swim_stroke_id',
                'distance'  => $entries->wholeMetres($query),
                'course_id' => 'Meets.swim_course_id',
                'time'      => 'SwimTimeEntries.time',
                'date'      => 'SwimTimeEntries.date',
            ])
            ->innerJoin(['Meets' => 'meets'], [
                'Meets.id' => $query->identifier('SwimTimeEntries.meet_id'),
                'Meets.swim_course_id IS NOT' => null,
            ])
            ->innerJoinWith('SwimEvents.SwimEventDefinitions', fn(SelectQuery $q) => $q->where([
                'SwimEventDefinitions.is_relay' => false,
                'SwimEventDefinitions.distance IN' => $allDistances,
                'SwimEventDefinitions.swim_stroke_id IN' => array_keys($strokes),
            ]))
            ->where(['SwimTimeEntries.is_valid' => true, 'SwimTimeEntries.time >' => 0])
            ->orderBy(['SwimTimeEntries.date' => 'DESC'])
            ->all();

        $bests = [];
        foreach ($rows as $row) {
            $stroke = $strokes[(int)$row['stroke_id']];
            $dist   = (int)$row['distance'];
            $course = (int)$row['course_id'];
            $time   = (int)$row['time'];
            $date   = $row['date'];

            if (!isset($bests[$stroke][$dist][$course])) {
                $bests[$stroke][$dist][$course] = [
                    'best_time'   => PHP_INT_MAX,
                    'pb_date'     => null,
                    'recent_time' => null,
                    'recent_date' => null,
                    'count'       => 0,
                ];
            }
            $e = &$bests[$stroke][$dist][$course];
            $e['count']++;

            // Most recent: first row since ORDER BY date DESC
            if ($e['recent_time'] === null) {
                $e['recent_time'] = $time;
                $e['recent_date'] = $date;
            }

            if ($time < $e['best_time']) {
                $e['best_time'] = $time;
                $e['pb_date']   = $date;
            }
        }

        return $bests;
    }

    /**
     * Practice attendance stats for a user in a given season.
     * Returns: total_attended, avg_per_week, typical_days (sorted by freq), typical_lane.
     *
     * Scoped to the membership package's validity window when one is given. A
     * season may be sold as more than one product -- a Fall session and a
     * Winter/Spring session inside one September-to-June season -- and measuring a
     * Fall swimmer against the whole season is wrong twice over: it counts
     * practices from months they were not a member, and it divides by weeks they
     * had not joined for, so their average lands far below what they actually swam.
     *
     * @param \App\Model\Entity\Season $season   The season being reported on.
     * @param object|null $package The member's package, for its validity window;
     *   null measures across the whole season, as it always did.
     */
    public static function loadPracticeStats(
        string $uid,
        Season $season,
        ?object $package = null
    ): array {
        return self::practiceStats(self::attendances($season, $uid)[$uid] ?? [], $season, $package);
    }

    /**
     * What each swimmer attended in a season, for `practiceStats()`: read once, for a list of them.
     *
     * @return array<string, list<array{date: \Cake\I18n\Date, lane: int|null}>> By user id.
     */
    public static function attendances(Season $season, ?string $uid = null): array
    {
        $rows = TableRegistry::getTableLocator()->get('SeasonPracticesSeasonMemberships')->unhydratedFind()
            ->select([
                'user_id' => 'SeasonMemberships.user_id',
                'date' => 'SeasonPractices.date',
                'lane' => 'SeasonPracticesSeasonMemberships.lane',
            ])
            ->innerJoinWith('SeasonPractices')
            ->innerJoinWith('SeasonMemberships')
            ->where(['SeasonPractices.is_cancelled' => false, 'SeasonPractices.season_id' => $season->id])
            ->where($uid === null ? [] : ['SeasonMemberships.user_id' => $uid]);
        $attended = [];
        foreach ($rows->all() as $row) {
            $attended[(string)$row['user_id']][] = ['date' => $row['date'], 'lane' => $row['lane']];
        }

        return $attended;
    }

    /**
     * One swimmer's, from what they attended, within the window of their package.
     *
     * @param list<array{date: \Cake\I18n\Date, lane: int|null}> $attended
     * @return array{total_attended: int, avg_per_week: float, typical_days: list<string>, typical_lane: int|null}
     */
    public static function practiceStats(array $attended, Season $season, ?object $package = null): array
    {
        $window = $package !== null
            ? PackageValidity::window($package, $season)
            : ['start' => $season->start_date, 'end' => $season->end_date];

        $from = $window['start']?->format('Y-m-d') ?? '1900-01-01';
        $to = $window['end']?->format('Y-m-d') ?? '2999-12-31';
        $rows = array_filter($attended, function (array $row) use ($from, $to): bool {
            $day = $row['date']->format('Y-m-d');

            return $day >= $from && $day <= $to;
        });

        if (empty($rows)) {
            return ['total_attended' => 0, 'avg_per_week' => 0.0, 'typical_days' => [], 'typical_lane' => null];
        }

        $total      = count($rows);
        $dayNames   = [1 => 'Sunday', 2 => 'Monday', 3 => 'Tuesday', 4 => 'Wednesday', 5 => 'Thursday', 6 => 'Friday', 7 => 'Saturday'];
        $dayCounts  = [];
        $laneCounts = [];

        foreach ($rows as $row) {
            $dow = (int)$row['date']->format('w') + 1; // 1 is Sunday
            $dayCounts[$dow] = ($dayCounts[$dow] ?? 0) + 1;
            if (!empty($row['lane'])) {
                $lane = (int)$row['lane'];
                $laneCounts[$lane] = ($laneCounts[$lane] ?? 0) + 1;
            }
        }

        arsort($dayCounts);
        $maxDayCount = max($dayCounts);
        $typicalDays = [];
        foreach ($dayCounts as $dow => $cnt) {
            if ($cnt >= $maxDayCount * 0.5) {
                $typicalDays[] = $dayNames[$dow] ?? (string)$dow;
            }
        }

        arsort($laneCounts);
        $typicalLane = !empty($laneCounts) ? (int)array_key_first($laneCounts) : null;

        // Average per week over the elapsed part of the window, not the whole of
        // it: a swimmer three weeks into a fifteen-week session is measured
        // against three weeks. Before the window opens there is nothing elapsed,
        // so the first week is the floor.
        $start        = $window['start'];
        $end          = $window['end'];
        $today        = new Date('today');
        $effectiveEnd = ($end < $today) ? $end : $today;
        // One week is the floor, and it has to be a floor of seven days: flooring
        // at one day meant that on opening day a single practice divided by a
        // seventh of a week and reported an average of 7 per week, which then
        // tripped the over-the-limit warning for everyone who turned up. diff()
        // returns an absolute span, so a window that has not opened yet counts as
        // nothing elapsed rather than as the days remaining until it starts.
        $elapsedDays  = $today > $start ? (int)$start->diff($effectiveEnd)->days : 0;
        $days         = max(7, $elapsedDays);
        $avgPerWeek   = round($total / ($days / 7.0), 1);

        return [
            'total_attended' => $total,
            'avg_per_week'   => $avgPerWeek,
            'typical_days'   => $typicalDays,
            'typical_lane'   => $typicalLane,
        ];
    }

    /**
     * Evaluates a swimmer's attendance against the practice limits included in
     * their package. Shared by the Season Manager attendance tab and the user
     * profile so both use identical thresholds.
     *
     * @param float      $avgPerWeek    Average practices/week attended (weeks elapsed).
     * @param int        $totalAttended Total practices attended so far.
     * @param float|null $weeklyLimit   Package weekly limit; null = unlimited.
     * @param float|null $totalLimit    Package total limit; null = unlimited.
     * @return array{has_limits:bool, over_weekly:bool, over_total:bool, left:?float}
     */
    public static function evaluatePackageAttendance(
        float $avgPerWeek,
        int $totalAttended,
        ?float $weeklyLimit,
        ?float $totalLimit
    ): array {
        return [
            'has_limits'  => $weeklyLimit !== null || $totalLimit !== null,
            'over_weekly' => $weeklyLimit !== null && $avgPerWeek > $weeklyLimit,
            'over_total'  => $totalLimit !== null && $totalAttended > $totalLimit,
            'left'        => $totalLimit !== null ? max(0.0, $totalLimit - $totalAttended) : null,
        ];
    }

    private static function entries(): SwimTimeEntriesTable
    {
        /** @var \App\Model\Table\SwimTimeEntriesTable */
        return TableRegistry::getTableLocator()->get('SwimTimeEntries');
    }

    /**
     * Narrows a query on SwimTimeEntries to the entries this person swam.
     */
    private static function forSwimmer(SelectQuery $query, string $uid): SelectQuery
    {
        return $query->innerJoinWith(
            'SwimTimeEntrySwimmers',
            fn(SelectQuery $q) => $q->where(['SwimTimeEntrySwimmers.user_id' => $uid]),
        );
    }
}
