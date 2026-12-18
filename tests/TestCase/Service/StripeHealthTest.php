<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\StripeHealth;
use App\Service\StripeService;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Cake\Routing\Router;
use DateTimeImmutable;
use DateTimeZone;
use PHPUnit\Framework\Attributes\WithoutErrorHandler;
use RuntimeException;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\AuthenticationException;
use Stripe\Exception\PermissionException;

/**
 * The payment-provider check turns what the provider says into something a treasurer can act on.
 *
 * The two calls that reach the provider are stood in for, so nothing here touches the network; what
 * is under test is the classification -- a wrong key, a restricted one, an unreachable provider,
 * a key pair from different sides -- and the delivery record the webhook handler keeps.
 */
class StripeHealthTest extends AppTestCase
{
    private const ACCOUNT = [
        'id' => 'acct_123', 'name' => 'Club', 'country' => 'CA', 'currency' => 'cad',
        'chargesEnabled' => true, 'payoutsEnabled' => true,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Configure::write('Stripe.secretKey', 'sk_live_abc');
        Configure::write('Stripe.publishableKey', 'pk_live_abc');
        Configure::write('Stripe.webhookSecret', 'whsec_abc');
        Configure::write('App.currency', 'cad');
        StripeHealth::forget();
        $this->wipeDelivery();
    }

    protected function tearDown(): void
    {
        Configure::write('Stripe.secretKey', '');
        Configure::write('Stripe.publishableKey', '');
        Configure::write('Stripe.webhookSecret', '');
        StripeHealth::forget();
        $this->wipeDelivery();
        parent::tearDown();
    }

    #[WithoutErrorHandler]
    public function testAGoodKeyReportsTheAccountAndAMatchingCurrency(): void
    {
        $health = $this->health(fn() => self::ACCOUNT)->check();
        $this->assertTrue($health['key']['ok']);
        $this->assertSame('live', $health['mode']);
        $this->assertSame('acct_123', $health['account']['id']);
        $this->assertTrue($health['currency']['ok']);
        $this->assertTrue($health['publishable']['ok']);
    }

    #[WithoutErrorHandler]
    public function testEachWayTheProviderCanSayNoIsToldApart(): void
    {
        $cases = [
            'invalid' => AuthenticationException::factory('Invalid API Key provided'),
            'restricted' => PermissionException::factory('This API key does not have the permissions'),
            'unreachable' => ApiConnectionException::factory('Could not connect to Stripe'),
            'error' => new RuntimeException('something else'),
        ];
        foreach ($cases as $expected => $exception) {
            StripeHealth::forget();
            $health = $this->health(fn() => throw $exception)->check();
            $this->assertFalse($health['key']['ok'], $expected);
            $this->assertSame($expected, $health['key']['problem']);
            $this->assertNull($health['account']);
        }
    }

    #[WithoutErrorHandler]
    public function testAPublishableKeyFromTheOtherSideIsFlagged(): void
    {
        // A live secret with a test publishable key: every server-side check passes, and the
        // payment form fails. This is the mistake the mode comparison exists for.
        Configure::write('Stripe.publishableKey', 'pk_test_abc');
        $health = $this->health(fn() => self::ACCOUNT)->check();
        $this->assertTrue($health['key']['ok']);
        $this->assertFalse($health['publishable']['ok']);
        $this->assertSame('test', $health['publishable']['mode']);
    }

    #[WithoutErrorHandler]
    public function testAMissingPublishableKeyAndAForeignCurrencyAreFlagged(): void
    {
        Configure::write('Stripe.publishableKey', '');
        $health = $this->health(fn() => ['currency' => 'usd'] + self::ACCOUNT)->check();
        $this->assertFalse($health['publishable']['present']);
        $this->assertNull($health['publishable']['ok']);
        $this->assertFalse($health['currency']['ok']);
    }

    public function testKeyModesReadOffThePrefixAndRestrictedKeysCount(): void
    {
        $this->assertSame('live', StripeService::keyMode('sk_live_x'));
        $this->assertSame('test', StripeService::keyMode('rk_test_x'));
        $this->assertSame('live', StripeService::keyMode('pk_live_x'));
        $this->assertNull(StripeService::keyMode(''));
        $this->assertNull(StripeService::keyMode('not-a-key'));
    }

    public function testTheDeliveryRecordCountsRefusalsUntilOneGetsThrough(): void
    {
        $this->assertSame([
            'lastVerifiedAt' => null, 'lastRejectedAt' => null, 'rejectedCount' => 0,
            'sandboxLastVerifiedAt' => null, 'sandboxLastRejectedAt' => null,
        ], StripeHealth::delivery());

        StripeHealth::recordDelivery(false);
        StripeHealth::recordDelivery(false);
        $after = StripeHealth::delivery();
        $this->assertSame(2, $after['rejectedCount']);
        $this->assertNotNull($after['lastRejectedAt']);
        $this->assertNull($after['lastVerifiedAt']);

        // A verified event is proof the secret is right: the count starts over.
        StripeHealth::recordDelivery(true);
        $after = StripeHealth::delivery();
        $this->assertSame(0, $after['rejectedCount']);
        $this->assertNotNull($after['lastVerifiedAt']);
        $this->assertNull($after['sandboxLastVerifiedAt'], 'the live address proves nothing about the sandbox');
    }

    public function testTheSandboxAddressKeepsItsOwnRecord(): void
    {
        StripeHealth::recordDelivery(false, true);
        StripeHealth::recordDelivery(true, true);
        $after = StripeHealth::delivery();
        $this->assertNotNull($after['sandboxLastVerifiedAt']);
        $this->assertNotNull($after['sandboxLastRejectedAt']);
        // A rehearsal's events say nothing about whether real payments are heard.
        $this->assertNull($after['lastVerifiedAt']);
        $this->assertNull($after['lastRejectedAt']);
        $this->assertSame(0, $after['rejectedCount']);
    }

