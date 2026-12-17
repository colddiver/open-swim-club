<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Test\TestCase\AppTestCase;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Cache\Cache;
use Cake\Datasource\ConnectionManager;
use Cake\I18n\DateTime;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\TestSuite\TestEmailTransport;
use CakeDC\Auth\Authentication\AuthenticationService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RobThree\Auth\Providers\Qr\EndroidQrCodeProvider;
use RobThree\Auth\TwoFactorAuth;

/**
 * The ways into somebody else's account that do not go through their password and their code:
 * a sign-in link, an invitation copied to another inbox, a record that carries an account with it,
 * and a session left open.
 */
class AccountTakeoverTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;

    private const SUPER = 'a4820000-0000-4000-8000-000000000001';
    private const EXEC = 'a4820000-0000-4000-8000-000000000002';
    private const MEMBER = 'a4820000-0000-4000-8000-000000000003';
    private const CARRIED_OVER = 'a4820000-0000-4000-8000-000000000004';
    private const PASSWORD = 'the-password-they-know';
    private const NEW_PASSWORD = 'zq-a-new-passphrase-8481';
    private const SECRET = 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP';
    private const TOKEN = 'a48200000000400080000000000000aa';
    private const SEASON = 8481;
    private const MEMBERSHIP = 'a4820000-0000-4000-8000-0000000000b1';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        $hash = (new DefaultPasswordHasher())->hash(self::PASSWORD);
        $people = [
            self::SUPER => ['at-super', 1, $hash],
            self::EXEC => ['at-exec', 0, $hash],
            self::MEMBER => ['at-member', 0, $hash],
            // As the old site left them: a hash that can never verify.
            self::CARRIED_OVER => ['at-carried', 0, sha1('whatever')],
        ];
        foreach ($people as $id => [$name, $super, $password]) {
            $c->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.test', 'password' => $password,
                'role' => 'user', 'is_superuser' => $super, 'active' => 1, 'first_name' => 'Ada', 'last_name' => 'Tester',
                'date_of_birth' => '1990-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        $this->seatOnCommittee(self::EXEC);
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

    // ── A sign-in link proves the mailbox, not the second factor ─────────────

    /**
     * @return array<string, array{0: string}>
     */
    public static function staffProvider(): array
    {
        return ['a superuser' => [self::SUPER], 'an executive' => [self::EXEC]];
    }

    #[WithoutErrorHandler]
    #[DataProvider('staffProvider')]
    public function testASignInLinkDoesNotReplaceTheCode(string $id): void
    {
        $this->enrol($id);
        $this->followLink($id);

        $this->assertRedirectContains('/verify');
        $this->assertArrayNotHasKey('Auth', $_SESSION ?? [], 'signed in on the mailbox alone');
    }

    #[WithoutErrorHandler]
    public function testAMemberWhoChoseTwoFactorIsAskedForTheCodeToo(): void
    {
        $this->enrol(self::MEMBER);
        $this->followLink(self::MEMBER);

        $this->assertRedirectContains('/verify');
    }

    #[WithoutErrorHandler]
    public function testAMemberWithoutTwoFactorStillSignsInByLink(): void
    {
        $this->followLink(self::MEMBER, '/meets');

        $this->assertRedirect('/meets');
        $this->assertArrayHasKey('Auth', $_SESSION ?? []);
    }

    /** The link was sent to bring them somewhere, and the code must not lose the way there. */
    #[WithoutErrorHandler]
    public function testTheCodeLeadsOnToWhereTheLinkWasGoing(): void
    {
        $this->enrol(self::MEMBER);
        $this->followLink(self::MEMBER, '/meets');
        $verify = (string)$this->_response->getHeaderLine('Location');

        $this->session((array)($_SESSION ?? []));
        $this->get((string)preg_replace('#^https?://[^/]+#', '', $verify));
        $this->assertResponseOk();

        $this->session((array)($_SESSION ?? []));
        $this->post('/verify', ['code' => $this->code()]);
        $this->assertRedirectContains('/login');
        $this->assertArrayNotHasKey(AuthenticationService::TWO_FACTOR_VERIFY_SESSION_KEY, $_SESSION ?? []);

        $this->session((array)($_SESSION ?? []));
        $this->get('/login');
        $this->assertRedirect('/meets');
        $this->assertNull($this->row(self::MEMBER)['additional_data'], 'used once');
    }

    // ── The invitation's link is for the person invited ──────────────────────

    #[WithoutErrorHandler]
    public function testOnlyTheMemberGetsTheSignInLink(): void
    {
        $this->invitation(self::MEMBER, 'inbox@example.test');
        $this->signIn(self::EXEC);
        $this->post('/admin/season/memberships/send-invitation/' . self::MEMBERSHIP);

        $theirs = $this->bodyTo('at-member@example.test');
        $this->assertStringContainsString('single-token-login?token=', $theirs);
        $copy = $this->bodyTo('inbox@example.test');
        $this->assertStringNotContainsString('token=', $copy, 'the copy signs its reader in as the member');
        $this->assertStringContainsString('/seasons/membership/' . self::MEMBERSHIP, $copy);
    }

    #[WithoutErrorHandler]
    #[DataProvider('staffProvider')]
    public function testNoSignInLinkIsMadeForStaff(string $id): void
    {
        $this->invitation($id, 'inbox@example.test');
        $this->signIn(self::EXEC);
        $this->post('/admin/season/memberships/send-invitation/' . self::MEMBERSHIP);

        $this->assertNull($this->row($id)['login_token']);
        $this->assertStringContainsString('/seasons/membership/' . self::MEMBERSHIP, $this->bodyTo($this->row($id)['email']));
    }

    /**
     * @return array<string, array{0: array<string, mixed>}>
     */
    public static function badRecipientsProvider(): array
    {
        return [
            'an address that is not one' => [['recipient_emails_raw' => 'club@example.test, not-an-address']],
            'a group the email is not for' => [['recipient_roles' => ['subject', 'executives']]],
        ];
    }

    /**
     * @param array<string, mixed> $recipients
     */
    #[WithoutErrorHandler]
    #[DataProvider('badRecipientsProvider')]
    public function testATriggerRefusesRecipientsItShouldNotHave(array $recipients): void
    {
        $this->signIn(self::EXEC);
        $this->post('/admin/email/triggers/add', $recipients + [
            'event_key' => 'membership.admin_created', 'recipient_roles' => ['subject'], 'is_active' => '1',
            '_translations' => ['en' => ['name' => 'at-trigger']],
        ]);

        $this->assertResponseOk('the form comes back');
        $this->assertFalse(
            TableRegistry::getTableLocator()->get('EmailTriggers')->exists(['event_key' => 'membership.admin_created']),
        );
    }

    // ── An account is not changed through a record that points at it ─────────

    #[WithoutErrorHandler]
    public function testTheCoachFormCannotChangeTheCoachesAccount(): void
    {
        $c = ConnectionManager::get('test');
        $this->season();
        $c->insert('club_coaches', ['id' => self::SEASON, 'user_id' => self::SUPER, 'season_id' => self::SEASON]);
        $before = $this->row(self::SUPER);

        $this->signIn(self::EXEC);
        $this->post('/admin/club/coaches/edit/' . self::SEASON, [
            'user_id' => self::SUPER, 'season_id' => self::SEASON,
            'user' => ['email' => 'mine@example.test', 'password' => self::NEW_PASSWORD, 'active' => '0'],
        ]);

        $after = $this->row(self::SUPER);
        foreach (['email', 'password', 'active'] as $field) {
            $this->assertSame($before[$field], $after[$field], $field);
        }
    }

    // ── A session is not the person ──────────────────────────────────────────

    /**
     * @return array<string, array{0: array<string, string>}>
     */
    public static function wrongCurrentPasswordProvider(): array
    {
        return [
            'left out' => [[]],
            'empty' => [['current_password' => '']],
            'a zero' => [['current_password' => '0']],
            'wrong' => [['current_password' => 'not-the-password']],
        ];
    }

    /**
     * @param array<string, string> $current
     */
    #[WithoutErrorHandler]
    #[DataProvider('wrongCurrentPasswordProvider')]
    public function testTheAccountPageAsksForTheCurrentPassword(array $current): void
    {
        $before = $this->row(self::MEMBER)['password'];
        $this->signIn(self::MEMBER);
        $this->post('/users/update-account', $current + $this->details() + [
            'password' => self::NEW_PASSWORD, 'password_confirm' => self::NEW_PASSWORD,
        ]);

        $this->assertSame($before, $this->row(self::MEMBER)['password']);
        $this->assertResponseOk('the form comes back');
    }

    /**
     * @param array<string, string> $current
     */
    #[WithoutErrorHandler]
    #[DataProvider('wrongCurrentPasswordProvider')]
    public function testTheChangePasswordScreenAsksForTheCurrentPassword(array $current): void
    {
        $before = $this->row(self::MEMBER)['password'];
        $this->signIn(self::MEMBER);
        $this->post('/users/change-password', $current + [
            'password' => self::NEW_PASSWORD, 'password_confirm' => self::NEW_PASSWORD,
        ]);

        $this->assertSame($before, $this->row(self::MEMBER)['password']);
    }

    /**
     * The confirmation goes to the new address, which is the one somebody at an open session chose.
     *
     * @param array<string, string> $current
     */
    #[WithoutErrorHandler]
    #[DataProvider('wrongCurrentPasswordProvider')]
    public function testANewEmailAddressAsksForTheCurrentPassword(array $current): void
    {
        $this->signIn(self::MEMBER);
        $this->post('/users/update-account', $current + ['email' => 'mine@example.test'] + $this->details());

        $this->assertNull($this->row(self::MEMBER)['additional_data'], 'no change is pending');
        $this->assertNoMailSent();
    }

    #[WithoutErrorHandler]
    public function testTheRightPasswordChangesBoth(): void
    {
        $this->signIn(self::MEMBER);
        $this->post('/users/update-account', [
            'email' => 'new@example.test', 'current_password' => self::PASSWORD,
            'password' => self::NEW_PASSWORD, 'password_confirm' => self::NEW_PASSWORD,
        ] + $this->details());

        $this->assertRedirectContains('/profile');
        $row = $this->row(self::MEMBER);
        $this->assertTrue((new DefaultPasswordHasher())->check(self::NEW_PASSWORD, $row['password']));
        $this->assertStringContainsString('new@example.test', (string)$row['additional_data']);
    }

    #[WithoutErrorHandler]
    public function testDetailsAloneNeedNoPassword(): void
    {
        $this->signIn(self::MEMBER);
        $this->post('/users/update-account', ['first_name' => 'Grace'] + $this->details());

        $this->assertRedirectContains('/profile');
        $this->assertSame('Grace', $this->row(self::MEMBER)['first_name']);
    }

    #[WithoutErrorHandler]
    public function testAnAccountWithNoPasswordChoosesItsFirstOne(): void
    {
        $this->signIn(self::CARRIED_OVER);
        $this->post('/users/update-account', [
            'email' => 'at-carried@example.test',
            'password' => self::NEW_PASSWORD, 'password_confirm' => self::NEW_PASSWORD,
        ] + $this->details());

        $this->assertTrue((new DefaultPasswordHasher())->check(self::NEW_PASSWORD, $this->row(self::CARRIED_OVER)['password']));
    }

    #[WithoutErrorHandler]
    public function testTwoFactorIsNotResetOnASessionAlone(): void
    {
        $this->enrol(self::SUPER);
        $this->signIn(self::SUPER);
        $this->post('/users/two-factor-reset/' . self::SUPER);

        $this->assertRedirectContains('/users/step-up');
        $this->assertSame(1, (int)$this->row(self::SUPER)['secret_verified']);
    }

    /** Turning it on would put the account behind somebody else's phone. */
    #[WithoutErrorHandler]
    public function testTwoFactorIsNotTurnedOnOnASessionAlone(): void
    {
        $this->signIn(self::MEMBER);
        $this->get('/users/two-factor-setup');

        $this->assertRedirectContains('/users/step-up');
        $this->assertNull($this->row(self::MEMBER)['secret']);
        $this->assertSame('/users/two-factor-setup', $_SESSION['stepUpReturn'] ?? null);
    }

    #[WithoutErrorHandler]
    public function testAResetSignsOutTheAccountsOtherSessions(): void
    {
        $this->enrol(self::MEMBER);
        $this->signIn(self::MEMBER, ['stepUpAt' => time()]);
        $this->post('/users/two-factor-reset/' . self::MEMBER);

        $row = $this->row(self::MEMBER);
        $this->assertSame(0, (int)$row['secret_verified']);
        $this->assertGreaterThan(0, (int)$row['session_epoch']);
        $this->assertSame((int)$row['session_epoch'], $_SESSION['sessionEpoch'] ?? null, 'this one stays');
    }

    // ── A forgotten password ─────────────────────────────────────────────────

    /**
     * @return array<string, array{0: bool}>
     */
    public static function signedInOrNotProvider(): array
    {
        return ['signed out' => [false], 'still signed in' => [true]];
    }

    #[WithoutErrorHandler]
    #[DataProvider('signedInOrNotProvider')]
    public function testAResetLinkNeverAsksForTheOldPassword(bool $signedIn): void
    {
        $this->resetToken(self::MEMBER, '+2 days');
        if ($signedIn) {
            $this->signIn(self::MEMBER, ['stepUpAt' => time()]);
        }
        $this->get('/users/reset-password/' . self::TOKEN);
        $this->assertRedirectContains('/users/change-password');
        $this->assertArrayNotHasKey('Auth', $_SESSION ?? []);
        $this->assertArrayNotHasKey('stepUpAt', $_SESSION ?? []);

        $after = (array)($_SESSION ?? []);
        // session() adds to what is there, and the sign-in must not come back with it.
        $this->_session = $after;
        $this->get('/users/change-password');
        $this->assertResponseOk();
        $this->assertResponseNotContains('current_password');

        $this->_session = $after;
        $this->post('/users/change-password', [
            'password' => self::NEW_PASSWORD, 'password_confirm' => self::NEW_PASSWORD,
        ]);
        $row = $this->row(self::MEMBER);
        $this->assertTrue((new DefaultPasswordHasher())->check(self::NEW_PASSWORD, $row['password']));
        $this->assertNull($row['token'], 'the link works once');
        $this->assertArrayNotHasKey('Users.resetPasswordUserId', $_SESSION ?? []);
        $this->assertNull($_SESSION['Users']['resetPasswordUserId'] ?? null, 'and so does the page it opened');
    }

    #[WithoutErrorHandler]
    public function testALinkThatIsNoGoodSignsNobodyOut(): void
    {
        $this->resetToken(self::MEMBER, '-2 days');
        foreach ([self::TOKEN, 'nonsense'] as $token) {
            $this->signIn(self::MEMBER);
            $this->get('/users/reset-password/' . $token);
            $this->assertArrayHasKey('Auth', $_SESSION ?? [], $token);
        }
    }

    // ── helpers ──────────────────────────────────────────────────────────────

    private function enrol(string $id): void
    {
        ConnectionManager::get('test')->update('users', ['secret' => self::SECRET, 'secret_verified' => 1], ['id' => $id]);
    }

    private function code(): string
    {
        return (new TwoFactorAuth(new EndroidQrCodeProvider(), 'Open Swim Club'))->getCode(self::SECRET);
    }

    private function followLink(string $id, ?string $destination = null): void
    {
        ConnectionManager::get('test')->update('users', [
            'login_token' => self::TOKEN,
            'login_token_date' => DateTime::now()->format('Y-m-d H:i:s'),
            'additional_data' => $destination === null ? null : json_encode(['post_login_redirect' => $destination]),
        ], ['id' => $id]);
        $this->get('/users/single-token-login?token=' . self::TOKEN);
    }

    private function resetToken(string $id, string $expires): void
    {
        ConnectionManager::get('test')->update('users', [
            'token' => self::TOKEN, 'token_expires' => gmdate('Y-m-d H:i:s', (int)strtotime($expires)),
        ], ['id' => $id]);
    }

    private function season(): void
    {
        ConnectionManager::get('test')->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('-30 days')),
            'end_date' => date('Y-m-d', strtotime('+300 days')),
        ]);
    }

    /** A registration the club started for somebody, and a trigger that copies its invitation to an inbox. */
    private function invitation(string $userId, string $copyTo): void
    {
        $c = ConnectionManager::get('test');
        $this->season();
        $c->insert('season_memberships', [
            'id' => self::MEMBERSHIP, 'user_id' => $userId, 'season_id' => self::SEASON,
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $body = '<a href="{{membership.action_url}}">Go on</a>{{membership.link_note}}';
        $c->insert('email_templates', [
            'id' => self::SEASON, 'slug' => 'at-invitation', 'name' => 'at-invitation', 'category' => 'system',
            'subject' => 'Join', 'body_html' => '{{body}}', 'default_body' => $body, 'is_active' => 1,
        ]);
        foreach (['subject' => 'Join', 'default_body' => $body] as $field => $content) {
            $c->insert('content_translations', [
                'model' => 'EmailTemplates', 'foreign_key' => self::SEASON, 'field' => $field,
                'locale' => 'en', 'content' => $content,
            ]);
        }
        $c->insert('email_triggers', [
            'id' => self::SEASON, 'event_key' => 'membership.admin_created', 'email_template_id' => self::SEASON,
            'recipient_roles' => '["subject"]', 'recipient_emails' => json_encode([$copyTo]), 'is_active' => 1,
        ]);
    }

    private function bodyTo(string $address): string
    {
        foreach (TestEmailTransport::getMessages() as $message) {
            if (array_key_exists($address, $message->getTo())) {
                return $message->getBodyHtml();
            }
        }
        $this->fail('Nothing was sent to ' . $address);
    }

    /**
     * @return array<string, string>
     */
    private function details(): array
    {
        return ['first_name' => 'Ada', 'last_name' => 'Tester', 'email' => 'at-member@example.test'];
    }

    /**
     * @param array<string, mixed> $extra
     */
    private function signIn(string $id, array $extra = []): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)] + $extra);
    }

    /**
     * @return array<string, mixed>
     */
    private function row(string $id): array
    {
        return (array)ConnectionManager::get('test')->selectQuery('*', 'users')->where(['id' => $id])->execute()->fetch('assoc');
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('content_translations')->where(['model' => 'EmailTemplates', 'foreign_key' => self::SEASON])->execute();
        $c->deleteQuery('email_triggers')->where(['event_key' => 'membership.admin_created'])->execute();
        $c->deleteQuery('email_logs')->where(['email_template_id' => self::SEASON])->execute();
        $c->deleteQuery('email_templates')->where(['id' => self::SEASON])->execute();
        $c->deleteQuery('season_memberships')->where(['id' => self::MEMBERSHIP])->execute();
        $c->deleteQuery('club_coaches')->where(['season_id' => self::SEASON])->execute();
        $c->deleteQuery('seasons')->where(['id' => self::SEASON])->execute();
        $c->deleteQuery('users')->where(['id LIKE' => 'a4820000-%'])->execute();
        $c->deleteQuery('site_settings')->where(['setting_key' => 'locales'])->execute();
    }
}
