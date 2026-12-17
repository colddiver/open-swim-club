<?php
declare(strict_types=1);

namespace App\Service\Season;

use App\Model\Entity\Season;
use Cake\Core\Configure;
use Cake\I18n\Date;
use Cake\ORM\Locator\LocatorAwareTrait;

/**
 * A season's recurring events, as the season wizards ask for them (step 5): the days a rule falls on,
 * the events it makes, and the series there already are.
 */
final class SeasonEvents
{
    use LocatorAwareTrait;

    /**
     * The days an event falls on.
     *
     * @param array<string, mixed> $rule The event's row in step 5.
     * @param string|null $from Only from this day on.
     * @return list<string>
     */
    public function dates(array $rule, Season $season, ?string $from = null): array
    {
        $dates = match ($rule['recurrence_mode'] ?? null) {
            'standard' => $this->everySoOften($rule, $season),
            'practice' => $this->aroundPractices($rule, $season),
            default => [],
        };

        return array_values(array_filter($dates, fn(string $date): bool => $from === null || $date >= $from));
    }

    /**
     * Make the events, one a day.
     *
     * @param array<string, mixed> $rule The event's row in step 5.
     * @return int How many were made.
     * @throws \Cake\ORM\Exception\PersistenceFailedException
     */
    public function add(array $rule, Season $season, ?string $userId, ?string $from = null): int
    {
        $type = (int)($rule['event_type_id'] ?? 0);
        if ($type === 0) {
            return 0;
        }
        $events = $this->fetchTable('ClubEvents');
        $dates = $this->dates($rule, $season, $from);
        foreach ($dates as $date) {
            $event = $events->newEntity([
                'season_id' => $season->id,
                '_translations' => $rule['_translations'] ?? [],
                'club_event_type_id' => $type,
                'date' => $date,
                'start_time' => $rule['start_time'] ?? '18:00:00',
                'end_time' => $rule['end_time'] ?? '20:00:00',
                'place_id' => (int)($rule['place_id'] ?? 0) ?: null,
                'requires_travel' => 0,
                'is_tentative' => 0,
                'is_submitted' => 0,
                'is_approved' => 0,
            ]);
            $event->set('created_by', $userId, ['guard' => false]);
            $event->set('modified_by', $userId, ['guard' => false]);
            $events->saveOrFail($event);
        }

        return count($dates);
    }

    /**
     * Every so many days, weeks, months or years, on the chosen weekdays.
     *
     * @param array<string, mixed> $rule
     * @return list<string>
     */
    private function everySoOften(array $rule, Season $season): array
    {
        $interval = max(1, (int)($rule['std_interval'] ?? 1));
        $weekdays = array_map(intval(...), (array)($rule['std_days'] ?? []));
        $start = new Date($season->start_date->format('Y-m-d'));
        $monday = $start->subDays((int)$start->format('N') - 1);
        $dates = [];
        $day = $start;
        while ($day->lessThanOrEquals($season->end_date)) {
            $years = (int)$day->format('Y') - (int)$start->format('Y');
            $turn = match ($rule['std_frequency'] ?? 'weekly') {
                'daily' => $start->diffInDays($day),
                'weekly' => intdiv($monday->diffInDays($day), 7),
                'monthly' => $years * 12 + (int)$day->format('n') - (int)$start->format('n'),
                'yearly' => $years,
                default => null,
            };
            $onTurn = $turn !== null && $turn % $interval === 0;
            if ($onTurn && ($weekdays === [] || in_array((int)$day->format('N'), $weekdays, true))) {
                $dates[] = $day->format('Y-m-d');
            }
            $day = $day->addDays(1);
        }

        return $dates;
    }

