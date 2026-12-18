<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\I18n\DateTime;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use Stripe\Exception\ApiConnectionException;
use Stripe\Exception\AuthenticationException;
use Stripe\Exception\PermissionException;
use Throwable;

/**
 * Is the payment provider actually set up, as opposed to merely filled in?
 *
 * Saving the Stripe keys proves nothing: a revoked key saves as happily as a good one, and a key
 * from the wrong account, or a test key next to a live one, looks fine on the settings page and
 * fails at the moment a member types in a card. The treasurer's first sign was a declined payment.
 * This asks the provider directly, with calls that read and never charge, and turns each answer
 * into something a person can act on.
 *
 * What it can prove:
 *  - the secret key is real, and which account it opens (`Account::retrieve`) -- a wrong key, a
 *    restricted key missing a scope, and an unreachable provider each come back as a different
 *    exception class, so each gets its own message instead of one shrug;
 *  - that account is allowed to take payments and receive payouts, which the provider can switch
 *    off underneath a perfectly valid key;
 *  - the account settles in the currency this site charges in;
 *  - the publishable key is present and on the same side (live/test) as the secret key: the
 *    server-side half would pass every check here while the payment form quietly failed;
 *  - the webhook is registered with the events the books depend on (the existing check).
 *
 * What it cannot prove by asking: the webhook *signing secret*. The provider shows it once at
 * registration and never again, and has no way to fire a test event at a real endpoint. The only
 * evidence is a real event arriving and passing signature verification -- so the webhook handler
 * records each one here (`recordDelivery()`), and the check reports when one last got through and
 * how many have been rejected since. A wrong secret is otherwise the most silent failure of all:
 * every event is refused with a 400, the provider retries for days, and nothing on the site says so.
 *
 * Cached for an hour like the webhook check it grew from, because admin pages ask on every load;
 * the settings page can ask for a fresh answer.
 */
class StripeHealth
{
    public const CACHE_CONFIG = 'stripe_webhook';
    public const CACHE_KEY = 'stripe_health';

    /** Bookkeeping rows the webhook handler keeps in site_settings; not settings anyone edits. */
    public const KEY_LAST_VERIFIED = 'stripe_webhook_last_verified_at';
    public const KEY_LAST_REJECTED = 'stripe_webhook_last_rejected_at';
    public const KEY_REJECTED_COUNT = 'stripe_webhook_rejected_count';
    /** The same for the sandbox address (SandboxStripe::WEBHOOK_PATH), kept apart so a rehearsal proves nothing about the live one. */
    public const KEY_SANDBOX_LAST_VERIFIED = 'stripe_sandbox_webhook_last_verified_at';
    public const KEY_SANDBOX_LAST_REJECTED = 'stripe_sandbox_webhook_last_rejected_at';
    public const DELIVERY_KEYS = [
        self::KEY_LAST_VERIFIED, self::KEY_LAST_REJECTED, self::KEY_REJECTED_COUNT,
        self::KEY_SANDBOX_LAST_VERIFIED, self::KEY_SANDBOX_LAST_REJECTED,
    ];

    /**
     * @var callable(): array
     */
    private $accountFetcher;

    /**
     * @var callable(): ?array
     */
    private $webhookFetcher;

    /**
     * @var callable(): ?array
     */
    private $sandboxWebhookFetcher;

    private StripeService $stripe;

    private ?SandboxStripe $sandbox = null;

    /**
     * The fetchers exist for the tests, which must not reach the provider: they stand in for the
     * calls that do, and everything else is the classification of what those calls return.
     *
     * @param callable(): array|null $accountFetcher Returns what {@see StripeService::account()} returns, or throws.
     * @param callable(): ?array|null $webhookFetcher Returns what {@see StripeService::webhookEndpoints()} returns.
     * @param callable(): ?array|null $sandboxWebhookFetcher The same, asked of the sandbox.
     */
    public function __construct(
        ?callable $accountFetcher = null,
        ?callable $webhookFetcher = null,
        ?callable $sandboxWebhookFetcher = null,
    ) {
        $this->stripe = new StripeService();
        $this->accountFetcher = $accountFetcher ?? fn(): array => $this->stripe->account();
        $this->webhookFetcher = $webhookFetcher ?? fn(): ?array => $this->stripe->webhookEndpoints();
        $this->sandboxWebhookFetcher = $sandboxWebhookFetcher ?? fn(): ?array => $this->sandbox()->webhookEndpoints();
    }

    private function sandbox(): SandboxStripe
    {
        return $this->sandbox ??= SandboxStripe::own();
    }

