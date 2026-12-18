<?php
declare(strict_types=1);

namespace App\Test\TestCase\Service;

use App\Service\StripeService;
use App\Test\TestCase\AppTestCase;
use Cake\Core\Configure;
use Stripe\ApiRequestor;
use Stripe\Exception\AuthenticationException;
use Stripe\HttpClient\ClientInterface;
use Stripe\Stripe;
use Stripe\Util\ApiVersion;
use Stripe\Util\CaseInsensitiveArray;

/**
 * What StripeService actually sends, read off the wire before it leaves.
 *
 * Nothing else in the suite talks to Stripe, and the SDK takes its parameters as untyped arrays,
 * so neither the tests nor PHPStan see a field the API has stopped accepting. stripe-php 22 moved
 * to the 2026-09-30 API, which answers `payment_method_types` with a 400: every card payment in
 * the club would have failed with the whole gate green.
 */
class StripeServiceRequestsTest extends AppTestCase
{
    /**
     * @var list<array{method: string, url: string, headers: list<string>, params: array<string, mixed>}>
     */
    private array $sent = [];

    private ?string $apiKeyBefore;

    private string $apiVersionBefore;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $configBefore;

    protected function setUp(): void
    {
        parent::setUp();

        $this->apiKeyBefore = Stripe::getApiKey();
        $this->apiVersionBefore = Stripe::getApiVersion();
        $this->configBefore = Configure::read('Stripe');
        Configure::write('Stripe.secretKey', 'sk_test_not_a_real_key');

        ApiRequestor::setHttpClient(new class ($this->sent) implements ClientInterface {
            /**
             * @param list<array<string, mixed>> $sent
             */
            public function __construct(private array &$sent)
            {
            }

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $this->sent[] = ['method' => $method, 'url' => $absUrl, 'headers' => $headers, 'params' => $params];

                $body = match (true) {
                    str_contains($absUrl, '/v2/core/accounts/') => json_encode([
                        'id' => 'acct_test', 'object' => 'v2.core.account',
                        'configuration' => ['recipient' => ['capabilities' => ['stripe_balance' => [
                            'stripe_transfers' => ['status' => 'active', 'status_details' => []],
                            'payouts' => ['status' => 'restricted', 'status_details' => [
                                ['code' => 'requirements_past_due', 'resolution' => 'provide_info'],
                            ]],
                        ]]]],
                        'requirements' => ['entries' => [
                            ['description' => 'identity.individual.verification.proof_of_liveness', 'awaiting_action_from' => 'user'],
                            ['description' => 'something.stripe.reviews', 'awaiting_action_from' => 'stripe'],
                        ]],
                    ]),
                    str_contains($absUrl, '/v2/core/account_links') => '{"object":"v2.core.account_link","url":"https://connect.stripe.com/setup/test"}',
                    str_contains($absUrl, '/v1/webhook_endpoints') => '{"id":"we_test","object":"webhook_endpoint","secret":"whsec_test"}',
                    str_contains($absUrl, '/v1/refunds') => '{"id":"re_test","object":"refund"}',
                    default => '{"id":"pi_test","object":"payment_intent"}',
                };

                return [$body, 200, new CaseInsensitiveArray([])];
            }
        });
    }

    protected function tearDown(): void
    {
        // Null puts back the SDK's own cURL client, built lazily on the next request.
        ApiRequestor::setHttpClient(null);
        Stripe::setApiKey($this->apiKeyBefore);
        Stripe::setApiVersion($this->apiVersionBefore);
        if ($this->configBefore === null) {
            Configure::delete('Stripe');
        } else {
            Configure::write('Stripe', $this->configBefore);
        }

        parent::tearDown();
    }

    public function testAPaymentIntentAsksForCardsWithTheFieldTheApiStillAccepts(): void
    {
        (new StripeService())->createPaymentIntent(12345, 'CAD', ['registration_id' => '42']);

        $this->assertCount(1, $this->sent);
        $params = $this->sent[0]['params'];
        $this->assertStringEndsWith('/v1/payment_intents', $this->sent[0]['url']);
        $this->assertSame(12345, $params['amount']);
        $this->assertSame('cad', $params['currency']);
        $this->assertSame(['card'], $params['allowed_payment_method_types'], 'cards and wallets, not Klarna or Affirm');
        $this->assertArrayNotHasKey('payment_method_types', $params, 'refused by the API since 2026-09-30');
    }

    /**
     * The key goes with each request from the object's own client, as the SDK's static calls sent the
     * global one: a refund carries its idempotency key, and a key pasted with a trailing space or
     * newline, which the settings form stores as it is, still works. A client refuses one with
     * whitespace outright, which would have failed every card payment.
     */
    public function testEveryRequestCarriesTheKeyAsStoredAndARefundItsIdempotencyKey(): void
    {
        Configure::write('Stripe.secretKey', "sk_live_pasted_with_a_newline\n");

        $stripe = new StripeService();
        $stripe->createPaymentIntent(1000, 'cad');
        $stripe->createRefund('ch_test', 500, null, 'refund_the-form-token');

        $this->assertCount(2, $this->sent);
        foreach ($this->sent as $sent) {
            $this->assertContains('Authorization: Bearer sk_live_pasted_with_a_newline', $sent['headers']);
        }
        $this->assertContains('Idempotency-Key: refund_the-form-token', $this->sent[1]['headers']);
    }

    /** No key is the SDK's own refusal at request time, as it always was: never an error on the way in. */
    public function testNoKeyIsRefusedWhenAsked(): void
    {
        Configure::write('Stripe.secretKey', '');
        Configure::write('Stripe.webhookSecret', '');
        $stripe = new StripeService();

        $this->expectException(AuthenticationException::class);
        $stripe->retrievePaymentIntent('pi_test');
    }

    /**
     * Fails on the `composer update` that brings a new API, until somebody has read its changelog.
     */
    public function testThePinnedApiVersionIsTheOneTheSdkWasBuiltFor(): void
    {
        $this->assertSame(
            ApiVersion::CURRENT,
            StripeService::API_VERSION,
            'stripe-php now pins a different API. Read its breaking changes, check StripeService '
            . 'against them, then move StripeService::API_VERSION.',
        );
    }

    public function testEveryRequestAsksForThePinnedVersion(): void
    {
        $service = new StripeService();
        $service->createPaymentIntent(1000, 'cad');
        $service->createOnboardingLink('acct_test', 'https://club.example.invalid/back', 'https://club.example.invalid/again');

        $this->assertCount(2, $this->sent);
        foreach ($this->sent as $request) {
            $this->assertContains('Stripe-Version: ' . StripeService::API_VERSION, $request['headers'], $request['url']);
        }
    }

    public function testAnOnboardingLinkLeavesTheConfigurationsToStripe(): void
    {
        $url = (new StripeService())->createOnboardingLink(
            'acct_test',
            'https://club.example.invalid/back',
            'https://club.example.invalid/again',
        );

        $this->assertSame('https://connect.stripe.com/setup/test', $url);
        $onboarding = $this->sent[0]['params']['use_case']['account_onboarding'];
        $this->assertSame('https://club.example.invalid/back', $onboarding['return_url']);
        $this->assertSame('https://club.example.invalid/again', $onboarding['refresh_url']);
        $this->assertArrayNotHasKey('configurations', $onboarding, 'refused by the API since 2026-09-30');
    }

    public function testANewWebhookEndpointReceivesEventsInThePinnedVersion(): void
    {
        $endpoint = (new StripeService())->createWebhookEndpoint(
            'https://club.example.invalid/payments/webhook',
            ['payment_intent.succeeded'],
        );

        $this->assertSame(['id' => 'we_test', 'secret' => 'whsec_test'], $endpoint);
        $this->assertSame(StripeService::API_VERSION, $this->sent[0]['params']['api_version']);
    }

    /**
     * A coach the club can pay is not necessarily a coach who can draw the money: in the sandbox,
     * transfers were active while payouts waited on an identity check, and the screen said
     * "They can now receive payouts".
     */
    public function testAnAccountsTransfersAndPayoutsAreReadSeparately(): void
    {
        $service = new StripeService();

        $this->assertSame(
            [
                'transfers' => 'active',
                'payouts' => 'restricted',
                'due' => ['identity.individual.verification.proof_of_liveness'],
            ],
            $service->connectAccountState('acct_test'),
            'only what the coach has to do, not what Stripe is reviewing itself',
        );
        $this->assertStringContainsString('include', (string)json_encode($this->sent[0]['params']));
    }
}
