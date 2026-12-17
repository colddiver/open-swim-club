<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Controller\Admin\ImpersonateController;
use App\Model\Entity\User;
use App\Model\Table\UsersTable;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What a session may do follows the account as it is now, not as it was at sign-in.
 *
 * The identity kept in the session was never read again, so for up to twelve hours somebody kept
 * the superuser access, the committee seat or the coach's role that had been taken away (SEC-18).
 * An account switched off kept its sessions, and its owner could switch it on again by asking for
 * another confirmation email, or come in by a sign-in link (SEC-17).
 */
class AccessFollowsTheAccountTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPERUSER = '9c9b0000-0000-4000-8000-000000000001';
    private const PERSON = '9c9b0000-0000-4000-8000-000000000002';
    private const SEASON = 98911;
    private const TOKEN = 'the-link-in-the-email';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        foreach ([self::SUPERUSER => ['follow-super', 1, 7000], self::PERSON => ['follow-person', 0, 5000]] as $id => $u) {
            $c->insert('users', [
                'id' => $id, 'username' => $u[0], 'email' => $u[0] . '@example.test', 'password' => 'x',
                'role' => 'user', 'is_superuser' => $u[1], 'session_epoch' => $u[2], 'active' => 1,
                'first_name' => 'Follow', 'last_name' => $u[0], 'date_of_birth' => '1980-01-01',
                'activation_date' => '2026-01-01 00:00:00', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $c->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d', strtotime('+300 days')),
        ]);
        // The limit on emailed links is kept between runs. Once it is reached no link is sent to
        // anybody, and the tests that expect none would pass for that reason.
        Cache::clear('rate_limit');
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    // ── Roles (SEC-18) ────────────────────────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testSuperuserTakenAwayIsGoneOnTheNextPage(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->get('/admin/users');
        $this->assertResponseOk();

        $this->users()->updateAll(['is_superuser' => false], ['id' => self::SUPERUSER]);
        $this->get('/admin/users');
        $this->assertRefused();
    }

    /**
     * @return array<string, array{0: string, 1: array<string, int>, 2: string, 3: string}>
     */
    public static function seats(): array
    {
        return [
            'an executive' => ['club_executives', ['club_executive_role_id' => 1], 'is_executive', '/admin/users'],
            'a coach' => ['club_coaches', ['club_coach_role_id' => 1], 'is_coach', '/coaching'],
        ];
    }

    /**
     * @param array<string, int> $seat
     */
    #[WithoutErrorHandler]
    #[DataProvider('seats')]
    public function testASeatTakenAwayOrGivenCountsOnTheNextPage(
        string $table,
        array $seat,
        string $property,
        string $url,
    ): void {
        $c = ConnectionManager::get('test');
        $seat += ['user_id' => self::PERSON, 'season_id' => self::SEASON];
        // The roles themselves are reference data the test database does without.
        $c->execute('SET FOREIGN_KEY_CHECKS = 0');
        $c->insert($table, $seat);
        $user = $this->user(self::PERSON);
        $this->assertTrue($user->get($property));
        // As the session stores it: with the answer it already gave.
        $this->session(['Auth' => unserialize(serialize($user))]);
        $this->get($url);
        $this->assertResponseOk();

        $c->delete($table, ['user_id' => self::PERSON]);
        $this->get($url);
        $this->assertRefused();

        $c->insert($table, $seat);
        $c->execute('SET FOREIGN_KEY_CHECKS = 1');
        $this->get($url);
        $this->assertResponseOk();
    }

    // ── Accounts switched off (SEC-17) ────────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testSwitchingAnAccountOffEndsItsSessions(): void
    {
        $this->switchOff();

        $this->signInAs(self::PERSON);
        $this->get('/profile');

        $this->assertRedirectContains('/login?reason=closed');
        $this->assertArrayNotHasKey('Auth', $_SESSION ?? []);
    }

    #[WithoutErrorHandler]
    public function testSoDoesDeletingIt(): void
    {
        $this->signInAs(self::PERSON);
        ConnectionManager::get('test')->delete('users', ['id' => self::PERSON]);

        $this->get('/profile');

        $this->assertRedirectContains('/login?reason=closed');
    }

    #[WithoutErrorHandler]
    public function testABackgroundRequestIsToldTheSessionEnded(): void
    {
        $this->switchOff();
        $this->signInAs(self::PERSON);
        $this->configRequest(['headers' => ['Accept' => 'application/json']]);
        $this->get('/profile');
        $this->assertResponseCode(401);
    }

    #[WithoutErrorHandler]
    public function testAnotherConfirmationEmailDoesNotSwitchItOnAgain(): void
    {
        $this->switchOff();

        $this->post('/users/resend-token-validation', ['reference' => 'follow-person']);

        $this->assertNull($this->user(self::PERSON)->get('token'));
        $this->assertFalse($this->user(self::PERSON)->active);
        // Nor does the dashboard offer to send them one.
        $waiting = $this->users()->find('waitingToConfirm')->all()->extract('id')->toList();
        $this->assertNotContains(self::PERSON, $waiting);
    }

    #[WithoutErrorHandler]
    public function testNorDoesALinkSentBefore(): void
    {
        $this->switchOff();
        $this->users()->updateAll(
            ['token' => self::TOKEN, 'token_expires' => DateTime::now()->addDays(2)],
            ['id' => self::PERSON],
        );

        $this->get('/users/validate-email/' . self::TOKEN);
        $this->assertResponseNotContains('type="submit" class="btn btn-primary');
        $this->post('/users/validate-email/' . self::TOKEN);

        $this->assertFalse($this->user(self::PERSON)->active);
    }

    #[WithoutErrorHandler]
    public function testASignInLinkDoesNotLetThemIn(): void
    {
        $this->users()->updateAll(
            ['login_token' => self::TOKEN, 'login_token_date' => DateTime::now()],
            ['id' => self::PERSON],
        );
        $this->switchOff();

        $this->get('/users/single-token-login?token=' . self::TOKEN);

        $this->assertRedirectContains('/login?reason=closed');
        $this->assertArrayNotHasKey('Auth', $_SESSION ?? []);
    }

    #[WithoutErrorHandler]
    public function testNoSignInLinkIsSentToThem(): void
    {
        $this->switchOff();
        $this->post('/users/request-login-link', ['email' => 'follow-person@example.test']);
        $this->assertNull($this->user(self::PERSON)->get('login_token'));
    }

    #[WithoutErrorHandler]
    public function testTheEditFormSwitchesOffTheSameWay(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->post('/admin/users/edit/' . self::PERSON, ['active' => '0']);
        $this->assertFalse($this->user(self::PERSON)->active);

        $this->signInAs(self::PERSON);
        $this->get('/profile');
        $this->assertRedirectContains('/login?reason=closed');
    }

    #[WithoutErrorHandler]
    public function testSwitchedOnAgainTheySignInAsBefore(): void
    {
        $this->switchOff();
        $this->switchOff(); // the same switch
        $this->assertTrue($this->user(self::PERSON)->active);

        $this->signInAs(self::PERSON);
        $this->get('/profile');
        $this->assertResponseOk();
    }

    /** Not confirmed yet is not switched off: they may still ask for the email again. */
    #[WithoutErrorHandler]
    public function testSomebodyWhoHasNotConfirmedYetStillCan(): void
    {
        $this->users()->updateAll(['active' => false, 'activation_date' => null], ['id' => self::PERSON]);

        $this->post('/users/resend-token-validation', ['reference' => 'follow-person']);
        $token = (string)$this->user(self::PERSON)->get('token');
        $this->assertNotSame('', $token);
        $this->post('/users/validate-email/' . $token);

        $this->assertTrue($this->user(self::PERSON)->active);
    }

    // ── A password set by the club (SEC-36) ───────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testAPasswordSetByTheClubSignsTheAccountOutElsewhere(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->post('/admin/users/edit/' . self::PERSON, ['first_name' => 'Renamed']);
        $this->assertSame(5000, (int)$this->user(self::PERSON)->get('session_epoch'), 'not for a new name');

        $this->post('/admin/users/edit/' . self::PERSON, ['password' => 'a phrase about swimming lanes']);
        $this->assertGreaterThan(5000, (int)$this->user(self::PERSON)->get('session_epoch'));

        $this->signInAs(self::PERSON, ['sessionEpoch' => 5000]);
        $this->get('/profile');
        $this->assertRedirectContains('/logout?reason=password_changed');
        $this->get('/logout?reason=password_changed');
        $this->assertRedirectContains('reason=password_changed');
    }

    // ── Signed in as somebody else (BUG-47) ───────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testSigningInAsSomebodyWhosePasswordChangedAtAnotherTime(): void
    {
        $this->impersonate();
        $this->get('/profile');
        $this->assertResponseOk();

        $this->continueSession();
        $this->post('/admin/impersonate/stop');
        $this->continueSession();
        $this->get('/admin/users');
        $this->assertResponseOk();
    }

    /** The club's support works on accounts that are switched off, too. */
    #[WithoutErrorHandler]
    public function testSigningInAsSomebodySwitchedOff(): void
    {
        $this->switchOff();
        $this->impersonate();
        $this->get('/profile');
        $this->assertResponseOk();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function lost(): array
    {
        return [
            'superuser taken away' => [['is_superuser' => false], '/login?reason=closed'],
            'a new password' => [['session_epoch' => 7001], '/logout?reason=password_changed'],
        ];
    }

    /**
     * @param array<string, mixed> $change
     */
    #[WithoutErrorHandler]
    #[DataProvider('lost')]
    public function testWhatHappensToTheSuperuserEndsItForBoth(array $change, string $to): void
    {
        $this->impersonate();
        $this->users()->updateAll($change, ['id' => self::SUPERUSER]);
        $this->get('/profile');
        $this->assertRedirectContains($to);
    }

    private function impersonate(): void
    {
        $this->signInAs(self::SUPERUSER, ['stepUpAt' => time(), 'sessionEpoch' => 7000]);
        $this->post('/admin/impersonate/user', ['user_id' => self::PERSON, 'redirect_to' => '/']);
        $this->assertSame(self::PERSON, $this->_requestSession->read('Auth')?->id);
        $this->continueSession();
    }

    /** The next request of the same browser: the test trait starts each from what it was given. */
    private function continueSession(): void
    {
        $session = $this->_requestSession;
        $this->_session = [];
        $this->session([
            'Auth' => $session->read('Auth'),
            'sessionEpoch' => $session->read('sessionEpoch'),
            'stepUpAt' => time(),
            'Impersonation' => array_filter([
                'real_user_id' => $session->read(ImpersonateController::REAL_USER_KEY),
                'started_at' => $session->read(ImpersonateController::STARTED_AT_KEY),
            ]),
        ]);
    }

    private function switchOff(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->post('/admin/users/toggle-active/' . self::PERSON);
        $this->_session = [];
    }

    private function assertRefused(): void
    {
        $this->assertTrue(
            $this->_response->getStatusCode() === 403 || $this->_response->hasHeader('Location'),
            'still let in: ' . $this->_response->getStatusCode(),
        );
    }

    /**
     * @param array<string, mixed> $more
     */
    private function signInAs(string $id, array $more = []): void
    {
        $this->_session = [];
        $this->session(['Auth' => $this->user($id)] + $more);
    }

    private function user(string $id): User
    {
        $user = $this->users()->get($id);
        assert($user instanceof User);

        return $user;
    }

    private function users(): UsersTable
    {
        /** @var \App\Model\Table\UsersTable $users */
        $users = TableRegistry::getTableLocator()->get('Users');

        return $users;
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        foreach (['club_executives', 'club_coaches'] as $table) {
            $c->delete($table, ['season_id' => self::SEASON]);
        }
        $c->delete('seasons', ['id' => self::SEASON]);
        foreach ([self::SUPERUSER, self::PERSON] as $id) {
            $c->delete('users', ['id' => $id]);
        }
        $c->delete('site_settings', ['setting_key' => 'locales']);
    }
}
