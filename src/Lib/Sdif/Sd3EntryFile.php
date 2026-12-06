<?php
declare(strict_types=1);

namespace App\Lib\Sdif;

use Cake\Chronos\ChronosDate;
use DateTimeInterface;

/**
 * A club's entries for one meet, written as an SDIF v3 meet-registration file (`.sd3`).
 *
 * The record order is the standard's "Meet Registration Pyramid":
 *
 *     A0  the file                 B1  the meet
 *     C1  the team                 C2  the team's counts
 *     D0  one per individual swim, the first of each swimmer's followed by a D3 (their ID again)
 *     E0 + F0…  one per relay team, then its swimmers in order
 *     Z0  the end, with counts of everything above
 *
 * This class knows the format and nothing about Open Swim Club: what goes in arrives as plain arrays, built
 * by App\Service\MeetEntries\ClubEntryExport, so the layout can be tested field by field.
 *
 * Where the standard is American and the file is going to Swimming Canada, the choices follow a
 * file Swimming Canada's entry system (REMS) accepted in December 2026, written by Hy-Tek Team
 * Manager, and Team Unify's export, which REMS also takes:
 *
 * - the swimmer's registration number goes where SDIF puts the USS number (D0 40/12, F0 51/12 and
 *   93/14), left-justified, and again in a D3 after the swimmer's first D0;
 * - the team code is the club's code after a blank region (`  RAC`; see SdifRecord::team());
 * - an event number carries its age-group letter in its fourth character (`  1A`; SdifRecord::event());
 * - the country is CAN, the organisation code 1;
 * - text is Windows-1252, so accented names arrive as the entry system holds them rather than stripped.
 */
final class Sd3EntryFile
{
    public const ORG = '1';

    /** FILE Code 003: meet registrations. */
    public const FILE_CODE = '01';

