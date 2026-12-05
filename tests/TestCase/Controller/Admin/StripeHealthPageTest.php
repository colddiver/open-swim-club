<?php
declare(strict_types=1);

namespace App\Test\TestCase\Controller\Admin;

use App\Lib\EncryptedSetting;
use App\Service\StripeHealth;
use App\Service\StripeProbe;
use App\Service\StripeService;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Cache\Engine\ArrayEngine;
use Cake\Datasource\ConnectionManager;
use Cake\ORM\TableRegistry;
use Cake\TestSuite\IntegrationTestTrait;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;

/**
 * The settings page tells a treasurer what the provider check found, and the admin banner backs
 * it up when the key is refused.
 *
 * The provider is never reached: a result is planted in the health cache, exactly as a real check
 * would leave it, and the page is rendered through the real controller and templates. What is
 * under test is that each finding reaches the screen in words.
 */
class StripeHealthPageTest extends AppTestCase
{
    use IntegrationTestTrait;

    private const SUPER = '9b980000-0000-4000-8000-000000000001';

    private const GOOD = [
        'configured' => true, 'mode' => 'live', 'checkedAt' => 1789400000,
        'key' => ['ok' => true, 'problem' => null, 'detail' => ''],
        'account' => [
            'id' => 'acct_page_test', 'name' => 'Swim Club', 'country' => 'CA', 'currency' => 'cad',
            'chargesEnabled' => true, 'payoutsEnabled' => true,
        ],
        'currency' => ['site' => 'cad', 'ok' => true],
        'publishable' => ['present' => true, 'mode' => 'live', 'ok' => true],
        'webhook' => [
            'configured' => true, 'reachable' => true, 'url' => 'http://localhost/payments/webhook',
            'endpoint' => ['id' => 'we_1', 'url' => 'http://localhost/payments/webhook', 'status' => 'enabled', 'events' => ['*']],
            'missing' => [], 'extra' => [], 'hasSecret' => true, 'others' => [],
        ],
        'delivery' => ['lastVerifiedAt' => 1789300000, 'lastRejectedAt' => null, 'rejectedCount' => 0],
    ];

    private ?array $probeCacheBefore = null;

    protected function setUp(): void
    {
        parent::setUp();
        // The probe's real cache is a file under tmp/; never overwrite a developer's last result.
        $this->probeCacheBefore = Cache::getConfig(StripeProbe::CACHE_CONFIG);
        Cache::drop(StripeProbe::CACHE_CONFIG);
        Cache::setConfig(StripeProbe::CACHE_CONFIG, ['className' => ArrayEngine::class]);
        $this->wipe();
        $conn = ConnectionManager::get('test');
        $conn->insert('site_settings', ['setting_key' => 'locales', 'setting_value' => '["en"]']);
        // A key the page can decrypt, so the provider section and its cards render at all.
        $conn->insert('site_settings', ['setting_key' => 'stripe_secret_key', 'setting_value' => EncryptedSetting::encrypt('sk_live_page')]);
        $conn->insert('site_settings', ['setting_key' => 'stripe_publishable_key', 'setting_value' => 'pk_live_page']);
        $conn->insert('users', [
            'id' => self::SUPER, 'username' => 'health-super', 'email' => 'health@example.test',
            'password' => 'x', 'role' => 'superuser', 'is_superuser' => 1, 'active' => 1,
            'first_name' => 'Health', 'last_name' => 'Super', 'date_of_birth' => '1980-01-01',
            'info_confirmed_at' => '2026-01-01 00:00:00',
            'created' => '2026-01-01 00:00:00', 'modified' => '2026-01-01 00:00:00',
        ]);
        $this->session(['Auth' => TableRegistry::getTableLocator()->get('Users')->get(self::SUPER)]);
        $this->enableRetainFlashMessages();
    }

