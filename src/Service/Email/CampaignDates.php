<?php
declare(strict_types=1);

namespace App\Service\Email;

use Cake\I18n\Date;

/**
 * The calendar dates a group email names, read by code: no model, no guessing.
 *
 * A campaign about an event usually spells its date out ("Sunday, December 13", « dimanche 13
 * décembre », 2026-12-13). This finds those, in English and French, so the send screen can say
 * which of them have nothing in the club's calendar. It cannot read "tomorrow" or tell a deadline
 * from a party; the screen only informs, and the person decides.
 *
 * A date written without a year is read as the one nearest the reference day (the day the email
 * goes out). Only dates from that day to a year ahead are kept: a campaign is about what is
 * coming, and a date from the past is a recap or a typo. A weekday written beside a date is checked
 * against it, since "Sunday, December 14" means one of the two is wrong.
 */
final class CampaignDates
{
    /** How far ahead a date may be and still be about something the email announces. */
    private const HORIZON_DAYS = 366;

    /** At most this many dates are reported; an email naming more is a schedule, not an event. */
    private const MAX_DATES = 12;

    private const MONTHS = [
        // English
        'january' => 1, 'jan' => 1, 'february' => 2, 'feb' => 2, 'march' => 3, 'mar' => 3,
        'april' => 4, 'apr' => 4, 'may' => 5, 'june' => 6, 'jun' => 6, 'july' => 7, 'jul' => 7,
        'august' => 8, 'aug' => 8, 'september' => 9, 'sept' => 9, 'sep' => 9, 'october' => 10,
        'oct' => 10, 'november' => 11, 'nov' => 11, 'december' => 12, 'dec' => 12,
        // French, with and without accents
        'janvier' => 1, 'janv' => 1, 'février' => 2, 'fevrier' => 2, 'févr' => 2, 'fevr' => 2,
        'mars' => 3, 'avril' => 4, 'avr' => 4, 'mai' => 5, 'juin' => 6, 'juillet' => 7, 'juil' => 7,
        'août' => 8, 'aout' => 8, 'septembre' => 9, 'octobre' => 10, 'novembre' => 11,
        'décembre' => 12, 'decembre' => 12, 'déc' => 12,
    ];

    /** ISO-8601 day numbers, Monday = 1. */
    private const WEEKDAYS = [
        'monday' => 1, 'mon' => 1, 'tuesday' => 2, 'tue' => 2, 'tues' => 2, 'wednesday' => 3, 'wed' => 3,
        'thursday' => 4, 'thu' => 4, 'thurs' => 4, 'friday' => 5, 'fri' => 5, 'saturday' => 6, 'sat' => 6,
        'sunday' => 7, 'sun' => 7,
        'lundi' => 1, 'mardi' => 2, 'mercredi' => 3, 'jeudi' => 4, 'vendredi' => 5, 'samedi' => 6,
        'dimanche' => 7,
    ];

    /**
     * The dates the texts name, earliest first, each once.
     *
     * @param list<string> $texts Subjects and bodies, plain text or HTML.
     * @param \Cake\I18n\Date $reference The day the email goes out.
     * @return list<array{date: \Cake\I18n\Date, quotes: list<string>, weekdayMismatch: int|null}>
     *   `weekdayMismatch` is the ISO weekday written beside the date when the date is not on it.
     */
    public static function find(array $texts, Date $reference): array
    {
        $found = [];
        foreach ($texts as $text) {
            foreach (self::matches(self::plain($text)) as $match) {
                $date = self::resolve($match['day'], $match['month'], $match['year'], $reference);
                if ($date === null) {
                    continue;
                }
                $key = $date->format('Y-m-d');
                $mismatch = $match['weekday'] !== null && $match['weekday'] !== (int)$date->format('N')
                    ? $match['weekday'] : null;
                if (!isset($found[$key])) {
                    $found[$key] = ['date' => $date, 'quotes' => [], 'weekdayMismatch' => null];
                }
                if (!in_array($match['quote'], $found[$key]['quotes'], true)) {
                    $found[$key]['quotes'][] = $match['quote'];
                }
                $found[$key]['weekdayMismatch'] ??= $mismatch;
            }
        }
        ksort($found);

        return array_slice(array_values($found), 0, self::MAX_DATES);
    }

    /**
     * The ISO weekday (Monday = 1) a piece of text names, or null when it names none or several.
     *
     * For holding a date to the words it was read from: "Sunday, December 13" must be a Sunday.
     */
    public static function weekdayIn(string $text): ?int
    {
        $weekdays = self::alternation(array_keys(self::WEEKDAYS));
        preg_match_all("~\\b({$weekdays})\\b\\.?~iu", $text, $m);
        $found = array_unique(array_map(fn(string $w): int => self::WEEKDAYS[mb_strtolower($w)], $m[1]));

        return count($found) === 1 ? reset($found) : null;
    }

