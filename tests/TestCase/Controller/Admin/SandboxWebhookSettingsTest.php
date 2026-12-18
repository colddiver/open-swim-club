<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Lib\EncryptedSetting;
use App\Service\SandboxStripe;
use App\Service\StripeHealth;
use App\Test\TestCase\AppTestCase;
use App\Test\TestCase\FakeStripeTrait;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The sandbox's webhook, registered from Site Settings: on the sandbox's own test keys, its signing
 * secret kept, the earlier one at the same address removed; and not at all on a sandbox site, which
 * hears its test meets at the ordinary address.
 */
class SandboxWebhookSettingsTest extends AppTestCase
{
    use FakeStripeTrait;
    use IntegrationTestTrait;

    private const ADMIN = '9b964000-0000-4000-8000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();
        $this->wipe();
        $this->startFakeStripe();
        ConnectionManager::get('test')->insert('users', [
            'id' => self::ADMIN, 'username' => 'sandbox-hook-admin', 'email' => 'sandbox-hook-admin@example.invalid',
            'password' => 'x', 'role' => 'user', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Site', 'last_name' => 'Admin', 'date_of_birth' => '1980-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::ADMIN)]);
        $this->enableCsrfToken();
        $this->enableRetainFlashMessages();
        StripeHealth::forget();
    }

    protected function tearDown(): void
    {
        StripeHealth::forget();
        $this->stopFakeStripe();
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testItIsRegisteredOnTheSandboxAndItsSecretKept(): void
    {
        $this->liveSiteWithASandbox();
        $this->processor->endpoints['we_old'] = [
            'id' => 'we_old', 'object' => 'webhook_endpoint', 'url' => 'http://localhost/payments/webhook/sandbox',
            'status' => 'enabled', 'enabled_events' => ['payment_intent.succeeded'],
        ];

        $this->post('/admin/settings/register-sandbox-webhook');

        $this->assertRedirectContains('#stripe-sandbox');
        $this->assertFlashMessage(
            'Registered the sandbox webhook and saved its signing secret. Test meets’ card payments are now told of by the provider too.',
        );
        $this->assertSame(
            [['post', '/v1/webhook_endpoints', 'sk_test_rehearsal_not_real']],
            array_values(array_filter($this->processor->asked, fn(array $asked): bool => $asked[0] === 'post')),
            'made on the sandbox, never on the live account',
        );
        $this->assertContains(
            ['delete', '/v1/webhook_endpoints/we_old', 'sk_test_rehearsal_not_real'],
            $this->processor->asked,
        );
        $this->assertSame(['we_fake2'], array_keys($this->processor->endpoints), 'the earlier one is removed');
        $this->assertStringEndsWith('/payments/webhook/sandbox', $this->processor->endpoints['we_fake2']['url']);
        $stored = TableRegistry::getTableLocator()->get('SiteSettings')->findAsKeyValue();
        $this->assertSame(
            'whsec_made_for_we_fake2',
            EncryptedSetting::decrypt($stored[SandboxStripe::WEBHOOK_SECRET_SETTING]),
        );

        $this->get('/admin/settings/site-settings');
        $this->assertResponseOk();
        $this->assertResponseContains('id="stripe-sandbox"');
        $this->assertResponseContains('Register it again');
    }

    #[WithoutErrorHandler]
    public function testASandboxSiteNeedsNone(): void
    {
        $c = ConnectionManager::get('test');
        $c->insert('site_settings', [
            'setting_key' => 'stripe_test_secret_key', 'setting_value' => EncryptedSetting::encrypt('sk_test_own'),
        ]);
        $c->insert('site_settings', ['setting_key' => 'stripe_test_publishable_key', 'setting_value' => 'pk_test_own']);

        $this->post('/admin/settings/register-sandbox-webhook');

        $this->assertFlashMessage(
            'This site runs on test keys, so test meets are told of at its ordinary webhook. Nothing more is needed.',
        );
        $this->assertNotContains('sk_test_own', $this->keysAskedFor('/v1/webhook_endpoints'), 'nothing asked of the sandbox');
        $this->get('/admin/settings/site-settings');
        $this->assertResponseContains('Not needed');
        $this->assertResponseContains('Sandbox: no money moves', 'the admin header says so');
    }

    private function wipe(): void
    {
        ConnectionManager::get('test')->deleteQuery('users')->where(['id' => self::ADMIN])->execute();
    }
}
