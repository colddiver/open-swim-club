<?php
declare(strict_types=1);

namespace App\Lib\Sdif;

use App\Lib\SwimTime;
use Cake\I18n\Date;
use RuntimeException;
use ZipArchive;

/**
 * The entries in an SDIF file -- what a club, or a governing body's entry system, sends a meet's host.
 *
 * Reads the shapes a host is actually handed:
 *
 * - an `.sd3`, as TeamUnify, Commit or Splash write it, or as Open Swim Club's own Sd3EntryFile does;
 * - Hy-Tek Team Manager's zip, whose `.cl2` is SDIF in all that matters here (the `.hy3` beside it
 *   is Hy-Tek's own, undocumented, and not read);
 * - PoolQ's and Splash's zips, which carry an `.sd3`.
 *
 * Several teams in one file is normal -- an entry system gives a host every club's entries together -- so the
 * result is grouped by team: each C1 record starts one, and the D0/E0/F0 records after it belong to
 * it. A D3 record adds the long-form ID to the swimmer of the D0 before it.
 *
 * Positions are the standard's (https://www.usms.org/admin/sdifv3f.txt), 1-based.
 */
final class SdifReader
{
    private const MAX_BYTES = 5_000_000;

    /**
     * @return array{
     *     meet: array{name: string, start: \Cake\I18n\Date|null},
     *     teams: array<string, array{code: string, name: string, swimmers: array<string, array<string, mixed>>, entries: list<array<string, mixed>>, relays: list<array<string, mixed>>}>,
     *     source: string,
     * }
     * @throws \RuntimeException When there is nothing in the file to read as entries.
     */
    public static function read(string $bytes, string $fileName = ''): array
    {
        if (str_starts_with($bytes, 'PK')) {
            [$bytes, $fileName] = self::fromZip($bytes);
        }
        if (strlen($bytes) > self::MAX_BYTES) {
            throw new RuntimeException(__('That file is too big to be a meet’s entries.'));
        }
        $text = mb_check_encoding($bytes, 'UTF-8')
            ? $bytes
            : (string)mb_convert_encoding($bytes, 'UTF-8', 'Windows-1252');
        $lines = preg_split('/\r\n|\n|\r/', $text) ?: [];

        $meet = ['name' => '', 'start' => null];
        $teams = [];
        $team = null;
        $lastSwimmer = null;
        $relay = null;

        foreach ($lines as $line) {
            $type = substr($line, 0, 2);
            $f = fn(int $start, int $length): string => trim(mb_substr($line, $start - 1, $length));
            switch ($type) {
                case 'B1':
                    $meet = ['name' => $f(12, 30), 'start' => self::date($f(122, 8))];
                    break;
                case 'C1':
                    $code = strtoupper($f(12, 6) . $f(150, 1));
                    $team = $code !== '' ? $code : 'UNKNOWN';
                    $teams[$team] ??= self::team($team, $f(18, 30) ?: $f(48, 16));
                    break;
                case 'D0':
                    if ($team === null) {
                        $team = 'UNKNOWN';
                        $teams[$team] ??= self::team($team, '');
                    }
                    $swimmer = self::swimmer($f(12, 28), $f(40, 12), $f(56, 8), $f(66, 1));
                    $key = $swimmer['key'];
                    $teams[$team]['swimmers'][$key] ??= $swimmer;
                    $lastSwimmer = $key;
                    $number = self::eventCode($f(73, 4));
                    if ($number !== null && $f(68, 4) !== '') {
                        $teams[$team]['entries'][] = [
                            'swimmer' => $key,
                            'number' => $number,
                            'distance' => (int)$f(68, 4),
                            'stroke' => (int)$f(72, 1),
                            'sex' => $f(67, 1),
                            'seed' => self::time($f(89, 8), $f(97, 1)),
                            'course' => $f(97, 1),
                        ];
                    }
                    break;
                case 'D3':
                    // The long-form ID, for a swimmer whose D0 had none.
                    $long = strtoupper($f(3, 14));
                    if ($team !== null && $lastSwimmer !== null && $long !== '') {
                        $known = &$teams[$team]['swimmers'][$lastSwimmer]['id'];
                        $known = ($known ?? '') !== '' ? $known : $long;
                        unset($known);
                    }
                    break;
                case 'E0':
                    $relayTeam = strtoupper($f(13, 6)) ?: $team;
                    if ($relayTeam === null) {
                        break;
                    }
                    $teams[$relayTeam] ??= self::team($relayTeam, '');
                    $teams[$relayTeam]['relays'][] = [
                        'letter' => $f(12, 1) ?: 'A',
                        'number' => self::eventCode($f(27, 4)) ?? '0',
                        'distance' => (int)$f(22, 4),
                        'stroke' => (int)$f(26, 1),
                        'sex' => $f(21, 1),
                        'seed' => self::time($f(46, 8), $f(54, 1)),
                        'legs' => [],
                    ];
                    $relay = [$relayTeam, array_key_last($teams[$relayTeam]['relays'])];
                    break;
                case 'F0':
                    if ($relay === null) {
                        break;
                    }
                    [$relayTeam, $index] = $relay;
                    $swimmer = self::swimmer($f(23, 28), $f(51, 12) ?: $f(93, 14), $f(66, 8), $f(76, 1));
                    $teams[$relayTeam]['swimmers'][$swimmer['key']] ??= $swimmer;
                    $leg = (int)($f(79, 1) ?: $f(77, 1));
                    $legs = &$teams[$relayTeam]['relays'][$index]['legs'];
                    $legs[$leg > 0 ? $leg : count($legs) + 1] = $swimmer['key'];
                    unset($legs);
                    break;
            }
        }

        foreach ($teams as $code => $t) {
            foreach ($t['relays'] as $i => $r) {
                ksort($r['legs']);
                $teams[$code]['relays'][$i]['legs'] = array_values($r['legs']);
            }
            if (!$t['entries'] && !$t['relays']) {
                unset($teams[$code]);
            }
        }
        if (!$teams) {
            // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
            throw new RuntimeException(__('No entries could be read from that file. An entry file is an .sd3, or a zip from the club’s team software.'));
        }

        return ['meet' => $meet, 'teams' => $teams, 'source' => $fileName];
    }

