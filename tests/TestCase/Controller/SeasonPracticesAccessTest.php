<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Practices are for members.
 *
 * The roster JSON used to answer anyone: every member at every practice, with a lane and a link
 * to their photograph -- a named person's weekly whereabouts, minors included. The page hid the
 * panel from a browser and from nobody else. Both the static rule and the controller now refuse,
 * and this pins both, because the two have drifted apart before (2026-09-12) in the other
 * direction.
 */
class SeasonPracticesAccessTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9911;
    private const PLACE = 9911;
    private const PRACTICE = 9911;
    private const MEMBER = '9b911000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('places', [
            'id' => self::PLACE, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0,
        ]);
        $conn->insert('seasons', [
            'id' => self::SEASON, 'start_date' => '2026-09-01', 'end_date' => '2026-12-15',
        ]);
        $conn->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
            'date' => '2026-09-10', 'start_time' => '07:10:00', 'end_time' => '08:10:00',
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'member-access', 'email' => 'member-access@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Ordinary', 'last_name' => 'Member',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheRosterIsNotForAnonymousVisitors(): void
    {
        // The static rule answers first, with the sign-in redirect; the controller's own 401
        // sits behind it for the day the rule drifts again. Either way, no names leave.
        $this->get('/season-practices/attendance-data/' . self::PRACTICE);
        $this->assertRedirectContains('/login');
        $this->assertResponseNotContains('first_name');

        $this->get('/season-practices/practice-times-data/' . self::PRACTICE);
        $this->assertRedirectContains('/login');
    }

    #[WithoutErrorHandler]
    public function testThePracticePagesAskAnonymousVisitorsToSignIn(): void
    {
        $this->get('/season-practices/view/' . self::PRACTICE);
        $this->assertRedirectContains('/login');

        $this->get('/season-practices');
        $this->assertRedirectContains('/login');
    }

    #[WithoutErrorHandler]
    public function testAMemberGetsEverything(): void
    {
        ConnectionManager::get('test')->insert('season_memberships', [
            'id' => self::MEMBER, 'user_id' => self::MEMBER, 'season_id' => self::SEASON,
            'is_complete' => 1, 'is_cancelled' => 0, 'created' => '2026-01-01 00:00:00',
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)]);

        $this->get('/season-practices/attendance-data/' . self::PRACTICE);
        $this->assertResponseOk();
        $this->assertContentType('application/json');

        $this->get('/season-practices/view/' . self::PRACTICE);
        $this->assertResponseOk();
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM season_memberships WHERE season_id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id = '" . self::MEMBER . "'");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
