<?php
declare(strict_types=1);

namespace App\Service;

use App\Lib\EncryptedSetting;
use Cake\Core\Configure;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Stripe\Event;
use Stripe\PaymentIntent;
use Stripe\Refund;
use Stripe\Stripe;
use Stripe\StripeClient;
use Stripe\Transfer;
use Stripe\Webhook;
use Throwable;

/**
 * StripeService — wraps all Stripe API calls.
 *
 * Reads keys from Configure (loaded & decrypted by AppController):
 *   Configure::read('Stripe.secretKey')
 *   Configure::read('Stripe.webhookSecret')
 *
 * All monetary amounts flowing into Stripe are in cents (int).
 * All amounts flowing out of extractAmountAndFee() are in dollars (float).
 */
class StripeService
{
    /**
     * The API version every request asks for, named here rather than left to the SDK.
     *
     * Each stripe-php major pins a newer API, and that API can refuse what it accepted the day
     * before: 22.0 moved from 2026-08-26.dahlia to 2026-09-30.endive, which answers the payment
     * field this class used to send with a 400. Left to the SDK, a `composer update` changes what
     * Stripe does with no line of ours in the diff. StripeServiceRequestsTest fails while this
     * differs from the SDK's own pin, so moving to a new SDK means moving this, on purpose, after
     * reading the API changelog for the version it names. A minor can move it too: 22.1 went to
     * 2026-10-28.endive, a monthly release that Stripe keeps additive within a named release (its
     * breaking items are in the .preview channel, which this class does not ask for). 24.0, a major for
     * the SDK's own sake, stays within endive too: 2026-12-16 only adds to what this class sends and reads.
     */
    public const API_VERSION = '2026-12-16.endive';

    protected string $webhookSecret = '';

    protected string $secretKey = '';

    private ?StripeClient $client = null;

    public function __construct()
    {
        // AppController decrypts the keys into Configure on every web request.
        // Nothing does that on the CLI, so a command asking Stripe anything used
        // to look exactly like Stripe not being configured. Fall back to reading
        // them ourselves when Configure is empty.
        if (Configure::read('Stripe.secretKey', '') === '') {
            self::loadKeysFromSettings();
        }

        $this->secretKey     = Configure::read('Stripe.secretKey', '');
        $this->webhookSecret = Configure::read('Stripe.webhookSecret', '');
        Stripe::setApiKey($this->secretKey);
        Stripe::setApiVersion(self::API_VERSION);
    }

    /**
     * The client every request goes through, on this object's own key.
     *
     * Never the SDK's static resource calls, which use the global key the constructor sets: a
     * SandboxStripe is this class on the test keys, and one static call left in here would send a
     * rehearsal's request to the club's live account.
     */
    private function client(): StripeClient
    {
        /*
         * The key as the static calls used it. They sent what was stored and failed only when a
         * request was refused; a client refuses an empty key, or one with whitespace, the moment it is
         * made. The settings form stores a key as pasted, so a live key with a trailing space or newline
         * may be working today, and must go on working: trimmed, and null rather than empty, which the
         * SDK answers with the same AuthenticationException at request time as before.
         */
        $key = trim($this->secretKey);

        return $this->client ??= new StripeClient([
            'api_key' => $key === '' ? null : $key,
            'stripe_version' => self::API_VERSION,
        ]);
    }

    /**
     * Make one call into the SDK with the provider's own advice sent to the log instead of into the page.
     *
     * The SDK raises a PHP warning whenever a response carries a `stripe-notice` header — advice
     * about API versions, not a fault, and nothing a club can act on. In debug mode CakePHP renders
     * that warning into the body, which happens before any header is sent, so a perfectly good
     * redirect afterwards cannot be issued: pressing "invite this coach" returned a page of warning
     * text instead of going to the provider, and the error the code had carefully caught and
     * flashed never reached anybody.
     *
     * Only warnings raised from inside the SDK are taken. Everything else is handed straight back
     * to whatever was handling errors before, so this cannot swallow a real fault.
     *
     * Installed for the length of the call and removed after it, even when the call throws. It used
     * to be installed once, process-wide, the first time this class was constructed. Under php-fpm
     * that is one request and harmless; under PHPUnit it outlived the test that triggered it, so the
     * first integration test to load a page touching Stripe was flagged risky, and the handler it
     * captured as "previous" -- whichever test's it happened to be -- went on receiving every later
     * error in the run.
     *
     * @template T
     * @param callable(): T $call
     * @return T
     */
    private function sdk(callable $call): mixed
    {
        $previous = set_error_handler(
            function (int $severity, string $message, string $file = '', int $line = 0) use (&$previous): bool {
                $fromTheSdk = str_contains($file, 'vendor/stripe/stripe-php');
                if ($severity === E_USER_WARNING && $fromTheSdk) {
                    Log::info('[Stripe] Notice from the provider: ' . $message);

                    return true;
                }

                return $previous !== null && ($previous)($severity, $message, $file, $line) !== false;
            },
        );

        try {
            return $call();
        } finally {
            restore_error_handler();
        }
    }

