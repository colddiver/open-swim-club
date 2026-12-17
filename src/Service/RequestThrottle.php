<?php
declare(strict_types=1);

namespace App\Service;

use Cake\Cache\Cache;
use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\Log\Log;
use Throwable;

/**
 * Rolling-window rate limits for the doors anyone on the internet can knock on.
 *
 * Every public form that sends an email or checks a password is a lever: the contact form was
 * turned into a relay by bots before it was guarded, and sign-in, password reset, the one-time
 * sign-in link, self-registration and the meet magic links are the same lever with a different
 * label. This is the counting half of {@see ContactFormGuard}, lifted out so each of those doors
 * can share it instead of growing its own.
 *
 * Two buckets are kept for every door:
 *
 *  - the **visitor**, keyed on the real client address (see {@see self::resolveClientIp()}
 *    for why that is not `REMOTE_ADDR` behind the proxy), so one machine cannot run through a
 *    list of addresses or usernames;
 *  - the **target** -- the address a link would be sent to, the username a password is being
 *    tried against -- so many machines cannot gang up on one person, and one person cannot be
 *    used to flood one inbox.
 *
 * Both are always counted, even once the first has tripped: a visitor rotating targets still
 * accumulates against their own address, and vice versa. Counts live in the `rate_limit` cache,
 * a file store outside the request, with nothing ever written to the database.
 *
 * The limits are deliberately loose. Without a trusted-proxy configuration every visitor behind
 * the same NAT or CDN edge shares one bucket, so a tight cap locks out a school or an office
 * rather than a bot. Even at these numbers a flood is cut from thousands to a couple of dozen.
 */
final class RequestThrottle
{
    /**
     * How many proxies sit between the internet and this app.
     *
     * The site runs behind Nginx Proxy Manager, so every request arrives with NPM's own address
     * in REMOTE_ADDR -- rate limiting on that would put the whole club in one bucket and lock
     * everybody out after a handful of genuine attempts. The real address has to come from
     * X-Forwarded-For instead.
     *
     * Raise this to 2 if a CDN is ever put in front of NPM. See resolveClientIp() for why the
     * count matters and why the header cannot simply be trusted.
     */
    public const PROXY_HOPS = 1;

    private const CACHE_CONFIG = 'rate_limit';

    /**
     * @param string $door Keeps one form's counts apart from another's: a visitor who exhausts
     *   the contact form has not thereby lost the right to reset their password.
     * @param list<array{window: int, max: int}> $perTarget Caps on the thing being asked for.
     * @param list<array{window: int, max: int}> $perVisitor Caps on the client address.
     * @param bool $pairTargetWithVisitor Count the target per visitor rather than globally.
     *   Right for sign-in, where a global cap on a username would let anyone lock a member out
     *   of their own account by guessing at it from elsewhere; wrong for email senders, where
     *   the whole point is that no amount of visitors can flood one inbox.
     */
    public function __construct(
        private string $door,
        private array $perTarget,
        private array $perVisitor,
        private bool $pairTargetWithVisitor = false,
    ) {
    }

    // ── The doors ─────────────────────────────────────────────────────────────

    /**
     * Password sign-in. Five failures against one username from one address in a quarter of an
     * hour is a person who has forgotten their password; the sixth is refused for the rest of
     * that quarter hour, and they have the reset link. Thirty failures from one address across
     * any usernames is a list being tried.
     */
    public static function forLogin(): self
    {
        return new self(
            'login',
            [['window' => 900, 'max' => 5]],
            [['window' => 900, 'max' => 30]],
            pairTargetWithVisitor: true,
        );
    }

    /**
     * The two-factor code at sign-in, counted per account wherever the guesses come from: whoever
     * gets this far already has the password, so nobody else can use up the owner's tries. A code
     * is six digits and a new one comes every thirty seconds, hence the cap on the day as well.
     */
    public static function forCodes(): self
    {
        return new self(
            'code',
            [['window' => 900, 'max' => 5], ['window' => 86400, 'max' => 20]],
            [['window' => 900, 'max' => 30]],
        );
    }

    /**
     * The current password (and code) asked again of somebody signed in. Per account, like the
     * codes, so that a second session is not a second set of tries.
     */
    public static function forConfirmations(): self
    {
        return new self(
            'confirm',
            [['window' => 900, 'max' => 5], ['window' => 86400, 'max' => 20]],
            [['window' => 900, 'max' => 30]],
        );
    }

    /**
     * Password reset and one-time sign-in link. Three per address in ten minutes leaves room
     * for the "which account?" step that a shared address goes through; eight a day is more
     * than any person needs and enough to keep the club's mail reputation intact.
     */
    public static function forAccountLinks(): self
    {
        return new self(
            'account_link',
            [['window' => 600, 'max' => 3], ['window' => 86400, 'max' => 8]],
            [['window' => 600, 'max' => 10], ['window' => 86400, 'max' => 40]],
        );
    }

