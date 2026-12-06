<?php
declare(strict_types=1);

namespace App\Lib\Hytek;

use Cake\I18n\Date;
use RuntimeException;
use ZipArchive;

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
 *                  7 fee per swimmer, 14 the governing body's meet number when the host gave it,
 *                  18/19/20 most events a swimmer may enter (in all, individual, relay; 0 none),
 *                  23 entry deadline, 24/25 street, 26 city, 27 province, 28 postal code
 *           event: number;number+letter;P|F;?;I|R;gender;min age;max age;distance;stroke;…
 *                  fee at 14, session at 21, day at 23, start time at 24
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
     *     meet: array{name: string, facility: string, start: \Cake\I18n\Date|null, end: \Cake\I18n\Date|null, ageUp: \Cake\I18n\Date|null, course: string, street: string, city: string, province: string, postal: string, deadline: \Cake\I18n\Date|null, meetNumber: string|null, swimmerFee: float|null, maxEvents: array{all: int|null, individual: int|null, relay: int|null}},
     *     events: list<array{number: int, letter: string|null, final: bool, sex: string, relay: bool, ageMin: int|null, ageMax: int|null, distance: int, stroke: int, session: int, day: int, time: string|null, fee: float|null}>,
     *     format: string,
     * }
     * @throws \RuntimeException When the file is not a meet events file.
     */
    public static function read(string $bytes, string $fileName = ''): array
    {
        if (str_starts_with($bytes, 'PK')) {
            [$bytes, $fileName] = self::fromZip($bytes);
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
        $header = array_map('trim', array_pad(explode(';', array_shift($lines)), 30, ''));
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
            ]
            : [
                'name' => $header[0], 'facility' => $header[5],
                'start' => self::date($header[1]), 'end' => self::date($header[2]),
                'ageUp' => self::date($header[3]), 'course' => self::course($header[4]),
                'street' => '', 'city' => '', 'province' => '', 'postal' => '',
                'deadline' => null, 'meetNumber' => null, 'swimmerFee' => null,
                'maxEvents' => ['all' => null, 'individual' => null, 'relay' => null],
            ];
        if ($meet['start'] === null) {
            throw new RuntimeException(
                __('That file does not start with a meet and its dates, so it is not a meet events file.'),
            );
        }

        $events = [];
        foreach ($lines as $line) {
            $f = array_pad(explode(';', $line), 25, '');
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
            if ($event !== null) {
                $events[] = $event;
            }
        }
        if (!$events) {
            throw new RuntimeException(__('No event in that file could be read.'));
        }

        return ['meet' => $meet, 'events' => $events, 'format' => $isEv3 ? 'ev3' : 'hyv'];
    }

    /**
     * The `.ev3` from a zip, or else the `.hyv`.
     *
     * @return array{0: string, 1: string}
     */
    private static function fromZip(string $bytes): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'ev3');
        if ($tmp === false) {
            throw new RuntimeException(__('The zip could not be opened.'));
        }
        try {
            file_put_contents($tmp, $bytes);
            $zip = new ZipArchive();
            if ($zip->open($tmp) !== true) {
                throw new RuntimeException(__('That is not a zip file that can be opened.'));
            }
            $found = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $name = (string)($stat['name'] ?? '');
                $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
                if (in_array($ext, ['ev3', 'hyv'], true) && (int)($stat['size'] ?? 0) <= self::MAX_BYTES) {
                    $found[$ext] ??= $name;
                }
            }
            $name = $found['ev3'] ?? $found['hyv'] ?? null;
            if ($name === null) {
                $zip->close();
                throw new RuntimeException(__('That zip has no meet events file (.ev3 or .hyv) in it.'));
            }
            $content = (string)$zip->getFromName($name);
            $zip->close();

            return [$content, $name];
        } finally {
            if (is_file($tmp)) {
                unlink($tmp);
            }
        }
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
        $c = strtoupper(substr(trim($value), 0, 1));

        return in_array($c, ['S', 'L', 'Y'], true) ? $c : 'S';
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
