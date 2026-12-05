<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin\Season;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The attendance column on the season manager's practices tab.
 *
 * The practice that ran this morning is the one people look up, and it is not "past" by a
 * date comparison. Reported as FB-0016: a coach entered attendance for the 13th, and the
 * screen showed an empty cell on the 13th because the column only rendered for dates
 * strictly before today.
 */
class PracticeAttendanceBadgeTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9501;
    private const ADMIN = '9b501000-0000-4000-8000-000000000001';

    /** @var array<int, string> */
    private const SWIMMERS = [
        1 => '9b501000-0000-4000-8000-000000000011',
        2 => '9b501000-0000-4000-8000-000000000012',
        3 => '9b501000-0000-4000-8000-000000000013',
    ];

    private const YESTERDAY = 9501;
    private const TODAY = 9502;
    private const TOMORROW = 9503;
    private const PLACE = 9501;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $today = Date::now();

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => $today->subDays(30)->format('Y-m-d'),
            'end_date' => $today->addDays(30)->format('Y-m-d'),
        ]);

        // SeasonPractices belongsTo Places with an INNER join: a practice without a place is
        // invisible on this screen, fixture or not.
        $conn->insert('places', [
            'id' => self::PLACE,
            'is_used_for_season_practices' => 1,
            'is_used_for_club_events' => 0,
        ]);

        $conn->insert('users', [
            'id' => self::ADMIN, 'username' => 'badge-admin',
            'email' => 'badge-admin@example.test', 'password' => 'x', 'role' => 'user',
            'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Badge', 'last_name' => 'Admin',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        foreach (self::SWIMMERS as $n => $id) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'badge-swimmer-' . $n,
                'email' => 'badge-swimmer-' . $n . '@example.test', 'password' => 'x',
                'role' => 'user', 'is_superuser' => 0, 'active' => 1,
                'first_name' => 'Swimmer', 'last_name' => 'Number' . $n,
                'date_of_birth' => '2010-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
            $conn->insert('season_memberships', [
                'id' => $this->membershipId($n), 'user_id' => $id, 'season_id' => self::SEASON,
                'total_cost' => 100.00, 'is_cancelled' => 0, 'is_paid' => 1,
            ]);
        }

        // Distinct lane numbers so each practice's badge is identifiable in the HTML.
        $this->practice(self::YESTERDAY, $today->subDays(1), lane: 3, swimmers: [1, 2]);
        $this->practice(self::TODAY, $today, lane: 7, swimmers: [1, 2, 3]);
        $this->practice(self::TOMORROW, $today->addDays(1), lane: 9, swimmers: [1]);

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTodaysPracticeShowsItsAttendance(): void
    {
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);

        $this->assertResponseOk();
        // The practice that ran this morning: three swimmers, all in lane 7.
        $this->assertResponseContains(
            'Lane 7: 3',
            'A practice dated today has nearly always already run by the time anyone opens this '
            . 'screen, so its attendance must show rather than read as an empty cell.',
        );
        $this->assertResponseContains('Lane 3: 2', 'Yesterday\'s practice still shows its count.');
    }

    #[WithoutErrorHandler]
    public function testAnUpcomingPracticeIsNotCountedAsAttended(): void
    {
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);

        $this->assertResponseOk();
        // Tomorrow's practice carries a pre-assigned lane, but nobody has swum it yet: showing a
        // count there would read as a turnout rather than a plan. The column stays empty for
        // dates still to come -- not even the muted "0", which means "nobody turned up".
        $this->assertResponseNotContains('Lane 9');
        $this->assertSame(
            2,
            substr_count((string)$this->_response->getBody(), 'badge bg-secondary" title="Lane'),
            'Exactly the two practices that have happened carry an attendance badge.',
        );
    }

    private function membershipId(int $n): string
    {
        return '9b501000-0000-4000-8000-0000000000a' . $n;
    }

    /**
     * @param list<int> $swimmers
     */
    private function practice(int $id, Date $date, int $lane, array $swimmers): void
    {
        $conn = ConnectionManager::get('test');
        $conn->insert('season_practices', [
            'id' => $id, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
            'date' => $date->format('Y-m-d'),
            'start_time' => '07:10:00', 'end_time' => '08:10:00',
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
        foreach ($swimmers as $n) {
            $conn->insert('season_practices_season_memberships', [
                'season_practice_id' => $id,
                'season_membership_id' => $this->membershipId($n),
                'lane' => $lane,
            ]);
        }
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $ids = "'" . implode("','", array_merge([self::ADMIN], array_values(self::SWIMMERS))) . "'";
        $conn->execute('DELETE FROM season_practices_season_memberships WHERE season_practice_id IN ('
            . implode(',', [self::YESTERDAY, self::TODAY, self::TOMORROW]) . ')');
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id IN ($ids)");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
