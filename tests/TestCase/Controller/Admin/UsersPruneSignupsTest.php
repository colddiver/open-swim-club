<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Admin › Users › Delete abandoned sign-ups: a superuser's screen, and a form that works.
 *
 * Which accounts qualify is pinned in AbandonedSignupsTest; this is about who reaches the page and
 * whether what it posts is accepted.
 */
class UsersPruneSignupsTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPER = '9d420000-0000-4000-8000-000000000001';
    private const ADMIN = '9d420000-0000-4000-8000-000000000002';
    private const BOT = '9d420000-0000-4000-8000-000000000003';
    private const GROUP = 9442;

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Users.table', 'App.Users');
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('groups', ['id' => self::GROUP, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);

        $old = gmdate('Y-m-d H:i:s', time() - 60 * 86400);
        $people = [
            [self::SUPER, 'admin', 1, 1, null, $old],
            [self::ADMIN, 'admin', 0, 1, null, $old],
            [self::BOT, 'user', 0, 0, '{"needs_profile":true}', null],
        ];
        foreach ($people as $i => [$id, $role, $super, $active, $data, $login]) {
            $conn->insert('users', [
                'id' => $id, 'username' => 'prune-screen-' . $i, 'email' => 'prune-screen-' . $i . '@example.test',
                'password' => 'x', 'role' => $role, 'is_superuser' => $super, 'active' => $active,
                'group_id' => self::GROUP, 'first_name' => 'Prune', 'last_name' => (string)$i,
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'additional_data' => $data, 'last_login' => $login, 'activation_date' => $login,
                'created' => $old, 'modified' => $old,
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAnAdministratorWhoIsNotASuperuserIsTurnedAway(): void
    {
        $this->signInAs(self::ADMIN);

        $this->get('/admin/users/prune-signups');

        $this->assertRedirect();
    }

    #[WithoutErrorHandler]
    public function testASuperuserSeesTheBotTickedAndAFormThatCarriesItsToken(): void
    {
        $this->signInAs(self::SUPER);

        $this->get('/admin/users/prune-signups');

        $this->assertResponseOk();
        $this->assertResponseContains('prune-screen-2@example.test');
        $this->assertResponseContains('value="' . self::BOT . '" checked');
        $this->assertResponseContains('name="_Token[fields]"');
    }

    #[WithoutErrorHandler]
    public function testPostingTheTickedAccountsDeletesThem(): void
    {
        $this->signInAs(self::SUPER);
        $this->enableCsrfToken();
        $this->enableSecurityToken();

        $this->post('/admin/users/prune-signups', ['days' => '30', 'ids' => [self::BOT, self::ADMIN]]);

        $this->assertRedirectContains('/admin/users/prune-signups?days=30');
        $users = TableRegistry::getTableLocator()->get('Users');
        $this->assertFalse($users->exists(['Users.id' => self::BOT]), 'the bot should be gone');
        $this->assertTrue($users->exists(['Users.id' => self::ADMIN]), 'a posted id that does not qualify stays');
    }

    #[WithoutErrorHandler]
    public function testRecordsOfDeletedAccountsIsASuperusersPage(): void
    {
        $this->signInAs(self::ADMIN);
        $this->get('/admin/users/orphans');
        $this->assertRedirect();

        $this->signInAs(self::SUPER);
        $this->get('/admin/users/orphans');
        $this->assertResponseOk();
        $this->assertResponseContains('Records of deleted accounts');
    }

    #[WithoutErrorHandler]
    public function testTheDashboardOffersTheCleanUpToASuperuserOnly(): void
    {
        $this->signInAs(self::SUPER);
        $this->get('/admin');
        $this->assertResponseOk();
        $this->assertResponseContains('/admin/users/prune-signups');
        $this->assertResponseContains('Clean up accounts');

        $this->signInAs(self::ADMIN);
        $this->get('/admin');
        $this->assertResponseOk();
        $this->assertResponseNotContains('Clean up accounts');
    }

    private function signInAs(string $userId): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->deleteQuery('users')->where(['id IN' => [self::SUPER, self::ADMIN, self::BOT]])->execute();
        $conn->deleteQuery('groups')->where(['id' => self::GROUP])->execute();
        $conn->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
    }
}
