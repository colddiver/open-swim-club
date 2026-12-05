<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The server half of the idle timeout (audit finding F11): the keep-alive endpoint, the absolute
 * ceiling, and a sign-out that explains itself.
 */
class SessionTimeoutTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEMBER = '9b960000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'session-member', 'email' => 'session@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Session', 'last_name' => 'Member',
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
    public function testKeepaliveAnswersASignedOutCallerWith401Json(): void
    {
        // A background fetch needs to tell "still signed in" from "signed out" without following a
        // redirect it has nowhere to send.
        $this->post('/users/keepalive');
        $this->assertResponseCode(401);
        $this->assertContentType('application/json');
        $this->assertResponseContains('"authenticated":false');
    }

    #[WithoutErrorHandler]
    public function testKeepaliveTouchesTheSessionForAMember(): void
    {
        $this->signIn();
        $this->post('/users/keepalive');
        $this->assertResponseCode(204);
        $this->assertResponseEmpty();
    }

    #[WithoutErrorHandler]
    public function testKeepaliveIsPostOnly(): void
    {
        // A GET does not touch the session: PostOnlyRedirectMiddleware turns the action's 405 into
        // a redirect, and either way it is not the 204 a real keep-alive returns.
        $this->signIn();
        $this->get('/users/keepalive');
        $this->assertResponseCode(302);
    }

    #[WithoutErrorHandler]
    public function testAnOldSessionIsSignedOutByTheAbsoluteCeiling(): void
    {
        // Signed in, but the session started thirteen hours ago: past the twelve-hour ceiling,
        // however active it has been since.
        $this->session([
            'Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER),
            'sessionStartedAt' => time() - (13 * 3600),
        ]);
        // The ceiling sends the request through the logout action, which does the real sign-out
        // and then lands on the login form carrying the reason.
        $this->get('/');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/logout?reason=expired');

        $this->get('/logout?reason=expired');
        $this->assertRedirectContains('/login?reason=expired');
        $this->assertSessionNotHasKey('Auth');
    }

    #[WithoutErrorHandler]
    public function testAFreshSessionIsLetThroughAndStamped(): void
    {
        // No stamp yet (a session restored from a remember-me cookie raises no login event): the
        // first request stamps it and is allowed through, not signed out.
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)]);
        $this->get('/');
        $this->assertResponseOk();
        $this->assertSessionHasKey('sessionStartedAt');
    }

    #[WithoutErrorHandler]
    public function testAnIdleSignOutCarriesItsReasonToTheLoginPage(): void
    {
        $this->signIn();
        $this->get('/logout?reason=idle');
        $this->assertRedirectContains('/login?reason=idle');
        $this->assertSessionNotHasKey('Auth');
    }

    #[WithoutErrorHandler]
    public function testACraftedReasonIsIgnored(): void
    {
        // An unrecognised reason is treated as an ordinary sign-out (no reason carried anywhere),
        // so nothing the caller typed reaches a page.
        $this->signIn();
        $this->get('/logout?reason=%3Cscript%3E');
        $this->assertResponseCode(302);
        $this->assertResponseNotContains('script');
        $this->assertSessionNotHasKey('Auth');
    }

    #[WithoutErrorHandler]
    public function testTheLoginPageExplainsAnIdleSignOut(): void
    {
        $this->get('/login?reason=idle');
        $this->assertResponseOk();
        $this->assertResponseContains('inactivity');
    }

    private function signIn(): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::MEMBER)]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::MEMBER . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
