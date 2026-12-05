<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Http\Client;
use Cake\Http\ServerRequest;
use Cake\Log\Log;
use Throwable;

/**
 * Did this request come from Stripe's webhook senders?
 *
 * Not a check on whether to *accept* an event -- the signature is that, and it cannot be forged.
 * This answers the question the signature cannot: when one fails to verify, was it Stripe sending
 * a real event we refused, or somebody on the internet posting at the URL? The first means the
 * signing secret is wrong and every payment event is bouncing; the second is noise. Only the
 * first is worth a report, a log line, or a mark against the secret on the settings page.
 *
 * Stripe publishes the addresses it sends from (self::URL). The list as it stood is shipped below,
 * and the health check refreshes it from Stripe whenever it asks the provider anything; what it
 * fetches is added to the shipped list, never put in its place. Getting this wrong in either
 * direction costs little: an address missing means one report is not filed, and an address too
 * many means one stray request is taken seriously. No event is ever refused or accepted on it.
 */
final class StripeWebhookSources
{
    /** Where Stripe publishes them. `Stripe.webhookSourcesUrl` overrides it; false never fetches. */
    public const URL = 'https://stripe.com/files/ips/ips_webhooks.json';

    /**
     * As published at self::URL on 2026-10-22.
     *
     * @var list<string>
     */
    public const SHIPPED = [
        '3.18.12.63',
        '3.69.109.8',
        '3.120.168.93',
        '3.130.192.231',
        '13.235.14.237',
        '13.235.122.149',
        '18.211.135.69',
        '35.154.171.200',
        '35.157.207.129',
        '52.15.183.38',
        '54.88.130.119',
        '54.88.130.237',
        '54.187.174.169',
        '54.187.205.235',
        '54.187.216.72',
    ];

    private const CACHE_KEY = 'stripe_webhook_sources';

    /**
     * Whether the request was sent by Stripe.
     *
     * With debug on, a loopback or private address also counts: `stripe listen` forwards from the
     * machine it runs on, and a wrong secret in the sandbox should be as visible as one in
     * production.
     */
    public static function sent(ServerRequest $request): bool
    {
        $ip = RequestThrottle::resolveClientIp($request);
        if ($ip === null) {
            return false;
        }
        if (in_array($ip, self::addresses(), true)) {
            return true;
        }

        return (bool)Configure::read('debug')
            && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;
    }

    /**
     * The shipped list and whatever was last fetched.
     *
     * @return list<string>
     */
    public static function addresses(): array
    {
        $fetched = [];
        try {
            $cached = Cache::read(self::CACHE_KEY, StripeHealth::CACHE_CONFIG);
            if (is_array($cached)) {
                $fetched = array_values(array_filter($cached, 'is_string'));
            }
        } catch (Throwable) {
            // The shipped list is a complete answer on its own.
        }

        return array_values(array_unique([...self::SHIPPED, ...$fetched]));
    }

    /**
     * Fetch Stripe's current list and remember it. Never throws; true when a list was stored.
     *
     * @param callable(): string|null $fetch Returns the JSON document. For the tests.
     */
    public static function refresh(?callable $fetch = null): bool
    {
        $url = Configure::read('Stripe.webhookSourcesUrl', self::URL);
        if ($fetch === null && (!is_string($url) || $url === '')) {
            return false;
        }

        try {
            if ($fetch === null) {
                $response = (new Client(['timeout' => 5]))->get((string)$url);
                if (!$response->isOk()) {
                    return false;
                }
                $body = $response->getStringBody();
            } else {
                $body = $fetch();
            }

            $data = json_decode($body, true);
            $list = is_array($data) && is_array($data['WEBHOOKS'] ?? null) ? $data['WEBHOOKS'] : [];
            $list = array_values(array_filter(
                $list,
                fn($ip): bool => is_string($ip) && filter_var($ip, FILTER_VALIDATE_IP) !== false,
            ));
            if ($list === []) {
                return false;
            }

            return Cache::write(self::CACHE_KEY, $list, StripeHealth::CACHE_CONFIG);
        } catch (Throwable $e) {
            Log::warning('[Stripe] Could not refresh the webhook source addresses: ' . $e->getMessage());

            return false;
        }
    }
}
