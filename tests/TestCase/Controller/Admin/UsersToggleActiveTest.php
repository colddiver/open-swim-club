<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The "Can sign in" switch on Admin › Users.
 *
 * The switch posts to a form-protected action, so the page has to render the protection token that
 * action then demands. It did not: the form was hand-written HTML carrying only the CSRF token, so
 * every flip was refused as tampering. Both halves are pinned here -- the token is in the page,
 * and a post carrying it actually flips the account.
 */
class UsersToggleActiveTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9b950000-0000-4000-8000-000000000001';
    private const MEMBER = '9b950000-0000-4000-8000-000000000002';
    private const GROUP = 9502;

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);

        // Users belongsTo Groups on an INNER join, so a member with no group is not on this screen
        // at all -- the row has to have one or the list comes back empty and proves nothing.
        $conn->insert('groups', ['id' => self::GROUP, 'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00']);

        $people = [
            [self::ADMIN, 'admin', 'toggle-admin', 'Toggle', 'Admin', 1],
            [self::MEMBER, 'user', 'toggle-member', 'Dormant', 'Member', 0],
        ];
        foreach ($people as [$id, $role, $username, $first, $last, $active]) {
            $conn->insert('users', [
                'id' => $id,
                'username' => $username,
                'email' => $username . '@example.test',
                'password' => 'x',
                'role' => $role,
                'is_superuser' => 0,
                'active' => $active,
                'group_id' => self::GROUP,
                'first_name' => $first,
                'last_name' => $last,
                'date_of_birth' => '1990-01-01',
                'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00',
                'modified' => '2026-01-01 00:00:00',
            ]);
        }
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    /**
     * The defect itself: the switch is useless unless its own form carries the token.
     */
    #[WithoutErrorHandler]
    public function testTheSwitchCarriesTheFormProtectionToken(): void
    {
        $this->signInAs(self::ADMIN);

        $this->get('/admin/users?q=toggle-member');
        $this->assertResponseOk();
        $this->assertResponseContains('user-active-form', 'the switch should be on the page at all');
        $this->assertResponseContains(
            'name="_Token[fields]"',
            'the switch posts to a form-protected action, so its form must carry the token',
        );
    }

    /**
     * And the action accepts what such a form sends.
     */
    #[WithoutErrorHandler]
    public function testFlippingTheSwitchLetsADormantAccountSignIn(): void
    {
        $this->signInAs(self::ADMIN);
        $this->enableCsrfToken();
        $this->enableSecurityToken();

        $this->post('/admin/users/toggle-active/' . self::MEMBER);

        $this->assertRedirect();
        $this->assertTrue(
            (bool)TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)->active,
            'the account should now be able to sign in',
        );
    }

    private function signInAs(string $userId): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($userId)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id IN ('" . self::ADMIN . "', '" . self::MEMBER . "')");
        $conn->execute('DELETE FROM groups WHERE id = ' . self::GROUP);
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
