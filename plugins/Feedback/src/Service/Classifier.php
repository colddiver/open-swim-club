<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Controller\Exception\MissingActionException;
use Cake\Core\Configure;
use Cake\Core\Exception\HttpErrorCodeInterface;
use Cake\Http\Exception\MissingControllerException;
use Cake\Http\ServerRequest;
use Cake\Routing\Exception\MissingRouteException;
use Throwable;

/**
 * Decides whether a failure is worth recording, and as what.
 *
 * ## The status is resolved the way CakePHP resolves it
 *
 * `WebExceptionRenderer::getHttpCode()` asks one question: does the exception implement
 * `HttpErrorCodeInterface`? If so its code is the status; otherwise the status is 500. Using the
 * same rule means this plugin's idea of what happened matches what the user actually saw.
 *
 * The naive alternative — treat `getCode() === 0` as a 500 — is wrong, and wrong in the direction
 * that ruins the crash list. `MissingRouteException`, `MissingActionException` and
 * `RecordNotFoundException` all carry code 0 and all render as **404**, and they are among the
 * most common exceptions in a running application.
 *
 * ## The split is by meaning, not by number
 *
 * - **crash** — the app broke. 500 and above.
 * - **blocked_action** — the app refused something it had offered. A CSRF rejection renders as
 *   *403* and a FormProtection rejection as *400*, so a rule that excluded 403 would discard
 *   exactly the multi-tab session failures this plugin exists to catch.
 * - **broken_link** — the app pointed somewhere that is not there. The referer names the template
 *   that built the bad link, which is where the fix goes. A 404 an action chose to throw is held
 *   to a higher bar than a URL that never resolved — see `isDeadUrl()`.
 *
 * One more class is not a failure at all, and is filed through `CrashCapture::observe()` rather
 * than classified from an exception:
 *
 * - **long_list** — a page offered a dropdown with more options than anybody should scroll.
 *
 * And one is filed by the host itself, through `SystemReport::file()`, about something it noticed
 * with nobody watching -- a webhook, a scheduled job:
 *
 * - **payment** — money moved, or failed to, and the books cannot say what for.
 */
class Classifier
{
    public const CRASH = 'crash';
    public const BLOCKED = 'blocked_action';
    public const BROKEN_LINK = 'broken_link';
    public const LONG_LIST = 'long_list';
    public const PAYMENT = 'payment';

    /** Classes the host files through `SystemReport::file()` rather than the plugin detecting them. */
    public const SYSTEM = [self::PAYMENT];

    /**
     * What this failure should be recorded as, or null to ignore it.
     *
     * @return array{class: string, status: int}|null
     */
    public static function classify(Throwable $exception, ?ServerRequest $request): ?array
    {
        $status = self::status($exception);
        $class = self::classFor($status);

        if ($class === null || !self::enabled($class)) {
            return null;
        }

        if (!self::inScope($class, $request)) {
            return null;
        }

        if ($class === self::BROKEN_LINK && !self::isDeadUrl($exception, $request)) {
            return null;
        }

        return ['class' => $class, 'status' => $status];
    }

    /**
     * Dispatch failures that never reached a controller — the URL itself points at nothing.
     *
     * @var list<class-string>
     */
    private const DEAD_URL_EXCEPTIONS = [
        MissingRouteException::class,
        MissingControllerException::class,
        MissingActionException::class,
    ];

    /**
     * Is this 404 a dead URL, or an action that ran and found nothing to show?
     *
     * The two arrive as the same status and mean opposite things.
     *
     * A URL that does not resolve — no route, no controller, no action — is rot, and every one of
     * them is worth a report. Nothing in the application should ever produce one.
     *
     * A 404 raised *after* dispatch is different: the route was fine, the action ran, and the row
     * it wanted was not there. That is ordinary. Somebody edited an id in the address bar, followed
     * a bookmark to a meet that has since been deleted, or is walking `/meets/view/1..500`.
     * Recording those buries the real dead links under them — this application's own read-only
     * smoke test filed one per id it made up, thirty-three in a pass.
     *
     * A referer is what redeems them. `/meets/view/999` reached from a page on this site is a link
     * this application built and can no longer honour, which is exactly the thing worth fixing. The
     * same URL with no referer is somebody's address bar, and nothing to tell anybody about.
     */
    private static function isDeadUrl(Throwable $exception, ?ServerRequest $request): bool
    {
        foreach (self::DEAD_URL_EXCEPTIONS as $class) {
            if ($exception instanceof $class) {
                return true;
            }
        }

        return $request !== null && self::hasSameOriginReferer($request);
    }

