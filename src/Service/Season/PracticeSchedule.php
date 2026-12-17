<?php
declare(strict_types=1);

namespace App\Service\Season;

use App\Model\Table\SeasonPracticesTable;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;
use Generator;

/**
 * A week of practices, as the season wizards ask for it (step 3), and the practices it makes.
 *
 * The one place a schedule becomes practices: making a season, changing one, and adding practices to
 * one all come here, so a slot's lanes and groups are kept whichever was used.
 */
final class PracticeSchedule
{
    use LocatorAwareTrait;

    /**
     * @param array<int|string, mixed> $days Step 3's days, by ISO weekday.
     */
    public function __construct(private readonly array $days)
    {
    }

    /**
     * The first day a change applies to: today, the season's start, or the day that was chosen. Never
     * before the season starts.
     *
     * @param mixed $choice `today`, `season_start` or `custom`.
     * @param mixed $custom The day chosen, for `custom`.
     */
    public static function startingFrom(mixed $choice, mixed $custom, string $seasonStart): string
    {
        $today = Date::now()->format('Y-m-d');
        $from = match ($choice) {
            'season_start' => $seasonStart,
            'custom' => self::isDay($custom) ? $custom : $today,
            default => $today,
        };

        return max($from, $seasonStart);
    }

    /** Whether it is a day a date field sends. */
    public static function isDay(mixed $value): bool
    {
        return is_string($value) && preg_match('/^(\d{4})-(\d\d)-(\d\d)$/', $value, $m) === 1
            && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
    }

    /**
     * Each practice the schedule makes between two days, as its day and its slot.
     *
     * @param array<string, true> $taken The practices there are already (`taken()`), which are not made again.
     * @return \Generator<int, array{0: string, 1: array<string, mixed>}>
     */
    public function practices(string $from, string $to, array $taken = []): Generator
    {
        $last = new Date($to);
        $day = new Date($from);
        while ($day->lessThanOrEquals($last)) {
            $date = $day->format('Y-m-d');
            foreach ($this->slots((int)$day->format('N')) as $slot) {
                $key = $date . '_' . substr((string)$slot['start_time'], 0, 5) . '_' . ($slot['place_id'] ?? '');
                if (!isset($taken[$key])) {
                    $taken[$key] = true;
                    yield [$date, $slot];
                }
            }
            $day = $day->addDays(1);
        }
    }

    /**
     * Make the practices of a season between two days, except where there is one already.
     *
     * @return int How many were made.
     * @throws \Cake\ORM\Exception\PersistenceFailedException
     */
    public function add(int $seasonId, string $from, string $to, ?string $userId): int
    {
        $practices = $this->fetchTable('SeasonPractices');
        $groups = $this->fetchTable('ClubPracticeGroupsSeasonPractices');
        $made = 0;
        foreach ($this->practices($from, $to, $this->taken($seasonId, $from)) as [$date, $slot]) {
            $practice = $practices->newEntity([
                'date' => $date,
                'start_time' => $slot['start_time'],
                'end_time' => $slot['end_time'],
                'season_id' => $seasonId,
                'place_id' => (int)($slot['place_id'] ?? 0) ?: null,
                'place_type_id' => (int)($slot['place_type_id'] ?? 0) ?: 1,
                'lanes' => self::lanes($slot),
                'lane_capacity' => self::laneCapacity($slot),
            ]);
            $practice->set('created_by', $userId, ['guard' => false]);
            $practice->set('modified_by', $userId, ['guard' => false]);
            $practices->saveOrFail($practice);
            foreach (array_filter((array)($slot['practice_group_ids'] ?? [])) as $groupId) {
                $groups->saveOrFail($groups->newEntity([
                    'club_practice_group_id' => (int)$groupId,
                    'season_practice_id' => $practice->get('id'),
                ]));
            }
            $made++;
        }

        return $made;
    }

    /**
     * Where and when the season practises already, from a day on. One that was moved also stands in for
     * the usual one, and one that was cancelled is not to be made again.
     *
     * @return array<string, true>
     */
    public function taken(int $seasonId, string $from): array
    {
        $rows = $this->fetchTable('SeasonPractices')->unhydratedFind()
            ->select([
                'SeasonPractices.date',
                'SeasonPractices.start_time',
                'SeasonPractices.place_id',
                'SeasonPractices.regular_date',
                'SeasonPractices.regular_start_time',
                'SeasonPractices.regular_place_id',
            ])
            ->where([
                'SeasonPractices.season_id' => $seasonId,
                'OR' => ['SeasonPractices.date >=' => $from, 'SeasonPractices.regular_date >=' => $from],
            ])
            ->all();
        $taken = [];
        foreach ($rows as $row) {
            foreach (['', 'regular_'] as $which) {
                $day = $row[$which . 'date']?->format('Y-m-d');
                $start = $row[$which . 'start_time']?->format('H:i');
                $taken[$day . '_' . $start . '_' . $row[$which . 'place_id']] = true;
            }
        }

        return $taken;
    }

