<?php
declare(strict_types=1);

namespace App\Lib\Hytek;

use App\Lib\ZipBytes;
use Cake\I18n\Date;
use RuntimeException;

/**
 * A meet's list of events, as Hy-Tek Meet Manager exports it for the clubs entering the meet.
 *
 * The host publishes it with the meet package: a zip holding the same events twice, in the older
 * `.hyv` layout and the newer `.ev3`. Both are lines of semicolon-separated fields ending in `*>`,
 * the first line the meet and every other line one event. Neither is documented by Hy-Tek; the
 * layouts below are read from real files, and agree with the open-source `hytek-parser` for `.hyv`:
 *
 *     .hyv  meet:  name;start;end;age-up date;course;facility;…
 *           event: number;P|F;gender;I|R;min age;max age;distance;stroke;…
 *     .ev3  meet:  name;facility;start;end;age-up date;course…;…
 *                  5 the order entry times are taken in (`SLY`: short course, then long, then yards),
 *                  which is not the pool: that is each event's, at 25;
 *                  6 fee per team, 7 fee per swimmer, 8 facility fee per team,
 *                  14 the governing body's meet number when the host gave it,
 *                  16 the day entry times count from,
 *                  18/19/20 most events a swimmer may enter (in all, individual, relay; 0 none),
 *                  23 entry deadline, 24/25 street, 26 city, 27 province, 28 postal code,
 *                  31 Y when an entry with no time is refused
 *           event: number;number+letter;P|F;?;I|R;gender;min age;max age;distance;stroke;…
 *                  fee at 14, qualifying times at 17 (slower than) and 18 (faster than), session at 21,
 *                  its place in the session at 22, day at 23, start time at 24, course at 25,
 *                  most events a swimmer may enter in that session at 26/27/28 (in all, individual, relay)
 *
 * The fields after the course were matched against ten real meet packages and the meet pages they
 * came with. The deadline is the one the host typed when it exported the file, and a host that
 * extends it does not always export again, so it is a suggestion, never the last word.
 *
 * Dates are m/d/Y. A minimum age of 0 and a maximum of 0 or 109 mean "no limit". Strokes are a
 * letter (A free, B back, C breast, D fly, E IM -- for a relay, A free and E medley) or the same
 * as a digit 1-5. Genders are M, F or X, with Hy-Tek's W/G and B for women/girls and boys.
 *
 * `.ev3` is preferred when the zip has both: it adds the session and the start time.
 */
final class MeetEventsFile
{
    /** Bigger than any events list a meet has had, and small enough that a zip bomb stops here. */
    private const MAX_BYTES = 1_000_000;