    protected function tearDown(): void
    {
        StripeHealth::forget();
        Cache::drop(StripeProbe::CACHE_CONFIG);
        if ($this->probeCacheBefore !== null) {
            Cache::setConfig(StripeProbe::CACHE_CONFIG, $this->probeCacheBefore);
        }
        $this->wipe();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAHealthyProviderReadsAsReady(): void
    {
        $this->plant(self::GOOD);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseOk();
        $this->assertResponseContains('Ready to take payments');
        $this->assertResponseContains('acct_page_test');
        $this->assertResponseContains('Run check now');
        $this->assertResponseNotContains('rejecting this site');
    }

    #[WithoutErrorHandler]
    public function testARefusedKeyIsNamedOnThePageAndInTheBanner(): void
    {
        $this->plant([
            'key' => ['ok' => false, 'problem' => 'invalid', 'detail' => 'Invalid API Key provided'],
            'account' => null,
        ] + self::GOOD);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseOk();
        $this->assertResponseContains('the key is wrong, or has been revoked');
        $this->assertResponseContains('Invalid API Key provided');
        // The banner every admin page carries, so nobody has to open this screen to learn it.
        $this->assertFlashMessageContains('rejecting this site');
    }

    #[WithoutErrorHandler]
    public function testRefusedDeliveriesPointAtTheSigningSecret(): void
    {
        $this->plant([
            'delivery' => ['lastVerifiedAt' => 1789300000, 'lastRejectedAt' => 1789390000, 'rejectedCount' => 4],
        ] + self::GOOD);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseOk();
        $this->assertResponseContains('4 event(s) refused since');
        $this->assertResponseContains('Needs attention');
    }

    #[WithoutErrorHandler]
    public function testAPublishableKeyFromTheWrongSideIsCalledOut(): void
    {
        $this->plant(['publishable' => ['present' => true, 'mode' => 'test', 'ok' => false]] + self::GOOD);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseContains('Wrong side: it is a TEST key and the secret key is LIVE');
    }

    // ── Test keys, silence, the event version ────────────────────────────────

    #[WithoutErrorHandler]
    public function testATestKeyWherePaymentsAreRealNeedsAttention(): void
    {
        $this->plant(['mode' => 'test', 'expectedMode' => 'live'] + self::GOOD);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseOk();
        $this->assertResponseContains('This is a test-mode key, on a site taking real payments');
        $this->assertResponseContains('Needs attention');
    }

    #[WithoutErrorHandler]
    public function testATestKeyOnASandboxIsFine(): void
    {
        $this->plant(['mode' => 'test', 'expectedMode' => null] + self::GOOD);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseContains('Ready to take payments');
        $this->assertResponseNotContains('on a site taking real payments');
    }

    #[WithoutErrorHandler]
    public function testPaymentsWithNoEventSinceAreFlagged(): void
    {
        $this->plant(['silence' => ['payments' => 3]] + self::GOOD);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseContains('3 payment(s) were recorded over the last day with no event received since');
        $this->assertResponseContains('Needs attention');
    }

    #[WithoutErrorHandler]
    public function testAnEndpointOnAnotherReleaseOffersAReplacement(): void
    {
        $health = self::GOOD;
        $health['webhook']['apiVersion'] = ['endpoint' => '2026-08-26.dahlia', 'expected' => '2026-10-28.endive', 'releaseOk' => false];
        $this->plant($health);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseContains('2026-08-26.dahlia, but this site is written for 2026-10-28.endive');
        $this->assertResponseContains('Replace the webhook');
        $this->assertResponseNotContains('Add the missing events');
    }

    // ── The test payment ──────────────────────────────────────────────────────

    #[WithoutErrorHandler]
    public function testWithoutATestKeyTheCardSaysHowToTurnItOn(): void
    {
        $this->plant(self::GOOD);
        $this->get('/admin/settings/site-settings');
        $this->assertResponseContains('Not run yet');
        $this->assertResponseContains('Save a test-mode secret key in the test-payment field');
        $this->assertResponseNotContains('Make a test payment now');
    }

    #[WithoutErrorHandler]
    public function testAFailedRunIsShownWithWhatTheProviderSaid(): void
    {
        $this->plant(self::GOOD);
        ConnectionManager::get('test')->insert('site_settings', [
            'setting_key' => StripeProbe::SETTING_KEY, 'setting_value' => EncryptedSetting::encrypt('sk_test_page'),
        ]);
        Cache::write(StripeProbe::CACHE_KEY, [
            'status' => 'failed', 'reason' => null, 'at' => 1789400000,
            'apiVersion' => StripeService::API_VERSION, 'sdkVersion' => '23.0.0',
            'failedStep' => 'create',
            'error' => ['class' => 'InvalidRequestException', 'message' => 'Received unknown parameter: foo',
                'code' => 'parameter_unknown', 'requestId' => 'req_page', 'httpStatus' => 400],
            'steps' => [['name' => 'create', 'ok' => false, 'ms' => 212]],
            'intentId' => null,
        ], StripeProbe::CACHE_CONFIG);

        $this->get('/admin/settings/site-settings');
        $this->assertResponseContains('Failed');
        $this->assertResponseContains('Received unknown parameter: foo');
        $this->assertResponseContains('req_page');
        $this->assertResponseContains('Make a test payment now');
    }

    #[WithoutErrorHandler]
    public function testTheButtonWithNoKeySaysThereWasNothingToTry(): void
    {
        $this->enableCsrfToken();
        $this->post('/admin/settings/run-stripe-probe');
        $this->assertRedirectContains('site-settings#stripe-probe');
        $this->assertFlashMessageContains('No test-payment key is saved');
    }

    // ── What may be saved where ───────────────────────────────────────────────

    public function testKeysInTheWrongFieldAreRefusedAndTheRestKept(): void
    {
        [$data, $refused, $warnings] = StripeService::checkKeyFields([
            'stripe_publishable_key' => 'sk_live_would_be_published',
            'stripe_secret_key' => 'pk_live_cannot_charge',
            StripeProbe::SETTING_KEY => 'sk_live_would_charge_a_card',
            'name' => 'Club',
        ], 'live');

        $this->assertSame(['name' => 'Club'], $data);
        $this->assertCount(3, $refused);
        $this->assertSame([], $warnings);
    }

    public function testATestKeyIsSavedButWarnedAboutOnlyWherePaymentsAreReal(): void
    {
        $posted = ['stripe_secret_key' => 'sk_test_ok', 'stripe_publishable_key' => 'pk_test_ok', StripeProbe::SETTING_KEY => 'rk_test_ok'];

        [$data, $refused, $warnings] = StripeService::checkKeyFields($posted, 'live');
        $this->assertSame($posted, $data);
        $this->assertSame([], $refused);
        $this->assertCount(2, $warnings);

        [, , $sandbox] = StripeService::checkKeyFields($posted, null);
        $this->assertSame([], $sandbox);
    }

    public function testBlankFieldsAreLeftAlone(): void
    {
        $posted = ['stripe_secret_key' => '', StripeProbe::SETTING_KEY => ''];

        $this->assertSame([$posted, [], []], StripeService::checkKeyFields($posted, 'live'));
    }

    #[WithoutErrorHandler]
    public function testARefusedKeyIsNotStored(): void
    {
        $this->enableCsrfToken();
        $this->post('/admin/settings/site-settings', ['settings' => [StripeProbe::SETTING_KEY => 'sk_live_nope']]);

        $this->assertFlashMessageContains('must be a test-mode secret key');
        $this->assertFalse(TableRegistry::getTableLocator()->get('SiteSettings')->exists(['setting_key' => StripeProbe::SETTING_KEY]));
    }

    private function plant(array $health): void
    {
        Cache::write(StripeHealth::CACHE_KEY, $health, StripeHealth::CACHE_CONFIG);
    }

    private function wipe(): void
    {
        $conn = ConnectionManager::get('test');
        $conn->execute("DELETE FROM users WHERE id = '" . self::SUPER . "'");
        $conn->deleteQuery('site_settings')
            ->where(['setting_key IN' => ['locales', 'stripe_secret_key', 'stripe_publishable_key', StripeProbe::SETTING_KEY]])
            ->execute();
    }
}
