<?php
declare(strict_types=1);

namespace App\Test\TestCase;

use App\Lib\EncryptedSetting;
use Cake\Core\Configure;
use Cake\Datasource\ConnectionManager;
use Closure;
use RuntimeException;
use Stripe\ApiRequestor;
use Stripe\HttpClient\ClientInterface;
use Stripe\Util\CaseInsensitiveArray;

/**
 * A card processor that answers from memory, for tests of what the site does with the answers.
 *
 * It holds the payment intents a test gives it or the site creates, and answers the way the real
 * one does where that matters: an intent keeps the metadata it was created with, a refund sent
 * twice under one idempotency key is one refund, and reading a fee takes long enough for something
 * else to happen first ($onFeeRead).
 */
trait FakeStripeTrait
{
    /**
     * @var \Stripe\HttpClient\ClientInterface&object{intents: array, refunds: array, created: array, onFeeRead: ?\Closure, refuseRefunds: bool, onRefund: ?\Closure, disputes: array, transfers: array, onTransfer: ?\Closure, onboarding: list<string>, accountTransfers: string}
     */
    protected ClientInterface $processor;

    /**
     * @var array<string, mixed>|null
     */
    private ?array $stripeConfigBefore = null;

    protected function startFakeStripe(): void
    {
        $this->stripeConfigBefore = Configure::read('Stripe');
        $c = ConnectionManager::get('test');
        $c->delete('site_settings', ['setting_key' => 'stripe_secret_key']);
        $c->delete('site_settings', ['setting_key' => 'stripe_webhook_secret']);
        // The intents of every test are pi_fake1 and on.
        $c->delete('card_checkouts');
        $c->insert('site_settings', [
            'setting_key' => 'stripe_webhook_secret',
            'setting_value' => EncryptedSetting::encrypt('whsec_not_a_real_secret'),
        ]);
        $c->insert('site_settings', [
            'setting_key' => 'stripe_secret_key',
            'setting_value' => EncryptedSetting::encrypt('sk_test_not_a_real_key'),
        ]);
        Configure::write('Stripe.secretKey', '');

        $this->processor = new class implements ClientInterface {
            /**
             * @var array<string, array<string, mixed>>
             */
            public array $intents = [];

            /**
             * @var array<string, array<string, mixed>> by idempotency key
             */
            public array $refunds = [];

            /**
             * @var list<string> ids of the intents the site created, in order
             */
            public array $created = [];

            public ?Closure $onFeeRead = null;

            public bool $refuseRefunds = false;

            public ?Closure $onRefund = null;

            /**
             * @var array<string, array<string, mixed>> money sent to coaches, by idempotency key
             */
            public array $transfers = [];

            /**
             * Runs once the money has been sent, before the site hears of it; may throw.
             */
            public ?Closure $onTransfer = null;

            /**
             * @var list<string> where a coach setting up payouts is sent back to, done or not
             */
            public array $onboarding = [];

            /**
             * Whether the club can send money to a coach's account: 'active' once they have finished.
             */
            public string $accountTransfers = 'pending';

            /**
             * @var list<array<string, mixed>>
             */
            public array $disputes = [];

            public function request($method, $absUrl, $headers, $params, $hasFile, $apiMode = 'v1', $maxNetworkRetries = null)
            {
                $path = (string)parse_url($absUrl, PHP_URL_PATH);
                if ($this->refuseRefunds && $path === '/v1/refunds') {
                    $error = ['type' => 'invalid_request_error', 'message' => 'Not this time.'];

                    return [json_encode(['error' => $error]), 400, new CaseInsensitiveArray([])];
                }
                $body = match (true) {
                    $method === 'post' && $path === '/v1/payment_intents' => $this->createIntent($params),
                    $method === 'post' && $path === '/v1/refunds' => $this->refund($headers, $params),
                    $path === '/v1/refunds' => $this->listOf($path, array_filter(
                        $this->refunds,
                        fn(array $refund): bool => $refund['charge'] === $params['charge'],
                    )),
                    $method === 'post' && $path === '/v1/transfers' => $this->transfer($headers, $params),
                    $path === '/v1/transfers' => $this->listOf($path, array_filter(
                        $this->transfers,
                        fn(array $transfer): bool => $transfer['transfer_group'] === $params['transfer_group'],
                    )),
                    str_starts_with($path, '/v1/payment_intents/') => $this->intents[basename($path)]
                        ?? throw new RuntimeException('No such intent: ' . $path),
                    $path === '/v1/disputes' => $this->listOf($path, $this->disputes),
                    $method === 'post' && $path === '/v2/core/accounts' => ['id' => 'acct_new', 'object' => 'v2.core.account'],
                    str_starts_with($path, '/v2/core/accounts/') => [
                        'id' => basename($path), 'object' => 'v2.core.account',
                        'configuration' => ['recipient' => ['capabilities' => ['stripe_balance' => [
                            'stripe_transfers' => ['status' => $this->accountTransfers],
                            'payouts' => ['status' => $this->accountTransfers],
                        ]]]],
                    ],
                    $path === '/v2/core/account_links' => $this->onboard($params),
                    str_starts_with($path, '/v1/charges/') => $this->charge(basename($path)),
                    default => throw new RuntimeException('Unexpected request: ' . $method . ' ' . $absUrl),
                };

                return [json_encode($body), 200, new CaseInsensitiveArray([])];
            }

            private function createIntent(array $params): array
            {
                $id = 'pi_fake' . (count($this->intents) + 1);
                $this->created[] = $id;

                return $this->intents[$id] = [
                    'id' => $id, 'object' => 'payment_intent', 'status' => 'requires_payment_method',
                    'amount' => (int)$params['amount'], 'amount_received' => 0, 'currency' => $params['currency'],
                    'created' => time(), 'client_secret' => $id . '_secret',
                    'metadata' => array_map(strval(...), $params['metadata'] ?? []),
                ];
            }

            private function charge(string $id): array
            {
                if ($this->onFeeRead !== null) {
                    $meanwhile = $this->onFeeRead;
                    $this->onFeeRead = null;
                    $meanwhile();
                }

                return ['id' => $id, 'object' => 'charge', 'balance_transaction' => [
                    'id' => 'txn_' . $id, 'object' => 'balance_transaction',
                    'amount' => 1000, 'fee' => 59, 'net' => 941, 'currency' => 'cad',
                ]];
            }

            private function refund(array $headers, array $params): array
            {
                $key = $this->keyIn($headers) ?? 'none' . count($this->refunds);
                $this->refunds[$key] ??= [
                    'id' => 're_fake' . (count($this->refunds) + 1), 'object' => 'refund', 'created' => time(),
                    'amount' => (int)$params['amount'], 'status' => 'succeeded', 'charge' => $params['charge'],
                    'balance_transaction' => ['id' => 'txn_re', 'object' => 'balance_transaction', 'fee' => 0],
                ];
                if ($this->onRefund !== null) {
                    $meanwhile = $this->onRefund;
                    $this->onRefund = null;
                    $meanwhile();
                }

                return $this->refunds[$key];
            }

            private function transfer(array $headers, array $params): array
            {
                $key = $this->keyIn($headers) ?? 'none' . count($this->transfers);
                $this->transfers[$key] ??= [
                    'id' => 'tr_fake' . (count($this->transfers) + 1), 'object' => 'transfer', 'created' => time(),
                    'amount' => (int)$params['amount'], 'currency' => $params['currency'],
                    'destination' => $params['destination'], 'transfer_group' => $params['transfer_group'] ?? null,
                ];
                if ($this->onTransfer !== null) {
                    $meanwhile = $this->onTransfer;
                    $this->onTransfer = null;
                    $meanwhile();
                }

                return $this->transfers[$key];
            }

            private function onboard(array $params): array
            {
                $asked = $params['use_case']['account_onboarding'];
                $this->onboarding = [$asked['return_url'], $asked['refresh_url']];

                return ['object' => 'v2.core.account_link', 'url' => 'https://connect.example.test/start'];
            }

            /** Its idempotency key: the same key twice is the same thing asked twice, done once. */
            private function keyIn(array $headers): ?string
            {
                foreach ($headers as $header) {
                    if (stripos((string)$header, 'Idempotency-Key:') === 0) {
                        return trim(substr((string)$header, 16));
                    }
                }

                return null;
            }

            /** Newest first, as the real one lists them. */
            private function listOf(string $path, array $things): array
            {
                return [
                    'object' => 'list', 'data' => array_reverse(array_values($things)), 'has_more' => false,
                    'url' => $path,
                ];
            }
        };
        ApiRequestor::setHttpClient($this->processor);
    }

