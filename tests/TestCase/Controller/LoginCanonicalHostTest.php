<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * "We sometimes have to login twice" (FB-0046).
 *
 * The site answers on www.club.example.org and on club.example.org, and every redirect it makes is absolute, built on
 * `full_base_url`. A member who signed in on the other name got their session cookie there, was
 * sent to the canonical name without it, and was refused with "You are not authorized to access
 * that location"; the second attempt worked because it was made on the right host. What is pinned
 * here is that the first sign-in sticks: the login page itself moves to the canonical host, so the
 * session is made on the host the redirect after it points at.
 */
class LoginCanonicalHostTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const CANONICAL = 'http://club.example';
    private const MEMBER = '9b046000-0000-4000-8000-000000000001';
    private const PASSWORD = 'canonical-host-pw';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('site_settings', ['setting_key' => 'full_base_url', 'setting_value' => self::CANONICAL . '/']);
        // Hashed here rather than through the CakeDC entity: plugin config is not loaded yet.
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'canonical-member', 'email' => 'canonical-member@example.test',
            'password' => (new DefaultPasswordHasher())->hash(self::PASSWORD),
            'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Canonical', 'last_name' => 'Host',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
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
    public function testTheFirstSignInOnTheCanonicalHostSticks(): void
    {
        // A member, because an admin stops at the second factor (forced on in the suite). The
        // redirect after a full sign-in is the absolute one, built on full_base_url: it is the
        // redirect that crossed hosts, so it is the one that has to land where the session lives.
        $this->onHost('club.example');
        $this->post('/login?redirect=%2Fusers%2Fprofile', [
            'username' => 'canonical-member',
            'password' => self::PASSWORD,
        ]);

        $this->assertRedirectEquals(self::CANONICAL . '/users/profile');
        $this->assertSessionHasKey('Auth');
        $this->assertSessionNotHasKey('Flash.flash.0');
    }

    #[WithoutErrorHandler]
    public function testTheLoginPageOnAnotherHostMovesBeforeASessionIsMade(): void
    {
        $this->onHost('www.club.example');
        $this->get('/login?redirect=%2Fadmin');

        $this->assertResponseCode(302);
        $this->assertHeader('Location', self::CANONICAL . '/login?redirect=%2Fadmin');
        $this->assertCookieNotSet((string)ini_get('session.name') ?: 'PHPSESSID');
    }

    #[WithoutErrorHandler]
    public function testAProtectedPageOnAnotherHostMovesToo(): void
    {
        // The reporter came from /admin: a bookmark on the other name now lands where the
        // session will live, before the login page is even shown.
        $this->onHost('www.club.example');
        $this->get('/admin');

        $this->assertHeader('Location', self::CANONICAL . '/admin');
    }

    private function onHost(string $host): void
    {
        $this->configRequest(['environment' => ['HTTP_HOST' => $host]]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::MEMBER . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key IN ('locales', 'full_base_url')");
    }
}
