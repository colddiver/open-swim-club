<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\PracticeAccess;
use App\Test\TestCase\AppTestCase;
use Cake\ORM\Entity;
use DateTimeImmutable;
use DateTimeZone;

/**
 * A practice that runs past midnight.
 *
 * A row holds a date and two wall-clock times, so a session from 21:00 to 00:30 stores an end time
 * *earlier* than its start. Read literally that is a twenty-three-hour practice that finished this
 * morning, and it fell out of both the attendance panel and the stopwatch -- the very case
 * OngoingPractice reaches back to yesterday's date to catch.
 *
 * The clock is supplied here rather than read, so this holds at any hour. It was a real
 * time-of-day failure: the suite passed all day and broke at ten to eleven at night, when a test
 * building a practice seventy minutes out first crossed midnight.
 */
class PracticeAccessMidnightTest extends AppTestCase
{
    private const ZONE = 'America/Halifax';

    public function testTheStopwatchIsOpenAfterMidnightForAPracticeThatStartedBeforeIt(): void
    {
        $access = $this->access('2026-09-14', '21:00:00', '00:30:00', '2026-09-15 00:10:00');

        $this->assertTrue($access->canUseStopwatch(), 'the swimmers are still in the pool');
        $this->assertSame('2026-09-15 00:30:00', $access->end()?->format('Y-m-d H:i:s'));
    }

    public function testItIsStillOpenInTheLastMinutesBeforeMidnight(): void
    {
        $access = $this->access('2026-09-14', '21:00:00', '00:30:00', '2026-09-14 23:50:00');

        $this->assertTrue($access->canUseStopwatch());
    }

    public function testItClosesAfterTheBufferHasRunOut(): void
    {
        $access = $this->access('2026-09-14', '21:00:00', '00:30:00', '2026-09-15 00:40:00');

        $this->assertFalse($access->canUseStopwatch(), 'thirty-five minutes past the end is past the buffer');
    }

    /**
     * An ordinary practice is untouched: the roll-over applies only when the clock went round.
     */
    public function testAPracticeWithinOneDayKeepsItsOwnDate(): void
    {
        $access = $this->access('2026-09-14', '18:00:00', '19:00:00', '2026-09-14 18:30:00');

        $this->assertSame('2026-09-14 19:00:00', $access->end()?->format('Y-m-d H:i:s'));
        $this->assertTrue($access->canUseStopwatch());
    }

    private function access(string $date, string $start, string $end, string $now): PracticeAccess
    {
        $zone = new DateTimeZone(self::ZONE);

        return new PracticeAccess(
            new Entity([
                'date' => new DateTimeImmutable($date, $zone),
                'start_time' => new DateTimeImmutable($start, $zone),
                'end_time' => new DateTimeImmutable($end, $zone),
                'is_cancelled' => false,
            ]),
            $zone,
            true,
            true,
            new DateTimeImmutable($now, $zone),
        );
    }
}
