<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Http\Response;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Answers a background fetch that has lost its session with a 401, not a redirect to the login page.
 *
 * When a session expires mid-visit and the page's JavaScript then calls one of the site's own JSON
 * endpoints, the authorization layer answers with a 302 to `/login`. `fetch` follows it silently,
 * `JSON.parse` is handed the login page's HTML, and the panel reports a parse error -- "Search
 * failed", the attendance roster's own version of this on 12 September (see
 * project_permissions_vs_screen_drift). The caller needed to be told "your session ended", and got
 * a redirect it had nowhere to follow.
 *
 * So: when the request asked for JSON -- an `Accept: application/json`, or the
 * `X-Requested-With: XMLHttpRequest` that jQuery and the site's fetch helpers set -- and the
 * response came back a redirect to the login action, rewrite it to `401 {"error":"session_expired"}`.
 * The page script watches for that and redirects the whole window to `/logout?reason=idle` itself,
 * which is a navigation the browser *can* make. HTML page loads are untouched: they should keep
 * redirecting to the login form, because there a redirect is exactly right.
 */
class JsonUnauthenticatedMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $response = $handler->handle($request);

        if (!$this->wantsJson($request) || !$this->isLoginRedirect($response)) {
            return $response;
        }

        return (new Response())
            ->withStatus(401)
            ->withType('application/json')
            ->withStringBody((string)json_encode(['error' => 'session_expired']));
    }

    private function wantsJson(ServerRequestInterface $request): bool
    {
        if (strtolower($request->getHeaderLine('X-Requested-With')) === 'xmlhttprequest') {
            return true;
        }

        return str_contains($request->getHeaderLine('Accept'), 'application/json');
    }

    /**
     * A 3xx whose destination is the login action. Matched on the path, not the whole URL, so a
     * proxy that rewrites the host does not defeat it.
     */
    private function isLoginRedirect(ResponseInterface $response): bool
    {
        if ($response->getStatusCode() < 300 || $response->getStatusCode() >= 400) {
            return false;
        }

        $location = $response->getHeaderLine('Location');

        return $location !== '' && str_contains($location, '/login');
    }
}