    /**
     * @return array{key: string, last: string, first: string, id: string, birth: \Cake\I18n\Date|null, sex: string}
     */
    private static function swimmer(string $name, string $id, string $birth, string $sex): array
    {
        [$last, $first] = array_map('trim', explode(',', $name, 2)) + [1 => ''];
        $id = strtoupper(trim($id));
        $date = self::date($birth);

        return [
            // The ID when there is one; otherwise who they are, which is what an entry system matches on too.
            'key' => $id !== ''
                ? 'id:' . $id
                : 'p:' . mb_strtolower($last . '|' . $first . '|' . $date?->format('Y-m-d')),
            'last' => $last,
            'first' => $first,
            'id' => $id,
            'birth' => $date,
            'sex' => strtoupper($sex),
        ];
    }

    /**
     * The host's event number with its age-group letter, as one string: `12`, or `1A`. SDIF's event
     * number is four characters, and a meet split into age groups puts the letter in the last of
     * them (`  1A`). Null for no number at all.
     */
    private static function eventCode(string $value): ?string
    {
        if (preg_match('/^\s*0*(\d+)\s*([A-Za-z]?)\s*$/', $value, $m) !== 1 || (int)$m[1] === 0) {
            return null;
        }

        return (int)$m[1] . strtoupper($m[2]);
    }

    /**
     * An empty team.
     *
     * @return array{code: string, name: string, swimmers: array<string, array<string, mixed>>, entries: list<array<string, mixed>>, relays: list<array<string, mixed>>}
     */
    private static function team(string $code, string $name): array
    {
        return ['code' => $code, 'name' => $name, 'swimmers' => [], 'entries' => [], 'relays' => []];
    }

    /** A time in centiseconds; null for none, for a time code (NT, NS, DQ…), or for a yards time. */
    private static function time(string $value, string $course): ?int
    {
        if ($value === '' || strtoupper($course) === 'Y' || $course === '2') {
            return null;
        }

        return SwimTime::parse($value);
    }

    private static function date(string $value): ?Date
    {
        if (
            preg_match('/^(\d{2})(\d{2})(\d{4})$/', $value, $m) !== 1
            || !checkdate((int)$m[1], (int)$m[2], (int)$m[3])
        ) {
            return null;
        }

        return new Date(sprintf('%04d-%02d-%02d', $m[3], $m[1], $m[2]));
    }

    /**
     * The `.sd3` from a zip, or else the `.cl2`.
     *
     * @return array{0: string, 1: string}
     */
    private static function fromZip(string $bytes): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'sd3');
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
                if (in_array($ext, ['sd3', 'cl2'], true) && (int)($stat['size'] ?? 0) <= self::MAX_BYTES) {
                    $found[$ext] ??= $name;
                }
            }
            $name = $found['sd3'] ?? $found['cl2'] ?? null;
            if ($name === null) {
                $zip->close();
                throw new RuntimeException(__('That zip has no entry file (.sd3 or .cl2) in it.'));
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
}
