<?php
declare(strict_types=1);

namespace App\Test\TestCase\Lib\Sdif;

use App\Lib\Sdif\Sd3EntryFile;
use App\Lib\Sdif\SdifRecord;
use App\Test\TestCase\AppTestCase;
use Cake\I18n\Date;

/**
 * The entry file, field by field, against the SDIF v3 standard's positions.
 *
 * Nothing reads an SD3 leniently: REMS refuses a whole file it cannot parse, and a field one column
 * out is a different field. So each assertion names a position the way the standard does (1-based
 * start, length) and checks what sits there. Where the standard leaves a choice, the expected bytes
 * are those of a file REMS accepted in December 2026 (written by Hy-Tek Team Manager).
 */
class Sd3EntryFileTest extends AppTestCase
{
    public function testEveryRecordIs160CharactersAndCrlf(): void
    {
        $lines = $this->lines();

        $this->assertSame(
            ['A0', 'B1', 'C1', 'C2', 'D0', 'D3', 'D0', 'D0', 'D3', 'E0', 'F0', 'F0', 'Z0'],
            array_map(fn($l) => substr($l, 0, 2), $lines),
            'a D3 after each swimmer’s first swim, and only the first',
        );
        foreach ($lines as $line) {
            $this->assertSame(SdifRecord::LENGTH, strlen($line), 'one byte per character in Windows-1252');
        }
        $this->assertStringEndsWith("\r\n", $this->file());
    }

    public function testAnIndividualEntry(): void
    {
        $d0 = $this->lines()[4];

        $this->assertSame(mb_str_pad('Vasquez, Hélène', 28), $this->field($d0, 12, 28), 'é is one character and one byte');
        $this->assertSame('1234567     ', $this->field($d0, 40, 12), 'the REMS ID, left-justified as in the accepted file');
        $this->assertSame('03151980', $this->field($d0, 56, 8));
        $this->assertSame('46', $this->field($d0, 64, 2));
        $this->assertSame('F', $this->field($d0, 66, 1));
        $this->assertSame('X', $this->field($d0, 67, 1));
        $this->assertSame(' 200', $this->field($d0, 68, 4));
        $this->assertSame('1', $this->field($d0, 72, 1));
        $this->assertSame('  1 ', $this->field($d0, 73, 4), 'right-justified in three, the fourth kept for a letter');
        $this->assertSame('UNOV', $this->field($d0, 77, 4));
        $this->assertSame('11072026', $this->field($d0, 81, 8));
        $this->assertSame(' 2:45.30', $this->field($d0, 89, 8));
        $this->assertSame('S', $this->field($d0, 97, 1));
    }

    public function testTheSwimmersIdAgainInAD3(): void
    {
        $d3 = $this->lines()[5];

        $this->assertSame('1234567       ', $this->field($d3, 3, 14), 'the long ID field, left-justified');
        $this->assertSame('X', $this->field($d3, 32, 1));
        $this->assertSame(str_repeat('F', 13), $this->field($d3, 34, 13));
    }

    public function testAnAgeGroupsLetterFollowsItsNumber(): void
    {
        $d0 = $this->lines()[6];

        $this->assertSame('  3B', $this->field($d0, 73, 4), 'event 3B: the age group B of event 3');
        $this->assertSame('104 ', $this->field((new SdifRecord('D0'))->event(73, 104, null)->toString(), 73, 4));
        $this->assertSame('101U', $this->field((new SdifRecord('D0'))->event(73, 101, 'u')->toString(), 73, 4));
        $this->assertSame('1001', $this->field((new SdifRecord('D0'))->event(73, 1001, 'A')->toString(), 73, 4), 'four digits leave no room');
    }

    public function testTheTeamCodeIsTheClubsAfterABlankRegion(): void
    {
        [, , $c1, $c2] = $this->lines();

        $this->assertSame('  CBAC', $this->field($c1, 12, 6), 'as Team Manager writes a club code for REMS');
        $this->assertSame('  CBAC', $this->field($c2, 12, 6));
        $this->assertSame('  ABC ', $this->field((new SdifRecord('C1'))->team(12, 'abc')->toString(), 12, 6));
        $this->assertSame('PECBAC', $this->field((new SdifRecord('C1'))->team(12, 'PECBAC')->toString(), 12, 6), 'a code with its region stays as it is');
    }

    public function testNoTimeIsBlankAndSoIsItsCourse(): void
    {
        $d0 = $this->lines()[7];

        $this->assertSame('        ', $this->field($d0, 89, 8));
        $this->assertSame(' ', $this->field($d0, 97, 1));
    }

