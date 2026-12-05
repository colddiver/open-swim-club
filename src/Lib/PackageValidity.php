<?php
declare(strict_types=1);

namespace App\Lib;

use Cake\I18n\Date;

/**
 * The window of time a membership package actually covers.
 *
 * A season may be sold as more than one product. 2026-2027 runs September to
 * June but is offered as a Fall session, a Winter/Spring session and a full year,
 * so "how many practices does this include" and "how has this swimmer attended"
 * cannot be answered from the season's own dates -- a Fall package covers 15
 * weeks of a 42-week season, and a Fall swimmer should not be averaged over the
 * spring months when they were not a member.
 *
 * Every such calculation goes through here so they cannot drift apart: the season
 * wizard's weekly<->total auto-calculation, the season manager's attendance tab,
 * the member's own season view, and the package descriptions shown during
 * registration.
 *
 * A package with no validity dates covers the whole season, which is what every
 * package did before the columns existed. Partial windows are clamped to the
 * season: a package cannot cover practices the season does not hold.
 */
final class PackageValidity
{
    /**
     * The package's covered window, clamped to the season.
     *
     * @param object|null $package Season membership package; null covers the season.
     * @param object $season  The season it belongs to.
     * @return array{start: \Cake\I18n\Date, end: \Cake\I18n\Date}
     */
    public static function window(?object $package, object $season): array
    {
        $seasonStart = self::toDate($season->start_date);
        $seasonEnd   = self::toDate($season->end_date);

        $start = self::toDate($package->validity_start_date ?? null) ?? $seasonStart;
        $end   = self::toDate($package->validity_end_date ?? null) ?? $seasonEnd;

        // A season with no dates of its own leaves nothing to clamp against; the
        // package's own values (or today) are the best available answer.
        $start ??= new Date('today');
        $end   ??= $start;

        if ($seasonStart !== null && $start->lessThan($seasonStart)) {
            $start = $seasonStart;
        }
        if ($seasonEnd !== null && $end->greaterThan($seasonEnd)) {
            $end = $seasonEnd;
        }

        // A window configured backwards would otherwise produce negative weeks and
        // a division by zero downstream.
        if ($end->lessThan($start)) {
            $end = $start;
        }

        return ['start' => $start, 'end' => $end];
    }

    /**
     * Whole weeks in the package's window, never less than one.
     *
     * Rounded up, matching what the season wizard has always done: a 15-week-and-
     * two-day session sells 15 practices at one a week, not 15.3.
     */
    public static function weeks(?object $package, object $season): int
    {
        $window = self::window($package, $season);

        return self::weeksBetween($window['start'], $window['end']);
    }

    /**
     * Whole weeks between two dates, rounded up, never less than one.
     */
    public static function weeksBetween(Date $start, Date $end): int
    {
        $days = (int)$start->diff($end)->days;

        return max(1, (int)ceil($days / 7));
    }

    /**
     * Whether the package carries a coverage window of its own.
     *
     * The test for whether to show the dates to a member: an administrator who
     * set them did so because the season is sold in sessions, and then every
     * package's window is worth stating -- including the full-year one, which
     * only reads as "the whole season" next to the others.
     */
    public static function hasExplicitWindow(?object $package): bool
    {
        return $package !== null
            && (($package->validity_start_date ?? null) !== null
                || ($package->validity_end_date ?? null) !== null);
    }

    /**
     * The window as `Y-m-d` strings, for binding into raw SQL.
     *
     * @return array{start: string, end: string}
     */
    public static function sqlWindow(?object $package, object $season): array
    {
        $window = self::window($package, $season);

        return [
            'start' => $window['start']->format('Y-m-d'),
            'end'   => $window['end']->format('Y-m-d'),
        ];
    }

    /**
     * Normalise whatever the ORM or a raw row hands us into a Date.
     */
    private static function toDate(mixed $value): ?Date
    {
        if ($value === null || $value === '') {
            return null;
        }
        if ($value instanceof Date) {
            return $value;
        }
        if ($value instanceof \DateTimeInterface) {
            return new Date($value->format('Y-m-d'));
        }

        try {
            return new Date((string)$value);
        } catch (\Throwable) {
            return null;
        }
    }
}
