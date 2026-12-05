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
        $this->assertSame(['number' => 1, 'final' => true, 'sex' => 'X', 'relay' => false, 'ageMin' => null, 'ageMax' => null, 'distance' => 200, 'stroke' => 1, 'session' => 1, 'day' => 1, 'time' => '09:00'], $open);
        $this->assertSame(['F', 25, 29, 3], [$women['sex'], $women['ageMin'], $women['ageMax'], $women['stroke']]);
        $this->assertSame([true, 5, 2, 2, '13:30'], [$relay['relay'], $relay['stroke'], $relay['session'], $relay['day'], $relay['time']], 'a medley relay is stroke E');
    }

    public function testAHyvSaysTheSameEventsWithoutTheSchedule(): void
    {
        $hyv = MeetEventsFile::read(self::HYV, 'Meet Events-Riverbend.hyv');
        $ev3 = MeetEventsFile::read(self::EV3, 'Meet Events-Riverbend.ev3');

        $this->assertSame('hyv', $hyv['format']);
        $strip = fn(array $e): array => array_diff_key($e, ['session' => 1, 'day' => 1, 'time' => 1]);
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
