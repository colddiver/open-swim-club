<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Email;

use App\Service\Email\CampaignDates;
use App\Test\TestCase\AppTestCase;
use Cake\I18n\Date;

/**
 * The dates a group email names, read by code in English and French.
 *
 * The reference club's holiday gathering went out the day before ("tomorrow!"), with the date
 * spelled out in both languages, and no event behind it. These are the dates the send screen
 * checks against the calendar.
 */
class CampaignDatesTest extends AppTestCase
{
    private const SENT = '2026-12-12';

    public function testTheHolidayGatheringIsOneDateInBothLanguages(): void
    {
        $found = CampaignDates::find([
            '<p>Hi swimmers! Our annual holiday gathering is tomorrow!</p><p>📅 Sunday, December 13</p>'
            . '<p>📍 Riverside Park Lodge</p><p>🕑 2:00 to 5:00 pm</p><p>Bring a $15–$20 gift.</p>'
            . '<p>A 50% rebate on your Winter/Spring 2027 membership!</p>',
            '<p>📅 Dimanche 13 décembre</p><p>🕑 De 14 h à 17 h</p>',
        ], new Date(self::SENT));

        $this->assertCount(1, $found);
        $this->assertSame('2026-12-13', $found[0]['date']->format('Y-m-d'));
        $this->assertSame(['Sunday, December 13', 'Dimanche 13 décembre'], $found[0]['quotes']);
        $this->assertNull($found[0]['weekdayMismatch']);
    }

    public function testAWeekdayThatDisagreesWithTheDateIsReported(): void
    {
        $found = CampaignDates::find(['Join us Sunday, December 14!'], new Date(self::SENT));

        $this->assertSame('2026-12-14', $found[0]['date']->format('Y-m-d'));
        $this->assertSame(7, $found[0]['weekdayMismatch'], 'December 14, 2026 is a Monday, not a Sunday');
    }

    public function testADateWithoutAYearIsTheNextOne(): void
    {
        $found = CampaignDates::find(['Registration opens January 5th and closes on le 1er février.'], new Date(self::SENT));

        $this->assertSame(['2027-01-05', '2027-02-01'], $this->days($found));
    }

    public function testTheCommonWritingsAreRead(): void
    {
        $found = CampaignDates::find([
            'Dec. 20, 2026 · the 22nd of December · 23 December 2026 · mardi 29 déc. · 2026-12-30 · le 31 decembre',
        ], new Date(self::SENT));

        $this->assertSame(['2026-12-20', '2026-12-22', '2026-12-23', '2026-12-29', '2026-12-30', '2026-12-31'], $this->days($found));
    }

    public function testPastDatesImpossibleDatesAndOtherNumbersAreLeftAlone(): void
    {
        $found = CampaignDates::find([
            'Thanks for coming on December 6! The 2026-11-30 deadline has passed. February 30 is not a day.'
            . ' Summer 12, Mayday 5, 25 m pool, 8 lanes, 2:00 pm, $20, {{period.events}} on December 6.',
        ], new Date(self::SENT));

        $this->assertSame([], $found);
    }

    public function testTokensAndMarkupAreNotRead(): void
    {
        $this->assertSame(
            "Hello \nSunday, December 13\n",
            CampaignDates::plain('Hello {{user.first_name}}<br><strong>Sunday,&nbsp;December&nbsp;13</strong></p>'),
        );
    }

    /**
     * @param list<array{date: \Cake\I18n\Date}> $found
     * @return list<string>
     */
    private function days(array $found): array
    {
        return array_map(fn(array $f): string => $f['date']->format('Y-m-d'), $found);
    }
}
