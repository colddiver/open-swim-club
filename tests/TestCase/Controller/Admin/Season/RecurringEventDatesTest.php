<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Controller\Admin\Season\SeasonsController;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use Cake\I18n\I18n;
use Cake\ORM\TableRegistry;
use DateTime;
use ReflectionMethod;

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
        $this->assertSame(2, $this->eventsFor(['recurrence_mode' => 'practice', 'prac_occurrence' => 'first', 'prac_period' => 'month'], locale: 'fr'));
    }

    /** The older form of the same rule grouped by the first seven characters: 2/19/26 and 2/26/26 differ. */
    public function testTheLegacyMonthlyRuleGroupsByMonth(): void
    {
        $this->assertSame(2, $this->eventsFor(['recurrence_type' => 'after_first_practice_of_month']));
    }

    /** A from-date compared as text with 2/26/26 dropped every practice. */
    public function testEveryPracticeFromADate(): void
    {
        $this->assertSame(2, $this->eventsFor(['recurrence_type' => 'after_every_practice'], new DateTime('2026-02-20')));
    }

    /** @param array<string, mixed> $template */
    private function eventsFor(array $template, ?DateTime $from = null, string $locale = 'en'): int
    {
        $locator = TableRegistry::getTableLocator();
        $method = new ReflectionMethod(SeasonsController::class, '_createRecurringEvents');
        // After the controller, which sets the locale from the session.
        $controller = new SeasonsController(new ServerRequest());
        I18n::setLocale($locale);

        return $method->invoke(
            $controller,
            $locator->get('ClubEvents'),
            $locator->get('SeasonPractices'),
            $template + ['event_type_id' => 1],
            $locator->get('Seasons')->get(self::SEASON),
            null,
            $from,
            true,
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
