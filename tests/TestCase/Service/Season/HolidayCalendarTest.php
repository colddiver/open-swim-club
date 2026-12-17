<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Season;

use App\Service\Season\HolidayCalendar;
use App\Test\TestCase\AppTestCase;
use Cake\I18n\Date;

class HolidayCalendarTest extends AppTestCase
{
    public function testNewBrunswick2027(): void
    {
        $this->assertSame([
            '2027-01-01', '2027-02-15', '2027-03-26', '2027-07-01', '2027-08-02', '2027-09-06', '2027-11-11', '2027-12-25',
        ], array_keys(HolidayCalendar::for('CAN', 'NB')->holidays(2027)));
    }

    public function testOntarioAndQuebecKeepTheirOwnDays(): void
    {
        $ontario = HolidayCalendar::for('CA', 'Ontario')->holidays(2026);
        $this->assertSame('Victoria Day', $ontario['2026-05-18']);
        $this->assertSame('Thanksgiving', $ontario['2026-10-12']);
        $this->assertSame('Boxing Day', $ontario['2026-12-26']);
        $this->assertSame('Good Friday', $ontario['2026-04-03'], 'Easter 2026 is April 5');

        $quebec = HolidayCalendar::for('', 'Québec')->holidays(2026);
        $this->assertSame('National Patriots’ Day', $quebec['2026-05-18']);
        $this->assertArrayHasKey('2026-06-24', $quebec);
        $this->assertArrayNotHasKey('2026-12-26', $quebec);
    }

    /** Labour Standards Act (RSNL 1990, c. L-2), s. 14(1)(b.1). */
    public function testNewfoundlandAndLabradorKeepsRemembranceDay(): void
    {
        $this->assertArrayHasKey('2027-11-11', HolidayCalendar::for('CA', 'NL')?->holidays(2027) ?? []);
    }

    public function testVictoriaDayIsTheMondayBeforeMay25(): void
    {
        // May 24 is itself a Monday in 2027, and May 25 is one in 2026.
        $this->assertArrayHasKey('2027-05-24', HolidayCalendar::for('CAN', 'AB')->holidays(2027));
        $this->assertArrayHasKey('2026-05-18', HolidayCalendar::for('CAN', 'AB')->holidays(2026));
    }

    public function testBetweenCrossesTheYear(): void
    {
        $found = HolidayCalendar::for('CAN', 'Nouveau-Brunswick')->between(new Date('2026-12-01'), new Date('2027-02-28'));

        $this->assertSame(['2026-12-25', '2027-01-01', '2027-02-15'], array_column($found, 'date'));
    }

    public function testNoCalendarOutsideCanadaOrForAnUnknownProvince(): void
    {
        $this->assertNull(HolidayCalendar::for('USA', 'NY'));
        $this->assertNull(HolidayCalendar::for('CAN', ''));
        $this->assertNull(HolidayCalendar::for('CAN', 'Atlantis'));
    }
}
