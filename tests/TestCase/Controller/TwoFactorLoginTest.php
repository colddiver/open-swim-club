<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * TOTP is mandatory for admin and superuser, opt-in for members (audit finding F10).
 *
 * A correct password gets an admin only as far as the verify screen; an ordinary member with a
 * password signs straight in, because the accounts that can do irreversible things are the ones
 * that must carry a second factor.
 */
class TwoFactorLoginTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const PASSWORD = 'correct-horse-staple';
    private const ADMIN = '9b970000-0000-4000-8000-000000000001';
    private const MEMBER = '9b970000-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $hash = (new DefaultPasswordHasher())->hash(self::PASSWORD);
        foreach ([[self::ADMIN, 'twofa-admin', 'user', 0], [self::MEMBER, 'twofa-member', 'user', 0]] as [$id, $u, $role, $su]) {
            $conn->insert('users', [
                'id' => $id, 'username' => $u, 'email' => $u . '@example.test', 'password' => $hash,
                'role' => $role, 'is_superuser' => $su, 'active' => 1,
                'first_name' => 'Two', 'last_name' => 'Factor',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();
        // In the admin area without being a superuser: a committee member.
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAnAdminWithACorrectPasswordIsSentToTheSecondFactor(): void
    {
        $this->post('/login', ['username' => 'twofa-admin', 'password' => self::PASSWORD]);
        $this->assertRedirectContains('/verify');
        // Not fully signed in: the identity is not in the session, only the pending 2FA state.
        $this->assertSessionNotHasKey('Auth');
    }

    #[WithoutErrorHandler]
    public function testAMemberWithACorrectPasswordSignsStraightIn(): void
    {
        $this->post('/login', ['username' => 'twofa-member', 'password' => self::PASSWORD]);
        $this->assertRedirectNotContains('/verify');
        $this->assertSessionHasKey('Auth');
    }

    #[WithoutErrorHandler]
    public function testAWrongPasswordNeverReachesTheSecondFactor(): void
    {
        $this->post('/login', ['username' => 'twofa-admin', 'password' => 'wrong']);
        $this->assertResponseOk();
        $this->assertSessionNotHasKey('Auth');
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id IN ('" . self::ADMIN . "', '" . self::MEMBER . "')");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
