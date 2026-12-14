<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Lib\EncryptedSetting;
use App\Service\Ai\AiSettings;
use App\Test\TestCase\AppTestCase;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The AI settings belong to their own screen, superusers only (Admin/AiController). The general
 * Site Settings page once listed them under "Other Settings": an administrator could change them
 * there, and every save sent the stored key back to be encrypted a second time, breaking it.
 */
class SiteSettingsLeavesAiAloneTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const ADMIN = '9b963000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $c = ConnectionManager::get('test');
        $c->insert('users', [
            'id' => self::ADMIN, 'username' => 'ai-leave-admin', 'email' => 'ai-leave-admin@example.invalid',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 0, 'active' => 1,
            'first_name' => 'Site', 'last_name' => 'Admin', 'date_of_birth' => '1980-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $settings = [
            'ai_connection_1_type' => 'anthropic',
            'ai_connection_1_key' => EncryptedSetting::encrypt('sk-ant-kept-as-is'),
            AiSettings::MEMBER_DATA => '0',
            AiSettings::categoryKey('assistant') => '{"connection":1}',
        ];
        foreach ($settings as $key => $value) {
            $c->insert('site_settings', ['setting_key' => $key, 'setting_value' => $value]);
        }
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();
        $this->enableSecurityToken();
        $this->seatOnCommittee(self::ADMIN);
    }

    protected function tearDown(): void
    {
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testTheAiSettingsAreNeitherShownNorChangedHere(): void
    {
        $this->get('/admin/settings/site-settings');
        $this->assertResponseOk();
        $this->assertResponseNotContains('settings[ai_');
        $this->assertResponseNotContains('ai_connection_1_key');

        // What the page used to post back: the stored key as it is, and a change of member data.
        $stored = $this->stored();
        $this->post('/admin/settings/site-settings', ['settings' => [
            'ai_connection_1_key' => $stored['ai_connection_1_key'],
            AiSettings::MEMBER_DATA => '1',
            AiSettings::categoryKey('assistant') => '{"connection":2}',
        ]]);

        $after = $this->stored();
        $this->assertSame($stored['ai_connection_1_key'], $after['ai_connection_1_key']);
        $this->assertSame('sk-ant-kept-as-is', EncryptedSetting::decrypt($after['ai_connection_1_key']));
        $this->assertSame('0', $after[AiSettings::MEMBER_DATA]);
        $this->assertSame('{"connection":1}', $after[AiSettings::categoryKey('assistant')]);
    }

    /** @return array<string, string> */
    private function stored(): array
    {
        return TableRegistry::getTableLocator()->get('SiteSettings')->findAsKeyValue();
    }

    private function wipe(): void
    {
        $c = ConnectionManager::get('test');
        $c->deleteQuery('site_settings')->where(['setting_key LIKE' => 'ai\_%'])->execute();
        $c->deleteQuery('users')->where(['id' => self::ADMIN])->execute();
    }
}
