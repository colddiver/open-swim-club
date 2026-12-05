<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\StripeProbe;
use App\Service\StripeService;
use App\Test\TestCase\AppTestCase;
use Cake\Cache\Cache;
use Cake\Cache\Engine\ArrayEngine;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\Stripe;
use Stripe\Util\CaseInsensitiveArray;

/**
 * The probe against a stand-in for the provider: what it sends, and how it reads what comes back.
 * Nothing here reaches the network.
 */
class StripeProbeTest extends AppTestCase
{
    private const KEY = 'sk_test_probe_9c76'; // gitleaks:allow (test fixture)

    /**
     * @var list<array{method: string, url: string, headers: array, params: array}>
     */
    private array $sent = [];

    /**
     * @var array<string, array{0: string, 1: int}> Response per URL fragment, first match wins.
     */
    private array $answers = [];

    private ?array $cacheConfigBefore;

    private ?string $globalKeyBefore;

    protected function setUp(): void
    {
        parent::setUp();

        // The real config writes under tmp/; a test must not overwrite a developer's last result.
        $this->cacheConfigBefore = Cache::getConfig(StripeProbe::CACHE_CONFIG);
        Cache::drop(StripeProbe::CACHE_CONFIG);
        Cache::setConfig(StripeProbe::CACHE_CONFIG, ['className' => ArrayEngine::class]);

        $this->globalKeyBefore = Stripe::getApiKey();
        Stripe::setApiKey('sk_live_the_sites_own_key');

        $this->answers = [
            '/v1/payment_intents/pi_9c76' => [json_encode([
                'id' => 'pi_9c76', 'object' => 'payment_intent', 'status' => 'succeeded',
                'latest_charge' => ['id' => 'ch_9c76', 'object' => 'charge'],
            ]), 200],
            '/v1/payment_intents' => ['{"id":"pi_9c76","object":"payment_intent","status":"succeeded","latest_charge":"ch_9c76"}', 200],
            '/v1/refunds' => ['{"id":"re_9c76","object":"refund","status":"succeeded"}', 200],
        ];

        ApiRequestor::setHttpClient(new class ($this->sent, $this->answers) implements ClientInterface {
            public function __construct(private array &$sent, private array &$answers)
            {
            }

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->sent[] = ['method' => $method, 'url' => $absUrl, 'headers' => $headers, 'params' => $params];
                foreach ($this->answers as $fragment => [$body, $code]) {
                    if (str_contains($absUrl, $fragment)) {
                        return [$body, $code, new CaseInsensitiveArray(['Request-Id' => 'req_9c76'])];
                    }
                }

                return ['{"error":{"message":"no stand-in for ' . $absUrl . '"}}', 500, new CaseInsensitiveArray([])];
            }
        });
    }

    protected function tearDown(): void
    {
        ApiRequestor::setHttpClient(null);
        Stripe::setApiKey($this->globalKeyBefore);
        Cache::drop(StripeProbe::CACHE_CONFIG);
        if ($this->cacheConfigBefore !== null) {
            Cache::setConfig(StripeProbe::CACHE_CONFIG, $this->cacheConfigBefore);
        }
        parent::tearDown();
    }

    private function probe(string $key = self::KEY): StripeProbe
    {
        return new StripeProbe(fn(): string => $key);
    }

    public function testAPaymentIsMadeReadBackAndRefunded(): void
    {
        $result = $this->probe()->run();

        $this->assertSame('passed', $result['status'], json_encode($result['error']));
        $this->assertSame(['create', 'retrieve', 'refund'], array_column($result['steps'], 'name'));
        $this->assertCount(3, $this->sent);
        $this->assertSame($result, StripeProbe::last());
    }

    /** The point of the probe: it asks for what a member's payment asks for, plus the test card. */
    public function testThePaymentIsMadeWithTheParametersMembersPaymentsUse(): void
    {
        $this->probe()->run();

        $create = $this->sent[0];
        $this->assertStringEndsWith('/v1/payment_intents', $create['url']);
        $expected = StripeService::paymentIntentParams(StripeProbe::AMOUNT_CENTS, 'cad', [StripeProbe::METADATA_KEY => '1']);
        foreach ($expected as $field => $value) {
            $this->assertSame($value, $create['params'][$field], $field);
        }
        $this->assertSame('pm_card_visa', $create['params']['payment_method']);
        $this->assertSame('true', $create['params']['confirm'], 'as the SDK encodes it on the wire');

        $refund = $this->sent[2];
        $this->assertStringEndsWith('/v1/refunds', $refund['url']);
        $this->assertSame('ch_9c76', $refund['params']['charge']);
        $this->assertSame([StripeProbe::METADATA_KEY => '1'], $refund['params']['metadata']);
    }

    public function testItUsesTheTestKeyAndThePinnedVersionAndLeavesTheGlobalKeyAlone(): void
    {
        $this->probe()->run();

        foreach ($this->sent as $request) {
            $headers = implode("\n", $request['headers']);
            $this->assertStringContainsString('Bearer ' . self::KEY, $headers);
            $this->assertStringContainsString('Stripe-Version: ' . StripeService::API_VERSION, $headers);
        }
        $this->assertSame('sk_live_the_sites_own_key', Stripe::getApiKey());
    }

    public function testWithNoKeyNothingIsTried(): void
    {
        $result = $this->probe('')->run();

        $this->assertSame('skipped', $result['status']);
        $this->assertSame([], $this->sent);
    }

    public function testALiveKeyIsRefusedBeforeAnyRequest(): void
    {
        $result = $this->probe('sk_live_9c76')->run();

        $this->assertSame('failed', $result['status']);
        $this->assertSame('not_a_test_key', $result['reason']);
        $this->assertSame('key', $result['failedStep']);
        $this->assertSame([], $this->sent);
    }

    public function testARefusedPaymentStopsTheRunAndSaysWhatTheProviderSaid(): void
    {
        $this->answers['/v1/payment_intents'] = [
            '{"error":{"type":"invalid_request_error","code":"parameter_unknown","message":"Received unknown parameter: allowed_payment_method_types"}}',
            400,
        ];

        $result = $this->probe()->run();

        $this->assertSame('failed', $result['status']);
        $this->assertSame('create', $result['failedStep']);
        $this->assertCount(1, $this->sent, 'nothing after the step that failed');
        $this->assertSame('InvalidRequestException', $result['error']['class']);
        $this->assertSame(400, $result['error']['httpStatus']);
        $this->assertSame('parameter_unknown', $result['error']['code']);
        $this->assertStringContainsString('allowed_payment_method_types', $result['error']['message']);
        $this->assertArrayNotHasKey('exception', StripeProbe::last(), 'the exception is for the report, not the cache');
    }

    public function testAPaymentThatDoesNotSucceedIsAFailure(): void
    {
        $this->answers['/v1/payment_intents'] = ['{"id":"pi_9c76","object":"payment_intent","status":"requires_action"}', 200];

        $result = $this->probe()->run();

        $this->assertSame('failed', $result['status']);
        $this->assertSame('create', $result['failedStep']);
        $this->assertStringContainsString('requires_action', $result['error']['message']);
    }

    /** So the webhook can recognise a charge event about it, metadata or not. */
    public function testTheIntentIsRememberedForTheWebhook(): void
    {
        $this->assertFalse(StripeProbe::isProbeIntent('pi_9c76'));

        $this->probe()->run();

        $this->assertTrue(StripeProbe::isProbeIntent('pi_9c76'));
        $this->assertFalse(StripeProbe::isProbeIntent('pi_somebody_else'));
    }

    public function testOnlyTestModeSecretKeysAreUsable(): void
    {
        $this->assertTrue(StripeProbe::isUsableKey('sk_test_abc'));
        $this->assertTrue(StripeProbe::isUsableKey('rk_test_abc'));
        $this->assertFalse(StripeProbe::isUsableKey('sk_live_abc'));
        $this->assertFalse(StripeProbe::isUsableKey('pk_test_abc'));
        $this->assertFalse(StripeProbe::isUsableKey('whsec_abc'));
        $this->assertFalse(StripeProbe::isUsableKey(''));
    }
}
