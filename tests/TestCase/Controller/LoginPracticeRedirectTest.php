<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use DateTimeImmutable;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Signing in while a practice is running lands on the practice.
 *
 * The point of the whole thing is the three taps it saves a coach on a phone at the side of a
 * pool, so what is pinned here is the order of precedence: a link somebody followed still wins,
 * and so does anything the account still owes.
 */
class LoginPracticeRedirectTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SEASON = 9901;
    private const PLACE = 9901;
    private const PRACTICE = 9901;
    private const COACH = '9b901000-0000-4000-8000-000000000001';
    private const PASSWORD = 'practice-redirect-pw';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('places', [
            'id' => self::PLACE,
            'is_used_for_season_practices' => 1,
            'is_used_for_club_events' => 0,
        ]);
        $conn->insert('seasons', [
            'id' => self::SEASON, 'start_date' => '2026-01-01', 'end_date' => '2036-12-31',
        ]);

        /*
         * The row goes in with a hash of its own rather than through newEntity().
         *
         * CakeDC's User entity hashes on assignment using `Users.passwordHasher` from Configure,
         * and the plugin's configuration is not loaded until an Application bootstraps -- which,
         * in an integration test, is during the request, long after setUp(). Assigning a password
         * here reads a null class name and dies inside the vendor.
         */
        $conn->insert('users', [
            'id' => self::COACH,
            'username' => 'coach-redirect',
            'email' => 'coach-redirect@example.test',
            'password' => (new DefaultPasswordHasher())->hash(self::PASSWORD),
            'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Coach', 'last_name' => 'Redirect',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        $conn->insert('club_coaches', ['user_id' => self::COACH, 'season_id' => self::SEASON]);

        $now = new DateTimeImmutable(
            'now',
            $this->getTableLocator()->get('SiteSettings')->timezone(),
        );
        $start = $now->modify('-20 minutes');
        $end = $now->modify('+40 minutes');
        $conn->insert('season_practices', [
            'id' => self::PRACTICE, 'season_id' => self::SEASON, 'place_id' => self::PLACE,
            'date' => $start->format('Y-m-d'),
            'start_time' => $start->format('H:i:s'),
            'end_time' => $end->format('H:i:s'),
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);

        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testSigningInMidPracticeLandsOnThePractice(): void
    {
        $this->post('/login', [
            'username' => 'coach-redirect',
            'password' => self::PASSWORD,
        ]);

        $this->assertRedirectContains('/season-practices/view/' . self::PRACTICE);
    }

    #[WithoutErrorHandler]
    public function testALinkSomebodyFollowedStillWins(): void
    {
        // A page this coach may actually reach: the plugin refuses a `redirect` the user is not
        // authorised for and falls back to its own default, which would make the assertion below
        // pass for the wrong reason.
        $this->post('/login?redirect=%2Fusers%2Fprofile', [
            'username' => 'coach-redirect',
            'password' => self::PASSWORD,
        ]);

        // Being asked to sign in before reaching a page must still deliver that page.
        $this->assertRedirectContains('/users/profile');
        $this->assertRedirectNotContains('/season-practices/view/');
    }

    #[WithoutErrorHandler]
    public function testWithNoPracticeRunningNothingChanges(): void
    {
        ConnectionManager::get('test')
            ->execute('DELETE FROM season_practices WHERE id = ' . self::PRACTICE);

        $this->post('/login', [
            'username' => 'coach-redirect',
            'password' => self::PASSWORD,
        ]);

        $this->assertRedirectNotContains('/season-practices/view/');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute('DELETE FROM season_practices WHERE season_id = ' . self::SEASON);
        $conn->execute('DELETE FROM club_coaches WHERE season_id = ' . self::SEASON);
        $conn->execute("DELETE FROM users WHERE id LIKE '9b901000-%'");
        $conn->execute('DELETE FROM seasons WHERE id = ' . self::SEASON);
        $conn->execute('DELETE FROM places WHERE id = ' . self::PLACE);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
