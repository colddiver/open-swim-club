<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * Site Settings on tabs, one form across them all; AI assistance is a link to its own page, shown
 * to superusers only, since that page is theirs.
 */
class SiteSettingsTabsTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPER = '9b964000-0000-4000-8000-000000000001';
    private const ADMIN = '9b964000-0000-4000-8000-000000000002';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $users = [self::SUPER => ['tabs-super', 'superuser', 1], self::ADMIN => ['tabs-admin', 'user', 0]];
        foreach ($users as $id => [$name, $role, $super]) {
            ConnectionManager::get('test')->insert('users', [
                'id' => $id, 'username' => $name, 'email' => $name . '@example.invalid', 'password' => 'x',
                'role' => $role, 'is_superuser' => $super, 'active' => 1, 'first_name' => 'Tab',
                'last_name' => 'Tester', 'date_of_birth' => '1980-01-01', 'info_confirmed_at' => '2026-01-01 00:00:00',
                'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
            ]);
        }
        // An empty site_settings sends everyone to the first-run wizard.
        ConnectionManager::get('test')->insert('site_settings', ['setting_key' => 'tabs_test', 'setting_value' => '1']);
        // In the admin area without being a superuser: a committee member.
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheGroupsAreOnTabsInOneForm(): void
    {
        $this->signIn(self::SUPER);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseOk();
        $body = (string)$this->_response->getBody();
        foreach (['general', 'swimming', 'payments', 'email', 'maps'] as $tab) {
            $this->assertStringContainsString('id="pane-' . $tab . '"', $body);
        }
        $this->assertSame(1, substr_count($body, 'id="site-settings-form"'));
        $this->assertStringContainsString('name="settings[stripe_publishable_key]"', $body);
        $this->assertStringContainsString('name="settings[here_api_key]"', $body);
        $this->assertStringContainsString('href="/admin/ai"', $body);

        $this->signIn(self::ADMIN);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseNotContains('href="/admin/ai"', 'not an administrator\'s page');
        $this->assertResponseNotContains('id="pane-email"', 'nor the mail server');
    }

    private function signIn(string $id): void
    {
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get($id)]);
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('users')->where(['id IN' => [self::SUPER, self::ADMIN]])->execute();
        $c->deleteQuery('site_settings')->where(['setting_key' => 'tabs_test'])->execute();
    }
}
