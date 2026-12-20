<?php
declare(strict_types=1);

namespace App\Test\TestCase\Lib\Hytek;

use App\Lib\Hytek\MeetEventsFile;
use App\Test\TestCase\AppTestCase;
use RuntimeException;
use ZipArchive;

/**
 * Reading a host's meet events file in each shape it arrives in.
 *
 * The fixtures are invented, but laid out exactly as Meet Manager 8 writes them -- the field
 * positions are the whole point, and are checked against a real CBAC Masters file the club was sent.
 */
class MeetEventsFileTest extends AppTestCase
{
    /** Two sessions over two days, one gendered and age-grouped event among the open ones. */
    public const EV3 = "Riverbend Fall Open;Riverbend Aquatic Centre;11/14/2026;11/15/2026;12/31/2026;SO;0;50;0;Created by Hy-Tek's MEET MANAGER;Example Club;8.0Gh;10/05/2026;3;;0;01/01/1970;0;6;5;1;6;M;10/31/2026;;;Riverbend;PE;C0A 0A0;CAN;PE;N;N;10/04/2026;4189A*>\r\n"
        . "1;1;F;1;I;X;0;109;200;A;0;;;N;0;;;;;;;1;1;1;09:00AM;S;6;5;2;0*>\r\n"
        . "2;2;F;1;I;F;25;29;50;C;0;;;N;0;;;;;;;1;2;1;09:00AM;S;6;5;2;0*>\r\n"
        . "3;3;F;1;R;X;0;109;200;E;0;;;N;0;;;;;;;2;1;2;01:30PM;S;6;5;2;4*>\r\n";

    public const HYV = "Riverbend Fall Open;11/14/2026;11/15/2026;12/31/2026;S;Riverbend Aquatic Centre;;Hy-Tek Sports Software;8.0Gh;CN;4136A\r\n"
        . "1;F;X;I;0;0;200;1;;;;0;;;;;;\r\n"
        . "2;F;W;I;25;29;50;3;;;;0;;;;;;\r\n"
        . "3;F;X;R;0;0;200;5;;;;0;;;;;;\r\n";

    public function testAnEv3(): void
    {
        $file = MeetEventsFile::read(self::EV3, 'Meet Events-Riverbend.ev3');

        $this->assertSame('ev3', $file['format']);
        $this->assertSame('Riverbend Fall Open', $file['meet']['name']);
        $this->assertSame('2026-11-14', $file['meet']['start']->format('Y-m-d'));
        $this->assertSame('2026-12-31', $file['meet']['ageUp']->format('Y-m-d'));
        $this->assertSame('S', $file['meet']['course']);
        $this->assertSame('PE', $file['meet']['province']);

        [$open, $women, $relay] = $file['events'];
        $this->assertSame(['number' => 1, 'letter' => null, 'final' => true, 'sex' => 'X', 'relay' => false, 'ageMin' => null, 'ageMax' => null, 'distance' => 200, 'stroke' => 1, 'session' => 1, 'day' => 1, 'time' => '09:00', 'fee' => null, 'order' => 1, 'course' => 'S', 'limits' => ['all' => 6, 'individual' => 5, 'relay' => 2], 'qualifying' => false], $open);
        $this->assertSame(['F', 25, 29, 3], [$women['sex'], $women['ageMin'], $women['ageMax'], $women['stroke']]);
        $this->assertSame([true, 5, 2, 2, '13:30'], [$relay['relay'], $relay['stroke'], $relay['session'], $relay['day'], $relay['time']], 'a medley relay is stroke E');
    }