    /**
     * Practices that carry something a new one in their place would not, and must therefore be kept:
     * attendance, guests, coach assignments, recorded times, photos of the board, an assigned workout,
     * or that they were cancelled or moved.
     *
     * @param array<int> $practiceIds
     * @return list<int>
     */
    public function irreplaceable(array $practiceIds): array
    {
        if ($practiceIds === []) {
            return [];
        }

        $protected = [];
        foreach (
            [
                'SeasonPracticesSeasonMemberships' => 'season_practice_id',
                'SeasonPracticeGuests' => 'season_practice_id',
                'ClubCoachesSeasonPractices' => 'season_practice_id',
                'SwimTimeEntries' => 'practice_id',
            ] as $tableName => $column
        ) {
            $ids = $this->fetchTable($tableName)->unhydratedFind()
                ->select([$tableName . '.' . $column])
                ->where([$tableName . '.' . $column . ' IN' => $practiceIds])
                ->distinct()
                ->all()
                ->extract($column)
                ->toList();
            array_push($protected, ...$ids);
        }

        $photographed = $this->fetchTable('ContentPhotos')->unhydratedFind()
            ->select(['ContentPhotos.foreign_key'])
            ->where([
                'ContentPhotos.model' => 'SeasonPractices',
                'ContentPhotos.foreign_key IN' => array_map(strval(...), $practiceIds),
            ])
            ->all()
            ->extract('foreign_key')
            ->toList();

        $changedOrPlanned = $this->fetchTable('SeasonPractices')->unhydratedFind()
            ->select(['SeasonPractices.id'])
            ->where([
                'SeasonPractices.id IN' => $practiceIds,
                'OR' => [
                    'SeasonPractices.is_cancelled' => true,
                    'SeasonPractices.club_workout_id IS NOT' => null,
                    SeasonPracticesTable::offScheduleConditions(),
                ],
            ])
            ->all()
            ->extract('id')
            ->toList();

        $all = array_map(intval(...), [...$protected, ...$photographed, ...$changedOrPlanned]);

        return array_values(array_unique($all));
    }

    /**
     * The lanes of every slot, by weekday, times and place.
     *
     * @return array<string, array{lanes: string|null, lane_capacity: int|null}>
     */
    public function lanesBySlot(): array
    {
        $lanes = [];
        foreach (array_keys($this->days) as $weekday) {
            foreach ($this->slots((int)$weekday) as $slot) {
                $key = implode('_', [
                    (int)$weekday,
                    substr((string)$slot['start_time'], 0, 5),
                    substr((string)$slot['end_time'], 0, 5),
                    (int)($slot['place_id'] ?? 0),
                ]);
                $lanes[$key] = ['lanes' => self::lanes($slot), 'lane_capacity' => self::laneCapacity($slot)];
            }
        }

        return $lanes;
    }

    /**
     * A day's slots that have their times, when the day is ticked.
     *
     * @return list<array<string, mixed>>
     */
    private function slots(int $weekday): array
    {
        $day = $this->days[$weekday] ?? [];

        return array_values(array_filter(
            empty($day['enabled']) ? [] : (array)($day['slots'] ?? []),
            fn($slot): bool => !empty($slot['start_time']) && !empty($slot['end_time']),
        ));
    }

    /**
     * A slot's lanes, as the sorted JSON list season_practices keeps, or null when none apply.
     *
     * @param array<string, mixed> $slot
     */
    private static function lanes(array $slot): ?string
    {
        $raw = $slot['lanes'] ?? null;
        $lanes = is_array($raw) ? $raw : json_decode((string)$raw, true);
        if (!is_array($lanes)) {
            return null;
        }
        $lanes = array_values(array_unique(array_filter(array_map(intval(...), $lanes), fn(int $n): bool => $n > 0)));
        sort($lanes);

        return $lanes === [] ? null : (string)json_encode($lanes);
    }

    /**
     * A slot's swimmers per lane: a whole number of at least one, or null for "the pool's usual".
     *
     * @param array<string, mixed> $slot
     */
    private static function laneCapacity(array $slot): ?int
    {
        $value = filter_var($slot['lane_capacity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        return $value === false ? null : $value;
    }
}
