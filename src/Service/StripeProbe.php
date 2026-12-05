<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\EncryptedSetting;
use ArrayAccess;
use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use ReflectionClass;
use Stripe\Exception\ApiErrorException;
use Stripe\Stripe;
use Stripe\StripeClient;
use Throwable;

/**
 * A real payment, in the provider's test mode, to prove that payments still work.
 *
 * StripeHealth asks the provider questions that read and never charge: is the key real, can the
 * account take money, is the webhook registered. None of that shows whether the provider still
 * accepts the payment this site asks for. stripe-php 22.0 would have refused every member's card
 * with a 400 while every one of those checks stayed green, because the API had dropped a field the
 * request sent. This makes the request members' payments make, confirms it with the provider's
 * test card, reads it back and refunds it, and says which step failed if one does.
 *
 * It runs on a separate **test** secret key, so no money moves and the live books never see it:
 *
 * - The key is its own setting (`stripe_test_secret_key`), never written into Configure where
 *   StripeService would find it, and anything that is not a test key is refused before a request
 *   is made. A test key reaching a member's checkout would mark registrations paid with no money
 *   behind them; a live key here would charge a card.
 * - It talks through its own StripeClient. StripeService sets the SDK's global key; this never
 *   touches it, so nothing else in the same process can end up on the test key.
 * - Everything it creates carries `metadata.osc_probe`, and the webhook handler drops events
 *   about such objects (and every event from the other mode), so a sandbox site whose own keys are
 *   test keys files no "charge with no payment" report about the probe's charge.
 * - The result is kept in the cache, not the database: a probe that passes leaves no row anywhere.
 *   One that fails files a Feedback report, which is the point; the same failing step again is an
 *   occurrence on that report rather than a new one.
 *
 * The parameters come from StripeService::paymentIntentParams() and refundParams(), which members'
 * payments use too, so the probe cannot drift from what it is meant to be testing.
 */
final class StripeProbe
{
    /** The setting the test secret key is stored under, encrypted. */
    public const SETTING_KEY = 'stripe_test_secret_key';

    /** Set on every object the probe creates; the webhook handler ignores events about them. */
    public const METADATA_KEY = 'osc_probe';

    /**
     * Keys an installation's earlier versions set instead (`Legacy.stripeProbeMetadataKeys`,
     * LEGACY_STRIPE_PROBE_KEYS). A probe's charge or refund made before an upgrade can still
     * produce events after it, and those must be ignored too.
     *
     * @return list<string>
     */
    public static function formerMetadataKeys(): array
    {
        return array_values(array_filter((array)Configure::read('Legacy.stripeProbeMetadataKeys'), 'is_string'));
    }

    /** One dollar: above every currency's minimum charge, and it is refunded at once anyway. */
    public const AMOUNT_CENTS = 100;

    /** The provider's test card, as a payment method that needs no browser. */
    private const TEST_PAYMENT_METHOD = 'pm_card_visa';

    public const CACHE_CONFIG = 'stripe_probe';
    public const CACHE_KEY = 'last_result';
    private const INTENTS_KEY = 'recent_intents';

    /**
     * @var callable(): string
     */
    private $keyReader;

    private ?StripeClient $client;

    /**
     * @param callable(): string|null $keyReader Returns the test secret key; the tests pass their own.
     * @param \Stripe\StripeClient|null $client A client to use instead of building one from the key.
     */
    public function __construct(?callable $keyReader = null, ?StripeClient $client = null)
    {
        $this->keyReader = $keyReader ?? self::storedKey(...);
        $this->client = $client;
    }

    /**
     * The test secret key as stored, decrypted; '' when there is none or it cannot be read.
     */
    public static function storedKey(): string
    {
        try {
            $row = TableRegistry::getTableLocator()->get('SiteSettings')->unhydratedFind()
                ->select(['setting_value'])
                ->where(['setting_key' => self::SETTING_KEY])
                ->first();
        } catch (Throwable $e) {
            Log::warning('[Stripe probe] Could not read the test key setting: ' . $e->getMessage());

            return '';
        }

        return EncryptedSetting::decrypt((string)($row['setting_value'] ?? '')) ?? '';
    }

    /**
     * Whether a key may be used for the probe: a secret or restricted key from test mode.
     * A publishable key cannot create a payment, and a live key would charge a real card.
     */
    public static function isUsableKey(string $key): bool
    {
        return (bool)preg_match('/^(?:sk|rk)_test_/', $key);
    }