    /**
     * The whole picture, from the cache unless told to ask again.
     *
     * @return array{configured: bool, mode: ?string, checkedAt: int,
     *     key: array{ok: bool, problem: ?string, detail: string},
     *     account: ?array{id: string, name: string, country: string, currency: string,
     *         chargesEnabled: bool, payoutsEnabled: bool},
     *     currency: array{site: string, ok: ?bool},
     *     publishable: array{present: bool, mode: ?string, ok: ?bool},
     *     webhook: array, delivery: array{lastVerifiedAt: ?int, lastRejectedAt: ?int, rejectedCount: int,
     *         sandboxLastVerifiedAt: ?int, sandboxLastRejectedAt: ?int},
     *     sandbox: array,
     *     expectedMode: ?string, silence: ?array{payments: int}}
     */
    public function check(bool $fresh = false): array
    {
        if ($fresh) {
            self::forget();
        }

        return Cache::remember(self::CACHE_KEY, fn(): array => $this->ask(), self::CACHE_CONFIG);
    }

    /** Drop the cached answer, so the next check asks the provider again. */
    public static function forget(): void
    {
        Cache::delete(self::CACHE_KEY, self::CACHE_CONFIG);
    }

    /**
     * Ask the provider and classify what comes back. Never throws: a health check that crashes
     * the settings page is worse than no health check.
     */
    private function ask(): array
    {
        $secretMode = $this->stripe->secretKeyMode();
        $publishable = (string)Configure::read('Stripe.publishableKey', '');
        $publishableMode = StripeService::keyMode($publishable);
        $siteCurrency = StripeService::currency();

        $out = [
            'configured' => $this->stripe->isConfigured(),
            'mode' => $secretMode,
            'checkedAt' => time(),
            'key' => ['ok' => false, 'problem' => null, 'detail' => ''],
            'account' => null,
            'currency' => ['site' => $siteCurrency, 'ok' => null],
            'publishable' => [
                'present' => $publishable !== '',
                'mode' => $publishableMode,
                // Only judged against a secret key that has a mode to compare with.
                'ok' => $publishable !== '' && $secretMode !== null ? $publishableMode === $secretMode : null,
            ],
            'webhook' => $this->webhookStatus(),
            'delivery' => $this->delivery(),
            'sandbox' => $this->sandboxStatusOrNothing(),
            // Production takes real money; a test key there saves without complaint and every
            // member's "payment" succeeds with nothing behind it.
            'expectedMode' => self::expectedMode(),
            'silence' => null,
        ];

        if (!$out['configured']) {
            return $out;
        }

        $out['silence'] = self::webhookSilence($out['delivery']['lastVerifiedAt']);

        // While the provider is being asked anyway: who sends its webhooks, so a refused one can
        // be told apart from noise. Shares this check's hour in the cache.
        StripeWebhookSources::refresh();

        try {
            $account = ($this->accountFetcher)();
            $out['key'] = ['ok' => true, 'problem' => null, 'detail' => ''];
            $out['account'] = $account;
            $out['currency']['ok'] = $account['currency'] === '' ? null : $account['currency'] === $siteCurrency;
        } catch (AuthenticationException $e) {
            $out['key'] = ['ok' => false, 'problem' => 'invalid', 'detail' => $e->getMessage()];
        } catch (PermissionException $e) {
            $out['key'] = ['ok' => false, 'problem' => 'restricted', 'detail' => $e->getMessage()];
        } catch (ApiConnectionException $e) {
            $out['key'] = ['ok' => false, 'problem' => 'unreachable', 'detail' => $e->getMessage()];
        } catch (Throwable $e) {
            Log::warning('[Stripe] Health check could not read the account: ' . $e->getMessage());
            $out['key'] = ['ok' => false, 'problem' => 'error', 'detail' => $e->getMessage()];
        }

        return $out;
    }

    /** 'live' where payments are real (APP_ENV=prod), otherwise null: either mode is fine. */
    public static function expectedMode(): ?string
    {
        return env('APP_ENV') === 'prod' ? 'live' : null;
    }

    /**
     * Stripe payments recorded since the last verified webhook event, when there are any.
     *
     * Every card payment is followed by a `payment_intent.succeeded` event within seconds. Payments
     * older than an hour with no event verified after them means events are not getting through --
     * most often a signing secret that no longer matches, which is the one setting nothing can ask
     * the provider about. Only the last day counts, so a site that went quiet long ago and has been
     * fixed does not keep reporting.
     *
     * @return array{payments: int}|null null when nothing is overdue, or it could not be asked.
     */
    public static function webhookSilence(?int $lastVerifiedAt): ?array
    {
        $now = DateTime::now();
        $from = $now->subDays(1);
        if ($lastVerifiedAt !== null && $lastVerifiedAt > $from->getTimestamp()) {
            $from = DateTime::createFromTimestamp($lastVerifiedAt);
        }
        $until = $now->subHours(1);
        if ($from >= $until) {
            return null;
        }

        try {
            $count = TableRegistry::getTableLocator()->get('Payments')->find()
                ->where([
                    'Payments.provider' => 'stripe',
                    'Payments.is_test' => false,
                    'Payments.status' => 'succeeded',
                    'Payments.created >' => $from,
                    'Payments.created <=' => $until,
                ])
                ->count();
        } catch (Throwable $e) {
            Log::warning('[Stripe] Could not count payments for the webhook check: ' . $e->getMessage());

            return null;
        }

        return $count > 0 ? ['payments' => $count] : null;
    }

