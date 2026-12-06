<?php
declare(strict_types=1);

namespace App\Test\TestCase\Lib\Sdif;

use App\Lib\Sdif\Sd3EntryFile;
use App\Lib\Sdif\SdifReader;
use App\Lib\Sdif\SdifRecord;
use App\Test\TestCase\AppTestCase;
use Cake\I18n\Date;
use RuntimeException;
use ZipArchive;

/**
 * Reading the entries a host is sent, grouped by club.
 *
 * The file Open Swim Club writes for an away meet is the first fixture: what the club sends, a host running
 * Open Swim Club must be able to read back exactly.
 */
class SdifReaderTest extends AppTestCase
{
    public function testWhatItWritesItReadsBack(): void
    {
        $file = SdifReader::read(self::file('PECBAC', 'Example Masters Club', 'B'), 'entries.sd3');

        $this->assertSame(['PECBAC'], array_keys($file['teams']));
        $team = $file['teams']['PECBAC'];
        $this->assertSame('Example Masters Club', $team['name']);
        $this->assertSame('CBAC Masters Invitational', $file['meet']['name']);

        $helene = $team['swimmers']['id:1234567'];
        $this->assertSame(['Vasquez', 'Hélène', 'F'], [$helene['last'], $helene['first'], $helene['sex']]);
        $this->assertSame('1980-03-15', $helene['birth']->format('Y-m-d'));

        $this->assertSame(
            [['id:1234567', '1', 16530], ['id:7654321', '3B', null]],
            array_map(fn($e) => [$e['swimmer'], $e['number'], $e['seed']], $team['entries']),
        );
        $this->assertSame('19', $team['relays'][0]['number'], 'an event is named by number and letter, as a string');
        $this->assertSame(5810, $team['relays'][0]['seed']);
        $this->assertSame(['id:1234567', 'id:7654321'], $team['relays'][0]['legs']);
    }

    public function testAClubKnownByItsCodeAloneIsReadByIt(): void
    {
        $file = SdifReader::read(self::file('CBAC', 'Example Masters Club'), 'entries.sd3');

        $this->assertSame(['CBAC'], array_keys($file['teams']), 'the blank region in front is not part of the code');
    }

    public function testClubsArriveTogetherFromRems(): void
    {
        $one = self::file('PECBAC', 'Example Masters Club');
        $two = self::file('NSHFX', 'Another Example Club');
        // Two clubs' records under one A0 and one Z0, as a combined download is.
        $lines = fn(string $f): array => array_slice(explode("\r\n", rtrim($f, "\r\n")), 2, -1);
        $combined = implode("\r\n", array_merge(
            array_slice(explode("\r\n", $one), 0, 2),
            $lines($one),
            $lines($two),
            [(new SdifRecord('Z0'))->toString()],
        )) . "\r\n";

        $file = SdifReader::read($combined, 'rems.sd3');

        $this->assertSame(['PECBAC', 'NSHFX'], array_keys($file['teams']));
        $this->assertCount(2, $file['teams']['NSHFX']['entries']);
    }

    public function testHyteksZipIsReadForItsCl2(): void
    {
        $file = SdifReader::read(self::zip(['Entries.hy3' => 'not read', 'Entries.cl2' => self::file('PECBAC', 'Example Masters Club')]), 'Entries.zip');

        $this->assertSame('Entries.cl2', $file['source']);
        $this->assertCount(2, $file['teams']['PECBAC']['entries']);
    }

    public function testAMeetEventsFileIsNotAnEntryFile(): void
    {
        $this->expectException(RuntimeException::class);
        SdifReader::read("Riverbend Fall Open;11/14/2026;11/15/2026;12/31/2026;S;Pool\r\n1;F;X;I;0;0;200;1\r\n", 'events.hyv');
    }

    /** @param string|null $letterForPaul An age-group letter on Paul's event, which is otherwise plain event 3. */
    public static function file(string $code, string $name, ?string $letterForPaul = null): string
    {
        $day = new Date('2026-11-07');

        return Sd3EntryFile::build(
            ['name' => 'CBAC Masters Invitational', 'city' => '', 'province' => 'PE', 'start' => $day, 'end' => $day, 'course' => 'S'],
            ['code' => $code, 'name' => $name, 'short' => mb_substr($name, 0, 16)],
            [
                'a' => ['last' => 'Vasquez', 'first' => 'Hélène', 'id' => $code === 'PECBAC' ? '1234567' : '2223334', 'birth' => new Date('1980-03-15'), 'sex' => 'F', 'age' => 46],
                'b' => ['last' => 'Arsenault', 'first' => 'Paul', 'id' => $code === 'PECBAC' ? '7654321' : '4445556', 'birth' => new Date('1980-06-01'), 'sex' => 'M', 'age' => 46],
            ],
            [
                ['swimmer' => 'a', 'number' => 1, 'sex' => 'X', 'distance' => 200, 'stroke' => 1, 'ageMin' => null, 'ageMax' => null, 'date' => $day, 'seed' => 16530],
                ['swimmer' => 'b', 'number' => 3, 'eventLetter' => $letterForPaul, 'sex' => 'X', 'distance' => 100, 'stroke' => 2, 'ageMin' => null, 'ageMax' => null, 'date' => $day, 'seed' => null],
            ],
            [
                ['letter' => 'A', 'number' => 19, 'sex' => 'X', 'distance' => 200, 'stroke' => 6, 'ageMin' => null, 'ageMax' => null, 'date' => $day, 'seed' => 5810, 'legs' => ['a', 'b']],
            ],
            ['name' => 'Club Admin', 'phone' => '555-0100', 'software' => 'Open Swim Club', 'version' => ''],
            $day,
        );
    }

    /** @param array<string, string> $files */
    private static function zip(array $files): string
    {
        $path = (string)tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive();
        $zip->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $n => $content) {
            $zip->addFromString($n, $content);
        }
        $zip->close();
        $bytes = (string)file_get_contents($path);
        unlink($path);

        return $bytes;
    }
}
