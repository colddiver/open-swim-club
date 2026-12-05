<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Cache\Cache;
use Cake\Http\ServerRequest;
use Cake\Log\Log;
use Cake\ORM\TableRegistry;
use Feedback\Model\Entity\FeedbackApiToken;
use Feedback\Model\Table\FeedbackApiTokensTable;

/**
 * Deciding whether a machine may do what it is asking to do.
 *
 * ## Why this is not CSRF-protected, and why that is not a hole
 *
 * CSRF protection exists because cookies are *ambient*: a browser attaches them to any request to
 * the origin, including one a hostile page caused, so the server cannot tell intent from identity.
 * A bearer token is not ambient. Nothing attaches it automatically, so there is no forged request
 * to defend against — a page that could make the browser send this header could simply read the
 * token instead.
 *
 * The endpoint is exempted by path in `App\Application::middleware()`, alongside the Stripe
 * webhook, which is there for the same reason and arrived first. What is asserted instead is the
 * property that actually matters: an unauthenticated POST is refused with 401 and moves nothing.
 * See FeedbackApiTest.
 *
 * ## Why failures are counted
 *
 * A token is 32 random bytes and is not going to be guessed. The counter is not there to stop that
 * — it is there so that somebody trying is visible, and so a misconfigured deployment looping on a
 * revoked credential shows up as a number rather than as silence.
 */
class ApiAuth
{
    /** Failed attempts from one address per hour before the log stops repeating itself. */
    private const LOG_CAP_PER_HOUR = 20;

    /** Nothing was presented at all. */
    public const NO_TOKEN = 'no_token';

    /** Something was presented and it is not a live credential. */
    public const BAD_TOKEN = 'bad_token';

    /**
     * The token behind this request, or null with the reason.
     *
     * @param \Cake\Http\ServerRequest $request The request to read.
     * @param string|null $failure Set to NO_TOKEN or BAD_TOKEN when this returns null.
     * @return \Feedback\Model\Entity\FeedbackApiToken|null
     */
    public static function token(ServerRequest $request, ?string &$failure = null): ?FeedbackApiToken
    {
        $failure = null;
        $presented = self::presented($request);

        if ($presented === null) {
            $failure = self::NO_TOKEN;

            return null;
        }

        $tokens = self::tokensTable();
        $token = $tokens->findBySecret($presented);

        // A token that exists but is spent is reported exactly as one that never existed. The
        // caller already knows which token it sent; telling an attacker that a guess *was* a real
        // credential once is free information.
        if ($token === null || !$token->is_usable) {
            $failure = self::BAD_TOKEN;
            self::noteFailure($request, $token === null ? 'unknown' : 'revoked or expired');

            return null;
        }

        $tokens->noteUse($token, $request->clientIp());

        return $token;
    }

    /**
     * The credential as presented, or null.
     *
     * `Authorization: Bearer …` only. No query-string fallback on purpose: a token in a URL ends up
     * in the web server's access log, in the browser's history and in the `Referer` of whatever the
     * page links to next, and the convenience is not worth any of those.
     */
    private static function presented(ServerRequest $request): ?string
    {
        $header = trim($request->getHeaderLine('Authorization'));
        if ($header === '' || !preg_match('/^Bearer\s+(\S+)$/i', $header, $m)) {
            return null;
        }

        return $m[1];
    }

    /**
     * Log a refusal, up to a point.
     *
     * **No `scope` key.** Both of this application's log engines are configured
     * `'scopes' => null`, which means *unscoped only*: a scoped message is dropped without an
     * error, so this would look like it was working and write nothing. See CONTRIBUTING.md
     * § Conventions.
     */
    private static function noteFailure(ServerRequest $request, string $why): void
    {
        $ip = (string)$request->clientIp();
        $key = 'feedback_api_auth_fail_' . md5($ip) . '_' . date('YmdH');
        $seen = (int)(Cache::read($key) ?: 0);

        if ($seen >= self::LOG_CAP_PER_HOUR) {
            return;
        }
        Cache::write($key, $seen + 1);

        Log::warning(sprintf(
            'Feedback API refused a token from %s (%s) for %s',
            $ip,
            $why,
            $request->getUri()->getPath(),
        ));
    }

    /**
     * The shared locator, not a fresh one.
     *
     * A `new TableLocator()` here would hand back a second instance with its own association
     * and behaviour configuration, so anything a test set up on the registry's copy — or any
     * other caller's — would be invisible to this one.
     */
    private static function tokensTable(): FeedbackApiTokensTable
    {
        /** @var \Feedback\Model\Table\FeedbackApiTokensTable $table */
        $table = TableRegistry::getTableLocator()->get('Feedback.FeedbackApiTokens');

        return $table;
    }
}