    /**
     * The webhook as the provider sees it, matched to this site by URL.
     *
     * @return array{configured: bool, reachable: bool, url: string, endpoint: ?array,
     *     missing: list<string>, extra: list<string>, hasSecret: bool, others: list<array>}
     */
    public function webhookStatus(): array
    {
        $url = Router::url('/payments/webhook', true);
        $out = [
            'configured' => false, 'reachable' => false, 'url' => $url, 'endpoint' => null,
            'missing' => StripeService::REQUIRED_WEBHOOK_EVENTS, 'extra' => [],
            'hasSecret' => false, 'others' => [],
            'apiVersion' => ['endpoint' => '', 'expected' => StripeService::API_VERSION, 'releaseOk' => null],
        ];

        if (!$this->stripe->isConfigured()) {
            return $out;
        }

        $out['configured'] = true;
        $out['hasSecret'] = (string)Configure::read('Stripe.webhookSecret', '') !== '';

        $endpoints = ($this->webhookFetcher)();
        if ($endpoints === null) {
            return $out;
        }

        $out['reachable'] = true;

        foreach ($endpoints as $endpoint) {
            // Matched on the URL because that is what decides whether events reach *this* site.
            // A club running a staging copy has more than one, and the others are its business.
            if (rtrim($endpoint['url'], '/') !== rtrim($url, '/')) {
                $out['others'][] = $endpoint;
                continue;
            }

            $out['endpoint'] = $endpoint;

            // Events arrive in the endpoint's version, not the requests'. Only a different named
            // release matters: within one the provider only adds, so a monthly pin moving on is
            // no reason to replace a working endpoint. Unknown when it follows the account default.
            $endpointVersion = (string)($endpoint['apiVersion'] ?? '');
            $out['apiVersion']['endpoint'] = $endpointVersion;
            $endpointRelease = StripeService::apiRelease($endpointVersion);
            $out['apiVersion']['releaseOk'] = $endpointRelease === null
                ? null
                : $endpointRelease === StripeService::apiRelease(StripeService::API_VERSION);

            // An endpoint set to "all events" in the provider's dashboard lists a single `*`
            // rather than the events it covers. Compared literally it matches nothing, so every
            // required event reads as missing -- and the fix on offer cannot help, because `*`
            // plus an explicit list is still just `*` once the provider stores it. The site would
            // ask for the same repair after every repair. It already receives everything.
            if (in_array('*', $endpoint['events'], true)) {
                $out['missing'] = [];
                $out['extra'] = [];
                continue;
            }

            $out['missing'] = array_values(array_diff(StripeService::REQUIRED_WEBHOOK_EVENTS, $endpoint['events']));
            $out['extra'] = array_values(array_diff($endpoint['events'], StripeService::REQUIRED_WEBHOOK_EVENTS));
        }

        if ($out['endpoint'] === null) {
            $out['missing'] = StripeService::REQUIRED_WEBHOOK_EVENTS;
        }

        return $out;
    }

