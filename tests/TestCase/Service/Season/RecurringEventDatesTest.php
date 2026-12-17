<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service\Season;

use App\Service\Season\SeasonEvents;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\I18n;
use Cake\ORM\TableRegistry;

/**
 * Club events that recur with the season's practices, worked out from the practices' dates.
 *
 * FB-0047's follow-up: the dates were cast to text, and a Date as text follows the locale — 2/26/26
 * in English, 26/02/2026 in French — where the code expected 2026-02-26. In French nothing parsed
 * it; in English it parsed, but grouping by month and comparing with a from-date went wrong.
 */
class RecurringEventDatesTest extends AppTestCase
{
    private const SEASON = 9947;
    private const PLACE = 9947;
    /** Two practices in February, one in March. */
    private const PRACTICES = [9947 => '2026-02-19', 9948 => '2026-02-26', 9949 => '2026-03-05'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('places', ['id' => self::PLACE, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0, 'pool_length' => 25]);
        $conn->insert('seasons', ['id' => self::SEASON, 'start_date' => '2026-02-01', 'end_date' => '2026-03-31']);
        foreach (self::PRACTICES as $id => $date) {
            $conn->insert('season_practices', [
                'id' => $id, 'season_id' => self::SEASON, 'place_id' => self::PLACE, 'date' => $date,
                'start_time' => '07:00:00', 'end_time' => '08:00:00', 'lanes' => '[1]',
                'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
            ]);
        }
    }

    protected function tearDown(): void
    {
        I18n::setLocale('en');
        $this->wipe();
        parent::tearDown();
    }

    /** In French the first practice of each month: two months, two events — and no exception. */
    public function testFirstPracticeOfEachMonthInFrench(): void
    {
        $this->assertSame(
            ['2026-02-19', '2026-03-05'],
            $this->dates(['recurrence_mode' => 'practice', 'prac_occurrence' => 'first', 'prac_period' => 'month'], locale: 'fr'),
        );
    }

    /** A from-date compared as text with 2/26/26 dropped every practice. */
    public function testEveryPracticeFromADate(): void
    {
        $this->assertSame(
            ['2026-02-26', '2026-03-05'],
            $this->dates(['recurrence_mode' => 'practice', 'prac_occurrence' => 'all'], '2026-02-20'),
        );
    }

    public function testDaysBeforeTheLastPracticeOfEachMonth(): void
    {
        $rule = [
            'recurrence_mode' => 'practice', 'prac_occurrence' => 'last', 'prac_period' => 'month',
            'prac_before_after' => 'before', 'prac_offset' => '2',
        ];

        $this->assertSame(['2026-02-24', '2026-03-03'], $this->dates($rule));
    }

    /** The season runs from Sunday 1 February to Tuesday 31 March. */
    public function testEverySoOften(): void
    {
        $rule = ['recurrence_mode' => 'standard', 'std_days' => ['1']];

        $this->assertSame(
            ['2026-02-09', '2026-02-23', '2026-03-09', '2026-03-23'],
            $this->dates($rule + ['std_frequency' => 'weekly', 'std_interval' => '2']),
        );
        $this->assertSame(
            ['2026-02-02', '2026-02-09', '2026-02-16', '2026-02-23'],
            $this->dates($rule + ['std_frequency' => 'monthly', 'std_interval' => '2']),
        );
        $this->assertSame(
            ['2026-02-01', '2026-03-03'],
            $this->dates(['recurrence_mode' => 'standard', 'std_frequency' => 'daily', 'std_interval' => '30']),
        );
        $this->assertCount(9, $this->dates($rule + ['std_frequency' => 'yearly', 'std_interval' => '1']));
    }

    /**
     * @param array<string, mixed> $rule
     * @return list<string>
     */
    private function dates(array $rule, ?string $from = null, string $locale = 'en'): array
    {
        I18n::setLocale($locale);

        return (new SeasonEvents())->dates(
            $rule,
            TableRegistry::getTableLocator()->get('Seasons')->get(self::SEASON),
            $from,
        );
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM season_practices WHERE id IN (' . implode(',', array_keys(self::PRACTICES)) . ')');
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
    }
}
