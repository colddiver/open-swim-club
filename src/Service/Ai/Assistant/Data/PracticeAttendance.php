<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant\Data;

use App\Service\Ai\Assistant\AssistantContext;
use Cake\I18n\Date;
use Throwable;

/** `practice_attendance`: how many swam at each practice over a stretch of days. */
final class PracticeAttendance extends DataTool
{
    /** The longest stretch one call reads. */
    public const MAX_DAYS = 92;

    public function name(): string
    {
        return 'practice_attendance';
    }

    public function description(): string
    {
        return 'Attendance at each practice between two dates (default: the last 14 days; at most 92 days): '
            . 'date, times, groups, whether cancelled, members recorded as attending, and guests. Counts only.';
    }

    public function schema(): array
    {
        return self::object([
            'from' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
            'to' => ['type' => 'string', 'description' => 'YYYY-MM-DD'],
        ]);
    }

    protected function screen(array $input): array
    {
        return ['controller' => 'Coaching', 'action' => 'index'];
    }

    protected function read(array $input, AssistantContext $context): array
    {
        $to = self::date($input['to'] ?? null) ?? Date::today();
        $from = self::date($input['from'] ?? null) ?? $to->subDays(13);
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }
        if ($from->diffInDays($to) >= self::MAX_DAYS) {
            $from = $to->subDays(self::MAX_DAYS - 1);
        }
        $practices = $this->fetchTable('SeasonPractices')->find()
            ->contain(['ClubPracticeGroups'])
            ->where(['SeasonPractices.date >=' => $from, 'SeasonPractices.date <=' => $to])
            ->orderBy(['SeasonPractices.date' => 'ASC', 'SeasonPractices.start_time' => 'ASC'])
            ->all();
        $ids = $practices->extract('id')->toList();
        $members = $this->counts('SeasonPracticesSeasonMemberships', $ids);
        $guests = $this->counts('SeasonPracticeGuests', $ids);
        $out = [];
        foreach ($practices as $practice) {
            $id = (int)$practice->get('id');
            $out[] = [
                'date' => $practice->get('date')?->format('Y-m-d'),
                'start' => $practice->get('start_time')?->format('H:i'),
                'end' => $practice->get('end_time')?->format('H:i'),
                'groups' => array_map(fn($g) => $g->get('name'), (array)$practice->get('club_practice_groups')),
                'cancelled' => (bool)$practice->get('is_cancelled'),
                'members' => $members[$id] ?? 0,
                'guests' => $guests[$id] ?? 0,
            ];
        }

        return ['from' => $from->format('Y-m-d'), 'to' => $to->format('Y-m-d'), 'practices' => $out];
    }

    /**
     * Rows per practice in a table keyed by `season_practice_id`.
     *
     * @param list<int> $ids
     * @return array<int, int>
     */
    private function counts(string $alias, array $ids): array
    {
        if ($ids === []) {
            return [];
        }
        $query = $this->fetchTable($alias)->unhydratedFind();
        $rows = $query
            ->select(['practice' => $alias . '.season_practice_id', 'c' => $query->func()->count('*')])
            ->where([$alias . '.season_practice_id IN' => $ids])
            ->groupBy($alias . '.season_practice_id')
            ->all();
        $out = [];
        foreach ($rows as $row) {
            $out[(int)$row['practice']] = (int)$row['c'];
        }

        return $out;
    }

    private static function date(mixed $value): ?Date
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }
        try {
            return Date::parse($value);
        } catch (Throwable) {
            return null;
        }
    }
}
