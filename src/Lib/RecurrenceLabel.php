<?php
declare(strict_types=1);

namespace App\Lib;

/**
 * How often an event of the season wizard comes round, said to a person.
 */
final class RecurrenceLabel
{
    /**
     * @param array<string, mixed> $ev The event as the wizard keeps it.
     */
    public static function of(array $ev): string
    {
        $dayNames = [
            1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'), 4 => __('Thursday'),
            5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday'),
        ];
        $mode = $ev['recurrence_mode'] ?? null;

        if ($mode === 'standard') {
            $freq     = $ev['std_frequency'] ?? 'weekly';
            $interval = max(1, (int)($ev['std_interval'] ?? 1));
            $stdDays  = array_map('intval', (array)($ev['std_days'] ?? []));
            $unitMap  = [
                'daily' => __('day(s)'), 'weekly' => __('week(s)'),
                'monthly' => __('month(s)'), 'yearly' => __('year(s)'),
            ];
            $label    = __('Every {0} {1}', $interval, $unitMap[$freq] ?? $freq);
            if ($stdDays) {
                $dayLabels = array_map(fn($d) => $dayNames[$d] ?? $d, $stdDays);
                $label    .= ' ' . __('on {0}', implode(', ', $dayLabels));
            }

            return $label;
        }

        if ($mode === 'practice') {
            $offset   = (int)($ev['prac_offset'] ?? 0);
            $ba       = $ev['prac_before_after'] ?? 'after';
            $occ      = $ev['prac_occurrence'] ?? 'all';
            $pracDay  = (int)($ev['prac_day'] ?? 0);
            $period   = $ev['prac_period'] ?? 'month';
            $occMap    = ['all' => __('every'), 'first' => __('first'), 'last' => __('last')];
            $baMap     = ['before' => __('before'), 'after' => __('after')];
            $periodMap = ['week' => __('week'), 'month' => __('month'), 'year' => __('year')];
            $dayStr    = $pracDay > 0 ? ($dayNames[$pracDay] ?? '') . ' ' : '';
            if ($offset === 0) {
                $label = __('On the {0} {1}practice', $occMap[$occ] ?? $occ, $dayStr);
            } else {
                $unit  = $offset === 1 ? __('day') : __('days');
                $label = __(
                    '{0} {1} {2} the {3} {4}practice',
                    $offset,
                    $unit,
                    $baMap[$ba] ?? $ba,
                    $occMap[$occ] ?? $occ,
                    $dayStr,
                );
            }
            if ($occ !== 'all') {
                $label .= ' ' . __('of every {0}', $periodMap[$period] ?? $period);
            }

            return $label;
        }

        // Legacy recurrence_type
        $legacyMap = [
            'after_every_practice'          => __('After every practice'),
            'after_first_practice_of_month' => __('After first practice of each month'),
            'after_last_practice_of_month'  => __('After last practice of each month'),
            'specific_day_of_week'          => __('Every [weekday] (weekly)'),
            'nth_weekday_of_month'          => __('On the Nth [weekday] of each month'),
        ];

        return $legacyMap[$ev['recurrence_type'] ?? ''] ?? ($ev['recurrence_type'] ?? '—');
    }
}