    #[WithoutErrorHandler]
    public function testNothingIsAskedWhenNoKeyIsConfigured(): void
    {
        Configure::write('Stripe.secretKey', '');
        $asked = false;
        $health = $this->health(function () use (&$asked) {
            $asked = true;

            return self::ACCOUNT;
        })->check();
        $this->assertFalse($health['configured']);
        $this->assertFalse($asked);
    }

    /**
     * The bookkeeping rows' `created` and `modified` are instants, stored in UTC like every other
     * table's, whatever the club's own clock says -- on the first write and on every one after.
     */
    #[WithoutErrorHandler]
    public function testTheDeliveryRecordIsStampedInUtc(): void
    {
        $zone = date_default_timezone_get();
        date_default_timezone_set('America/Halifax');
        try {
            StripeHealth::recordDelivery(true); // inserts
            StripeHealth::recordDelivery(true); // updates
        } finally {
            date_default_timezone_set($zone);
        }

        $row = ConnectionManager::get('test')->execute(
            'SELECT created, modified FROM site_settings WHERE setting_key = ?',
            [StripeHealth::KEY_LAST_VERIFIED],
        )->fetch('assoc');
        $now = time();
        foreach (['created', 'modified'] as $column) {
            $stored = (new DateTimeImmutable($row[$column], new DateTimeZone('UTC')))->getTimestamp();
            $this->assertLessThan(120, abs($now - $stored), "{$column} is {$row[$column]}, not UTC.");
        }
    }

    // ── Webhook silence ───────────────────────────────────────────────────────

    public function testPaymentsWithNoEventSinceAreCountedOnceAnHourHasPassed(): void
    {
        $this->seedPayments([
            ['9c770000-0000-4000-8000-000000000001', 'stripe', 'succeeded', 3 * 3600],
            ['9c770000-0000-4000-8000-000000000002', 'stripe', 'succeeded', 2 * 3600],
            // Too young: the event may simply be on its way.
            ['9c770000-0000-4000-8000-000000000003', 'stripe', 'succeeded', 600],
            // Not Stripe's, or not money taken.
            ['9c770000-0000-4000-8000-000000000004', 'cash', 'succeeded', 3 * 3600],
            ['9c770000-0000-4000-8000-000000000005', 'stripe', 'failed', 3 * 3600],
            // Older than a day: a silence long since dealt with.
            ['9c770000-0000-4000-8000-000000000006', 'stripe', 'succeeded', 30 * 3600],
        ]);
        try {
            $this->assertSame(['payments' => 2], StripeHealth::webhookSilence(null));
            // An event verified after the older one: only the payment after it is overdue.
            $this->assertSame(['payments' => 1], StripeHealth::webhookSilence(time() - (int)(2.5 * 3600)));
            // An event since the last of them: nothing is overdue.
            $this->assertNull(StripeHealth::webhookSilence(time() - 1800));
        } finally {
            $this->seedPayments([]);
        }
    }

    // ── The endpoint's event version ──────────────────────────────────────────

    public function testOnlyAnotherNamedReleaseCountsAgainstTheEndpoint(): void
    {
        $url = Router::url('/payments/webhook', true);
        $endpoint = fn(string $version): array => [[
            'id' => 'we_1', 'url' => $url, 'status' => 'enabled', 'events' => ['*'], 'apiVersion' => $version,
        ]];
        $release = fn(string $version): ?bool => (new StripeHealth(fn() => self::ACCOUNT, fn() => $endpoint($version)))
            ->webhookStatus()['apiVersion']['releaseOk'];

        $this->assertTrue($release(StripeService::API_VERSION));
        $this->assertTrue($release('2026-09-30.' . StripeService::apiRelease(StripeService::API_VERSION)), 'an older month of the same release');
        $this->assertFalse($release('2026-08-26.dahlia'));
        $this->assertNull($release(''), 'follows the account default: unknown, not wrong');
    }

    public function testTheReleaseIsReadOffTheVersion(): void
    {
        $this->assertSame('endive', StripeService::apiRelease('2026-10-28.endive'));
        $this->assertNull(StripeService::apiRelease(''));
        $this->assertNull(StripeService::apiRelease('2026-10-28'));
    }

    /**
     * @param list<array{0: string, 1: string, 2: string, 3: int}> $rows id, provider, status, age in seconds.
     */
    private function seedPayments(array $rows): void
    {
        $conn = ConnectionManager::get('test');
        $conn->deleteQuery('payments')->where(['id LIKE' => '9c770000-%'])->execute();
        $conn->deleteQuery('payment_types')->where(['id' => 977])->execute();
        if ($rows === []) {
            return;
        }
        $conn->insert('payment_types', ['id' => 977, 'code' => 'silence-9c77', 'is_system_type' => 1]);
        foreach ($rows as [$id, $provider, $status, $age]) {
            $conn->insert('payments', [
                'id' => $id, 'payment_type_id' => 977, 'direction' => 'inbound', 'amount' => 10,
                'provider' => $provider, 'status' => $status,
                // Instants are stored in UTC.
                'created' => gmdate('Y-m-d H:i:s', time() - $age),
            ]);
        }
    }

    private function health(callable $account): StripeHealth
    {
        // No webhook endpoint registered: reachable, nothing points here. Not what these test.
        return new StripeHealth($account, fn(): array => []);
    }

    private function wipeDelivery(): void
    {
        ConnectionManager::get('test')->execute(
            "DELETE FROM site_settings WHERE setting_key IN ('"
            . implode("','", StripeHealth::DELIVERY_KEYS) . "')",
        );
    }
}