    /**
     * Read and decrypt the Stripe keys straight from site_settings into
     * Configure. Silent on failure: an unreadable key is the same as no key, and
     * isConfigured() is what callers check.
     */
    private static function loadKeysFromSettings(): void
    {
        try {
            $settings = TableRegistry::getTableLocator()
                ->get('SiteSettings')->findAsKeyValue();
        } catch (Throwable $e) {
            Log::warning('[Stripe] Could not read site settings for the API keys: ' . $e->getMessage());

            return;
        }

        Configure::write('Stripe.publishableKey', $settings['stripe_publishable_key'] ?? '');
        Configure::write('Stripe.secretKey', EncryptedSetting::decrypt((string)($settings['stripe_secret_key'] ?? '')) ?? '');
        Configure::write('Stripe.webhookSecret', EncryptedSetting::decrypt((string)($settings['stripe_webhook_secret'] ?? '')) ?? '');
    }

    /** The club's currency, as the processor writes it. */
    public static function currency(): string
    {
        return strtolower(TableRegistry::getTableLocator()->get('SiteSettings')->currency());
    }

    /**
     * Create a PaymentIntent.
     *
     * @param int    $amountCents Amount in cents.
     * @param string $currency    ISO 4217 lower-case (e.g. 'cad').
     * @param array  $metadata    Optional key/value pairs stored on the intent.
     */
    public function createPaymentIntent(int $amountCents, string $currency, array $metadata = []): PaymentIntent
    {
        return $this->sdk(fn() => $this->client()->paymentIntents->create(
            self::paymentIntentParams($amountCents, $currency, $metadata),
        ));
    }

    /**
     * What a PaymentIntent is created with. Shared with StripeProbe, so the test payment made at
     * every container start asks the provider for exactly what a member's payment asks for: a
     * field the API has stopped accepting fails the probe before it fails a member.
     *
     * @return array<string, mixed>
     */
    public static function paymentIntentParams(int $amountCents, string $currency, array $metadata = []): array
    {
        return [
            'amount'                       => $amountCents,
            'currency'                     => strtolower($currency),
            // Restrict to card only (which includes Apple Pay and Google Pay wallets).
            // Using automatic_payment_methods would also surface Affirm, Klarna, etc.
            // Not payment_method_types: the 2026-09-30 API refuses it with a 400.
            'allowed_payment_method_types' => ['card'],
            'metadata'                     => $metadata,
        ];
    }

    /**
     * The charge a PaymentIntent was paid with: the id a payment row records, and the one
     * refunds, fees and the webhook look it up by. Falls back to the intent's own id while
     * the intent has no charge yet (the webhook matches either).
     */
    public static function chargeIdOf(object $intent): string
    {
        return self::chargeOf($intent) ?? (string)$intent->id;
    }

    /** An intent's charge, whether Stripe sent its id or all of it; null while it has none. */
    public static function chargeOf(object $intent): ?string
    {
        $charge = $intent->latest_charge ?? null;

        return is_string($charge) ? $charge : ($charge->id ?? null);
    }

    /** The charge behind a payment's reference, which is the charge itself or its intent. */
    public function chargeFor(string $reference): ?string
    {
        if (str_starts_with($reference, 'pi_')) {
            return self::chargeOf($this->retrievePaymentIntent($reference));
        }

        return $reference === '' ? null : $reference;
    }

    /**
     * Retrieve a PaymentIntent, expanding its latest_charge so the charge ID
     * (needed for refunds) is available immediately.
     */
    public function retrievePaymentIntent(string $intentId): PaymentIntent
    {
        return $this->sdk(fn() => $this->client()->paymentIntents->retrieve($intentId, [
            'expand' => ['latest_charge'],
        ]));
    }

    /**
     * Cancel a PaymentIntent nobody has paid, so that it cannot be paid any more. Stripe refuses one that was.
     */
    public function cancelPaymentIntent(string $intentId): PaymentIntent
    {
        return $this->sdk(fn() => $this->client()->paymentIntents->cancel($intentId));
    }

