<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * A destructive tool requires a recent re-authentication (audit finding F12).
 *
 * A superuser session is a password and a cookie; before running SQL, restoring a backup or
 * signing in as someone else, the person proves it is still them, and only then for a short window.
 */
class StepUpTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPER = '9ba00000-0000-4000-8000-000000000001';
    private const PASSWORD = 'the-real-password';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('users', [
            'id' => self::SUPER, 'username' => 'stepup-super', 'email' => 'stepup@example.test',
            'password' => (new DefaultPasswordHasher())->hash(self::PASSWORD),
            'role' => 'superuser', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Step', 'last_name' => 'Up', 'date_of_birth' => '1980-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheDatabaseToolsSendAStaleSuperuserToStepUp(): void
    {
        $this->signIn();
        $this->get('/admin/database');
        $this->assertResponseCode(302);
        $this->assertRedirectContains('/users/step-up');
    }

    #[WithoutErrorHandler]
    public function testARecentStepUpLetsThemThrough(): void
    {
        $this->signIn(['stepUpAt' => time()]);
        $this->get('/admin/database');
        // Reaches the controller (not the step-up redirect); the page itself renders or errors on
        // its own terms, but it is not bounced to re-auth.
        $this->assertResponseNotContains('/users/step-up');
        $this->assertNoRedirectTo('/users/step-up');
    }

    #[WithoutErrorHandler]
    public function testTheRightPasswordOpensTheWindowAndReturns(): void
    {
        $this->signIn(['stepUpReturn' => '/admin/database']);
        $this->post('/users/step-up', ['password' => self::PASSWORD]);
        // The right password sends them straight back to where they were headed, the window now open.
        $this->assertRedirectContains('/admin/database');
        $this->assertSame([], $this->_flashMessages['flash'] ?? []);
        $this->assertGreaterThan(0, $this->stampedStepUpAt());
    }

    #[WithoutErrorHandler]
    public function testAWrongPasswordDoesNotOpenTheWindow(): void
    {
        $this->signIn();
        $this->post('/users/step-up', ['password' => 'wrong']);
        $this->assertResponseOk();
        $this->assertNull($this->stampedStepUpAt());
    }

    /**
     * The step-up timestamp as it stands at the end of the request, read straight from the session
     * superglobal.
     *
     * Not through `$this->_requestSession->read()`: under PHPUnit the session runs in CLI mode,
     * where {@see \Cake\Http\Session::start()} resets `$_SESSION` to an empty array on every fresh
     * start. The value the action wrote survives the whole request, but that read re-starts the
     * session object and wipes it out from under the assertion before returning. Reading the
     * superglobal directly sees what the request actually left behind. (In production the session
     * is a real PHP session and none of this applies.)
     *
     * @return int|null
     */
    private function stampedStepUpAt(): ?int
    {
        return isset($_SESSION['stepUpAt']) ? (int)$_SESSION['stepUpAt'] : null;
    }

    private function assertNoRedirectTo(string $needle): void
    {
        $location = $this->_response?->getHeaderLine('Location') ?? '';
        $this->assertStringNotContainsString($needle, $location);
    }

    private function signIn(array $extra = []): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::SUPER)] + $extra);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::SUPER . "'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
