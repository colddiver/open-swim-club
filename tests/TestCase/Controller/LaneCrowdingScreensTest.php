<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\Date;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Where lane crowding is shown: the season manager's practices tab for the executive, the
 * practice page's pool for the coach, and the pool's own form where its usual number is kept.
 *
 * The counting itself is pinned in LaneCrowdingTest; these pin that each screen says it, and that
 * a practice nobody has given a number to is shown as unknown rather than as fine.
 */
class LaneCrowdingScreensTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9471;
    private const PLACE = 9471;
    private const CROWDED = 9471;
    private const FINE = 9472;
    private const ADMIN = '9b471000-0000-4000-8000-000000000001';
    private const USER_PREFIX = '9b471000-0000-4000-8000-0000000000';
    private const MEMBERSHIP_PREFIX = '9b471000-0000-4000-8000-0000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $today = Date::now();

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('places', [
            'id' => self::PLACE, 'lanes' => 6,
            'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0,
        ]);
        $conn->insert('content_translations', [
            'locale' => 'en', 'model' => 'Places', 'foreign_key' => self::PLACE,
            'field' => 'name', 'content' => 'Crowding Test Pool',
        ]);
        $conn->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => $today->subDays(60)->format('Y-m-d'),
            'end_date' => $today->addDays(60)->format('Y-m-d'),
        ]);
        $conn->insert('users', ['is_superuser' => 1] + $this->user(self::ADMIN, 'crowd-admin'));
        for ($n = 10; $n <= 17; $n++) {
            $conn->insert('users', $this->user(self::USER_PREFIX . $n, 'crowd-' . $n));
            $conn->insert('season_memberships', [
                'id' => self::MEMBERSHIP_PREFIX . $n, 'user_id' => self::USER_PREFIX . $n,
                'season_id' => self::SEASON, 'total_cost' => 100.00, 'is_cancelled' => 0, 'is_paid' => 1,
            ]);
        }

        foreach ([self::CROWDED => 14, self::FINE => 7] as $id => $daysAgo) {
            $conn->insert('season_practices', [
                'id' => $id, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
                'date' => $today->subDays($daysAgo)->format('Y-m-d'),
                'start_time' => '19:00:00', 'end_time' => '20:30:00',
                'lanes' => '[1,2,3,4,5,6]', 'lane_capacity' => 6,
                'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
            ]);
        }
        // Seven in lane 5 a fortnight ago; three in lane 5 last week.
        foreach (range(10, 16) as $n) {
            $this->attend(self::CROWDED, $n, 5);
        }
        foreach (range(10, 12) as $n) {
            $this->attend(self::FINE, $n, 5);
        }

        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheSeasonManagerFlagsTheCrowdedPracticeAndSumsTheSlot(): void
    {
        $this->get('/admin/season/season-manager/practices/' . self::SEASON);

        $this->assertResponseOk();
        // On the practice's own row, readable without hovering.
        $this->assertResponseContains('badge bg-danger');
        $this->assertResponseContains('Lane 5: 7/6');
        // The week that was fine keeps the ordinary badge.
        $this->assertResponseContains('badge bg-secondary" title="Lane 5: 3"');
        // The season summary: one crowded week out of two, lane 5 the culprit, 6 a lane.
        $this->assertResponseContains('Lane crowding');
        $this->assertResponseContains('1 of 2');
        $this->assertResponseContains('Lane 5 × 1');
        $this->assertResponseContains('6 per lane');
        $this->assertResponseNotContains('Not set');
    }

    #[WithoutErrorHandler]
    public function testALargerNumberForTheSlotFlagsNothing(): void
    {
        // A long-course pool, say: eight to a lane.
        $this->setCapacity(practice: 8);

        $this->get('/admin/season/season-manager/practices/' . self::SEASON);

        $this->assertResponseOk();
        $this->assertResponseNotContains('badge bg-danger');
        $this->assertResponseContains('8 per lane');
    }

    #[WithoutErrorHandler]
    public function testAPracticeWithoutANumberTakesItsPools(): void
    {
        $this->setCapacity(practice: null, pool: 6);

        $this->get('/admin/season/season-manager/practices/' . self::SEASON);

        $this->assertResponseOk();
        $this->assertResponseContains('Lane 5: 7/6');
        $this->assertResponseContains('6 per lane');
    }

    #[WithoutErrorHandler]
    public function testWithNoNumberAnywhereNothingIsFlaggedAndTheSummarySaysSo(): void
    {
        $this->setCapacity(practice: null, pool: null);

        $this->get('/admin/season/season-manager/practices/' . self::SEASON);

        $this->assertResponseOk();
        // Counted, but not judged against a number nobody set.
        $this->assertResponseNotContains('badge bg-danger');
        $this->assertResponseContains('badge bg-secondary" title="Lane 5: 7"');
        // And not passed off as an uncrowded slot.
        $this->assertResponseContains('Not set');
        $this->assertResponseContains('so their lanes are counted but not checked');
    }

    #[WithoutErrorHandler]
    public function testThePracticePageGivesThePoolItsLaneCapacity(): void
    {
        $this->setCapacity(practice: 5);
        $this->get('/season-practices/view/' . self::CROWDED);
        $this->assertResponseOk();
        $this->assertResponseContains('const LANE_CAPACITY = 5;');

        $this->setCapacity(practice: null, pool: null);
        $this->get('/season-practices/view/' . self::CROWDED);
        $this->assertResponseOk();
        $this->assertResponseContains('const LANE_CAPACITY = null;');
    }

    #[WithoutErrorHandler]
    public function testThePoolKeepsItsUsualNumber(): void
    {
        $this->enableCsrfToken();
        $this->enableSecurityToken();

        $this->get('/admin/places/edit/' . self::PLACE);
        $this->assertResponseOk();
        $this->assertResponseContains('name="lane_capacity"');

        $this->post('/admin/places/edit/' . self::PLACE, [
            'lanes' => 6, 'lane_capacity' => 9,
            '_translations' => ['en' => ['name' => 'Crowding Test Pool']],
        ]);
        $this->assertSame(9, TableRegistry::getTableLocator()->get('Places')->get(self::PLACE)->lane_capacity);
    }

    private function setCapacity(?int $practice, ?int $pool = null): void
    {
        $conn = ConnectionManager::get('test');
        $conn->update('season_practices', ['lane_capacity' => $practice], ['season_id' => self::SEASON]);
        $conn->update('places', ['lane_capacity' => $pool], ['id' => self::PLACE]);
    }

    /** @return array<string, mixed> */
    private function user(string $id, string $username): array
    {
        return [
            'id' => $id, 'username' => $username, 'email' => $username . '@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Crowd', 'last_name' => $username,
            'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ];
    }

    private function attend(int $practiceId, int $n, ?int $lane): void
    {
        ConnectionManager::get('test')->insert('season_practices_season_memberships', [
            'season_practice_id' => $practiceId,
            'season_membership_id' => self::MEMBERSHIP_PREFIX . $n,
            'lane' => $lane,
        ]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $practices = self::CROWDED . ',' . self::FINE;
        $conn->execute("DELETE FROM season_practices_season_memberships WHERE season_practice_id IN ($practices)");
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id LIKE '9b471000-0000-4000-8000-%'");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute("DELETE FROM content_translations WHERE model = 'Places' AND foreign_key = " . self::PLACE);
        $conn->execute('DELETE FROM places_swim_courses WHERE place_id = ' . self::PLACE);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
