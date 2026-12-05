<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Datasource\EntityInterface;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Cake\ORM\Query\SelectQuery;

/**
 * How full each lane was at a practice, and which practices ran over.
 *
 * The club wanted to know where and how often a lane holds more swimmers than it should. The
 * answer had been reached by hand-written queries in the SQL console; this is those queries, read
 * by the screens that need them: the season manager's practices tab for the executive, and the
 * attendance pool for the coach on deck.
 *
 * How many a lane holds is not a constant. It is set per weekly slot in the season wizard and
 * stored on each practice, because it depends on the pool and on how the pool is used (a 50 m pool
 * holds more per lane than a 25 m one, and the same pool may be set up differently another season).
 * A practice without a number of its own takes its pool's usual one. With neither, lanes are
 * counted and shown but never flagged: nothing here guesses.
 *
 * A lane's count is everybody marked present in it, members and guests alike, since a guest takes
 * up a place in the water as surely as a member does. Somebody marked present with no lane counts
 * towards the practice's total but towards no lane.
 *
 * It flags; it does not refuse. Whether one more swimmer goes into a lane is the coach's call on
 * the day, and the screen is there to make the call an informed one.
 */
final class LaneCrowding
{
    use LocatorAwareTrait;

    /**
     * Swimmers per lane at this practice: its own number, else its pool's usual one, else null.
     *
     * The practice's `place` must be loaded for the fallback to apply.
     */
    public static function laneCapacityOf(EntityInterface $practice): ?int
    {
        $own = self::positive($practice->get('lane_capacity'));
        if ($own !== null) {
            return $own;
        }
        $place = $practice->get('place');

        return $place instanceof EntityInterface ? self::positive($place->get('lane_capacity')) : null;
    }

    /**
     * Who was in which lane, per practice.
     *
     * @param list<int|string> $practiceIds
     * @return array<int, array{total: int, lanes: array<int, int>, no_lane: int}>
     *         Keyed by practice id. Practices nobody was marked present at are absent.
     */
    public function countsFor(array $practiceIds): array
    {
        if ($practiceIds === []) {
            return [];
        }

        $counts = [];
        foreach (['SeasonPracticesSeasonMemberships', 'SeasonPracticeGuests'] as $tableName) {
            $rows = $this->fetchTable($tableName)->unhydratedFind()
                ->select(fn(SelectQuery $q) => [
                    'season_practice_id',
                    'lane',
                    'cnt' => $q->func()->count('*'),
                ])
                ->where(['season_practice_id IN' => $practiceIds])
                ->groupBy(['season_practice_id', 'lane'])
                ->all();

            foreach ($rows as $row) {
                $id = (int)$row['season_practice_id'];
                $n  = (int)$row['cnt'];
                $counts[$id] ??= ['total' => 0, 'lanes' => [], 'no_lane' => 0];
                $counts[$id]['total'] += $n;
                if ($row['lane'] === null) {
                    $counts[$id]['no_lane'] += $n;
                } else {
                    $lane = (int)$row['lane'];
                    $counts[$id]['lanes'][$lane] = ($counts[$id]['lanes'][$lane] ?? 0) + $n;
                }
            }
        }

        foreach ($counts as &$c) {
            ksort($c['lanes']);
        }
        unset($c);

        return $counts;
    }

    /**
     * The lanes holding more swimmers than a lane should; none when the capacity is unknown.
     *
     * @param array<int, int> $lanes lane => swimmers
     * @return array<int, int> lane => swimmers, only those over capacity
     */
    public static function overCapacity(array $lanes, ?int $laneCapacity): array
    {
        if ($laneCapacity === null) {
            return [];
        }

        return array_filter($lanes, fn(int $n) => $n > $laneCapacity);
    }

    /**
     * What the whole practice holds: its lanes times the lane capacity, or null when either is
     * unknown and there is nothing to multiply.
     */
    public static function practiceCapacity(mixed $lanes, ?int $laneCapacity): ?int
    {
        $count = count(self::decodeLanes($lanes));

        return $count > 0 && $laneCapacity !== null ? $count * $laneCapacity : null;
    }

    /**
     * The season at a glance, one row per weekly slot (weekday, start time and pool).
     *
     * Only practices that have taken place, were not cancelled and have attendance recorded are
     * counted: an evening nobody took attendance for is not an evening nobody came, and averaging
     * it in as zero would make a crowded slot look roomy.
     *
     * @param iterable<\Cake\Datasource\EntityInterface> $practices with `place` loaded
     * @param array<int, array{total: int, lanes: array<int, int>, no_lane: int}> $counts from countsFor()
     * @return list<array{iso_dow: int, start: mixed, place: ?string, practices: int, average: float,
     *              most: int, lane_capacity: ?int, capacity: ?int, over_capacity: int, crowded: int,
     *              lanes_over: array<int, int>}>
     */
    public function slotSummary(iterable $practices, array $counts, Date $today): array
    {
        $slots = [];
        foreach ($practices as $p) {
            $c = $counts[(int)$p->get('id')] ?? null;
            /** @var \Cake\I18n\Date $date */
            $date = $p->get('date');
            if ($c === null || $p->get('is_cancelled') || $date->greaterThan($today)) {
                continue;
            }
            $start  = $p->get('start_time');
            $isoDow = (int)$date->format('N');
            $key    = $isoDow . '|' . $start->format('H:i') . '|' . ($p->get('place_id') ?? 0);
            $slots[$key] ??= [
                'iso_dow' => $isoDow,
                'start' => $start,
                'place' => $p->get('place')?->get('name'),
                'practices' => 0,
                'sum' => 0,
                'most' => 0,
                'lane_capacity' => null,
                'capacity' => null,
                'over_capacity' => 0,
                'crowded' => 0,
                'lanes_over' => [],
            ];
            $slots[$key]['practices'] += 1;
            $slots[$key]['sum'] += $c['total'];
            $slots[$key]['most'] = max($slots[$key]['most'], $c['total']);

            // The latest practice's numbers win: the summary is about the season as it runs now.
            $laneCapacity = self::laneCapacityOf($p);
            $capacity = self::practiceCapacity($p->get('lanes'), $laneCapacity);
            if ($laneCapacity !== null) {
                $slots[$key]['lane_capacity'] = $laneCapacity;
            }
            if ($capacity !== null) {
                $slots[$key]['capacity'] = $capacity;
                if ($c['total'] > $capacity) {
                    $slots[$key]['over_capacity'] += 1;
                }
            }
            $over = self::overCapacity($c['lanes'], $laneCapacity);
            if ($over !== []) {
                $slots[$key]['crowded'] += 1;
                foreach (array_keys($over) as $lane) {
                    $slots[$key]['lanes_over'][$lane] = ($slots[$key]['lanes_over'][$lane] ?? 0) + 1;
                }
            }
        }

        ksort($slots, SORT_NATURAL);
        $summary = [];
        foreach ($slots as $slot) {
            arsort($slot['lanes_over']);
            // Every slot here holds at least the practice that created it.
            $slot['average'] = round($slot['sum'] / $slot['practices'], 1);
            unset($slot['sum']);
            $summary[] = $slot;
        }

        return $summary;
    }

    /**
     * A practice's lanes from its JSON column, which the ORM may or may not have decoded already.
     *
     * @return list<int>
     */
    public static function decodeLanes(mixed $raw): array
    {
        if (is_string($raw)) {
            $raw = json_decode($raw, true);
        }

        return is_array($raw) ? array_values(array_map('intval', $raw)) : [];
    }

    private static function positive(mixed $value): ?int
    {
        $int = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $int === false ? null : $int;
    }
}
