<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RobThree\Auth\Providers\Qr\EndroidQrCodeProvider;
use RobThree\Auth\TwoFactorAuth;

/**
 * Codes and passwords cannot be guessed without limit (SEC-16).
 *
 * The lockout after five wrong passwords sat behind the two-factor redirect, so for an account with a
 * code it went on answering: "too many attempts" for a wrong password, the code screen for the right
 * one. Nothing counted wrong codes, nor the password asked for again by somebody signed in.
 */
class GuessingLimitsTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPER = 'a4830000-0000-4000-8000-000000000001';
    private const PASSWORD = 'the-password-they-know';
    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $c->insert('users', [
            'id' => self::SUPER, 'username' => 'guess-super', 'email' => 'guess-super@example.test',
            'password' => (new DefaultPasswordHasher())->hash(self::PASSWORD),
            'role' => 'user', 'is_superuser' => 1, 'active' => 1, 'first_name' => 'Ada', 'last_name' => 'Tester',
            'secret' => self::SECRET, 'secret_verified' => 1,
            'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        Cache::clear('rate_limit');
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
    public function testALockedOutPasswordGetsTheSameAnswerRightOrWrong(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->post('/login', ['username' => 'guess-super', 'password' => "wrong-$i"]);
        }

        foreach (['wrong-6', self::PASSWORD] as $password) {
            $this->post('/login', ['username' => 'guess-super', 'password' => $password]);

            $this->assertRedirectContains('/login');
            $this->assertFlashMessageContains('Too many sign-in attempts', 'auth');
            $this->assertArrayNotHasKey('temporarySession', $_SESSION ?? []);
        }
    }

    /** Each wrong code ends the sign-in, so a guess is the password and a code, over and over. */
    #[WithoutErrorHandler]
    public function testFiveWrongCodesLockTheCodeEvenAgainstTheRightOne(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->signInWithCode('000000');
            $this->assertArrayNotHasKey('Auth', $_SESSION ?? []);
        }

        $this->signInWithCode($this->code());

        $this->assertRedirectContains('/login');
        $this->assertFlashMessageContains('Too many attempts', 'auth');
        $this->assertArrayNotHasKey('TwoFactorAuthenticator.User', $_SESSION ?? []);
        $this->assertFalse($this->codeAccepted());
    }

    #[WithoutErrorHandler]
    public function testAnotherAddressDoesNotGetItsOwnGuesses(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->configRequest(['headers' => ['X-Forwarded-For' => '203.0.113.' . $i]]);
            $this->signInWithCode('000000');
        }

        $this->configRequest(['headers' => ['X-Forwarded-For' => '203.0.113.99']]);
        $this->signInWithCode($this->code());

        $this->assertFalse($this->codeAccepted());
    }

    #[WithoutErrorHandler]
    public function testTheRightCodeForgetsTheWrongOnes(): void
    {
        for ($round = 1; $round <= 2; $round++) {
            for ($i = 1; $i <= 4; $i++) {
                $this->signInWithCode('000000');
            }
            $this->signInWithCode($this->code());
            $this->assertTrue($this->codeAccepted(), "round $round");
        }
    }

    /**
     * @return array<string, array{0: string, 1: array<string, string>, 2: string}>
     */
    public static function currentPasswordProvider(): array
    {
        $new = 'zq-a-new-passphrase-8481';

        return [
            'confirming it is you' => ['/users/step-up', ['code' => ''], 'password'],
            'the change password screen' => [
                '/users/change-password', ['password' => $new, 'password_confirm' => $new], 'current_password',
            ],
            'the account page' => [
                '/users/update-account',
                ['first_name' => 'Ada', 'last_name' => 'Tester', 'email' => 'guess-super@example.test',
                    'username' => 'guess-super', 'password' => $new, 'password_confirm' => $new],
                'current_password',
            ],
        ];
    }

    /** A session is not the person, so an open one gets five tries at the password, not all of them. */
    #[WithoutErrorHandler]
    #[DataProvider('currentPasswordProvider')]
    public function testTheFifthWrongPasswordSignsTheSessionOut(string $url, array $fields, string $field): void
    {
        for ($i = 1; $i <= 4; $i++) {
            $this->signedIn();
            $this->post($url, [$field => "wrong-$i"] + $fields);
            $this->assertArrayHasKey('Auth', $_SESSION ?? [], "signed out at $i");
        }

        $this->signedIn();
        $this->post($url, [$field => 'wrong-5'] + $fields);

        $this->assertRedirectContains('/login');
        $this->assertArrayNotHasKey('Auth', $_SESSION ?? []);
        $this->assertFlashMessageContains('Too many attempts', 'auth');
    }

    /** The tries are the account's, whichever screen asks and whichever session is asked. */
    #[WithoutErrorHandler]
    #[DataProvider('currentPasswordProvider')]
    public function testOnceLockedTheRightPasswordIsNotAcceptedEither(string $url, array $fields, string $field): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->signedIn();
            $this->post('/users/step-up', ['password' => "wrong-$i", 'code' => '']);
        }
        $before = $this->passwordHash();

        $this->signedIn();
        $this->post($url, [$field => self::PASSWORD] + (isset($fields['code']) ? ['code' => $this->code()] : []) + $fields);

        $this->assertArrayNotHasKey('stepUpAt', $_SESSION ?? []);
        $this->assertSame($before, $this->passwordHash());
    }

    /** Signing in through the code screen wipes the wrong passwords, as it does without one. */
    #[WithoutErrorHandler]
    public function testSigningInWithACodeForgetsTheWrongPasswords(): void
    {
        for ($round = 1; $round <= 2; $round++) {
            for ($i = 1; $i <= 4; $i++) {
                $this->_session = [];
                $this->post('/login', ['username' => 'guess-super', 'password' => "wrong-$i"]);
            }
            $this->signInWithCode($this->code());
            $this->assertTrue($this->codeAccepted(), "round $round");
            $this->_session = (array)($_SESSION ?? []);
            $this->get('/login');
            $this->assertSessionHasKey('Auth');
        }
    }

    /** The way out for the owner when somebody else used the tries up. */
    #[WithoutErrorHandler]
    public function testANewPasswordOpensTheDoorAgain(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->signInWithCode('000000');
        }
        for ($i = 1; $i <= 5; $i++) {
            $this->_session = [];
            $this->post('/login', ['username' => 'guess-super', 'password' => "wrong-$i"]);
        }
        $new = 'zq-a-new-passphrase-8481';
        $_SESSION = [];
        $this->_session = [];
        $this->session(['Users' => ['resetPasswordUserId' => self::SUPER]]);
        $this->post('/users/change-password', ['password' => $new, 'password_confirm' => $new]);
        $this->assertTrue((new DefaultPasswordHasher())->check($new, $this->passwordHash()));

        $this->signInWithCode($this->code(), $new);

        $this->assertTrue($this->codeAccepted());
    }

    private function signInWithCode(string $code, string $password = self::PASSWORD): void
    {
        $this->_session = [];
        $_SESSION = [];
        $headers = $this->_request['headers'] ?? [];
        $this->enableCsrfToken();
        $this->post('/login', ['username' => 'guess-super', 'password' => $password]);
        $this->assertRedirectContains('/verify');
        $this->_session = (array)($_SESSION ?? []);
        $this->configRequest(['headers' => $headers]);
        $this->enableCsrfToken();
        $this->post('/verify', ['code' => $code]);
    }

    private function codeAccepted(): bool
    {
        return isset($_SESSION['TwoFactorAuthenticator']) || isset($_SESSION['Auth']);
    }

    private function signedIn(): void
    {
        $this->_session = [];
        $this->enableCsrfToken();
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::SUPER)]);
    }

    private function passwordHash(): string
    {
        return (string)TableRegistry::getTableLocator()->get('Users')->get(self::SUPER)->get('password');
    }

    private function code(): string
    {
        return (new TwoFactorAuth(new EndroidQrCodeProvider(), 'Open Swim Club'))->getCode(self::SECRET);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->delete('users', ['id' => self::SUPER]);
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
