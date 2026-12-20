<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Controller\Admin\ImpersonateController;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Signing in as another member, through the whole stack.
 *
 * The controller's own logic can be checked in isolation, and was; what that misses is everything
 * between the browser and it -- routing, CSRF, the authorization middleware. This goes through all
 * of it, because that is where it broke.
 */
class ImpersonateControllerTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPERUSER = 'ffffffff-0000-4000-8000-00000000000a';
    private const MEMBER = 'ffffffff-0000-4000-8000-00000000000b';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        // AppController sends every request to the first-run setup wizard while site_settings is
        // empty, so an integration test needs the site to look installed before anything else.
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('users', [
            'id' => self::SUPERUSER, 'username' => 'boss', 'email' => 'boss@example.test',
            'password' => 'x', 'role' => 'superuser', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Boss', 'last_name' => 'Person',
            // Without this every request is sent to the confirm-your-details screen.
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'member', 'email' => 'member@example.test',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Ordinary', 'last_name' => 'Member',
            'info_confirmed_at' => '2026-01-01 00:00:00',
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
    public function testASuperuserCanOpenTheImpersonationPage(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->get('/admin/impersonate');
        $this->assertResponseOk();
        $this->assertResponseContains('/admin/impersonate/user');
    }

    #[WithoutErrorHandler]
    public function testASuperuserCanSignInAsSomebodyElse(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->post('/admin/impersonate/user', [
            'user_id' => self::MEMBER,
            'redirect_to' => '/',
        ]);

        $this->assertRedirect('/');
        $this->assertSession(self::SUPERUSER, ImpersonateController::REAL_USER_KEY);
        $this->assertSame(self::MEMBER, $this->_requestSession->read('Auth')?->id);
    }

    /** Asked first, so that nobody is picked twice. */
    #[WithoutErrorHandler]
    public function testThePasswordIsAskedForBeforeThePickerIsShown(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->session(['stepUpAt' => time() - 3600]);
        $this->get('/admin/impersonate');

        $this->assertRedirectContains('step-up');
        $this->assertSession('/admin/impersonate', 'stepUpReturn');
    }

    #[WithoutErrorHandler]
    public function testWhoWasPickedIsKeptWhenThePasswordIsAskedForAgain(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->session(['stepUpAt' => time() - 3600]);
        $this->post('/admin/impersonate/user', ['user_id' => self::MEMBER, 'redirect_to' => '/profile']);
        $this->assertRedirectContains('step-up');
        $this->assertSessionNotHasKey(ImpersonateController::REAL_USER_KEY);
        $back = (string)($_SESSION['stepUpReturn'] ?? '');

        $this->signInAs(self::SUPERUSER);
        $this->get($back);
        $this->assertResponseOk();
        $this->assertResponseContains('"email":"member@example.test"');
        $this->assertResponseContains('value="/profile"');
    }

    #[WithoutErrorHandler]
    public function testStopHandsTheSessionBack(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->post('/admin/impersonate/user', ['user_id' => self::MEMBER, 'redirect_to' => '/']);
        $this->post('/admin/impersonate/stop');

        $this->assertSame(self::SUPERUSER, $this->_requestSession->read('Auth')?->id);
        $this->assertNull($this->_requestSession->read(ImpersonateController::REAL_USER_KEY));
    }

    #[WithoutErrorHandler]
    public function testAnOrdinaryMemberCannotSignInAsAnyone(): void
    {
        $this->signInAs(self::MEMBER);
        $this->post('/admin/impersonate/user', ['user_id' => self::SUPERUSER]);

        $this->assertResponseCode(403);
        // The invariant that matters: nothing was started. Reading the session back after an
        // exception response is not reliable, and it is not what this is guarding.
        $this->assertSessionNotHasKey(ImpersonateController::REAL_USER_KEY);
    }

    #[WithoutErrorHandler]
    public function testTheSearchFindsSomebodyByName(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->get('/admin/impersonate/search?q=Ordin');
        $this->assertResponseOk();
        $found = json_decode((string)$this->_response->getBody(), true);
        $this->assertCount(1, $found);
        $this->assertSame('Ordinary Member', $found[0]['name']);
    }

    #[WithoutErrorHandler]
    public function testTheSearchIgnoresAOneLetterQuery(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->get('/admin/impersonate/search?q=O');
        $this->assertSame('[]', trim((string)$this->_response->getBody()));
    }

    #[WithoutErrorHandler]
    public function testAnOrdinaryMemberCannotSearch(): void
    {
        $this->signInAs(self::MEMBER);
        $this->get('/admin/impersonate/search?q=Boss');
        $this->assertResponseCode(403);
    }

    private function signInAs(string $id): void
    {
        $user = TableRegistry::getTableLocator()->get('Users')->get($id);
        // A recent step-up in the session: signing in as somebody else is guarded by a fresh
        // re-authentication (audit finding F12), so these already-authenticated sessions carry one.
        $this->session(['Auth' => $user, 'stepUpAt' => time()]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute(
            "DELETE FROM users WHERE id IN ('" . self::SUPERUSER . "','" . self::MEMBER . "')",
        );
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