    /**
     * Issue a full or partial refund.
     *
     * @param string      $chargeId    Stripe charge ID (ch_xxx).
     * @param int|null    $amountCents Cents to refund; null = full refund.
     * @param string|null $reason      'duplicate' | 'fraudulent' | 'requested_by_customer'
     */
    public function createRefund(
        string $chargeId,
        ?int $amountCents = null,
        ?string $reason = null,
        ?string $idempotencyKey = null,
    ): Refund {
        $params = self::refundParams($chargeId, $amountCents, $reason);

        /*
         * An idempotency key makes a repeated submission return the first refund instead of issuing
         * a second one. Stripe remembers a key for 24 hours.
         *
         * Deliberately not derived from the charge and amount alone: a club may legitimately refund
         * $50 of the same payment twice in a day, and a key built from those two would silently
         * swallow the second and report the first back as though it had worked. The caller supplies
         * a key tied to the form that was submitted, so two presses of one button collapse while
         * two decisions stay two refunds.
         */
        $options = $idempotencyKey === null ? [] : ['idempotency_key' => $idempotencyKey];

        return $this->sdk(fn() => $this->client()->refunds->create($params, $options));
    }

    /**
     * What a refund is created with. Shared with StripeProbe for the same reason as
     * paymentIntentParams().
     *
     * @return array<string, mixed>
     */
    public static function refundParams(string $chargeId, ?int $amountCents = null, ?string $reason = null): array
    {
        $params = ['charge' => $chargeId];
        if ($amountCents !== null) {
            $params['amount'] = $amountCents;
        }
        if ($reason !== null) {
            $params['reason'] = $reason;
        }

        // Expanded so the caller can record what the refund cost without a second round trip. A
        // refund's balance transaction, unlike a charge's, exists the moment the refund does.
        $params['expand'] = ['balance_transaction'];

        return $params;
    }