    /**
     * Text a reader would see: tags gone, blocks on their own lines, entities decoded, tokens out.
     *
     * @param string $text Plain text or HTML.
     * @return string
     */
    public static function plain(string $text): string
    {
        $text = (string)preg_replace('~<(br|/p|/div|/li|/h[1-6])\b[^>]*>~i', "\n", $text);
        $text = strip_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = (string)preg_replace('~\{\{[^}]*\}\}~', ' ', $text);

        return (string)preg_replace('~[ \t\x{00A0}\x{202F}]+~u', ' ', $text);
    }

    /**
     * Every written date in one text.
     *
     * @param string $text Plain text.
     * @return list<array{day: int, month: int, year: int|null, weekday: int|null, quote: string}>
     */
    private static function matches(string $text): array
    {
        $months = self::alternation(array_keys(self::MONTHS));
        $weekdays = self::alternation(array_keys(self::WEEKDAYS));
        $year = '(?:,?\s+(?<year>\d{4}))?';
        $weekdayPart = "(?:\\b(?<weekday>{$weekdays})\\.?,?\\s+)?";
        $patterns = [
            // Sunday, December 13 / Dec. 13th, 2026
            "~{$weekdayPart}\\b(?<month>{$months})\\.?\\s+(?<day>\\d{1,2})(?:st|nd|rd|th)?\\b{$year}~iu",
            // dimanche 13 décembre / le 1er janvier 2027 / Sunday 13 December / the 13th of December
            "~{$weekdayPart}(?:\\b(?:le|the)\\s+)?\\b(?<day>\\d{1,2})(?:er|st|nd|rd|th)?\\s+(?:of\\s+)?"
                . "(?<month>{$months})\\b\\.?{$year}~iu",
        ];

        $out = [];
        $taken = [];
        foreach ($patterns as $pattern) {
            preg_match_all($pattern, $text, $all, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
            foreach ($all as $m) {
                $offset = $m[0][1];
                // The two patterns can read the same words ("13 December 2026"): keep the first.
                if (isset($taken[$offset])) {
                    continue;
                }
                $taken[$offset] = true;
                $weekday = isset($m['weekday']) && $m['weekday'][0] !== ''
                    ? self::WEEKDAYS[mb_strtolower($m['weekday'][0])] ?? null : null;
                $out[] = [
                    'day' => (int)$m['day'][0],
                    'month' => self::MONTHS[mb_strtolower($m['month'][0])],
                    'year' => isset($m['year']) && $m['year'][0] !== '' ? (int)$m['year'][0] : null,
                    'weekday' => $weekday,
                    'quote' => trim($m[0][0]),
                ];
            }
        }
        preg_match_all('~\b(?<year>\d{4})-(?<month>\d{2})-(?<day>\d{2})\b~', $text, $iso, PREG_SET_ORDER);
        foreach ($iso as $m) {
            $out[] = [
                'day' => (int)$m['day'], 'month' => (int)$m['month'], 'year' => (int)$m['year'],
                'weekday' => null, 'quote' => $m[0],
            ];
        }

        return $out;
    }

    /**
     * The date meant, or null when it does not exist or is outside the window.
     *
     * Without a year, the date meant is the one nearest the reference day: "January 5" in a December
     * email is next month, and "December 6" in a December 12 email is last week, which is a recap,
     * not an announcement, and is dropped.
     */
    private static function resolve(int $day, int $month, ?int $year, Date $reference): ?Date
    {
        $first = (int)$reference->format('Y');
        $best = null;
        foreach ($year !== null ? [$year] : [$first - 1, $first, $first + 1] as $y) {
            if (!checkdate($month, $day, $y)) {
                continue;
            }
            $date = new Date(sprintf('%04d-%02d-%02d', $y, $month, $day));
            $distance = abs($date->diffInDays($reference, false));
            if ($best === null || $distance < $best[1]) {
                $best = [$date, $distance];
            }
        }
        if ($best === null) {
            return null;
        }
        $date = $best[0];

        return $date >= $reference && $date < $reference->addDays(self::HORIZON_DAYS) ? $date : null;
    }

    /**
     * A regex alternation, longest first so "september" wins over "sep".
     *
     * @param list<string> $words
     */
    private static function alternation(array $words): string
    {
        usort($words, fn(string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));

        return implode('|', array_map(fn(string $w): string => preg_quote($w, '~'), $words));
    }
}