    public function testARelayAndItsSwimmersInOrder(): void
    {
        [$e0, $first, $second] = array_slice($this->lines(), 9, 3);

        $this->assertSame('A', $this->field($e0, 12, 1));
        $this->assertSame('  CBAC', $this->field($e0, 13, 6));
        $this->assertSame('  CBAC', $this->field($first, 16, 6));
        $this->assertSame('1234567     ', $this->field($first, 51, 12));
        $this->assertSame('1234567       ', $this->field($first, 93, 14));
        $this->assertSame(' 2', $this->field($e0, 19, 2));
        $this->assertSame(' 200', $this->field($e0, 22, 4));
        $this->assertSame('6', $this->field($e0, 26, 1));
        $this->assertSame(' 19 ', $this->field($e0, 27, 4), 'as the accepted file wrote event 19');
        $this->assertSame(' 92', $this->field($e0, 35, 3), 'the ages of the team added up');
        $this->assertSame('    58.10', ' ' . $this->field($e0, 46, 8));

        $this->assertSame('1', $this->field($first, 77, 1));
        $this->assertSame('1', $this->field($first, 79, 1));
        $this->assertSame('Vasquez, Hélène', trim($this->field($first, 23, 28)));
        $this->assertSame('2', $this->field($second, 79, 1));
        $this->assertSame('Arsenault, Paul', trim($this->field($second, 23, 28)));
    }

    public function testTheTerminatorCountsWhatCameBefore(): void
    {
        $z0 = $this->lines()[12];

        $this->assertSame('     3', $this->field($z0, 58, 6), 'D0 records; the D3s are not counted, as Team Manager does not');
        $this->assertSame('     2', $this->field($z0, 64, 6), 'swimmers');
        $this->assertSame('    1', $this->field($z0, 70, 5), 'E records');
        $this->assertSame('     2', $this->field($z0, 75, 6), 'F records');
    }

    public function testAgeCodes(): void
    {
        $this->assertSame('UNOV', Sd3EntryFile::ageCode(null, null));
        $this->assertSame('UNOV', Sd3EntryFile::ageCode(0, 109), 'a Masters open event, as a meet events file writes it');
        $this->assertSame('2529', Sd3EntryFile::ageCode(25, 29));
        $this->assertSame('0810', Sd3EntryFile::ageCode(8, 10));
        $this->assertSame('UN12', Sd3EntryFile::ageCode(null, 12));
    }

    private function file(): string
    {
        $birthA = new Date('1980-03-15');
        $birthB = new Date('1980-06-01');
        $day = new Date('2026-11-07');

        return Sd3EntryFile::build(
            ['name' => 'CBAC Masters Invitational', 'city' => '', 'province' => 'PE', 'start' => $day, 'end' => $day, 'course' => 'S'],
            ['code' => 'CBAC', 'name' => 'Example Masters Club', 'short' => 'Example Masters'],
            [
                'a' => ['last' => 'Vasquez', 'first' => 'Hélène', 'id' => '1234567', 'birth' => $birthA, 'sex' => 'F', 'age' => 46],
                'b' => ['last' => 'Arsenault', 'first' => 'Paul', 'id' => '7654321', 'birth' => $birthB, 'sex' => 'M', 'age' => 46],
            ],
            [
                ['swimmer' => 'a', 'number' => 1, 'sex' => 'X', 'distance' => 200, 'stroke' => 1, 'ageMin' => 0, 'ageMax' => 109, 'date' => $day, 'seed' => 16530],
                ['swimmer' => 'a', 'number' => 3, 'eventLetter' => 'B', 'sex' => 'F', 'distance' => 50, 'stroke' => 3, 'ageMin' => 45, 'ageMax' => 49, 'date' => $day, 'seed' => 4012],
                ['swimmer' => 'b', 'number' => 4, 'sex' => 'X', 'distance' => 100, 'stroke' => 2, 'ageMin' => null, 'ageMax' => null, 'date' => $day, 'seed' => null],
            ],
            [
                ['letter' => 'A', 'number' => 19, 'sex' => 'X', 'distance' => 200, 'stroke' => 6, 'ageMin' => null, 'ageMax' => null, 'date' => $day, 'seed' => 5810, 'legs' => ['a', 'b']],
            ],
            ['name' => 'Club Admin', 'phone' => '555-0100', 'software' => 'Open Swim Club', 'version' => '1.12.0'],
            new Date('2026-10-22'),
        );
    }

    /** @return list<string> Each record, decoded back to characters. */
    private function lines(): array
    {
        $text = (string)mb_convert_encoding($this->file(), 'UTF-8', 'Windows-1252');

        return array_map(
            fn(string $l): string => (string)mb_convert_encoding($l, 'Windows-1252', 'UTF-8'),
            explode("\r\n", rtrim($text, "\r\n")),
        );
    }

    /** A field by the standard's 1-based start and length, as characters. */
    private function field(string $line, int $start, int $length): string
    {
        return (string)mb_convert_encoding(substr($line, $start - 1, $length), 'UTF-8', 'Windows-1252');
    }
}
