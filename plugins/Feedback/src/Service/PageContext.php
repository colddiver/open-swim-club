<?php
declare(strict_types=1);

namespace Feedback\Service;

use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\I18n\I18n;
use Cake\Routing\Exception\MissingRouteException;
use Cake\Routing\Router;
use Throwable;

/**
 * Where the reporter was standing when they clicked the link.
 *
 * The point of capturing this is that it costs the reporter nothing and saves the developer the
 * first twenty minutes. The URL says which screen; the route says which controller and template,
 * and survives a URL scheme change in a way the URL does not.
 */
class PageContext
{
    /**
     * Build the context from the `?from=` the trigger link carried.
     *
     * The trigger passes the path explicitly rather than relying on `Referer`, which proxies strip
     * and some browsers omit — and which is empty exactly when somebody has followed a link from an
     * email, which is a case worth keeping.
     *
     * @return array<string, string|null>
     */
    public static function fromTrigger(ServerRequest $request): array
    {
        $from = trim((string)$request->getQuery('from', ''));
        $title = trim((string)$request->getQuery('title', ''));

        return [
            'page_url' => self::isLocalPath($from) ? Scrubber::url($from) : null,
            'page_route' => $from !== '' ? self::route($from) : null,
            'page_title' => $title !== '' ? mb_substr($title, 0, 255) : null,
        ];
    }

    /**
     * Whether a `from` names a page of this site: a path, not `//elsewhere` and not a scheme.
     *
     * It arrives in a link anybody can write, is stored, and is drawn as a link on the triage screen,
     * so `javascript:…` there ran in a triager's session when they clicked "Where". Templates ask the
     * same question of rows stored before this check.
     */
    public static function isLocalPath(?string $url): bool
    {
        return $url !== null
            && str_starts_with($url, '/')
            && !str_starts_with($url, '//')
            && !str_contains($url, '\\');
    }

    /**
     * `Plugin/Controller::action` for a path, or null when nothing routes there.
     *
     * This is the single most useful thing in a report after the description: it is what somebody
     * greps for. A URL with ids in it does not lead anywhere on its own.
     */
    public static function route(string $url): ?string
    {
        $path = parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            return null;
        }

        try {
            $parsed = Router::parseRequest(new ServerRequest([
                'url' => $path,
                'environment' => ['REQUEST_METHOD' => 'GET'],
            ]));
        } catch (MissingRouteException) {
            // A path that no longer routes is itself worth knowing — it is what a broken link looks
            // like — so the caller keeps the URL and simply gets no route.
            return null;
        } catch (Throwable) {
            return null;
        }

        $controller = (string)($parsed['controller'] ?? '');
        if ($controller === '') {
            return null;
        }

        $plugin = $parsed['plugin'] ?? null;
        $prefix = $parsed['prefix'] ?? null;
        $action = (string)($parsed['action'] ?? 'index');

        return ($plugin ? $plugin . '/' : '')
            . ($prefix ? $prefix . '/' : '')
            . $controller . '::' . $action;
    }

    /** The browser and viewport facts worth keeping, from the request and the form. */
    public static function client(ServerRequest $request): array
    {
        $viewport = (string)$request->getData('viewport', '');

        return [
            'user_agent' => mb_substr($request->getHeaderLine('User-Agent'), 0, 400) ?: null,
            // A surprising number of layout bugs are one screen width, and nobody thinks to say so.
            'viewport' => preg_match('/^\d{2,5}x\d{2,5}$/', $viewport) ? $viewport : null,
            'locale' => self::locale(),
            'app_version' => self::appVersion(),
        ];
    }

    /**
     * `en` or `fr` — which language the reporter was reading. Load-bearing for translation reports.
     *
     * `I18n::getLocale()` is the answer in any CakePHP application, because whatever a host does to
     * choose a language it ends by setting that. A host that decides the language somewhere the
     * framework does not see can name its own key in `Feedback.localeKey`.
     */
    public static function locale(): string
    {
        $key = Configure::read('Feedback.localeKey');
        $lang = is_string($key) && $key !== '' ? (string)Configure::read($key) : '';
        if ($lang === '') {
            $lang = (string)I18n::getLocale();
        }

        return str_starts_with(strtolower($lang), 'fr') ? 'fr' : 'en';
    }

    /**
     * Which build this came from, so "is this already fixed" is answerable.
     *
     * Read from config when the host sets it; otherwise the checked-out commit, which is right in
     * development and harmless in production where the config should be set.
     */
    public static function appVersion(): ?string
    {
        $configured = Configure::read('Feedback.appVersion');
        if (is_string($configured) && $configured !== '') {
            return mb_substr($configured, 0, 60);
        }

        $head = ROOT . DIRECTORY_SEPARATOR . '.git' . DIRECTORY_SEPARATOR . 'HEAD';
        if (!is_readable($head)) {
            return null;
        }

        $ref = trim((string)file_get_contents($head));
        if (str_starts_with($ref, 'ref: ')) {
            $refFile = ROOT . '/.git/' . trim(substr($ref, 5));

            return is_readable($refFile) ? mb_substr(trim((string)file_get_contents($refFile)), 0, 12) : null;
        }

        return mb_substr($ref, 0, 12) ?: null;
    }
}
