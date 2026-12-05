<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\Http\ServerRequest;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use Feedback\Inspector\LongListInspector;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The club's timezone is searched for, not scrolled for (FB-0048).
 *
 * The setting was a dropdown of every zone PHP knows, 419 of them. It is now the searchable picker
 * the admin screens use for people and meets: the zone is typed ("Halifax"), the hidden field
 * carries it under the setting's old name, so saving reads it as before.
 */
class SiteSettingsTimezonePickerTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPER = '9b962000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        ConnectionManager::get('test')->insert('users', [
            'id' => self::SUPER, 'username' => 'fb-tz-super', 'email' => 'fb-tz-super@example.invalid',
            'password' => 'x', 'role' => 'superuser', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Zone', 'last_name' => 'Super', 'date_of_birth' => '1980-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::SUPER)]);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheTimezoneIsASearchNotADropdown(): void
    {
        $this->setting('America/Halifax');
        $this->get('/admin/settings/site-settings');

        $this->assertResponseOk();
        $body = (string)$this->_response->getBody();
        $this->assertStringNotContainsString('<select name="settings[timezone]"', $body);
        $this->assertResponseContains('name="settings[timezone]" class="user-ac-hidden"');
        $this->assertResponseContains('value="America/Halifax" data-required="1"');
        // The label still names the box the zone is typed into.
        $this->assertResponseContains('for="setting-timezone"');
        $this->assertResponseContains('id="setting-timezone"');
        // Every zone is still there to be found, just not as options.
        $this->assertResponseContains('"id":"Europe\/Paris"');

        $long = array_filter(
            LongListInspector::lists($body),
            fn(array $l): bool => $l['count'] > LongListInspector::DEFAULT_THRESHOLD,
        );
        $this->assertSame([], array_values($long), 'No dropdown on the page is long enough to be reported.');
        $this->assertSame([], (new LongListInspector())->inspect($body, new ServerRequest(['url' => '/admin/settings/site-settings'])));
    }

    #[WithoutErrorHandler]
    public function testAZoneTheListLeavesOutIsKeptAsStored(): void
    {
        // An alias PHP accepts but no longer lists; the dropdown would have shown, and saved, Africa/Abidjan.
        $this->setting('US/Eastern');
        $this->get('/admin/settings/site-settings');

        $this->assertResponseOk();
        $this->assertResponseContains('value="US/Eastern" data-required="1"');
        $this->assertResponseContains('placeholder="Search time zones, e.g. Halifax or Europe/Paris…" value="US/Eastern"');
    }

    private function setting(string $timezone): void
    {
        ConnectionManager::get('test')->insert('site_settings', ['setting_key' => 'timezone', 'setting_value' => $timezone]);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM site_settings WHERE setting_key = 'timezone'");
        $conn->execute("DELETE FROM users WHERE id = '" . self::SUPER . "'");
    }
}