    /** What the meet's first line says beside its name and dates: what wizard and comparison use. */
    public function testTheMeetLineCarriesTheDeadlineFeesAndLimits(): void
    {
        $meet = MeetEventsFile::read(self::EV3, 'events.ev3')['meet'];

        $this->assertSame('2026-10-31', $meet['deadline']->format('Y-m-d'));
        $this->assertSame(50.0, $meet['swimmerFee']);
        $this->assertSame(['all' => 6, 'individual' => 5, 'relay' => 1], $meet['maxEvents']);
        $this->assertNull($meet['meetNumber'], 'the host gave none');
        $this->assertSame(['', 'Riverbend', 'C0A 0A0'], [$meet['street'], $meet['city'], $meet['postal']]);

        $groups = MeetEventsFile::read(self::EV3_AGE_GROUPS, 'events.ev3');
        $this->assertSame(['all' => 5, 'individual' => 5, 'relay' => null], $groups['meet']['maxEvents'], '0 is no limit');
        $this->assertNull($groups['meet']['swimmerFee'], 'no fee is 0');
        $this->assertSame('1 Example Street', $groups['meet']['street']);
        $this->assertSame(21.78, $groups['events'][4]['fee'], 'a fee per event, on the event');
    }

    /** The header's letters are the order entry times are taken in: `SLY` is said of a 50 m pool too. */
    public function testThePoolIsTheEventsAndNotTheOrderOfEntryTimes(): void
    {
        $long = str_replace([';12/31/2026;SO;', 'AM;S;', 'PM;S;'], [';12/31/2026;SLY;', 'AM;L;', 'PM;L;'], self::EV3);

        $this->assertSame('L', MeetEventsFile::read($long, 'x.ev3')['meet']['course']);
    }

    /** A dive has no distance: it was left out, and nobody was told. */
    public function testAnEventItCannotReadIsNamed(): void
    {
        $file = MeetEventsFile::read(self::EV3 . "4;4A;F;1;I;X;0;109;0;F;6;;;N;0;;;;;;;2;2;2;01:30PM;S;6;5;2;0*>\r\n", 'x.ev3');

        $this->assertCount(3, $file['events']);
        $this->assertSame(['4A'], $file['unread']);
    }

    public function testWhatTheHostAsksOfAnEntry(): void
    {
        $this->assertFalse(MeetEventsFile::read(self::EV3, 'x.ev3')['meet']['refusesNoTime']);

        $asks = str_replace(
            [';SO;0;50;0;', ';01/01/1970;', ';PE;N;N;', '1;1;F;1;I;X;0;109;200;A;0;;;N;0;;;;;;;'],
            [';SO;24;50;23.5;', ';11/14/2025;', ';PE;Y;N;', '1;1;F;1;I;X;0;109;200;A;0;;;N;0;;;180.00;;;;'],
            self::EV3,
        );
        $file = MeetEventsFile::read($asks, 'x.ev3');

        $this->assertSame([24.0, 23.5, true], [$file['meet']['teamFee'], $file['meet']['facilityFee'], $file['meet']['refusesNoTime']]);
        $this->assertSame('2025-11-14', $file['meet']['timesSince']->format('Y-m-d'));
        $this->assertSame([true, false, false], array_column($file['events'], 'qualifying'));
        $this->assertSame(1, $file['events'][0]['session']);
    }

    public function testAHyvHasNoneOfThat(): void
    {
        $meet = MeetEventsFile::read(self::HYV, 'events.hyv')['meet'];

        $this->assertNull($meet['deadline']);
        $this->assertSame(['all' => null, 'individual' => null, 'relay' => null], $meet['maxEvents']);
    }

    /**
     * An age-group meet, laid out as the December 2026 files from REMS are: each age group of an
     * event is its own line, under the event's number with a letter, in both the ev3 and the hyv.
     */
    public const EV3_AGE_GROUPS = "Riverbend Age Group Time Trial;Riverbend Aquatic Centre;12/12/2026;12/12/2026;12/12/2026;S;0;0;0;Created by Hy-Tek's MEET MANAGER;Example Club;8.0Gh;11/06/2026;3;;0;01/01/1970;0;5;5;0;6;A;12/09/2026;1 Example Street;;Riverbend;PE;C0A 0A0;CAN;PE;N;N;11/22/2026;3235A*>\r\n"
        . "1;1A;F;1;I;F;0;8;25;D;0;;;N;0;;;;;;;1;1;1;07:30AM;S;3;3;0;0*>\r\n"
        . "1;1B;F;1;I;M;0;8;25;D;0;;;N;0;;;;;;;1;1;1;07:30AM;S;3;3;0;0*>\r\n"
        . "1;1C;F;1;I;F;9;10;25;D;0;;;N;0;;;;;;;1;1;1;07:30AM;S;3;3;0;0*>\r\n"
        . "2;2;F;1;I;X;11;109;400;A;0;;;N;0;;;;;;;1;2;1;07:30AM;S;3;3;0;0*>\r\n"
        . "101;101U;F;1;R;M;280;319;200;A;0;;;N;21.78;;;;;;;1;101;1;10:45AM;S;0;3;0;4*>\r\n";

