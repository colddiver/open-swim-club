<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller;

use App\Model\Entity\User;
use App\Service\AuditTrail;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\Controller\Admin\Season\SeasonChecksFixtureTrait;
use App\View\AppView;
use Authentication\PasswordHasher\DefaultPasswordHasher;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\EmailTrait;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * What every door into an account holds to: the password rules, who may have which username, and an
 * email change that can be called off.
 */
class AccountRulesTest extends AppTestCase
{
    use EmailTrait;
    use IntegrationTestTrait;
    use SeasonChecksFixtureTrait;

    private const PENDING = '{"email_change":{"to":"thief@example.test","token":"t0ken","expires":4102444800}}';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seedSeasons();
        $this->enableSecurityToken();
        $genders = ConnectionManager::get('test');
        $genders->execute('DELETE FROM swim_genders WHERE id = 99601');
        $genders->insert('swim_genders', ['id' => 99601, 'applies_to_individuals' => 1, 'applies_to_events' => 1]);
    }

    protected function tearDown(): void
    {
        Configure::delete('AuditTrail.cli');
        $this->wipeSeasons();
        ConnectionManager::get('test')->execute('DELETE FROM swim_genders WHERE id = 99601');
        parent::tearDown();
    }

    /** What an account holds as its password is a hash, and a form shows what the account holds. */
    public function testAPasswordBoxIsAlwaysEmpty(): void
    {
        $account = new User(['id' => self::MEMBER], ['markNew' => false, 'source' => 'Users']);
        $account->set('password', (new DefaultPasswordHasher())->hash('What was typed 12'), ['setter' => false]);
        $view = new AppView();
        $view->Form->create($account);

        $box = $view->Form->control('password', ['type' => 'password']);

        $this->assertStringContainsString('type="password"', $box);
        $this->assertDoesNotMatchRegularExpression('/value="[^"]/', $box);
        $this->assertStringNotContainsString((string)$account->get('password'), $box);
    }

    /** The accounts are managed under /admin, which asks for two-factor. Their old doors outside it are gone. */
    #[WithoutErrorHandler]
    #[TestWith(['/users/index'])]
    #[TestWith(['/users/add'])]
    #[TestWith(['/users/edit/' . self::MEMBER])]
    #[TestWith(['/users/delete/' . self::MEMBER])]
    public function testAccountsAreManagedInTheAdminAreaOnly(string $url): void
    {
        $this->as(self::SUPER);

        $this->get($url);

        $this->assertResponseCode(404);
    }

    /** A browser reads a backslash as a slash: this is another site, whatever the first letter says. */
    #[WithoutErrorHandler]
    public function testAfterTheProfileTheRedirectStaysOnThisSite(): void
    {
        $this->as(self::MEMBER);

        $this->get('/users/complete-profile?redirect=' . rawurlencode('/\\elsewhere.example/'));
        $this->assertResponseOk();
        $this->assertResponseRegExp('~name="redirect"[^>]* value="/users/profile"~');

        $this->get('/users/complete-profile?redirect=' . rawurlencode('/seasons/register/5'));
        $this->assertResponseRegExp('~name="redirect"[^>]* value="/seasons/register/5"~');
    }

    #[WithoutErrorHandler]
    public function testAGuestChoosesAPasswordByTheSameRules(): void
    {
        $this->set(self::MEMBER, ['additional_data' => '{"is_guest":true}', 'password' => '']);
        $this->as(self::MEMBER);

        $this->post('/users/complete-profile', $this->profile() + ['password' => 'short-123', 'password_confirm' => 'short-123']);
        $this->assertResponseOk();
        $this->assertResponseContains('Use at least 12 characters');

        $this->post('/users/complete-profile', $this->profile() + [
            'password' => 'a long enough phrase', 'password_confirm' => 'a long enough phrase',
        ]);
        $this->assertResponseCode(302);
    }

    #[WithoutErrorHandler]
    public function testAnAdministratorSetsOneByTheSameRules(): void
    {
        $this->as(self::SUPER);
        $edit = '/admin/users/edit/' . self::MEMBER;
        $account = ['first_name' => 'Member', 'last_name' => 'Tester', 'active' => '1'];

        $this->post($edit, $account + ['password' => 'short-123']);
        $this->assertResponseOk();
        $this->assertSame('x', $this->value("SELECT password FROM users WHERE id = '" . self::MEMBER . "'"));

        $long = str_repeat('a long phrase ', 5);
        $this->post($edit, $account + ['password' => $long]);
        $this->assertResponseCode(302);
        $hash = (string)$this->value("SELECT password FROM users WHERE id = '" . self::MEMBER . "'");
        $this->assertTrue((new DefaultPasswordHasher())->check($long, $hash));
    }

    /** Whoever signs in with that address, or resets its password, would meet the wrong account. */
    #[WithoutErrorHandler]
    public function testAnothersEmailAddressIsNotAUsername(): void
    {
        $this->set(self::MEMBER, ['password' => (new DefaultPasswordHasher())->hash('the old phrase here')]);
        $this->as(self::MEMBER);

        $this->post('/users/update-account', $this->profile() + ['username' => 'sc-exec@example.test']);
        $this->assertSame('sc-member', $this->value("SELECT username FROM users WHERE id = '" . self::MEMBER . "'"));

        $this->post('/users/update-account', $this->profile() + ['username' => 'new.name']);
        $this->assertSame('new.name', $this->value("SELECT username FROM users WHERE id = '" . self::MEMBER . "'"));
    }

    /** One from before the rule is kept until it is changed. */
    #[WithoutErrorHandler]
    public function testAnOldUsernameDoesNotStopTheRestFromBeingSaved(): void
    {
        $this->set(self::MEMBER, ['username' => 'old name@club', 'password' => (new DefaultPasswordHasher())->hash('the old phrase here')]);
        $this->as(self::MEMBER);

        $this->post('/users/update-account', $this->profile(['first_name' => 'Renamed']) + ['username' => 'old name@club']);

        $this->assertSame('Renamed', $this->value("SELECT first_name FROM users WHERE id = '" . self::MEMBER . "'"));
    }

    #[WithoutErrorHandler]
    public function testAnEmailChangeIsCalledOff(): void
    {
        $this->set(self::MEMBER, ['additional_data' => self::PENDING]);
        $this->as(self::MEMBER);
        $this->get('/users/update-account');
        $this->assertResponseContains('thief@example.test');

        $this->post('/users/cancel-email-change');

        $this->assertResponseCode(302);
        $this->assertNull($this->pending());
    }

    /** The old address is told "change your password": so that must be enough. */
    #[WithoutErrorHandler]
    public function testANewPasswordCallsOffAnEmailChange(): void
    {
        $this->set(self::MEMBER, [
            'additional_data' => self::PENDING, 'password' => (new DefaultPasswordHasher())->hash('the old phrase here'),
        ]);
        $this->as(self::MEMBER);

        $this->post('/users/update-account', $this->profile() + [
            'current_password' => 'the old phrase here', 'password' => 'a long enough phrase',
            'password_confirm' => 'a long enough phrase',
        ]);
        $this->assertNull($this->pending());

        // Set by an administrator, for somebody who cannot get in.
        $this->set(self::MEMBER, ['additional_data' => self::PENDING]);
        $this->as(self::SUPER);
        $this->post('/admin/users/edit/' . self::MEMBER, [
            'first_name' => 'Member', 'last_name' => 'Tester', 'active' => '1', 'password' => 'another long phrase',
        ]);
        $this->assertNull($this->pending());
    }

    #[WithoutErrorHandler]
    public function testTheSignInPageSaysAPasswordWasChanged(): void
    {
        $this->get('/logout?reason=password_changed');
        $this->assertRedirectContains('reason=password_changed');
        $this->get('/login?reason=password_changed');
        $this->assertResponseContains('password of your account was changed');
    }

    /**
     * @return array<string, array{string, array<string, mixed>}>
     */
    public static function redirectProvider(): array
    {
        return [
            'a role is taken on' => ['/admin/impersonate/apply', ['role' => 'user', 'redirect_to' => '//evil.example']],
            'and given back' => ['/admin/impersonate/clear', ['redirect_to' => 'https://evil.example']],
            'a fee type' => [
                '/admin/club/fee-types/quick-add',
                ['_translations' => ['en' => ['description' => 'Redirect fee']], 'redirect' => 'https://evil.example'],
            ],
            'a practice group' => [
                '/admin/club/practice-groups/add',
                ['_translations' => ['en' => ['name' => 'Redirect group']], 'redirect_to' => 'https://evil.example'],
            ],
        ];
    }

    /**
     * @param array<string, mixed> $data
     */
    #[DataProvider('redirectProvider')]
    #[WithoutErrorHandler]
    public function testAFormSendsNobodyToAnotherSite(string $url, array $data): void
    {
        $this->as(self::SUPER);

        $this->post($url, $data);

        $this->assertResponseCode(302);
        $this->assertStringNotContainsString('evil.example', $this->_response->getHeaderLine('Location'));
        $c = ConnectionManager::get('test');
        $c->execute("DELETE FROM club_fee_types WHERE code LIKE 'redirect_fee%'");
        $c->execute("DELETE g FROM club_practice_groups g JOIN content_translations t ON t.foreign_key = g.id
            AND t.model = 'ClubPracticeGroups' AND t.content = 'Redirect group'");
        $c->execute("DELETE FROM content_translations WHERE content IN ('Redirect group', 'Redirect fee')");
    }

    /** Whoever sets where links go and how mail leaves can take any account by its password reset. */
    #[WithoutErrorHandler]
    public function testTheAddressAndTheMailServerAreASuperusers(): void
    {
        $posted = ['settings' => ['full_base_url' => 'https://evil.example', 'smtp_host' => 'mail.evil.example', 'creator' => 'Set']];

        $this->as(self::EXEC);
        $this->get('/admin/site-settings');
        $this->assertResponseOk();
        $this->assertResponseNotContains('smtp_');
        $this->assertResponseNotContains('full_base_url');
        $this->post('/admin/site-settings', $posted);
        $this->assertResponseCode(302);
        $keys = "setting_key IN ('full_base_url', 'smtp_host')";
        $this->assertSame('Set', $this->value("SELECT setting_value FROM site_settings WHERE setting_key = 'creator'"));
        $this->assertSame(0, (int)$this->value("SELECT COUNT(*) FROM site_settings WHERE $keys"));

        $this->as(self::SUPER);
        $this->get('/admin/site-settings');
        $this->assertResponseContains('full_base_url');
        $this->assertResponseContains('smtp_host');
        $this->post('/admin/site-settings', $posted);
        $saved = (int)$this->value("SELECT COUNT(*) FROM site_settings WHERE $keys");
        ConnectionManager::get('test')->execute("DELETE FROM site_settings WHERE $keys OR setting_key = 'creator'");
        $this->assertSame(2, $saved);
    }

    /** The older account is kept, whatever a form says. */
    #[WithoutErrorHandler]
    public function testAMergeKeepsTheOlderAccount(): void
    {
        $this->set(self::MEMBER, ['created' => '2020-01-01 00:00:00']);
        $this->set(self::STRANGER, ['created' => '2024-01-01 00:00:00']);
        $this->as(self::SUPER);

        $this->post('/admin/users/merge', ['survivor_id' => self::STRANGER, 'loser_id' => self::MEMBER]);

        $this->assertResponseCode(302);
        $this->assertSame('sc-member', $this->value("SELECT username FROM users WHERE id = '" . self::MEMBER . "'"));
    }

    public function testAFormCannotGiveAnAccountRights(): void
    {
        $users = TableRegistry::getTableLocator()->get('Users');
        $posted = [
            'role' => 'superuser', 'active' => true, 'additional_data' => ['x' => 1], 'is_superuser' => true,
            'provider_payout_account_id' => 'acct_1', 'provider_payout_onboarding_complete' => true,
            'club_executives' => [['season_id' => 1]], 'payments' => [['amount' => 1]], 'club_assets' => [[]],
            'first_name' => 'Kept',
        ];

        $user = $users->patchEntity(new User(), $posted, ['validate' => false]);

        $this->assertSame(['first_name'], $user->getDirty());
    }

    /** The link that pays somebody's entries, and the one that moves an account's address, are keys. */
    public function testTheHistoryKeepsNoKeys(): void
    {
        Configure::write('AuditTrail.cli', true);
        AuditTrail::actor([]);
        $users = TableRegistry::getTableLocator()->get('Users');
        $member = $users->get(self::MEMBER);
        $member->set('additional_data', json_decode(self::PENDING, true), ['guard' => false]);
        $member->set('first_name', 'Recorded');
        $users->saveOrFail($member, ['checkRules' => false]);

        $changed = (string)$this->value(
            "SELECT changed FROM audit_logs WHERE source = 'users' AND primary_key = '" . self::MEMBER . "'
             ORDER BY id DESC LIMIT 1",
        );
        $this->assertStringContainsString('Recorded', $changed);
        $this->assertStringNotContainsString('t0ken', $changed);

        $this->assertTrue(AuditTrail::isKey('payment_token'));
        $this->assertTrue(AuditTrail::isKey('secret'));
        $this->assertTrue(AuditTrail::isKey('access_token'));
        $this->assertFalse(AuditTrail::isKey('token_key'), 'the name of a piece of wording');
        $this->assertFalse(AuditTrail::isKey('secret_verified'));
        ConnectionManager::get('test')->execute("DELETE FROM audit_logs WHERE primary_key = '" . self::MEMBER . "'");
    }

    /**
     * @param array<string, mixed> $change
     * @return array<string, mixed>
     */
    private function profile(array $change = []): array
    {
        return $change + [
            'first_name' => 'Member', 'last_name' => 'Tester', 'date_of_birth' => '1990-01-01', 'phone' => '902-555-0101',
            'location_id' => '99401', 'swim_gender_id' => '99601', 'confirmedDetails' => '1', 'providedPrivacyConsent' => '1',
        ];
    }

    /**
     * @param array<string, mixed> $values
     */
    private function set(string $user, array $values): void
    {
        ConnectionManager::get('test')->update('users', $values + ['location_id' => 99401], ['id' => $user]);
    }

    private function pending(): mixed
    {
        $data = $this->value("SELECT additional_data FROM users WHERE id = '" . self::MEMBER . "'");

        return json_decode((string)$data, true)['email_change'] ?? null;
    }
}
