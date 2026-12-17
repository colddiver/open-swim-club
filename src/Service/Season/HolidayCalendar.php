<?php
declare(strict_types=1);

namespace App\Service\Season;

use Cake\I18n\Date;

/**
 * Statutory holidays by Canadian province and territory (Docs/ai-assistance.md, section 7.3).
 *
 * The days each jurisdiction's employment standards name as general or statutory holidays, on
 * their calendar date: a holiday that falls on a weekend is not moved to the day it is observed,
 * since a practice on the day itself is the one a closed pool cancels. Days some employers give and
 * others do not (Easter Monday, Boxing Day outside Ontario, civic holidays left to towns) are not
 * included. No model is involved: the calendar is code, and the club's province is a site setting.
 *
 * A country other than Canada, or a province the calendar does not know, has no calendar: for()
 * answers null, and nothing is proposed.
 */
final class HolidayCalendar
{
    /** Province and territory codes, with the names a setting may hold instead, lower-cased. */
    private const PROVINCES = [
        'AB' => ['alberta'],
        'BC' => ['british columbia', 'colombie-britannique'],
        'MB' => ['manitoba'],
        'NB' => ['new brunswick', 'nouveau-brunswick'],
        'NL' => ['newfoundland and labrador', 'terre-neuve-et-labrador', 'newfoundland'],
        'NS' => ['nova scotia', 'nouvelle-écosse'],
        'NT' => ['northwest territories', 'territoires du nord-ouest'],
        'NU' => ['nunavut'],
        'ON' => ['ontario'],
        'PE' => ['prince edward island', 'île-du-prince-édouard', 'pei'],
        'QC' => ['quebec', 'québec'],
        'SK' => ['saskatchewan'],
        'YT' => ['yukon'],
    ];

    /** Beyond the five days every jurisdiction keeps (see holidays()). */
    private const LOCAL = [
        'AB' => ['family', 'victoria', 'thanksgiving', 'remembrance'],
        'BC' => ['family', 'victoria', 'bc', 'truth', 'thanksgiving', 'remembrance'],
        'MB' => ['louis_riel', 'victoria', 'truth', 'thanksgiving', 'remembrance'],
        'NB' => ['family', 'nb', 'remembrance'],
        'NL' => ['remembrance'],
        'NS' => ['heritage_ns'],
        'NT' => ['victoria', 'indigenous', 'civic', 'truth', 'thanksgiving', 'remembrance'],
        'NU' => ['victoria', 'nunavut', 'civic', 'thanksgiving', 'remembrance'],
        'ON' => ['family', 'victoria', 'thanksgiving', 'boxing'],
        'PE' => ['islander', 'truth', 'remembrance'],
        'QC' => ['patriots', 'st_jean', 'thanksgiving'],
        'SK' => ['family', 'victoria', 'sk', 'thanksgiving', 'remembrance'],
        'YT' => ['victoria', 'indigenous', 'discovery', 'truth', 'thanksgiving', 'remembrance'],
    ];

    private function __construct(public readonly string $province)
    {
    }

    /**
     * The calendar for a country and province as the site settings hold them, or null.
     *
     * The country may be blank, CA or CAN; the province a code (NB) or a name in English or
     * French (New Brunswick, Nouveau-Brunswick).
     */
    public static function for(?string $country, ?string $province): ?self
    {
        $country = strtoupper(trim((string)$country));
        if (!in_array($country, ['', 'CA', 'CAN'], true)) {
            return null;
        }
        $given = mb_strtolower(trim((string)$province));
        foreach (self::PROVINCES as $code => $names) {
            if ($given === strtolower($code) || in_array($given, $names, true)) {
                return new self($code);
            }
        }

        return null;
    }