    public const HYV_AGE_GROUPS = "Riverbend Age Group Time Trial;12/12/2026;12/12/2026;12/12/2026;S;Riverbend Aquatic Centre;;Hy-Tek Sports Software;8.0Gh;CY;1156A\r\n"
        . "1A;F;F;I;0;8;25;4;;;;0;;;;;;\r\n"
        . "1B;F;M;I;0;8;25;4;;;;0;;;;;;\r\n"
        . "1C;F;F;I;9;10;25;4;;;;0;;;;;;\r\n"
        . "2;F;X;I;11;109;400;1;;;;0;;;;;;\r\n"
        . "101U;F;M;R;280;319;200;1;;;;0;;;;;;\r\n";

    public function testEachAgeGroupIsAnEventWithItsLetter(): void
    {
        $file = MeetEventsFile::read(self::EV3_AGE_GROUPS, 'Meet Events-Riverbend.ev3.txt');

        $this->assertSame(
            [[1, 'A', 'F', null, 8], [1, 'B', 'M', null, 8], [1, 'C', 'F', 9, 10], [2, null, 'X', 11, null], [101, 'U', 'M', 280, null]],
            array_map(fn($e) => [$e['number'], $e['letter'], $e['sex'], $e['ageMin'], $e['ageMax']], $file['events']),
            'a masters relay band is a combined age; the top one (280-319) is 280 and over, like any limit past 108',
        );
        $this->assertSame('ev3', $file['format'], 'a browser’s .txt on the end does not hide what it is');
    }

    public function testTheHyvGivesTheSameLetters(): void
    {
        $hyv = MeetEventsFile::read(self::HYV_AGE_GROUPS, 'x.hyv');
        $ev3 = MeetEventsFile::read(self::EV3_AGE_GROUPS, 'x.ev3');

        $pick = fn(array $e): array => [$e['number'], $e['letter'], $e['sex'], $e['ageMin'], $e['ageMax'], $e['stroke']];
        $this->assertSame(array_map($pick, $ev3['events']), array_map($pick, $hyv['events']));
    }

    public function testAHyvSaysTheSameEventsWithoutTheSchedule(): void
    {
        $hyv = MeetEventsFile::read(self::HYV, 'Meet Events-Riverbend.hyv');
        $ev3 = MeetEventsFile::read(self::EV3, 'Meet Events-Riverbend.ev3');

        $this->assertSame('hyv', $hyv['format']);
        $strip = fn(array $e): array => array_diff_key($e, ['session' => 1, 'day' => 1, 'time' => 1, 'order' => 1, 'course' => 1, 'limits' => 1]);
        $this->assertSame(array_map($strip, $ev3['events']), array_map($strip, $hyv['events']));
        $this->assertSame('F', $hyv['events'][1]['sex'], 'Hy-Tek’s W is women');
    }

    public function testAZipIsReadForItsEv3(): void
    {
        $file = MeetEventsFile::read($this->zip(['x.hyv' => self::HYV, 'x.ev3' => self::EV3]), 'Meet Events.zip');

        $this->assertSame('ev3', $file['format']);
        $this->assertCount(3, $file['events']);
    }

    public function testAZipWithoutOneSaysSo(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('no meet events file');
        MeetEventsFile::read($this->zip(['entries.cl2' => 'nothing']), 'entries.zip');
    }

    public function testSomethingElseEntirelyIsRefused(): void
    {
        $this->expectException(RuntimeException::class);
        MeetEventsFile::read("Name,Email\nPat,pat@example.invalid\n", 'members.csv');
    }

    /** @param array<string, string> $files */
    private function zip(array $files): string
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $content) {
            $zip->addFromString($name, $content);
        }
        $zip->close();
        $bytes = (string)file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
