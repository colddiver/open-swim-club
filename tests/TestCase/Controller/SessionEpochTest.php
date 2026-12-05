<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Changing a password signs out the account's other sessions (audit finding F18).
 *
 * The account carries a stamp; each session remembers the value it saw at sign-in. When the stamp
 * moves on -- which a password change does -- a session still carrying the old value is signed out
 * on its next request, while one carrying the current value, or none yet, carries on.
 */
class SessionEpochTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEMBER = '9b970000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'epoch-member', 'email' => 'epoch@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Epoch', 'last_name' => 'Member', 'session_epoch' => 5000,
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
    public function testASessionFromBeforeTheChangeIsSignedOut(): void
    {
        // Stamped with a value older than the account's -- i.e. this session predates a password
        // change that moved the account's stamp to 5000.
        $this->signIn(['sessionEpoch' => 4999]);
        $this->get('/');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/logout?reason=password_changed');
    }

    #[WithoutErrorHandler]
    public function testASessionCarryingTheCurrentStampStaysSignedIn(): void
    {
        $this->signIn(['sessionEpoch' => 5000]);
        $this->get('/');
        $this->assertNoRedirectTo('/logout');
    }

    #[WithoutErrorHandler]
    public function testAFreshSessionIsStampedAndLetThrough(): void
    {
        // No stamp yet (just signed in, or a session predating this column): it takes the current
        // value and is allowed through rather than bounced.
        $this->signIn();
        $this->get('/');
        $this->assertNoRedirectTo('/logout');
    }

    private function assertNoRedirectTo(string $needle): void
    {
        $location = $this->_response?->getHeaderLine('Location') ?? '';
        $this->assertStringNotContainsString($needle, $location);
    }

    private function signIn(array $extra = []): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)] + $extra);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::MEMBER . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