    /**
     * @return array{
     *     meet: array{name: string, facility: string, start: \Cake\I18n\Date|null, end: \Cake\I18n\Date|null, ageUp: \Cake\I18n\Date|null, course: string, street: string, city: string, province: string, postal: string, deadline: \Cake\I18n\Date|null, meetNumber: string|null, swimmerFee: float|null, maxEvents: array{all: int|null, individual: int|null, relay: int|null}, teamFee: float|null, facilityFee: float|null, timesSince: \Cake\I18n\Date|null, refusesNoTime: bool},
     *     events: list<array{number: int, letter: string|null, final: bool, sex: string, relay: bool, ageMin: int|null, ageMax: int|null, distance: int, stroke: int, session: int, day: int, time: string|null, fee: float|null, order: int|null, course: string|null, limits: array{all: int|null, individual: int|null, relay: int|null}, qualifying: bool}>,
     *     format: string,
     *     unread: list<string>,
     * }
     * @throws \RuntimeException When the file is not a meet events file.
     */
    public static function read(string $bytes, string $fileName = ''): array
    {
        if (str_starts_with($bytes, 'PK')) {
            [$bytes, $fileName] = ZipBytes::first($bytes, ['ev3', 'hyv'], self::MAX_BYTES)
                ?? throw new RuntimeException(__('That zip has no meet events file (.ev3 or .hyv) in it.'));
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new RuntimeException(__('That file is too big to be a list of a meet’s events.'));
        }
        $text = mb_check_encoding($bytes, 'UTF-8')
            ? $bytes
            : (string)mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        $lines = array_values(array_filter(
            array_map(
                fn(string $l): string => trim((string)preg_replace('/\*>.*$/', '', $l)),
                preg_split('/\r\n|\n|\r/', $text) ?: [],
            ),
            fn(string $l): bool => $l !== '',
        ));
        if (count($lines) < 2) {
            throw new RuntimeException(__('That file has no events in it.'));
        }

        $isEv3 = str_ends_with(strtolower($fileName), '.ev3')
            || (!str_ends_with(strtolower($fileName), '.hyv') && count(explode(';', $lines[1])) > 20);
        $header = array_map('trim', array_pad(explode(';', array_shift($lines)), 35, ''));
        $meet = $isEv3
            ? [
                'name' => $header[0], 'facility' => $header[1],
                'start' => self::date($header[2]), 'end' => self::date($header[3]),
                'ageUp' => self::date($header[4]), 'course' => self::course($header[5]),
                'street' => trim($header[24] . ' ' . $header[25]),
                'city' => $header[26], 'province' => $header[27], 'postal' => $header[28],
                'deadline' => self::date($header[23]),
                'meetNumber' => preg_match('/^[1-9]\d*$/', $header[14]) === 1 ? $header[14] : null,
                'swimmerFee' => self::money($header[7]),
                'maxEvents' => [
                    'all' => self::limit($header[18]),
                    'individual' => self::limit($header[19]),
                    'relay' => self::limit($header[20]),
                ],
                'teamFee' => self::money($header[6]), 'facilityFee' => self::money($header[8]),
                'timesSince' => self::date($header[16]),
                'refusesNoTime' => strtoupper($header[31]) === 'Y',
            ]
            : [
                'name' => $header[0], 'facility' => $header[5],
                'start' => self::date($header[1]), 'end' => self::date($header[2]),
                'ageUp' => self::date($header[3]), 'course' => self::course($header[4]),
                'street' => '', 'city' => '', 'province' => '', 'postal' => '',
                'deadline' => null, 'meetNumber' => null, 'swimmerFee' => null,
                'maxEvents' => ['all' => null, 'individual' => null, 'relay' => null],
                'teamFee' => null, 'facilityFee' => null, 'timesSince' => null, 'refusesNoTime' => false,
            ];
        if ($meet['start'] === null) {
            throw new RuntimeException(
                __('That file does not start with a meet and its dates, so it is not a meet events file.'),
            );
        }

        $events = [];
        $unread = [];
        foreach ($lines as $line) {
            $f = array_map('trim', array_pad(explode(';', $line), 30, ''));
            // number, P|F, gender, I|R, min age, max age, distance, stroke, session, day, time
            // An ev3 gives the number twice: bare first, then with its age-group letter (`1;1A;…`).
            // A hyv gives it once, with the letter.
            $event = $isEv3
                ? self::event(
                    $f[1] !== '' ? $f[1] : $f[0],
                    $f[2],
                    $f[5],
                    $f[4],
                    $f[6],
                    $f[7],
                    $f[8],
                    $f[9],
                    $f[21],
                    $f[23],
                    $f[24],
                    $f[14],
                )
                : self::event($f[0], $f[1], $f[2], $f[3], $f[4], $f[5], $f[6], $f[7], '', '', '', '');
            if ($event === null) {
                // Diving, mostly. Said by its number, so that nobody thinks it was read.
                $unread[] = mb_substr($isEv3 && $f[1] !== '' ? $f[1] : $f[0], 0, 10) ?: '?';
                continue;
            }
            $events[] = $event + [
                'order' => $isEv3 ? self::limit($f[22]) : null,
                'course' => $isEv3 ? self::courseLetter($f[25]) : null,
                'limits' => [
                    'all' => $isEv3 ? self::limit($f[26]) : null,
                    'individual' => $isEv3 ? self::limit($f[27]) : null,
                    'relay' => $isEv3 ? self::limit($f[28]) : null,
                ],
                'qualifying' => $isEv3 && ((float)$f[17] > 0 || (float)$f[18] > 0),
            ];
        }
        if (!$events) {
            throw new RuntimeException(__('No event in that file could be read.'));
        }

        // The pool the meet is in is its events'; the header's letters only order the entry times.
        $courses = array_count_values(array_filter(array_column($events, 'course'), 'is_string'));
        if ($courses !== []) {
            arsort($courses);
            $meet['course'] = (string)array_key_first($courses);
        }

        return ['meet' => $meet, 'events' => $events, 'format' => $isEv3 ? 'ev3' : 'hyv', 'unread' => $unread];
    }