    /** The HTTP status CakePHP will render for this exception. */
    public static function status(Throwable $exception): int
    {
        return $exception instanceof HttpErrorCodeInterface ? (int)$exception->getCode() : 500;
    }

    private static function classFor(int $status): ?string
    {
        if ($status >= 500) {
            return self::CRASH;
        }

        return match ($status) {
            // 400 is FormProtection; 403 is CSRF and authorization; 405 is a method the action
            // does not take. All three mean the app refused what it had offered.
            //
            // 405 was read as a broken link, and the report it produced said "a link on /login
            // points to X, which does not exist" — of which only the URL was true. The link
            // existed, the method was wrong, and triage was sent to look at the login template.
            400, 403, 405 => self::BLOCKED,
            404, 409 => self::BROKEN_LINK,
            // 401 is the ordinary "your session expired" path, normally caught and redirected by
            // the authentication middleware. Recording it would mean one report per expiry.
            default => null,
        };
    }

    /** Whether the host has left capture of this class switched on. */
    public static function enabled(string $class): bool
    {
        $capture = (array)Configure::read('Feedback.capture');
        $setting = $capture[$class] ?? true;

        return $setting !== false;
    }

    /**
     * Whether this particular request is in scope for its class.
     *
     * Only broken links are conditional, and the condition is a deployment question rather than a
     * rule. On a closed departmental network every request is staff and a 404 with no referer is
     * somebody following a stale link out of an email — real rot that nobody reports. On an
     * internet-facing deployment the same setting would fill the table with `/wp-login.php`.
     */
    private static function inScope(string $class, ?ServerRequest $request): bool
    {
        if ($request !== null && self::isDeniedPath($request)) {
            return false;
        }

        if ($class !== self::BROKEN_LINK) {
            // A blocked action is only interesting when somebody was signed in: an anonymous 403
            // is a stranger trying a URL, not a button we should not have shown.
            return $class !== self::BLOCKED
                || ($request !== null && $request->getAttribute('identity') !== null);
        }

        $capture = (array)Configure::read('Feedback.capture');
        $scope = $capture[self::BROKEN_LINK] ?? 'authenticated';

        if ($scope === 'all') {
            return true;
        }
        if ($request === null) {
            return false;
        }

        $authenticated = $request->getAttribute('identity') !== null;
        if ($scope === 'authenticated') {
            return $authenticated;
        }

        // 'internal_referer' — the tighter setting, for an app with anonymous pages worth
        // protecting from noise.
        return $authenticated || self::hasSameOriginReferer($request);
    }

    /**
     * Obvious probes, dropped before they reach the database.
     *
     * Belt and braces alongside the scope setting: it is cheap, and it means switching the scope to
     * `all` for an afternoon's debugging does not flood the table.
     */
    private static function isDeniedPath(ServerRequest $request): bool
    {
        $path = strtolower($request->getUri()->getPath());
        foreach ((array)Configure::read('Feedback.denyPaths') as $needle) {
            if ($needle !== '' && str_contains($path, strtolower((string)$needle))) {
                return true;
            }
        }

        return false;
    }

    private static function hasSameOriginReferer(ServerRequest $request): bool
    {
        $referer = $request->getHeaderLine('Referer');
        if ($referer === '') {
            return false;
        }

        $host = parse_url($referer, PHP_URL_HOST);

        // A relative referer has no host and can only have come from this site.
        return $host === null || strcasecmp((string)$host, $request->getUri()->getHost()) === 0;
    }
}
