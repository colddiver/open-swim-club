<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Controller\UsersController;
use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The doors anyone on the internet can knock on refuse to be hammered.
 *
 * Sign-in is the one that matters most: the Authentication middleware checks the password
 * before the controller runs and persists a correct one *after* it, so a lockout that only
 * skipped the action would still sign a lucky guess in. The first test is the one that proves
 * it does not.
 */
class ThrottleTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const MEMBER = '9b921000-0000-4000-8000-000000000001';
    private const PASSWORD = 'throttle-pw-correct';
    private const REFUSED = 'Too many requests from your connection or for this address.';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        Cache::clear('rate_limit');
        $conn = ConnectionManager::get('test');

        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $conn->insert('users', [
            'id' => self::MEMBER, 'username' => 'throttled-member', 'email' => 'throttled@example.test',
            'password' => (new DefaultPasswordHasher())->hash(self::PASSWORD),
            'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Throttled', 'last_name' => 'Member',
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);

        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        Cache::clear('rate_limit');
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testFiveWrongPasswordsLockTheDoorEvenAgainstTheRightOne(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            // The plugin redraws the form on a wrong password rather than redirecting.
            $this->post('/login', ['username' => 'throttled-member', 'password' => "wrong-$i"]);
            $this->assertResponseOk();
            $this->assertSessionNotHasKey('Auth');
        }

        $this->post('/login', ['username' => 'throttled-member', 'password' => self::PASSWORD]);
        $this->assertRedirectContains('/login');
        $this->assertSessionNotHasKey('Auth', 'a correct password during a lockout must not sign in');
        $this->assertFlashMessageContains('Too many sign-in attempts', 'auth');
    }

    #[WithoutErrorHandler]
    public function testAWrongGuessOrTwoIsNotHeldAgainstAnyone(): void
    {
        for ($round = 1; $round <= 2; $round++) {
            for ($i = 1; $i <= 4; $i++) {
                $this->post('/login', ['username' => 'throttled-member', 'password' => "wrong-$i"]);
            }
            // Eight failures in a row would be a lockout; the success in between wiped them.
            $this->post('/login', ['username' => 'throttled-member', 'password' => self::PASSWORD]);
            $this->assertSessionHasKey('Auth', "round $round");
            $this->get('/logout');
        }
    }

    #[WithoutErrorHandler]
    public function testTheResetLinkIsOnePerInboxAtATime(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->post('/users/request-reset-password', ['reference' => 'nobody@example.test']);
            $this->assertRedirectContains('/login');
            $this->assertFlashMessageContains('If the account is valid');
        }

        $this->post('/users/request-reset-password', ['reference' => 'nobody@example.test']);
        $this->assertRedirectContains('/login');
        $this->assertFlashMessageContains(self::REFUSED);
    }

    #[WithoutErrorHandler]
    public function testTheSignInLinkSharesTheSameAllowance(): void
    {
        for ($i = 1; $i <= 3; $i++) {
            $this->post('/users/request-reset-password', ['reference' => 'nobody@example.test']);
        }

        // Three resets have used up the address; a sign-in link for it is the same door.
        $this->post('/users/request-login-link', ['email' => 'nobody@example.test']);
        $this->assertRedirectContains('/login');
        $this->assertFlashMessageContains(self::REFUSED);
    }

    #[WithoutErrorHandler]
    public function testTheConfirmationResendAnswersTheSameForEveryone(): void
    {
        $this->post('/users/resend-token-validation', ['reference' => 'nobody@example.test']);
        $this->assertRedirectContains('/login');
        $this->assertFlashMessageContains('If that account exists');

        // An address that does exist and is already confirmed: the plugin used to say so.
        $this->post('/users/resend-token-validation', ['reference' => 'throttled@example.test']);
        $this->assertRedirectContains('/login');
        $this->assertFlashMessageContains('If that account exists');
        $this->assertFlashMessageNotContains('already active');
    }

    #[WithoutErrorHandler]
    public function testAScriptThatFillsTheHoneypotIsThankedAndIgnored(): void
    {
        $this->post('/register', [
            'username' => 'a-bot', 'email' => 'bot@example.test',
            'password' => 'bot-password-1', 'password_confirm' => 'bot-password-1',
            'providedPrivacyConsent' => 1,
            UsersController::REGISTRATION_HONEYPOT => 'http://spam.example',
        ]);

        $this->assertRedirectContains('/login');
        $this->assertFlashMessageContains('Your account has been created');
        $count = ConnectionManager::get('test')
            ->execute("SELECT COUNT(*) FROM users WHERE username = 'a-bot'")->fetchColumn(0);
        $this->assertSame(0, (int)$count, 'no account for the bot');
    }

    private function assertFlashMessageNotContains(string $unexpected): void
    {
        $messages = (array)$this->_requestSession?->read('Flash.flash');
        foreach ($messages as $message) {
            $this->assertStringNotContainsString($unexpected, (string)($message['message'] ?? ''));
        }
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::MEMBER . "' OR username = 'a-bot'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'locales'");
    }
}