    /**
     * The named release an API version belongs to: `endive` for `2026-10-28.endive`, or null when
     * the version is empty or not shaped like one. Within a release the provider only adds; a new
     * name is where fields are removed and payloads change shape.
     */
    public static function apiRelease(string $version): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}\.([a-z]+)$/', $version, $m) ? $m[1] : null;
    }

    /**
     * Every refund the provider holds against a charge, newest last.
     *
     * The provider is the authority on what it has sent back: a refund can be raised in its own
     * dashboard, by a support agent, or automatically, and none of those pass through this
     * application. Asking it directly is the only way to find out, and is what both the
     * "record a refund made elsewhere" action and the charge.refunded webhook are built on.
     *
     * Each refund's fee is read from its own balance transaction, which -- unlike a charge's --
     * Stripe attaches immediately, so no waiting is needed here.
     *
     * Every refund, whatever its state -- callers decide what counts. A refund can sit `pending`
     * for days and then `fail` when the bank rejects it, and one that failed returned no money at
     * all; `REFUND_MOVED_MONEY` lists the states where it did, or still will.
     *
     * @return list<array{id: string, amount: float, fee: float|null, created: int, status: string}>|null
     *         null when the provider could not be asked at all, which is not the same as "no refunds".
     */
    public const REFUND_MOVED_MONEY = ['succeeded', 'pending', 'requires_action'];

    public function refundsForCharge(string $chargeId): ?array
    {
        if ($chargeId === '' || !$this->isConfigured()) {
            return null;
        }

        try {
            $refunds = $this->sdk(fn() => $this->client()->refunds->all([
                'charge' => $chargeId,
                'limit' => 100,
                'expand' => ['data.balance_transaction'],
            ]));
        } catch (Throwable $e) {
            Log::warning('[Stripe] Could not list refunds for ' . $chargeId . ': ' . $e->getMessage());

            return null;
        }

        $out = [];
        foreach ($refunds->data as $refund) {
            $bt = $refund->balance_transaction ?? null;

            $out[] = [
                'id'      => (string)$refund->id,
                'amount'  => $refund->amount / 100,
                // A refund's fee is normally zero -- the provider keeps the fee from the original
                // payment rather than charging a new one -- but it is read rather than assumed, so
                // a market or method that does charge is recorded correctly without a code change.
                'fee'     => is_object($bt) ? abs((int)$bt->fee) / 100 : null,
                'created' => (int)$refund->created,
                'status'  => (string)$refund->status,
            ];
        }

        usort($out, fn(array $a, array $b): int => $a['created'] <=> $b['created']);

        return $out;
    }

    /**
     * Chargebacks raised against a charge.
     *
     * A dispute is the one way money leaves the club that nobody at the club set in motion. The
     * cardholder's bank pulls the payment back and the provider charges a fee on top, both
     * immediately and both before anyone has a chance to argue -- measured on the sandbox, a $250
     * payment disputed costs $265.
     *
     * `cost` is what the club is actually out, read from the dispute's own balance transactions
     * rather than assumed: it is the amount plus the fee while the dispute stands, and comes back
     * to zero if the club wins.
     *
     * @return list<array{id: string, amount: float, fee: float, cost: float, status: string,
     *     reason: string, created: int}>|null
     */
    public function disputesForCharge(string $chargeId): ?array
    {
        if ($chargeId === '' || !$this->isConfigured()) {
            return null;
        }

        try {
            $disputes = $this->sdk(fn() => $this->client()->disputes->all(['charge' => $chargeId, 'limit' => 100]));
        } catch (Throwable $e) {
            Log::warning('[Stripe] Could not list disputes for ' . $chargeId . ': ' . $e->getMessage());

            return null;
        }

        $out = [];
        foreach ($disputes->data as $dispute) {
            $fee  = 0.0;
            $cost = 0.0;
            foreach (($dispute->balance_transactions ?? []) as $bt) {
                $fee  += abs((int)$bt->fee) / 100;
                // Net is negative while the money is with the bank and positive again on a win,
                // so summing signed nets gives what the club is out without a special case.
                $cost -= (int)$bt->net / 100;
            }

            $out[] = [
                'id' => (string)$dispute->id,
                'amount' => $dispute->amount / 100,
                'fee' => round($fee, 2),
                'cost' => round($cost, 2),
                'status' => (string)$dispute->status,
                'reason' => (string)$dispute->reason,
                'created' => (int)$dispute->created,
            ];
        }

        // Listed newest first; the last is taken for the latest, as with refunds.
        usort($out, fn(array $a, array $b): int => $a['created'] <=> $b['created']);

        return $out;
    }

    /**
     * The events this application acts on.
     *
     * An endpoint subscribed to less than this misses things silently -- that is how a $730 refund
     * made in the provider's dashboard went unrecorded for days. Subscribed to more, it delivers
     * events nothing here handles, which is only noise.
     *
     * `refund.updated` is deliberately absent: accounts deliver it *and* `charge.refund.updated`
     * for the same change, so asking for both means handling every refund state change twice. The
     * webhook still understands it if a future API version sends that name instead.
     */
    public const REQUIRED_WEBHOOK_EVENTS = [
        'payment_intent.succeeded',
        'charge.refunded',
        'charge.refund.updated',
        // A chargeback is the only way money leaves the club without anybody here deciding it
        // should, so it is the one event the books most need and can least afford to miss.
        'charge.dispute.created',
        'charge.dispute.closed',
    ];

    /**
     * Every webhook endpoint registered on the account.
     *
     * @return list<array{id: string, url: string, status: string, events: list<string>, apiVersion: string}>|null
     *         null when the provider could not be asked.
     */
    public function webhookEndpoints(): ?array
    {
        if (!$this->isConfigured()) {
            return null;
        }

        try {
            $endpoints = $this->sdk(fn() => $this->client()->webhookEndpoints->all(['limit' => 100]));
        } catch (Throwable $e) {
            Log::warning('[Stripe] Could not list webhook endpoints: ' . $e->getMessage());

            return null;
        }

        $out = [];
        foreach ($endpoints->data as $e) {
            $out[] = [
                'id' => (string)$e->id,
                'url' => (string)$e->url,
                'status' => (string)$e->status,
                'events' => array_values((array)$e->enabled_events),
                // Events reach an endpoint in the version it was registered under, whatever the
                // requests ask for. Empty when it follows the account's default.
                'apiVersion' => (string)($e->api_version ?? ''),
            ];
        }

        return $out;
    }

    /**
     * Register an endpoint, and hand back its signing secret.
     *
     * The secret is readable exactly once, here. The provider never shows it again -- not through
     * the API and not in its dashboard -- so a caller that does not store what this returns has to
     * delete the endpoint and make another one.
     *
     * @return array{id: string, secret: string}
     */
    public function createWebhookEndpoint(string $url, array $events): array
    {
        $endpoint = $this->sdk(fn() => $this->client()->webhookEndpoints->create([
            'url' => $url,
            // Events arrive in the endpoint's version, not the one requests ask for; one created
            // without this takes the account's default, whatever that was on the day.
            'api_version' => self::API_VERSION,
            'enabled_events' => array_values($events),
            'description' => 'Open Swim Club — created from the site',
        ]));

        return ['id' => (string)$endpoint->id, 'secret' => (string)($endpoint->secret ?? '')];
    }

    /** Change which events an endpoint receives. Its signing secret is untouched. */
    public function updateWebhookEndpointEvents(string $endpointId, array $events): void
    {
        $this->sdk(fn() => $this->client()->webhookEndpoints->update(
            $endpointId,
            ['enabled_events' => array_values($events)],
        ));
    }

    /**
     * Add events to an endpoint, keeping whatever the provider will take.
     *
     * The provider validates the whole list and rejects the whole request, and an endpoint carries
     * the API version it was created under. So an endpoint registered years ago has never heard of
     * `charge.refund.updated`, one unknown name fails the call, and the three events it would
     * gladly have accepted are lost along with it -- which is how an endpoint can be asked four
     * times to learn about refunds and still know nothing about them.
     *
     * One attempt with everything, because that is one API call and it is usually enough. If that
     * is refused, each event is offered on its own, so the endpoint ends up with everything it can
     * hold and the caller is told precisely what is left over rather than that it all failed.
     *
     * @param list<string> $existing What the endpoint already receives.
     * @param list<string> $wanted   What it should also receive.
     * @return list<string> The events the provider would not accept.
     */
    public function addWebhookEvents(string $endpointId, array $existing, array $wanted): array
    {
        $accepted = array_values(array_unique($existing));
        $missing  = array_values(array_diff($wanted, $accepted));
        if (!$missing) {
            return [];
        }

        try {
            $this->updateWebhookEndpointEvents($endpointId, array_merge($accepted, $missing));

            return [];
        } catch (Throwable $e) {
            Log::warning('[Stripe] Endpoint refused the events as a batch: ' . $e->getMessage());
        }

        $rejected = [];
        foreach ($missing as $event) {
            try {
                $this->updateWebhookEndpointEvents($endpointId, array_merge($accepted, [$event]));
                $accepted[] = $event;
            } catch (Throwable $e) {
                $rejected[] = $event;
                Log::warning(sprintf('[Stripe] Endpoint refused %s: %s', $event, $e->getMessage()));
            }
        }

        return $rejected;
    }

    /**
     * Stop an endpoint receiving anything, permanently.
     *
     * The provider has no undo for this and the endpoint's signing secret dies with it, so a caller
     * that deletes before it has a working replacement in hand has made the site deaf with no way
     * back but the provider's dashboard.
     */
    public function deleteWebhookEndpoint(string $endpointId): void
    {
        $this->sdk(fn() => $this->client()->webhookEndpoints->delete($endpointId));
    }

    /**
     * Verify and parse an incoming Stripe webhook event.
     *
     * @throws \Stripe\Exception\SignatureVerificationException on bad signature.
     */
    public function constructWebhookEvent(string $payload, string $sigHeader): Event
    {
        return Webhook::constructEvent($payload, $sigHeader, $this->webhookSecret);
    }

    /**
     * Fetch a BalanceTransaction from Stripe and return gross amount, fee, and net
     * all as dollars (float). Call this after a charge settles.
     *
     * @return array{amount: float, fee: float, net: float, currency: string}
     */
    public function extractAmountAndFee(string $balanceTransactionId): array
    {
        try {
            $bt = $this->sdk(fn() => $this->client()->balanceTransactions->retrieve($balanceTransactionId));
            return [
                'amount'   => $bt->amount / 100,
                'fee'      => $bt->fee    / 100,
                'net'      => $bt->net    / 100,
                'currency' => strtoupper((string)$bt->currency),
            ];
        } catch (\Exception $e) {
            Log::error('[Stripe] Could not retrieve balance transaction ' . $balanceTransactionId . ': ' . $e->getMessage());
            return ['amount' => 0.0, 'fee' => 0.0, 'net' => 0.0, 'currency' => ''];
        }
    }

    /**
     * Gross amount, Stripe's fee and the net actually settled, for a charge or a
     * payment intent id -- all in dollars.
     *
     * The fee is not on the charge: it lives on the balance transaction the
     * charge settles into, which is a second hop and is why nothing that skipped
     * the webhook ever recorded one. Returns null when Stripe cannot tell us,
     * so callers can leave the fee unknown rather than record a false zero.
     *
     * `raw` is the balance transaction exactly as Stripe returned it, for callers
     * to keep alongside the extracted figures. The balance transaction rather
     * than the charge on purpose: it carries the whole settlement -- gross, the
     * fee broken down in fee_details, net, currency, exchange rate -- and none of
     * the cardholder's name, email, address or card details that a Charge object
     * would drag into our database with it.
     *
     * ## Why `$attempts` exists
     *
     * Stripe does not attach the balance transaction to a charge at the moment the card is
     * confirmed. Measured against the sandbox, it appears about 2.7 seconds later, consistently.
     * Anything that asks sooner is told nothing, which is exactly what the registration flow did
     * the instant the member came back -- so every Stripe payment this club has taken was written
     * with no fee, and every fee in the database was put there afterwards by hand.
     *
     * Any caller acting on a charge that was just confirmed has to wait for it -- the registration
     * and meet flows, and the webhook, which Stripe delivers about a second after the card clears
     * and so arrives *earlier* than the balance transaction it needs. Only the backfill passes one
     * attempt: it runs over charges from hours or days ago, where a null is a real failure and
     * waiting would just hide it.
     *
     * @param int $attempts How many times to ask, one second apart. 1 means ask once.
     * @return array{amount: float, fee: float, net: float, currency: string, raw: array}|null
     */
    public function feeForCharge(string $chargeOrIntentId, int $attempts = 1): ?array
    {
        $tries = max(1, $attempts);
        for ($attempt = 1; $attempt < $tries; $attempt++) {
            $settlement = $this->fetchSettlement($chargeOrIntentId);
            if ($settlement !== null) {
                return $settlement;
            }
            sleep(1);
        }

        return $this->fetchSettlement($chargeOrIntentId);
    }

    /** One ask, no waiting. The body that was `feeForCharge()` before it learned to wait. */
    private function fetchSettlement(string $chargeOrIntentId): ?array
    {
        if ($chargeOrIntentId === '' || !$this->isConfigured()) {
            return null;
        }

        try {
            $chargeId = $this->chargeFor($chargeOrIntentId);
            if ($chargeId === null) {
                return null;
            }

            $charge = $this->sdk(fn() => $this->client()->charges->retrieve(
                $chargeId,
                ['expand' => ['balance_transaction']],
            ));
            $bt     = $charge->balance_transaction ?? null;
            if ($bt === null) {
                return null;
            }
            // Not expanded for some reason: fetch it directly, and let a failure
            // throw. extractAmountAndFee() answers zero when it cannot reach
            // Stripe, and a fee of zero here would be recorded as fact -- the
            // exact false zero this whole null-means-unknown convention exists
            // to prevent.
            if (is_string($bt)) {
                $bt = $this->sdk(fn() => $this->client()->balanceTransactions->retrieve($bt));
            }

            return [
                'amount'   => $bt->amount / 100,
                'fee'      => $bt->fee    / 100,
                'net'      => $bt->net    / 100,
                'currency' => strtoupper((string)$bt->currency),
                'raw'      => $bt->toArray(),
            ];
        } catch (Throwable $e) {
            Log::warning('[Stripe] Could not read the fee for ' . $chargeOrIntentId . ': ' . $e->getMessage());

            return null;
        }
    }

    /**
     * The Stripe keys in a settings submission, sorted into what may be saved.
     *
     * Each field takes one kind of key, and the wrong kind does harm rather than merely failing:
     *
     * - a **secret key in the publishable field** is printed into the payment page's JavaScript,
     *   which publishes it to anybody who views the source;
     * - a **publishable key in the secret field** fails every payment;
     * - anything but a **test** secret key in the probe field would make the probe's payment for
     *   real, or not at all.
     *
     * Those are refused and left out of what is saved. A test key in the live fields is allowed --
     * a sandbox site runs on them -- but where payments are real it is warned about, because there
     * every member's payment would "succeed" with no money behind it.
     *
     * @param array<string, mixed> $data The posted settings.
     * @param string|null $expectedMode StripeHealth::expectedMode().
     * @return array{0: array<string, mixed>, 1: list<string>, 2: list<string>} What to save, refusals, warnings.
     */
    public static function checkKeyFields(array $data, ?string $expectedMode): array
    {
        $refused = [];
        $warnings = [];
        $value = fn(string $key): string => trim((string)($data[$key] ?? ''));

        $publishable = $value('stripe_publishable_key');
        if ($publishable !== '' && !str_starts_with($publishable, 'pk_')) {
            $refused[] = __(
                'The publishable key was not saved: it must start with pk_. '
                    . 'A secret key there would be published in the payment page for anybody to read.',
            );
            unset($data['stripe_publishable_key']);
        }

        $secret = $value('stripe_secret_key');
        if ($secret !== '' && !preg_match('/^(?:sk|rk)_/', $secret)) {
            $refused[] = __('The secret key was not saved: it must start with sk_ or rk_.');
            unset($data['stripe_secret_key']);
        }

        $probe = $value(StripeProbe::SETTING_KEY);
        if ($probe !== '' && !StripeProbe::isUsableKey($probe)) {
            $refused[] = __(
                'The test-payment key was not saved: it must be a test-mode secret key (sk_test_ or rk_test_).',
            );
            unset($data[StripeProbe::SETTING_KEY]);
        }

        $sandboxPublishable = $value(SandboxStripe::PUBLISHABLE_SETTING);
        if ($sandboxPublishable !== '' && !str_starts_with($sandboxPublishable, 'pk_test_')) {
            $refused[] = __('The test-payment publishable key was not saved: it must start with pk_test_.');
            unset($data[SandboxStripe::PUBLISHABLE_SETTING]);
        }

        $sandboxSecret = $value(SandboxStripe::WEBHOOK_SECRET_SETTING);
        if ($sandboxSecret !== '' && !str_starts_with($sandboxSecret, 'whsec_')) {
            $refused[] = __('The sandbox webhook signing secret was not saved: it must start with whsec_.');
            unset($data[SandboxStripe::WEBHOOK_SECRET_SETTING]);
        }

        if ($expectedMode === 'live') {
            $messages = [
                'stripe_secret_key' => __(
                    'The secret key you saved is a test-mode key, on a site taking real payments. '
                        . 'Members\' payments will appear to succeed and no money will be collected. '
                        . 'Test keys belong in the test-payment field.',
                ),
                'stripe_publishable_key' => __(
                    'The publishable key you saved is a test-mode key, on a site taking real payments. '
                        . 'The payment form will not take real cards. Test keys belong in the test-payment field.',
                ),
            ];
            foreach ($messages as $key => $message) {
                if (isset($data[$key]) && self::keyMode($value($key)) === 'test') {
                    $warnings[] = $message;
                }
            }
        }

        return [$data, $refused, $warnings];
    }

    /**
     * Why a verified event is none of the books' business, or null when it is.
     *
     * - **The other mode.** A site taking live payments has no use for a test-mode event, and the
     *   reverse. One can only arrive through an endpoint registered in that mode at this URL, but
     *   if it did, a test charge would be matched against live payments, found nowhere, and filed
     *   as money taken with no record of it.
     * - **The probe's own objects** (StripeProbe). A sandbox site whose keys are test keys shares
     *   the mode with the probe, so its test charge and refund arrive here like anybody's. They are
     *   tagged, and nothing in the books is about them.
     *
     * @param string|null $keyMode The mode of the secret key in force; null skips the mode check.
     */
    public static function ignoredEventReason(object $event, ?string $keyMode): ?string
    {
        if ($keyMode !== null && isset($event->livemode) && (bool)$event->livemode !== ($keyMode === 'live')) {
            return $event->livemode ? 'live event, test keys' : 'test event, live keys';
        }

        $object = $event->data->object;
        $metadata = $object->metadata ?? null;
        if (StripeProbe::carriesProbeMark($metadata)) {
            return 'connection probe';
        }
        // A charge is not promised its intent's metadata, so it is known by its intent instead.
        $intentId = $object->payment_intent ?? null;
        if (is_string($intentId) && StripeProbe::isProbeIntent($intentId)) {
            return 'connection probe';
        }

        return null;
    }

    /**
     * Whether the service is configured with a non-empty secret key.
     */
    public function isConfigured(): bool
    {
        return !empty(Configure::read('Stripe.secretKey'));
    }

    /**
     * Which side of the provider a key belongs to, read off its prefix: 'live', 'test', or null
     * when it is empty or not shaped like one. Restricted keys (`rk_`) count the same as full ones.
     */
    public static function keyMode(string $key): ?string
    {
        if (preg_match('/^(?:sk|rk|pk)_(live|test)_/', $key, $m)) {
            return $m[1];
        }

        return null;
    }

    /** The mode of the secret key in force, or null when none is configured. */
    public function secretKeyMode(): ?string
    {
        return self::keyMode($this->secretKey);
    }

    /**
     * The account the secret key belongs to, as the provider describes it.
     *
     * The cheapest call that proves the key is real, and the one whose answer says whether the
     * account can actually take money: a provider can leave a key valid while suspending the
     * account behind it, and nothing on this site would notice until a member's card was declined.
     * Exceptions are deliberately not caught here -- their class is what tells a wrong key from an
     * unreachable provider, and the health check reads that.
     *
     * @return array{id: string, name: string, country: string, currency: string,
     *     chargesEnabled: bool, payoutsEnabled: bool}
     */
    public function account(): array
    {
        $account = $this->sdk(fn() => $this->client()->accounts->retrieve());

        return [
            'id' => (string)$account->id,
            'name' => (string)($account->settings->dashboard->display_name
                ?? $account->business_profile->name
                ?? ''),
            'country' => (string)($account->country ?? ''),
            'currency' => strtolower((string)($account->default_currency ?? '')),
            'chargesEnabled' => (bool)($account->charges_enabled ?? false),
            'payoutsEnabled' => (bool)($account->payouts_enabled ?? false),
        ];
    }

    // ── Stripe Connect ────────────────────────────────────────────────────────

    /**
     * Register a coach with the provider so the club can pay them, and return the account id.
     *
     * This is the v2 account API. The v1 one is closed to new integrations -- it answers a request
     * to create an account with "Stripe no longer recommends Accounts v1 for new Connect
     * integrations" and nothing else -- so there is no older path to fall back to. No coach has
     * ever been onboarded here, so there is also nothing from the old API to keep working.
     *
     * A coach is a *recipient*: the club sends them money and they never take a payment from
     * anybody. That is the whole of what is requested below, and it is why the club carries the
     * fees and any losses rather than the coach.
     *
     * @return string The provider's account id (acct_...).
     */
    public function createConnectAccount(string $email, string $name): string
    {
        $country = strtolower((string)Configure::read('App.stripeConnectCountry', 'CA'));
        $account = $this->sdk(fn() => $this->client()->v2->core->accounts->create([
            'contact_email' => $email,
            'display_name'  => $name,
            'identity'      => ['country' => $country],
            'defaults'      => [
                'currency'         => self::currency(),
                // The club pays the provider's fees and stands behind any loss. A coach being paid
                // for a morning's coaching cannot be asked to carry either.
                'responsibilities' => [
                    'fees_collector'   => 'application',
                    'losses_collector' => 'application',
                ],
            ],
            'include'       => ['configuration.recipient'],
            'dashboard'     => 'express',
            'configuration' => [
                'recipient' => [
                    'capabilities' => [
                        'stripe_balance' => ['stripe_transfers' => ['requested' => true]],
                    ],
                ],
            ],
        ]));

        return (string)$account->id;
    }

    /**
     * Where a coach's account stands, as the two things the club cares about.
     *
     * `transfers` is whether the club can send the coach money at all; `payouts` whether that money
     * then reaches the coach's bank. They differ: in the sandbox test a coach finished onboarding
     * with transfers active and payouts restricted until Stripe had verified their identity, and
     * the screen said "They can now receive payouts" -- the club would have paid into a balance
     * the coach could not draw. `due` is what Stripe is still waiting for, in its own words.
     *
     * Transfers are switched on a moment after the coach is sent back, so a caller standing on that
     * return trip can ask more than once (one second apart), as feeForCharge() does.
     *
     * @param int $attempts How many times to ask before settling for a transfers status that is not active.
     * @return array{transfers: ?string, payouts: ?string, due: list<string>}
     */
    public function connectAccountState(string $accountId, int $attempts = 1): array
    {
        $attempt = 0;
        while (true) {
            $attempt++;
            $account = $this->sdk(fn() => $this->client()->v2->core->accounts->retrieve($accountId, [
                'include' => ['configuration.recipient', 'requirements'],
            ]));
            $balance = $account->configuration->recipient->capabilities->stripe_balance ?? null;
            $state = [
                'transfers' => $balance->stripe_transfers->status ?? null,
                'payouts'   => $balance->payouts->status ?? null,
                'due'       => [],
            ];
            foreach ($account->requirements->entries ?? [] as $entry) {
                if (($entry->awaiting_action_from ?? null) === 'user' && !empty($entry->description)) {
                    $state['due'][] = (string)$entry->description;
                }
            }
            if ($state['transfers'] === 'active' || $attempt >= $attempts) {
                return $state;
            }
            sleep(1);
        }
    }

    /**
     * A one-time link the coach follows to give the provider their details.
     *
     * Short-lived and single-use by the provider's design, so it is generated when the coach is
     * about to be sent to it and never stored.
     *
     * @return string The URL to send the coach to.
     */
    public function createOnboardingLink(string $accountId, string $returnUrl, string $refreshUrl): string
    {
        $link = $this->sdk(fn() => $this->client()->v2->core->accountLinks->create([
            'account'  => $accountId,
            'use_case' => [
                'type'               => 'account_onboarding',
                // No `configurations`: since 2026-09-30 Stripe works them out from the account,
                // and refuses the field.
                'account_onboarding' => [
                    'refresh_url' => $refreshUrl,
                    'return_url'  => $returnUrl,
                ],
            ],
        ]));

        return (string)$link->url;
    }

    /**
     * Create a Transfer to a connected account.
     *
     * @param int    $amountCents Amount in cents.
     * @param string $currency    ISO 4217 lower-case (e.g. 'cad').
     * @param string $destination Connected account ID (acct_xxx).
     * @param array  $metadata
     * @param string $name Asked for twice under one name, it is sent once. transferInGroup() finds it by it.
     */
    public function createTransfer(
        int $amountCents,
        string $currency,
        string $destination,
        array $metadata,
        string $name,
    ): Transfer {
        return $this->sdk(fn() => $this->client()->transfers->create([
            'amount' => $amountCents,
            'currency' => strtolower($currency),
            'destination' => $destination,
            'metadata' => $metadata,
            'transfer_group' => $name,
        ], ['idempotency_key' => $name]));
    }

    /** The transfer sent under this name, or null when there is none. Throws when it cannot ask. */
    public function transferInGroup(string $name): ?Transfer
    {
        $found = $this->sdk(fn() => $this->client()->transfers->all(['transfer_group' => $name, 'limit' => 1]));

        return $found->data[0] ?? null;
    }
}