    /**
     * @return array{number: int, letter: string|null, final: bool, sex: string, relay: bool, ageMin: int|null, ageMax: int|null, distance: int, stroke: int, session: int, day: int, time: string|null, fee: float|null}|null
     */
    private static function event(
        string $number,
        string $type,
        string $gender,
        string $kind,
        string $min,
        string $max,
        string $distance,
        string $stroke,
        string $session,
        string $day,
        string $time,
        string $fee,
    ): ?array {
        $sex = match (strtoupper(trim($gender))) {
            'M', 'B' => 'M',
            'F', 'W', 'G' => 'F',
            'X' => 'X',
            default => null,
        };
        $strokeNo = match (strtoupper(trim($stroke))) {
            'A', '1' => 1, 'B', '2' => 2, 'C', '3' => 3, 'D', '4' => 4, 'E', '5' => 5,
            default => null,
        };
        // `1`, or `1A`: an event split into age groups is one event per group, each with a letter.
        if (preg_match('/^\s*(\d+)\s*([A-Za-z]?)\s*$/', $number, $m) !== 1) {
            return null;
        }
        $letter = $m[2] !== '' ? strtoupper($m[2]) : null;
        $number = (int)$m[1];
        $metres = (int)trim($distance);
        if ($number <= 0 || $metres <= 0 || $sex === null || $strokeNo === null) {
            return null;
        }
        $ageMin = (int)trim($min);
        $ageMax = (int)trim($max);

        return [
            'number' => $number,
            'letter' => $letter,
            'final' => strtoupper(trim($type)) !== 'P',
            'sex' => $sex,
            'relay' => strtoupper(trim($kind)) === 'R',
            'ageMin' => $ageMin > 0 ? $ageMin : null,
            'ageMax' => $ageMax > 0 && $ageMax < 109 ? $ageMax : null,
            'distance' => $metres,
            'stroke' => $strokeNo,
            'session' => max(1, (int)trim($session)),
            'day' => max(1, (int)trim($day)),
            'time' => self::time($time),
            'fee' => self::money($fee),
        ];
    }

    /** An amount of money, or null for none: Hy-Tek writes 0 when there is no fee. */
    private static function money(string $value): ?float
    {
        $value = trim($value);
        if (preg_match('/^\d+(\.\d+)?$/', $value) !== 1 || (float)$value <= 0) {
            return null;
        }

        return round((float)$value, 2);
    }

    /** A most-events limit, or null for none: 0 is "no limit". */
    private static function limit(string $value): ?int
    {
        $n = (int)trim($value);

        return $n > 0 ? $n : null;
    }

    private static function date(string $value): ?Date
    {
        if (
            preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', trim($value), $m) !== 1
            || !checkdate((int)$m[1], (int)$m[2], (int)$m[3])
        ) {
            return null;
        }

        return new Date(sprintf('%04d-%02d-%02d', $m[3], $m[1], $m[2]));
    }

    /** S (short course metres), L (long course metres) or Y (yards), from the first letter Hy-Tek writes. */
    private static function course(string $value): string
    {
        return self::courseLetter($value) ?? 'S';
    }

    private static function courseLetter(string $value): ?string
    {
        $c = strtoupper(substr(trim($value), 0, 1));

        return in_array($c, ['S', 'L', 'Y'], true) ? $c : null;
    }

    /** `02:45PM` as `14:45`. */
    private static function time(string $value): ?string
    {
        if (preg_match('/^(\d{1,2}):(\d{2})\s*([AP])M$/i', trim($value), $m) !== 1) {
            return null;
        }
        $hour = (int)$m[1] % 12 + (strtoupper($m[3]) === 'P' ? 12 : 0);

        return sprintf('%02d:%02d', $hour, (int)$m[2]);
    }
}