    /**
     * The link to choose which emails an address gets. Public, and it sends an email to whatever is typed.
     */
    public static function forEmailPreferences(): self
    {
        return new self(
            'email_preferences',
            [['window' => 600, 'max' => 2], ['window' => 86400, 'max' => 5]],
            [['window' => 600, 'max' => 10], ['window' => 86400, 'max' => 40]],
        );
    }

    /**
     * Meet swimmer and volunteer magic links, and the confirmation resend. The same shape as
     * the account links: one inbox, one link at a time.
     */
    public static function forMeetLinks(): self
    {
        return new self(
            'meet_link',
            [['window' => 600, 'max' => 3], ['window' => 86400, 'max' => 8]],
            [['window' => 600, 'max' => 10], ['window' => 86400, 'max' => 40]],
        );
    }

    /**
     * Self-registration. Each attempt sends a validation email to whatever address was typed,
     * so it is the sender the target cap protects. A household signing up several people from
     * one connection fits inside the visitor cap with room to spare.
     */
    public static function forRegistration(): self
    {
        return new self(
            'register',
            [['window' => 86400, 'max' => 3]],
            [['window' => 3600, 'max' => 5], ['window' => 86400, 'max' => 15]],
        );
    }

    /**
     * The contact form: the numbers it has always had.
     */
    public static function forContact(): self
    {
        return new self(
            'contact',
            [['window' => 3600, 'max' => 5], ['window' => 86400, 'max' => 15]],
            [['window' => 3600, 'max' => 5], ['window' => 86400, 'max' => 15]],
        );
    }

    /**
     * Calls to an AI model from a form (Docs/ai-assistance.md, section 2.3), counted per signed-in
     * user. Translating a long form field by field is a few dozen presses in an hour; a stuck
     * button or a script looping on the endpoint is hundreds. Spending is capped on the
     * provider's key, not here: this only stops the loop.
     */
    public static function forAi(): self
    {
        return new self(
            'ai',
            [['window' => 600, 'max' => 60], ['window' => 86400, 'max' => 600]],
            [['window' => 600, 'max' => 120], ['window' => 86400, 'max' => 1200]],
        );
    }

    // ── Counting ──────────────────────────────────────────────────────────────

    /**
     * Count this attempt, then say whether either bucket is now over its allowance.
     *
     * Counted on every attempt rather than only on the ones that succeed: a bot whose
     * submissions are all rejected must still burn through the allowance, otherwise the limit
     * never bites.
     *
     * @param string|null $target The address or username asked for; null or '' skips that bucket.
     */
    public function hit(ServerRequest $request, ?string $target): bool
    {
        $tripped = false;
        foreach ($this->buckets($request, $target) as [$key, $limits]) {
            $tripped = $this->over($this->record($key), $limits, counted: true) || $tripped;
        }

        return $tripped;
    }