    /**
     * @param array{name: string, city: string, province: string, start: \DateTimeInterface, end: \DateTimeInterface, course: string} $meet
     *   `course` is S (short course metres) or L (long course metres).
     * @param array{code: string, name: string, short: string} $team
     * @param array<string, array<string, mixed>> $swimmers Each `last`, `first`, `id` (governing-body number),
     *   `birth` (a date), `sex` (M or F) and `age` (int or null); keyed however the caller likes,
     *   since entries and relay legs refer to these keys.
     * @param list<array<string, mixed>> $entries Each `swimmer` (a key above), `number` (the host's
     *   event number), `eventLetter` (its age group's letter, or null), `sex` (M, F or X), `distance`,
     *   `stroke` (STROKE Code 012), `ageMin`, `ageMax`,
     *   `date` and `seed` (centiseconds, null for no time).
     * @param list<array<string, mixed>> $relays Each `letter` (the relay team: A, B…), the same event fields as an
     *   entry, and `legs`: swimmer keys in swimming order.
     * @param array{name: string, phone: string, software: string, version: string} $contact
     */
    public static function build(
        array $meet,
        array $team,
        array $swimmers,
        array $entries,
        array $relays,
        array $contact,
        DateTimeInterface|ChronosDate $created,
    ): string {
        $lines = [];

        $lines[] = (new SdifRecord('A0'))
            ->alpha(3, 1, self::ORG)
            ->alpha(4, 8, 'V3')
            ->alpha(12, 2, self::FILE_CODE)
            ->alpha(44, 20, $contact['software'])
            ->alpha(64, 10, $contact['version'])
            ->alpha(74, 20, $contact['name'])
            ->alpha(94, 12, $contact['phone'])
            ->date(106, $created);

        $lines[] = (new SdifRecord('B1'))
            ->alpha(3, 1, self::ORG)
            ->alpha(12, 30, $meet['name'])
            ->alpha(86, 20, $meet['city'])
            ->alpha(106, 2, $meet['province'])
            ->alpha(118, 3, 'CAN')
            ->alpha(121, 1, '1')
            ->date(122, $meet['start'])
            ->date(130, $meet['end'])
            ->alpha(150, 1, $meet['course']);

        $lines[] = (new SdifRecord('C1'))
            ->alpha(3, 1, self::ORG)
            ->team(12, $team['code'])
            ->alpha(18, 30, $team['name'])
            ->alpha(48, 16, $team['short'])
            ->alpha(140, 3, 'CAN');

        $legCount = array_sum(array_map(fn(array $r): int => count($r['legs']), $relays));
        $lines[] = (new SdifRecord('C2'))
            ->alpha(3, 1, self::ORG)
            ->team(12, $team['code'])
            ->int(60, 6, count($entries))
            ->int(66, 6, count($swimmers))
            ->int(72, 5, count($relays))
            ->int(77, 6, $legCount)
            ->int(83, 6, 0)
            ->alpha(89, 16, $team['short']);

        $identified = [];
        foreach ($entries as $entry) {
            $swimmer = $swimmers[$entry['swimmer']];
            $lines[] = (new SdifRecord('D0'))
                ->alpha(3, 1, self::ORG)
                ->name(12, 28, $swimmer['last'], $swimmer['first'])
                ->left(40, 12, $swimmer['id'])
                ->alpha(52, 1, 'A')
                ->date(56, $swimmer['birth'])
                ->int(64, 2, self::age($swimmer['age']))
                ->alpha(66, 1, $swimmer['sex'])
                ->alpha(67, 1, $entry['sex'])
                ->int(68, 4, $entry['distance'])
                ->int(72, 1, $entry['stroke'])
                ->event(73, $entry['number'], $entry['eventLetter'] ?? null)
                ->alpha(77, 4, self::ageCode($entry['ageMin'], $entry['ageMax']))
                ->date(81, $entry['date'])
                ->time(89, $entry['seed'])
                ->alpha(97, 1, $entry['seed'] !== null ? $meet['course'] : null);

            // The ID once more, in the long field, after the swimmer's first swim. Both files REMS is
            // known to accept carry it; the flags are as Team Manager writes them (no ethnicity
            // given, none of the programmes).
            if (!isset($identified[$entry['swimmer']])) {
                $identified[$entry['swimmer']] = true;
                $lines[] = (new SdifRecord('D3'))
                    ->left(3, 14, $swimmer['id'])
                    ->alpha(32, 1, 'X')
                    ->alpha(34, 13, str_repeat('F', 13));
            }
        }

        foreach ($relays as $relay) {
            $totalAge = 0;
            foreach ($relay['legs'] as $key) {
                $totalAge += (int)($swimmers[$key]['age'] ?? 0);
            }
            $lines[] = (new SdifRecord('E0'))
                ->alpha(3, 1, self::ORG)
                ->alpha(12, 1, $relay['letter'])
                ->team(13, $team['code'])
                ->int(19, 2, count($relay['legs']))
                ->alpha(21, 1, $relay['sex'])
                ->int(22, 4, $relay['distance'])
                ->int(26, 1, $relay['stroke'])
                ->event(27, $relay['number'], $relay['eventLetter'] ?? null)
                ->alpha(31, 4, self::ageCode($relay['ageMin'], $relay['ageMax']))
                ->int(35, 3, $totalAge > 0 ? min($totalAge, 999) : null)
                ->date(38, $relay['date'])
                ->time(46, $relay['seed'])
                ->alpha(54, 1, $relay['seed'] !== null ? $meet['course'] : null);

            foreach (array_values($relay['legs']) as $i => $key) {
                $swimmer = $swimmers[$key];
                $leg = (string)($i + 1);
                $lines[] = (new SdifRecord('F0'))
                    ->alpha(3, 1, self::ORG)
                    ->team(16, $team['code'])
                    ->alpha(22, 1, $relay['letter'])
                    ->name(23, 28, $swimmer['last'], $swimmer['first'])
                    ->left(51, 12, $swimmer['id'])
                    ->date(66, $swimmer['birth'])
                    ->int(74, 2, self::age($swimmer['age']))
                    ->alpha(76, 1, $swimmer['sex'])
                    ->alpha(77, 1, $leg)
                    ->alpha(78, 1, '0')
                    ->alpha(79, 1, $leg)
                    ->left(93, 14, $swimmer['id']);
            }
        }

        $lines[] = (new SdifRecord('Z0'))
            ->alpha(3, 1, self::ORG)
            ->alpha(12, 2, self::FILE_CODE)
            ->alpha(14, 30, 'Entries from ' . $contact['software'])
            ->int(44, 3, 1)
            ->int(47, 3, 1)
            ->int(50, 4, 2)
            ->int(54, 4, 1)
            ->int(58, 6, count($entries))
            ->int(64, 6, count($swimmers))
            ->int(70, 5, count($relays))
            ->int(75, 6, $legCount)
            ->int(81, 6, 0);

        $text = implode("\r\n", array_map(fn(SdifRecord $r): string => $r->toString(), $lines)) . "\r\n";

        return (string)mb_convert_encoding($text, 'Windows-1252', 'UTF-8');
    }

    /**
     * EVENT AGE Code 025: two digits or `UN` for the lower limit, two digits or `OV` for the upper.
     * Masters ages run past 99, where SDIF has no digits left; past 99 is "over".
     */
    public static function ageCode(?int $min, ?int $max): string
    {
        $low = $min === null || $min <= 0 ? 'UN' : sprintf('%02d', min($min, 99));
        $high = $max === null || $max >= 99 ? 'OV' : sprintf('%02d', $max);

        return $low . $high;
    }

    private static function age(?int $age): ?int
    {
        return $age === null ? null : min($age, 99);
    }
}
