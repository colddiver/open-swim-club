<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Ai\Task;

use App\Service\Ai\Task\ClosureNoticeExtraction;
use App\Test\TestCase\AppTestCase;
use Cake\I18n\Date;

class ClosureNoticeExtractionTest extends AppTestCase
{
    private const NOTICE = <<<'TXT'
Lakeside Aquatic Centre — Holiday hours
The pool is closed December 22 to January 2 for annual maintenance,
and the weekend of March 13-14 for the provincial championships.
Lanes 5 and 6 are closed on Tuesday evenings in February.
TXT;

    public function testClosuresAreHeldToTheirWordsAndToTheSeason(): void
    {
        $checked = ClosureNoticeExtraction::check([
            'closures' => [
                ['from' => '2026-12-22', 'to' => '2027-01-02', 'quote' => 'closed December 22 to January 2'],
                ['from' => '2027-03-13', 'to' => '2027-03-14', 'quote' => 'the weekend of March 13-14'],
                ['from' => '2027-04-02', 'to' => '2027-04-05', 'quote' => 'closed Easter weekend'],
                ['from' => '2027-02-30', 'to' => '2027-02-30', 'quote' => 'closed December 22 to January 2'],
                ['from' => '2027-06-01', 'to' => '2027-06-02', 'quote' => 'closed December 22 to January 2'],
                ['from' => '2027-01-10', 'to' => '2027-01-09', 'quote' => 'closed December 22 to January 2'],
            ],
            'notes' => [
                ['text' => 'Two lanes are closed on Tuesday evenings in February', 'quote' => 'Lanes 5 and 6 are closed on Tuesday evenings in February.'],
                ['text' => 'Invented', 'quote' => 'not in the notice'],
            ],
        ], self::NOTICE, new Date('2027-01-04'), new Date('2027-03-26'));

        $this->assertSame([['from' => '2027-03-13', 'to' => '2027-03-14', 'quote' => 'the weekend of March 13-14']], $checked['closures']);
        $this->assertSame(5, $checked['dropped'], 'before the season, a quote not there, no such date, after the season, ends before it starts');
        $this->assertCount(1, $checked['notes']);
    }

    public function testAClosureRunningPastTheSeasonIsTrimmed(): void
    {
        $checked = ClosureNoticeExtraction::check([
            'closures' => [['from' => '2026-12-22', 'to' => '2027-01-05', 'quote' => 'December 22 to January 2']],
            'notes' => [],
        ], self::NOTICE, new Date('2027-01-04'), new Date('2027-03-26'));

        $this->assertSame([['from' => '2027-01-04', 'to' => '2027-01-05', 'quote' => 'December 22 to January 2']], $checked['closures']);
    }
}
