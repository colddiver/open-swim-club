<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Auth\Staff;
use App\Auth\TwoFactorRequirement;
use App\Controller\Admin\DatabaseController;
use App\Controller\Admin\SettingsController;
use App\Model\Entity\User;
use App\Service\SiteBackupService;
use App\Service\StripeHealth;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Cake\Utility\Inflector;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use ReflectionClass;
use ReflectionMethod;

/**
 * What an administrator or executive can do, against what the screens and requests let them do.
 *
 * A review of the two roles (December 2026) found five gaps. Site Settings saved any key posted to
 * it. Anyone in the admin area could change a superuser's email and password, or switch them off.
 * The account form saved fields it does not show, a coach's payout account among them. Executives
 * reached the whole admin area without two-factor. And Delete and Merge buttons were drawn for
 * people the rules refuse, so pressing one sent them to the home page; meanwhile an executive saw
 * every Edit in the admin lists greyed out, though they may use it.
 */
class AdminPowersTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9b9a1000-0000-4000-8000-000000000001';
    private const SUPERUSER = '9b9a1000-0000-4000-8000-000000000002';
    private const MEMBER = '9b9a1000-0000-4000-8000-000000000003';
    private const EXECUTIVE = '9b9a1000-0000-4000-8000-000000000004';
    private const SEASON = 97101;
    private const MADE_UP = 'admin_powers_made_up';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', ['setting_key' => 'name', 'setting_value' => 'Riverbend Aquatic Club']);
        // The account screen joins the group: a user without one is not found there.
        $people = [
            self::ADMIN => ['powers-admin', 'user', 0],
            self::SUPERUSER => ['powers-super', 'user', 1],
            self::MEMBER => ['powers-member', 'user', 0],
            self::EXECUTIVE => ['powers-exec', 'user', 0],
        ];
        foreach ($people as $id => [$username, $role, $super]) {
            $c->insert('users', [
                'id' => $id, 'username' => $username, 'email' => $username . '@example.invalid',
                'password' => 'x', 'role' => $role, 'is_superuser' => $super, 'active' => 1,
                'first_name' => 'Powers', 'last_name' => $username, 'date_of_birth' => '1980-01-01',
                'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        // Far enough ahead to be the latest season anyone sat on the committee for.
        $c->insert('seasons', [
            'id' => self::SEASON,
            'start_date' => date('Y-m-d', strtotime('+900 days')),
            'end_date' => date('Y-m-d', strtotime('+1200 days')),
        ]);
        // ADMIN stands for anybody in the admin area who is not a superuser: a committee member.
        foreach ([self::EXECUTIVE, self::ADMIN] as $userId) {
            $c->insert('club_executives', [
                'user_id' => $userId, 'season_id' => self::SEASON, 'club_executive_role_id' => 1,
            ]);
        }
        $this->enableCsrfToken();
        $this->enableSecurityToken();
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    // ── 1. Site Settings saves only what it shows ─────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testSiteSettingsSavesOnlyTheSettingsItShows(): void
    {
        $this->signInAs(self::ADMIN);
        $delivery = StripeHealth::DELIVERY_KEYS[0];
        $this->post('/admin/settings/site-settings', ['settings' => [
            'name' => 'Riverbend RAC',
            self::MADE_UP => 'invented',
            $delivery => 'forged',
        ]]);
        $this->assertResponseCode(302);

        $stored = TableRegistry::getTableLocator()->get('SiteSettings')->findAsKeyValue();
        $this->assertSame('Riverbend RAC', $stored['name']);
        $this->assertArrayNotHasKey(self::MADE_UP, $stored);
        $this->assertNotSame('forged', $stored[$delivery] ?? null);
    }

    /** The list the save accepts and the fields the page draws are the same list. */
    #[WithoutErrorHandler]
    public function testTheAcceptedKeysAreTheFieldsOnThePage(): void
    {
        $this->signInAs(self::SUPERUSER);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseOk();

        preg_match_all('/name="settings\[([^\]]+)\]/', (string)$this->_response->getBody(), $m);
        $onPage = array_values(array_unique($m[1]));
        sort($onPage);
        $accepted = array_values(array_unique([...SettingsController::FORM_KEYS, 'name']));
        sort($accepted);
        $this->assertSame($accepted, $onPage);
    }

    // ── The database and its backups are for superusers ───────────────────────────────────────

    /**
     * Every action there is, read from the controller, so that a new one is covered as it is added.
     *
     * @return array<string, array{0: string}>
     */
    public static function databaseActions(): array
    {
        $cases = [];
        foreach ((new ReflectionClass(DatabaseController::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            $own = $method->getDeclaringClass()->getName() === DatabaseController::class;
            if ($own && !in_array($method->getName(), ['initialize', 'beforeFilter'], true)) {
                $cases[$method->getName()] = ['/admin/database/' . Inflector::dasherize($method->getName())];
            }
        }
        $pages = ['', '/download', '/stored/download', '/stored/delete', '/validate', '/restore'];
        foreach ($pages as $page) {
            $cases['the backup page' . $page] = ['/admin/backup' . $page];
        }

        return $cases;
    }

    #[WithoutErrorHandler]
    #[DataProvider('databaseActions')]
    public function testAnExecutiveCannotUseTheDatabaseOrItsBackups(string $url): void
    {
        $dir = SiteBackupService::dir();
        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        $backup = $dir . DS . 'zz-powers-' . uniqid() . '.zip';
        file_put_contents($backup, 'a backup');
        $before = glob($dir . DS . '*.zip');
        try {
            // A recent password does not stand in for being a superuser.
            $this->session(['stepUpAt' => time()]);
            $this->signInAs(self::EXECUTIVE);
            foreach (['get', 'post'] as $method) {
                $data = ['name' => basename($backup), 'stored' => basename($backup), 'sql' => 'SELECT 1'];
                $method === 'get' ? $this->get($url) : $this->post($url, $data);
                // Refused by the rules for a delete, and by the controller for the rest.
                $this->assertContains($this->_response->getStatusCode(), [302, 403], $method);
            }
            $this->assertSame($before, glob($dir . DS . '*.zip'), 'nothing saved, nothing deleted');
        } finally {
            if (is_file($backup)) {
                unlink($backup);
            }
        }
    }

    /** The identity in the session is a copy made at sign-in: what counts is the account now. */
    #[WithoutErrorHandler]
    public function testTheDatabaseClosesWhenSuperuserIsTakenAway(): void
    {
        $users = TableRegistry::getTableLocator()->get('Users');
        $this->session(['stepUpAt' => time()]);
        $this->signInAs(self::SUPERUSER);
        $this->get('/admin/backup');
        $this->assertResponseOk();

        $users->updateAll(['is_superuser' => false], ['id' => self::SUPERUSER]);
        foreach (['/admin/backup', '/admin/database'] as $url) {
            $this->get($url);
            $this->assertNotSame(200, $this->_response->getStatusCode(), $url);
        }
    }

    // ── 2. A superuser's account is for superusers to change ──────────────────────────────────

    #[WithoutErrorHandler]
    public function testAnAdminCannotChangeASuperusersAccount(): void
    {
        $this->signInAs(self::ADMIN);

        $this->get('/admin/users/edit/' . self::SUPERUSER);
        $this->assertRedirectContains('/admin/users');

        $this->post('/admin/users/edit/' . self::SUPERUSER, [
            'username' => 'powers-super', 'email' => 'taken-over@example.invalid', 'password' => 'new-password-1',
        ]);
        $this->post('/admin/users/toggle-active/' . self::SUPERUSER);

        $super = $this->user(self::SUPERUSER);
        $this->assertSame('powers-super@example.invalid', $super->email);
        $this->assertSame('x', $super->password);
        $this->assertTrue($super->active);
    }

    #[WithoutErrorHandler]
    public function testASuperuserCanStillChangeAnotherSuperusersAccount(): void
    {
        $other = '9b9a1000-0000-4000-8000-000000000005';
        ConnectionManager::get('test')->insert('users', [
            'id' => $other, 'username' => 'powers-super2', 'email' => 'powers-super2@example.invalid',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Powers', 'last_name' => 'Two', 'date_of_birth' => '1980-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->signInAs(self::SUPERUSER);
        $this->post('/admin/users/toggle-active/' . $other);

        $this->assertFalse($this->user($other)->active);
    }

    // ── 3. The account form saves only its own fields ─────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testTheAccountFormSavesOnlyTheFieldsItShows(): void
    {
        $this->signInAs(self::ADMIN);
        $this->post('/admin/users/edit/' . self::MEMBER, [
            'username' => 'powers-member', 'email' => 'powers-member@example.invalid',
            'first_name' => 'Renamed',
            'provider_payout_account_id' => 'acct_forged',
            'provider_payout_onboarding_complete' => 1,
            'token' => 'forged-token',
        ]);
        $this->assertResponseCode(302);

        $member = $this->user(self::MEMBER);
        $this->assertSame('Renamed', $member->first_name);
        $this->assertNull($member->provider_payout_account_id);
        $this->assertNotSame('forged-token', $member->token);
    }

    // ── 4. Executives use two-factor ──────────────────────────────────────────────────────────

    public function testExecutivesMustUseTwoFactorLikeAdministrators(): void
    {
        $was = Configure::read('OneTimePasswordAuthenticator.login');
        Configure::write('OneTimePasswordAuthenticator.login', true);
        try {
            $required = new TwoFactorRequirement();
            // As the sign-in hands it over: the user's data, with nothing about the committee.
            $this->assertTrue($required->isRequired(['id' => self::EXECUTIVE, 'role' => 'user']));
            $this->assertTrue($required->isRequired(['id' => self::ADMIN, 'role' => 'user']));
            $this->assertFalse($required->isRequired(['id' => self::MEMBER, 'role' => 'user']));
        } finally {
            Configure::write('OneTimePasswordAuthenticator.login', $was);
        }
        $this->assertTrue(Staff::is($this->user(self::EXECUTIVE)));
        $this->assertFalse(Staff::is($this->user(self::MEMBER)));
    }

    // ── 5. Buttons follow the rules ───────────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testDeleteAndMergeAreDrawnOnlyForThoseWhoMayUseThem(): void
    {
        $this->signInAs(self::ADMIN);
        $this->get('/admin/users/view/' . self::MEMBER);
        $this->assertResponseOk();
        $this->assertResponseNotContains('/admin/users/delete/');
        $this->assertResponseNotContains('/admin/users/merge');
        $this->assertResponseContains('/admin/users/edit/' . self::MEMBER);

        $this->signInAs(self::SUPERUSER);
        $this->get('/admin/users/view/' . self::MEMBER);
        $this->assertResponseOk();
        $this->assertResponseContains('/admin/users/delete/' . self::MEMBER);
        $this->assertResponseContains('/admin/users/merge');
    }

    #[WithoutErrorHandler]
    public function testAnExecutiveCanUseTheEditButtonsInTheAdminLists(): void
    {
        $sizes = TableRegistry::getTableLocator()->get('SwimRelaySizes');
        $size = $sizes->find()->first() ?? $sizes->saveOrFail($sizes->newEntity(['team_size' => 4]));

        $this->signInAs(self::EXECUTIVE);
        $this->get('/admin/swim/relay-sizes');
        $this->assertResponseOk();
        $this->assertResponseContains('href="/admin/swim/relay-sizes/edit/' . $size->id . '"');
        $this->assertResponseNotContains('/admin/swim/relay-sizes/delete/');
    }

    private function signInAs(string $id): void
    {
        $this->session(['Auth' => $this->user($id)]);
    }

    private function user(string $id): User
    {
        /** @var \App\Model\Entity\User $user */
        $user = TableRegistry::getTableLocator()->get('Users')->get($id);

        return $user;
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('club_executives')->where(['season_id' => self::SEASON])->execute();
        $c->deleteQuery('seasons')->where(['id' => self::SEASON])->execute();
        $c->deleteQuery('users')->where(['id LIKE' => '9b9a1000-%'])->execute();
        $c->deleteQuery('site_settings')
            ->where(['setting_key IN' => ['name', self::MADE_UP, ...StripeHealth::DELIVERY_KEYS]])
            ->execute();
    }
}