    /**
     * So many days before or after every practice, or the first or last of each week, month or year.
     *
     * @param array<string, mixed> $rule
     * @return list<string>
     */
    private function aroundPractices(array $rule, Season $season): array
    {
        $offset = max(0, (int)($rule['prac_offset'] ?? 0));
        $offset = ($rule['prac_before_after'] ?? 'after') === 'before' ? -$offset : $offset;
        $weekday = (int)($rule['prac_day'] ?? 0);
        $occurrence = $rule['prac_occurrence'] ?? 'all';
        $period = match ($rule['prac_period'] ?? 'month') {
            'week' => 'o-W',
            'year' => 'Y',
            default => 'Y-m',
        };
        $practices = $this->fetchTable('SeasonPractices')->find()
            ->select(['SeasonPractices.date'])
            ->where(['SeasonPractices.season_id' => $season->id])
            ->orderBy(['SeasonPractices.date' => 'ASC'])
            ->all();
        $days = [];
        foreach ($practices as $practice) {
            $day = new Date($practice->get('date')->format('Y-m-d'));
            if ($weekday > 0 && (int)$day->format('N') !== $weekday) {
                continue;
            }
            match ($occurrence) {
                'all' => $days[] = $day,
                'first' => $days[$day->format($period)] ??= $day,
                default => $days[$day->format($period)] = $day,
            };
        }

        return array_values(array_map(fn(Date $day): string => $day->addDays($offset)->format('Y-m-d'), $days));
    }

    /**
     * The season's events as series: those of one type with one name.
     *
     * A name is the first language's, or the first there is. Events with no name at all are each on
     * their own, since nothing says that they belong together, and redefining a series deletes what is
     * to come of all of it.
     *
     * @return list<array{key: string, type_id: int, name: string, translations: array<string, string>,
     *   events: list<array{id: int, date: string}>, past_count: int, future_count: int, protected_count: int}>
     */
    public function series(int $seasonId): array
    {
        $first = Configure::read('App.configuredLocales', ['en'])[0] ?? 'en';
        $today = Date::now()->format('Y-m-d');
        $events = $this->fetchTable('ClubEvents')->find('translations')
            ->select(['ClubEvents.id', 'ClubEvents.club_event_type_id', 'ClubEvents.date'])
            ->where(['ClubEvents.season_id' => $seasonId])
            ->orderBy(['ClubEvents.date' => 'ASC'])
            ->all();
        $ids = array_map(intval(...), $events->extract('id')->toList());
        $protected = array_flip($this->withPeople($ids));

        $series = [];
        foreach ($events as $event) {
            $names = [];
            foreach ($event->get('_translations') ?? [] as $locale => $translation) {
                if ((string)$translation->get('name') !== '') {
                    $names[$locale] = (string)$translation->get('name');
                }
            }
            $name = $names[$first] ?? reset($names) ?: '';
            $id = (int)$event->get('id');
            $type = (int)$event->get('club_event_type_id');
            $key = $type . '_' . substr(md5($name !== '' ? $name : "\0" . $id), 0, 12);
            $series[$key] ??= [
                'key' => $key, 'type_id' => $type, 'name' => $name, 'translations' => $names, 'events' => [],
                'past_count' => 0, 'future_count' => 0, 'protected_count' => 0,
            ];
            $date = $event->get('date')->format('Y-m-d');
            $series[$key]['events'][] = ['id' => $id, 'date' => $date];
            $series[$key][$date < $today ? 'past_count' : 'future_count']++;
            $series[$key]['protected_count'] += isset($protected[$id]) ? 1 : 0;
        }
        usort($series, fn(array $a, array $b): int => [$a['type_id'], $a['name']] <=> [$b['type_id'], $b['name']]);

        return $series;
    }

    /**
     * Those of a series from a day on that can go, and how many are kept because people said they come.
     *
     * @param array{events: list<array{id: int, date: string}>} $series
     * @return array{0: list<int>, 1: int}
     */
    public function removable(array $series, string $from): array
    {
        $ids = array_column(array_filter($series['events'], fn(array $e): bool => $e['date'] >= $from), 'id');
        $kept = $this->withPeople($ids);

        return [array_values(array_diff($ids, $kept)), count($kept)];
    }

    /**
     * Which of these events have participants, and must survive.
     *
     * @param array<int> $ids
     * @return list<int>
     */
    private function withPeople(array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $found = $this->fetchTable('ClubEventParticipants')->unhydratedFind()
            ->select(['ClubEventParticipants.club_event_id'])
            ->where(['ClubEventParticipants.club_event_id IN' => $ids])
            ->all()
            ->extract('club_event_id')
            ->toList();

        return array_values(array_unique(array_map(intval(...), $found)));
    }
}
