<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Swim;

use App\Service\Swim\MsoService;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use DateTimeImmutable;
use RuntimeException;

/**
 * What is read off the service's pages, and which answers are kept. Nothing here leaves the machine.
 */
class MsoServiceTest extends AppTestCase
{
    private string $zone;

    protected function setUp(): void
    {
        parent::setUp();
        $this->zone = date_default_timezone_get();
        Cache::clear('swim_short');
        Cache::clear('swim_long');
    }

    protected function tearDown(): void
    {
        date_default_timezone_set($this->zone);
        Cache::clear('swim_short');
        Cache::clear('swim_long');
        parent::tearDown();
    }

    /** "Not found" and "too many requests" were kept as the meet's results, for a year. */
    public function testOnlyAPageIsKept(): void
    {
        $service = $this->service([[404, 'Not found'], [200, $this->clubPage('1:02.34', '')]]);
        $held = new DateTimeImmutable('-1 year');

        try {
            $service->fetchClubMeetResults('9', '7', $held);
            $this->fail('a 404 is not results');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('404', $e->getMessage());
        }
        $this->assertCount(1, $service->fetchClubMeetResults('9', '7', $held)->entries);
    }

    public function testBeingToldToWaitIsTriedAgain(): void
    {
        $service = $this->service([[429, 'Slow down'], [200, $this->clubPage('1:02.34', '')]]);

        $this->assertCount(1, $service->fetchClubMeetResults('9', '7')->entries);
    }

    /** Read on the Saturday, the Sunday's results never came. */
    public function testAMeetJustSwumIsReadAgain(): void
    {
        $pages = [[200, $this->clubPage('1:02.34', '')], [200, $this->clubPage('1:01.00', '')]];
        $service = $this->service($pages);
        $service->fetchClubMeetResults('9', '7', new DateTimeImmutable('-1 day'));
        Cache::clear('swim_short');
        $this->assertSame(6100, $service->fetchClubMeetResults('9', '7', new DateTimeImmutable('-1 day'))->entries[0]->time);

        Cache::clear('swim_long');
        $service = $this->service($pages);
        $service->fetchClubMeetResults('9', '7', new DateTimeImmutable('-1 month'));
        Cache::clear('swim_short');
        $this->assertSame(6234, $service->fetchClubMeetResults('9', '7', new DateTimeImmutable('-1 month'))->entries[0]->time);
    }

    /** Results posted late: an empty page is not the end of it, whatever the meet's date. */
    public function testAPageWithNoResultsIsNotKeptForAYear(): void
    {
        $service = $this->service([[200, '<table></table>'], [200, $this->clubPage('1:02.34', '')]]);
        $old = new DateTimeImmutable('-1 month');
        $service->fetchClubMeetResults('9', '7', $old);
        Cache::clear('swim_short');

        $this->assertCount(1, $service->fetchClubMeetResults('9', '7', $old)->entries);
    }

    public function testAMeetsDayHasNoHour(): void
    {
        $meets = $this->service([[200, $this->meetList('Nov  2, 2019')]])->fetchMeets('111');

        $this->assertSame('2019-11-02 00:00:00', $meets[0]->startDate?->format('Y-m-d H:i:s'));
    }

    /** East of Greenwich a date read the long way round came out as the day before. */
    public function testADateInWordsIsThatDayInTheClubsZone(): void
    {
        date_default_timezone_set('Asia/Tokyo');

        $meets = $this->service([[200, $this->meetList('2 November 2019')]])->fetchMeets('111');

        $this->assertSame('2019-11-02 00:00:00', $meets[0]->startDate?->format('Y-m-d H:i:s'));
    }

    public function testDidNotStartIsNotASwim(): void
    {
        $entry = $this->service([[200, $this->clubPage('DNS', '')]])->fetchClubMeetResults('9', '7')->entries[0];

        $this->assertSame([null, 'DNS'], [$entry->time, $entry->invalidReasonCode]);
    }

    /** The swimmer's own page shows a disqualified swim's time, and says so in the last column. */
    public function testADisqualificationInItsOwnColumnIsRead(): void
    {
        $row = '<tr style="background:ivory"><th>Place</th><th>Swimmer</th><th>Club</th><th>Finals</th><th>Status</th></tr>'
            . '<tr><td colspan="2"><b>Finals - W 41-43 100 Free (SC)</b></td><td></td></tr>'
            . '<tr class="row"><td></td><td><input name="SwimmerID" value="111"></td><td>RAC</td><td>1:02.34</td><td>DQ</td></tr>';

        $entry = $this->service([[200, '<table class="shadow">' . $row . '</table>']])->fetchMeet('111', '7')->entries[0];

        $this->assertSame('DQ', $entry->invalidReasonCode);
    }

    /**
     * @param list<array{0: int, 1: string}> $answers
     */
    private function service(array $answers): MsoService
    {
        return new class ($answers) extends MsoService {
            /**
             * @param list<array{0: int, 1: string}> $answers
             */
            public function __construct(private array $answers)
            {
            }

            /**
             * @return array{0: int, 1: string, 2: string}
             */
            protected function request(string $url): array
            {
                return [...(array_shift($this->answers) ?? [500, 'asked once too often']), ''];
            }
        };
    }

    private function clubPage(string $time, string $status): string
    {
        return "<table><tr><td>Importer, Wren</td><td>W 41-43 100 Free</td><td>$time</td><td>1</td><td>$status</td></tr></table>";
    }

    private function meetList(string $date): string
    {
        return '<table class="shadow"><tr><th>Club</th></tr><tr><td>RAC</td>'
            . '<td><input name="MeetID" value="7"><span><i>Harbour Classic</i></span></td>'
            . "<td>$date</td></tr></table>";
    }
}