    /**
     * The province's holidays from one date to another, both included, in date order.
     *
     * @return list<array{date: string, name: string}> Dates as Y-m-d.
     */
    public function between(Date $from, Date $to): array
    {
        $found = [];
        $lastYear = (int)$to->format('Y');
        for ($year = (int)$from->format('Y'); $year <= $lastYear; $year++) {
            foreach ($this->holidays($year) as $date => $name) {
                if ($date >= $from->format('Y-m-d') && $date <= $to->format('Y-m-d')) {
                    $found[] = ['date' => $date, 'name' => $name];
                }
            }
        }

        return $found;
    }

    /**
     * @return array<string, string> Y-m-d => name, in date order.
     */
    public function holidays(int $year): array
    {
        $easter = self::easter($year);
        $days = [
            sprintf('%d-01-01', $year) => __('New Year’s Day'),
            $easter->subDays(2)->format('Y-m-d') => __('Good Friday'),
            sprintf('%d-07-01', $year) => __('Canada Day'),
            self::nth($year, 9, 1, 1) => __('Labour Day'),
            sprintf('%d-12-25', $year) => __('Christmas Day'),
        ];
        // The Monday before May 25: Victoria Day, and in Quebec National Patriots' Day.
        $victoria = Date::create($year, 5, 25)->modify('last monday')->format('Y-m-d');
        foreach (self::LOCAL[$this->province] as $key) {
            [$date, $name] = match ($key) {
                'family' => [self::nth($year, 2, 1, 3), __('Family Day')],
                'louis_riel' => [self::nth($year, 2, 1, 3), __('Louis Riel Day')],
                'heritage_ns' => [self::nth($year, 2, 1, 3), __('Heritage Day')],
                'islander' => [self::nth($year, 2, 1, 3), __('Islander Day')],
                'victoria' => [$victoria, __('Victoria Day')],
                'patriots' => [$victoria, __('National Patriots’ Day')],
                'indigenous' => [sprintf('%d-06-21', $year), __('National Indigenous Peoples Day')],
                'st_jean' => [sprintf('%d-06-24', $year), __('Fête nationale du Québec')],
                'nunavut' => [sprintf('%d-07-09', $year), __('Nunavut Day')],
                'bc' => [self::nth($year, 8, 1, 1), __('British Columbia Day')],
                'nb' => [self::nth($year, 8, 1, 1), __('New Brunswick Day')],
                'sk' => [self::nth($year, 8, 1, 1), __('Saskatchewan Day')],
                'civic' => [self::nth($year, 8, 1, 1), __('Civic Holiday')],
                'discovery' => [self::nth($year, 8, 1, 3), __('Discovery Day')],
                'truth' => [sprintf('%d-09-30', $year), __('National Day for Truth and Reconciliation')],
                'thanksgiving' => [self::nth($year, 10, 1, 2), __('Thanksgiving')],
                'remembrance' => [sprintf('%d-11-11', $year), __('Remembrance Day')],
                'boxing' => [sprintf('%d-12-26', $year), __('Boxing Day')],
            };
            $days[$date] = $name;
        }
        ksort($days);

        return $days;
    }

    /** The nth given weekday (1 = Monday) of a month, as Y-m-d. */
    private static function nth(int $year, int $month, int $weekday, int $n): string
    {
        $first = Date::create($year, $month, 1);
        $offset = ($weekday - (int)$first->format('N') + 7) % 7;

        return $first->addDays($offset + 7 * ($n - 1))->format('Y-m-d');
    }

    /** Easter Sunday in the Gregorian calendar (the anonymous algorithm). */
    private static function easter(int $year): Date
    {
        $a = $year % 19;
        $b = intdiv($year, 100);
        $c = $year % 100;
        $d = intdiv($b, 4);
        $e = $b % 4;
        $f = intdiv($b + 8, 25);
        $g = intdiv($b - $f + 1, 3);
        $h = (19 * $a + $b - $d - $g + 15) % 30;
        $i = intdiv($c, 4);
        $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7;
        $m = intdiv($a + 11 * $h + 22 * $l, 451);
        $month = intdiv($h + $l - 7 * $m + 114, 31);
        $day = ($h + $l - 7 * $m + 114) % 31 + 1;

        return Date::create($year, $month, $day);
    }
}
