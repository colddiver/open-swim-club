<?php
declare(strict_types=1);

namespace App\Test\TestCase\Auth;

use App\Auth\StaffAwareCookieAuthenticator;
use App\Model\Entity\User;
use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Datasource\ConnectionManager;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * "Remember me" is for members, and opt-in.
 *
 * An admin's tab left open overnight was still signed in the next day: the session had expired
 * after its 60 idle minutes, but the remember-me cookie -- ticked by default, good for a month,
 * and exempt from two-factor -- signed them straight back in. Accounts that reach the admin area
 * are now never remembered, and the box starts unticked for everyone else.
 */
class StaffAwareCookieAuthenticatorTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const COOKIE = 'CookieAuth';

    private const MEMBER = '9b975000-0000-4000-8000-000000000001';
    private const ADMIN = '9b975000-0000-4000-8000-000000000002';
    private const SUPERUSER = '9b975000-0000-4000-8000-000000000003';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'full_base_url', 'setting_value' => 'http://localhost']);
        $hash = (new DefaultPasswordHasher())->hash('secret-password');
        foreach (
            [
                self::MEMBER => ['rm-member', 'user', 0],
                self::ADMIN => ['rm-admin', 'user', 0],
                self::SUPERUSER => ['rm-super', 'user', 1],
            ] as $id => [$username, $role, $super]
        ) {
            $conn->insert('users', [
                'id' => $id, 'username' => $username, 'email' => $username . '@example.invalid',
                'password' => $hash, 'role' => $role, 'is_superuser' => $super, 'active' => 1,
                'first_name' => 'Rm', 'last_name' => $username,
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        // In the admin area without being a superuser: a committee member.
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    public function testStaffAreTheAccountsThatReachTheAdminArea(): void
    {
        $this->assertFalse(StaffAwareCookieAuthenticator::isStaff($this->user(self::MEMBER)));
        $this->assertTrue(StaffAwareCookieAuthenticator::isStaff($this->user(self::ADMIN)));
        $this->assertTrue(StaffAwareCookieAuthenticator::isStaff($this->user(self::SUPERUSER)));
        $this->assertTrue(StaffAwareCookieAuthenticator::isStaff(['role' => 'superuser']));
        $this->assertFalse(StaffAwareCookieAuthenticator::isStaff(null));
    }

    public function testAMemberWhoTicksTheBoxIsRemembered(): void
    {
        $result = $this->authenticator()->persistIdentity(
            $this->loginRequest(),
            new Response(),
            $this->user(self::MEMBER),
        );

        $this->assertStringStartsWith(self::COOKIE . '=', $result['response']->getHeaderLine('Set-Cookie'));
    }

    public function testAnAdminWhoTicksTheBoxIsNotRemembered(): void
    {
        $request = $this->loginRequest();
        $result = $this->authenticator()->persistIdentity($request, new Response(), $this->user(self::ADMIN));

        $this->assertSame('', $result['response']->getHeaderLine('Set-Cookie'));
    }

    public function testAnAdminsCookieFromBeforeIsRefused(): void
    {
        $auth = $this->authenticator();

        $member = $auth->authenticate($this->cookieRequest($auth->token($this->user(self::MEMBER))));
        $admin = $auth->authenticate($this->cookieRequest($auth->token($this->user(self::ADMIN))));

        $this->assertTrue($member->isValid(), json_encode([$member->getStatus(), $member->getErrors()]));
        $this->assertFalse($admin->isValid());
    }

    public function testTheLoginFormStartsUnticked(): void
    {
        $this->get('/login');

        $this->assertResponseOk();
        $this->assertResponseRegExp('/<input type="checkbox"[^>]*id="remember-me"/');
        $this->assertResponseNotRegExp('/<input type="checkbox"[^>]*id="remember-me"[^>]*checked/');
    }

    #[WithoutErrorHandler]
    public function testTheAppSignsAMemberInFromTheCookie(): void
    {
        $this->enableCsrfToken();
        $this->cookie(self::COOKIE, $this->authenticator()->token($this->user(self::MEMBER)));
        $this->post('/users/keepalive');
        $this->assertResponseCode(204);
    }

    #[WithoutErrorHandler]
    public function testTheAppDoesNotSignAnAdminInFromTheCookie(): void
    {
        $this->enableCsrfToken();
        $this->cookie(self::COOKIE, $this->authenticator()->token($this->user(self::ADMIN)));
        $this->post('/users/keepalive');
        $this->assertResponseCode(401);
    }

    /**
     * The authenticator, with a way to mint the token a real sign-in would have set.
     */
    private function authenticator(): StaffAwareCookieAuthenticator
    {
        // The app's form field; the cookie keeps the Authentication plugin's default name,
        // CookieAuth. That the app really uses this class is proved end to end by
        // testTheAppDoesNotSignAnAdminInFromTheCookie.
        $config = ['rememberMeField' => 'remember_me'];

        return new class (null, $config) extends StaffAwareCookieAuthenticator {
            public function token(mixed $identity): string
            {
                return $this->_createToken($identity);
            }
        };
    }

    private function loginRequest(): ServerRequest
    {
        return (new ServerRequest(['url' => '/login', 'session' => new Session()]))
            ->withParsedBody(['username' => 'x', 'password' => 'x', 'remember_me' => '1']);
    }

    private function cookieRequest(string $token): ServerRequest
    {
        return new ServerRequest(['url' => '/', 'cookies' => [self::COOKIE => $token]]);
    }

    private function user(string $id): User
    {
        /** @var \App\Model\Entity\User */
        return TableRegistry::getTableLocator()->get('Users')->get($id);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id LIKE '9b975000-%'");
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'full_base_url'");
    }
}