    /**
     * Make the test payment, refund it, and keep the result.
     *
     * Never throws. Each step is recorded with how long it took; the first that fails ends the run
     * and is named in the result, together with what the provider said.
     *
     * @return array{status: string, reason: ?string, at: int, apiVersion: string, sdkVersion: string,
     *     failedStep: ?string, error: ?array{class: string, message: string, code: ?string,
     *     requestId: ?string, httpStatus: ?int}, steps: list<array{name: string, ok: bool, ms: int}>,
     *     intentId: ?string, exception?: \Throwable}
     */
    public function run(): array
    {
        $result = [
            'status' => 'skipped',
            'reason' => null,
            'at' => time(),
            'apiVersion' => StripeService::API_VERSION,
            'sdkVersion' => Stripe::VERSION,
            'failedStep' => null,
            'error' => null,
            'steps' => [],
            'intentId' => null,
        ];

        $key = ($this->keyReader)();
        if ($key === '' && $this->client === null) {
            $result['reason'] = 'not_configured';

            return $result;
        }
        if ($this->client === null && !self::isUsableKey($key)) {
            // Refused before any request: whatever this is, it must not be used to make a payment.
            $result['status'] = 'failed';
            $result['reason'] = 'not_a_test_key';
            $result['failedStep'] = 'key';
            self::remember($result);

            return $result;
        }

        $client = $this->client ?? new StripeClient([
            'api_key' => $key,
            'stripe_version' => StripeService::API_VERSION,
            // A blip on the network at container start is not a fault worth a report.
            'max_network_retries' => 2,
        ]);
        $metadata = [self::METADATA_KEY => '1'];
        $currency = strtolower((string)Configure::read('App.currency', 'cad'));
        $intent = null;
        $chargeId = null;

        $steps = [
            'create' => function () use ($client, $metadata, $currency, &$intent): void {
                $params = StripeService::paymentIntentParams(self::AMOUNT_CENTS, $currency, $metadata) + [
                    'description' => 'Open Swim Club connection probe',
                    'payment_method' => self::TEST_PAYMENT_METHOD,
                    'confirm' => true,
                ];
                $intent = $client->paymentIntents->create($params);
                // Before the refund that makes the provider send charge.refunded about it.
                self::rememberIntent((string)$intent->id);
                if ($intent->status !== 'succeeded') {
                    throw new StripeProbeException(
                        sprintf('The test payment ended as "%s", not "succeeded".', $intent->status),
                    );
                }
            },
            'retrieve' => function () use ($client, &$intent, &$chargeId): void {
                // As retrievePaymentIntent() reads it when a member returns from paying.
                $read = $client->paymentIntents->retrieve($intent->id, ['expand' => ['latest_charge']]);
                $chargeId = StripeService::chargeIdOf($read);
                if (!str_starts_with($chargeId, 'ch_')) {
                    throw new StripeProbeException('The test payment came back without a charge to refund.');
                }
            },
            'refund' => function () use ($client, &$chargeId, $metadata): void {
                $params = StripeService::refundParams((string)$chargeId) + ['metadata' => $metadata];
                $refund = $client->refunds->create($params);
                if (!in_array($refund->status, ['succeeded', 'pending'], true)) {
                    throw new StripeProbeException(sprintf('The refund ended as "%s".', $refund->status));
                }
            },
        ];

        foreach ($steps as $name => $step) {
            $started = hrtime(true);
            try {
                $step();
                $result['steps'][] = ['name' => $name, 'ok' => true, 'ms' => self::msSince($started)];
                $result['intentId'] = $intent?->id;
            } catch (Throwable $e) {
                $result['steps'][] = ['name' => $name, 'ok' => false, 'ms' => self::msSince($started)];
                $result['status'] = 'failed';
                $result['failedStep'] = $name;
                $result['intentId'] = $intent?->id;
                $result['error'] = self::describe($e);
                $result['exception'] = $e;
                break;
            }
        }

        if ($result['status'] !== 'failed') {
            $result['status'] = 'passed';
        }

        self::remember($result);

        return $result;
    }

    /**
     * The last result, or null when the probe has not run since the cache was cleared.
     */
    public static function last(): ?array
    {
        $last = Cache::read(self::CACHE_KEY, self::CACHE_CONFIG);

        return is_array($last) ? $last : null;
    }

    /**
     * Whether an intent is one the probe made recently. The webhook handler asks, about charge
     * events, because the provider does not promise a charge its intent's metadata.
     */
    public static function isProbeIntent(string $intentId): bool
    {
        $known = Cache::read(self::INTENTS_KEY, self::CACHE_CONFIG);

        return is_array($known) && in_array($intentId, $known, true);
    }

    private static function rememberIntent(string $intentId): void
    {
        try {
            $known = Cache::read(self::INTENTS_KEY, self::CACHE_CONFIG);
            $known = is_array($known) ? $known : [];
            $known[] = $intentId;
            Cache::write(self::INTENTS_KEY, array_slice($known, -20), self::CACHE_CONFIG);
        } catch (Throwable $e) {
            Log::warning('[Stripe probe] Could not note the test intent: ' . $e->getMessage());
        }
    }

    /**
     * Keep a result for the settings page. The exception itself is not kept: it is for the report
     * filed now, and it would not survive the cache's serialization in any useful shape.
     */
    private static function remember(array $result): void
    {
        unset($result['exception']);
        try {
            Cache::write(self::CACHE_KEY, $result, self::CACHE_CONFIG);
        } catch (Throwable $e) {
            Log::warning('[Stripe probe] Could not keep the result: ' . $e->getMessage());
        }
    }

    /**
     * What went wrong, in the terms the provider used. No key, card or secret is in any of it.
     *
     * @return array{class: string, message: string, code: ?string, requestId: ?string, httpStatus: ?int}
     */
    private static function describe(Throwable $e): array
    {
        $api = $e instanceof ApiErrorException ? $e : null;

        return [
            'class' => (new ReflectionClass($e))->getShortName(),
            'message' => $e->getMessage(),
            'code' => $api?->getStripeCode(),
            'requestId' => $api?->getRequestId(),
            'httpStatus' => $api?->getHttpStatus(),
        ];
    }

    private static function msSince(int|float $started): int
    {
        return (int)round((hrtime(true) - $started) / 1_000_000);
    }

    /**
     * Whether an object's metadata marks it as the probe's, under the current key or a former one.
     *
     * @param mixed $metadata A Stripe object's `metadata` (an array or a StripeObject), or null.
     */
    public static function carriesProbeMark(mixed $metadata): bool
    {
        if (!is_array($metadata) && !$metadata instanceof ArrayAccess) {
            return false;
        }
        foreach ([self::METADATA_KEY, ...self::formerMetadataKeys()] as $key) {
            if (!empty($metadata[$key])) {
                return true;
            }
        }

        return false;
    }
}
