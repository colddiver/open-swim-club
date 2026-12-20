<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The page a member lands on once registered for a season, with the next practices on it.
 *
 * It crashed for every season that had a practice to come (FB-0053). The smoke test leaves out any
 * action with "register" in its name, so this is what opens the page.
 */
class RegistrationCompleteTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ID = 98953;
    private const MEMBER = '9ca53000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('places', [
            'id' => self::ID, 'is_used_for_season_practices' => 1, 'is_used_for_club_events' => 0,
        ]);
        $c->insert('seasons', [
            'id' => self::ID, 'start_date' => date('Y-m-d', strtotime('-1 month')),
            'end_date' => date('Y-m-d', strtotime('+6 months')),
        ]);
        $c->insert('users', [
            'id' => self::MEMBER, 'username' => 'registered', 'email' => 'registered@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Rhea', 'last_name' => 'Gistered',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $c->insert('season_memberships', [
            'id' => self::MEMBER, 'user_id' => self::MEMBER, 'season_id' => self::ID,
            'is_complete' => 1, 'is_cancelled' => 0, 'created' => '2026-01-01 00:00:00',
        ]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testItShowsWhenTheNextPracticesAre(): void
    {
        ConnectionManager::get('test')->insert('season_practices', [
            'id' => self::ID, 'season_id' => self::ID, 'place_id' => self::ID,
            'date' => date('Y-m-d', strtotime('+3 days')), 'start_time' => '19:10:00', 'end_time' => '20:25:00',
            'is_cancelled' => 0, 'is_not_regular_datetime' => 0,
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)]);

        $this->get('/seasons/registration-complete/' . self::ID);

        $this->assertResponseOk();
        // Some versions of ICU put a narrow space before "PM".
        $page = str_replace("\u{202F}", ' ', (string)$this->_response->getBody());
        $this->assertStringContainsString('7:10 PM', $page);
        $this->assertStringContainsString('8:25 PM', $page);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('season_practices', ['season_id' => self::ID]);
        $c->delete('season_memberships', ['season_id' => self::ID]);
        $c->delete('users', ['id' => self::MEMBER]);
        $c->delete('seasons', ['id' => self::ID]);
        $c->delete('places', ['id' => self::ID]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