    /** The sandbox's webhook, or null if even asking failed: nothing about a rehearsal may break this check. */
    private function sandboxStatusOrNothing(): ?array
    {
        try {
            return $this->sandboxStatus();
        } catch (Throwable $e) {
            Log::warning('[Stripe] Could not check the sandbox webhook: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * The sandbox's webhook, for test meets on a site whose own keys are live.
     *
     * `needed` is false on a sandbox site, whose own keys are test keys: its rehearsals' events reach
     * the ordinary address, and this one would only hear them twice.
     *
     * @return array{needed: bool, configured: bool, reachable: bool, url: string, endpoint: ?array,
     *     missing: list<string>, hasSecret: bool, lastVerifiedAt: ?int, lastRejectedAt: ?int}
     */
    public function sandboxStatus(): array
    {
        $delivery = self::delivery();
        $out = [
            'needed' => $this->stripe->secretKeyMode() !== 'test',
            'configured' => $this->sandbox()->isConfigured(),
            'reachable' => false,
            'url' => Router::url(SandboxStripe::WEBHOOK_PATH, true),
            'endpoint' => null,
            'missing' => StripeService::REQUIRED_WEBHOOK_EVENTS,
            'hasSecret' => $this->sandbox()->hasWebhookSecret(),
            'lastVerifiedAt' => $delivery['sandboxLastVerifiedAt'],
            'lastRejectedAt' => $delivery['sandboxLastRejectedAt'],
        ];
        if (!$out['needed'] || !$out['configured']) {
            return $out;
        }
        $endpoints = ($this->sandboxWebhookFetcher)();
        if ($endpoints === null) {
            return $out;
        }
        $out['reachable'] = true;
        foreach ($endpoints as $endpoint) {
            if (rtrim($endpoint['url'], '/') === rtrim($out['url'], '/')) {
                $out['endpoint'] = $endpoint;
                $out['missing'] = in_array('*', $endpoint['events'], true)
                    ? []
                    : array_values(array_diff(StripeService::REQUIRED_WEBHOOK_EVENTS, $endpoint['events']));
            }
        }

        return $out;
    }

    /**
     * Note that a webhook event arrived and whether its signature checked out.
     *
     * Called from the webhook handler on every delivery, so it is written with a plain update
     * rather than an ORM save: a save would put a row in the change history for every event the
     * provider sends, and would run validation the handler has no business failing on. It also
     * never throws -- the handler has to answer the provider whatever happens to the bookkeeping.
     * A verified event resets the rejection count: the secret is evidently right again.
     */
    public static function recordDelivery(bool $verified, bool $sandbox = false): void
    {
        try {
            $now = (string)time();
            if ($sandbox) {
                self::store($verified ? self::KEY_SANDBOX_LAST_VERIFIED : self::KEY_SANDBOX_LAST_REJECTED, $now);
            } elseif ($verified) {
                self::store(self::KEY_LAST_VERIFIED, $now);
                self::store(self::KEY_REJECTED_COUNT, '0');
            } else {
                self::store(self::KEY_LAST_REJECTED, $now);
                self::store(self::KEY_REJECTED_COUNT, (string)(self::delivery()['rejectedCount'] + 1));
            }
            self::forget();
        } catch (Throwable $e) {
            Log::warning('[Stripe] Could not record the webhook delivery: ' . $e->getMessage());
        }
    }

    /**
     * What the handler has recorded so far.
     *
     * @return array{lastVerifiedAt: ?int, lastRejectedAt: ?int, rejectedCount: int,
     *     sandboxLastVerifiedAt: ?int, sandboxLastRejectedAt: ?int}
     */
    public static function delivery(): array
    {
        $rows = [];
        try {
            $found = TableRegistry::getTableLocator()->get('SiteSettings')->unhydratedFind()
                ->select(['setting_key', 'setting_value'])
                ->where(['setting_key IN' => self::DELIVERY_KEYS])
                ->all();
            foreach ($found as $row) {
                $rows[$row['setting_key']] = $row['setting_value'];
            }
        } catch (Throwable $e) {
            Log::warning('[Stripe] Could not read the webhook delivery record: ' . $e->getMessage());
        }

        $at = fn(string $key): ?int => isset($rows[$key]) && (int)$rows[$key] > 0 ? (int)$rows[$key] : null;

        return [
            'lastVerifiedAt' => $at(self::KEY_LAST_VERIFIED),
            'lastRejectedAt' => $at(self::KEY_LAST_REJECTED),
            'rejectedCount' => (int)($rows[self::KEY_REJECTED_COUNT] ?? 0),
            'sandboxLastVerifiedAt' => $at(self::KEY_SANDBOX_LAST_VERIFIED),
            'sandboxLastRejectedAt' => $at(self::KEY_SANDBOX_LAST_REJECTED),
        ];
    }

    /**
     * Upsert one bookkeeping row without going through the ORM's save path.
     *
     * Not a save() for the reasons recordDelivery() gives: a Change History row per provider event,
     * and validation the webhook handler must not fail on. Skipping the save also skips Timestamp,
     * so `created` and `modified` are written here -- as the current instant, bound with the
     * `datetimeutc` type so they are stored in UTC like every other table's, not in club time.
     *
     * Existence is checked rather than inferred from the update's row count: MariaDB reports only
     * rows whose value actually changed, so writing the same timestamp twice in one second reads as
     * "no such row", and the insert that follows collides with the one that is there.
     */
    private static function store(string $key, string $value): void
    {
        $table = TableRegistry::getTableLocator()->get('SiteSettings');
        $exists = $table->exists(['setting_key' => $key]);
        $now = DateTime::now();

        if ($exists) {
            $table->updateQuery()
                ->set(['setting_value' => $value, 'modified' => $now], ['modified' => 'datetimeutc'])
                ->where(['setting_key' => $key])
                ->execute();
        } else {
            $table->insertQuery()
                ->insert(
                    ['setting_key', 'setting_value', 'created', 'modified'],
                    ['created' => 'datetimeutc', 'modified' => 'datetimeutc'],
                )
                ->values([
                    'setting_key' => $key,
                    'setting_value' => $value,
                    'created' => $now,
                    'modified' => $now,
                ])
                ->execute();
        }
    }
}