    /**
     * Whether the next attempt would be refused, without counting it.
     *
     * For the one door where the attempt itself is what must not happen: a password that is
     * checked and then refused has still been checked.
     */
    public function blocked(ServerRequest $request, ?string $target): bool
    {
        foreach ($this->buckets($request, $target) as [$key, $limits]) {
            if ($this->over($this->hits($key), $limits, counted: false)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Wipe the target's bucket, typically after the thing the counting guards succeeded --
     * a member who finally remembered their password should not carry four strikes into next
     * week. The visitor bucket is left alone: a success does not make the address any less
     * busy.
     */
    public function forget(ServerRequest $request, ?string $target): void
    {
        $key = $this->targetKey($request, $target);
        if ($key === null) {
            return;
        }

        try {
            Cache::delete($key, self::CACHE_CONFIG);
        } catch (Throwable) {
            // Nothing to forget, or nowhere to forget it -- either way, nothing to do.
        }
    }

    /**
     * The visitor's real IP address, seen from behind the reverse proxy.
     *
     * X-Forwarded-For cannot be trusted as a whole: a client is free to send one, and nginx's
     * `$proxy_add_x_forwarded_for` *appends* to whatever arrives rather than replacing it. So a
     * spammer sending `X-Forwarded-For: 1.2.3.4` produces `1.2.3.4, <their real address>` --
     * forging entries at the front is trivial, and rate limiting on the first entry would be
     * defeated by a header change.
     *
     * What cannot be forged is the tail: each proxy in the chain appends the address it actually
     * accepted the connection from. With PROXY_HOPS proxies in front, the client is the entry
     * that many places from the end -- everything after it was written by our own
     * infrastructure, and everything before it is attacker-controlled noise.
     *
     * And only when a proxy wrote it: whoever reaches the app's own port writes the whole header, so a
     * request from anywhere else goes by the address it came from. The proxies are those named in
     * `App.trustedProxies` (TRUSTED_PROXIES), or any private address when none is.
     *
     * Falls back to REMOTE_ADDR when the header is missing or malformed, which is also the right
     * answer for a direct connection in local development.
     */
    public static function resolveClientIp(ServerRequest $request): ?string
    {
        $forwarded = (string)$request->getHeaderLine('X-Forwarded-For');

        if ($forwarded !== '' && self::isTrustedProxy((string)$request->getEnv('REMOTE_ADDR'))) {
            $addresses = array_values(array_filter(array_map('trim', explode(',', $forwarded))));
            $index     = count($addresses) - self::PROXY_HOPS;
            $candidate = $addresses[max($index, 0)] ?? null;

            if ($candidate !== null && filter_var($candidate, FILTER_VALIDATE_IP) !== false) {
                return $candidate;
            }
        }

        $remote = $request->clientIp();

        return $remote !== '' ? $remote : null;
    }

    /**
     * One line in the log for every refusal, with the address the throttle keyed on: behind a proxy
     * REMOTE_ADDR is the proxy for everyone.
     */
    public static function logRefusal(ServerRequest $request, string $what, string $target): void
    {
        Log::warning(sprintf(
            '[Throttle] %s | ip=%s | target=%s',
            $what,
            self::resolveClientIp($request) ?? 'unknown',
            $target,
        ));
    }

    private static function isTrustedProxy(string $address): bool
    {
        $named = preg_split('/[\s,]+/', (string)Configure::read('App.trustedProxies'), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        if ($named === []) {
            return $address === '' || filter_var(
                $address,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE,
            ) === false;
        }
        foreach ($named as $range) {
            if (self::isWithin($address, $range)) {
                return true;
            }
        }

        return false;
    }

    /** Whether an address is the one given, or in the network given as `172.16.0.0/16`. */
    private static function isWithin(string $address, string $range): bool
    {
        [$network, $bits] = explode('/', $range, 2) + [1 => null];
        if (filter_var($address, FILTER_VALIDATE_IP) === false || filter_var($network, FILTER_VALIDATE_IP) === false) {
            return false;
        }
        $address = (string)inet_pton($address);
        $network = (string)inet_pton($network);
        $length = strlen($network) * 8;
        $bits ??= (string)$length;
        if (strlen($address) !== strlen($network) || !ctype_digit($bits) || (int)$bits > $length) {
            return false;
        }
        $whole = intdiv((int)$bits, 8);
        if (substr($address, 0, $whole) !== substr($network, 0, $whole)) {
            return false;
        }
        $rest = (int)$bits % 8;

        return $rest === 0 || (ord($address[$whole]) ^ ord($network[$whole])) >> 8 - $rest === 0;
    }

    // ── Internals ─────────────────────────────────────────────────────────────

    /**
     * @return list<array{0: string, 1: list<array{window: int, max: int}>}>
     */
    private function buckets(ServerRequest $request, ?string $target): array
    {
        $buckets = [];

        $ip = self::resolveClientIp($request);
        if ($ip !== null) {
            $buckets[] = [$this->door . '_v_' . md5($ip), $this->perVisitor];
        }

        $targetKey = $this->targetKey($request, $target);
        if ($targetKey !== null) {
            $buckets[] = [$targetKey, $this->perTarget];
        }

        return $buckets;
    }

    private function targetKey(ServerRequest $request, ?string $target): ?string
    {
        $target = mb_strtolower(trim((string)$target));
        if ($target === '') {
            return null;
        }
        if ($this->pairTargetWithVisitor) {
            $target .= '|' . (self::resolveClientIp($request) ?? '');
        }

        return $this->door . '_t_' . md5($target);
    }

    /**
     * @param list<int> $hits
     * @param list<array{window: int, max: int}> $limits
     * @param bool $counted Whether the attempt being judged is already in $hits. When it is, a
     *   max of 5 must block the 6th rather than the 5th.
     */
    private function over(array $hits, array $limits, bool $counted): bool
    {
        $now = time();
        foreach ($limits as $limit) {
            $since = $now - $limit['window'];
            $count = count(array_filter($hits, fn(int $t): bool => $t >= $since));
            if ($counted ? $count > $limit['max'] : $count >= $limit['max']) {
                return true;
            }
        }

        return false;
    }

    /**
     * Append this attempt to the bucket, dropping anything past the widest window so the
     * stored list cannot grow without bound.
     *
     * @return list<int> Timestamps still inside the widest window, this one included.
     */
    private function record(string $key): array
    {
        $now    = time();
        $widest = max(array_merge(array_column($this->perTarget, 'window'), array_column($this->perVisitor, 'window')));

        try {
            $hits   = $this->hits($key);
            $hits[] = $now;
            $hits   = array_values(array_filter($hits, fn(int $t): bool => $t >= $now - $widest));
            Cache::write($key, $hits, self::CACHE_CONFIG);

            return $hits;
        } catch (Throwable $e) {
            // An unwritable cache directory must not take a sign-in form down. Every other
            // check still applies; only the flood cap is lost -- and that is worth knowing.
            Log::warning('[Throttle] could not record an attempt: ' . $e->getMessage());

            return [];
        }
    }

    /**
     * @return list<int>
     */
    private function hits(string $key): array
    {
        try {
            $hits = Cache::read($key, self::CACHE_CONFIG);
        } catch (Throwable) {
            return [];
        }

        return is_array($hits) ? array_values(array_filter($hits, 'is_int')) : [];
    }
}