    protected function stopFakeStripe(): void
    {
        ApiRequestor::setHttpClient(null);
        ConnectionManager::get('test')->delete('site_settings', ['setting_key' => 'stripe_secret_key']);
        ConnectionManager::get('test')->delete('site_settings', ['setting_key' => 'stripe_webhook_secret']);
        ConnectionManager::get('test')->delete('card_checkouts');
        if ($this->stripeConfigBefore === null) {
            Configure::delete('Stripe');
        } else {
            Configure::write('Stripe', $this->stripeConfigBefore);
        }
    }

    /**
     * Give the processor an intent the site did not create in this test: an old payment, say.
     *
     * @param array<string, string> $metadata
     */
    protected function intentOf(string $id, int $cents, array $metadata, string $status = 'succeeded'): void
    {
        $this->processor->intents[$id] = [
            'id' => $id, 'object' => 'payment_intent', 'amount' => $cents, 'amount_received' => 0,
            'currency' => 'cad', 'created' => time(), 'metadata' => $metadata, 'status' => 'requires_payment_method',
        ];
        $this->payIntent($id, $status);
    }

    /**
     * The processor tells the site, signed the way it signs. The tab the member was in is nothing to it.
     *
     * @param array<string, mixed> $object
     */
    protected function stripeSays(string $type, array $object): void
    {
        $payload = (string)json_encode([
            'id' => 'evt_' . md5($type . json_encode($object)), 'object' => 'event', 'type' => $type,
            'livemode' => false, 'data' => ['object' => $object],
        ]);
        $now = time();
        $signature = hash_hmac('sha256', $now . '.' . $payload, 'whsec_not_a_real_secret');
        [$session, $request, $live] = [$this->_session, $this->_request, $_SESSION ?? []];
        $this->_session = [];
        $this->configRequest(['headers' => [
            'Content-Type' => 'application/json', 'Stripe-Signature' => "t={$now},v1={$signature}",
        ]]);
        $this->post('/payments/webhook', $payload);
        [$this->_session, $this->_request, $_SESSION] = [$session, $request, $live];
    }

    /** What the processor sends when a card payment succeeds: the charge by its id alone. */
    protected function stripeSaysPaid(string $intentId): void
    {
        $intent = $this->processor->intents[$intentId];
        $intent['latest_charge'] = $intent['latest_charge']['id'];
        $this->stripeSays('payment_intent.succeeded', $intent);
    }

    /** The member confirms the card: the intent has a charge, and the money when it succeeded. */
    protected function payIntent(string $id, string $status = 'succeeded'): void
    {
        $intent = &$this->processor->intents[$id];
        $intent['status'] = $status;
        $intent['amount_received'] = $status === 'succeeded' ? $intent['amount'] : 0;
        $intent['latest_charge'] = ['id' => 'ch_' . substr($id, 3), 'object' => 'charge'];
    }
}
