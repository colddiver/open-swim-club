<?php
declare(strict_types=1);

namespace App\Middleware;

use Cake\Http\Response;
use Cake\ORM\TableRegistry;
use Closure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Sends a page asked for on another name of the site to the name in `full_base_url` (FB-0046).
 *
 * The site answers on more than one hostname -- `www.club.example.org` and `club.example.org` both reach it -- and a
 * session cookie belongs to the one host that set it. Every redirect the application makes is
 * absolute, built on `full_base_url` (AppController sets the router's base from it), so somebody
 * who opened the site on the other name signed in there, was redirected to the canonical name,
 * arrived with no session, and was bounced to the login page with "You are not authorized to
 * access that location". The second attempt worked because by then they were on the right host.
 * Any form posted on the other name ended the same way. Moving them before anything is shown means
 * the session is only ever made on the host every redirect points at.
 *
 * Only the hostname is compared. Behind the TLS proxy the application sees plain http and an
 * internal port, so comparing the scheme or port would redirect every request to itself.
 *
 * Only GET and HEAD are moved: a redirected POST loses its body. A form still open on the old name
 * posts there once more, and the visitor ends up on the right host after it.
 */
class CanonicalHostMiddleware implements MiddlewareInterface
{
    /**
     * @var \Closure(): ?string
     */
    private Closure $baseUrl;

    /**
     * @param (callable(): ?string)|null $baseUrl Supplies the canonical base URL; reads
     *   `full_base_url` from site_settings when null.
     */
    public function __construct(?callable $baseUrl = null)
    {
        $this->baseUrl = $baseUrl !== null
            ? Closure::fromCallable($baseUrl)
            : static fn(): ?string => TableRegistry::getTableLocator()->get('SiteSettings')->fullBaseUrl();
    }

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return $handler->handle($request);
        }

        $canonical = $this->canonicalBaseUrl();
        $canonicalHost = $canonical === null ? '' : strtolower((string)parse_url($canonical, PHP_URL_HOST));
        $host = strtolower($request->getUri()->getHost());
        if ($canonicalHost === '' || $host === '' || $host === $canonicalHost) {
            return $handler->handle($request);
        }

        // Path and query only, appended to the canonical base, which may carry a subdirectory.
        $uri = $request->getUri();
        $base = (string)$request->getAttribute('base');
        $path = $base !== '' && str_starts_with($uri->getPath(), $base)
            ? substr($uri->getPath(), strlen($base))
            : $uri->getPath();
        $target = $canonical . $path . ($uri->getQuery() !== '' ? '?' . $uri->getQuery() : '');

        // 302, not 301: a browser keeps a permanent redirect for good, and if the club ever made
        // the other name canonical, the remembered one would send people round in a loop.
        return (new Response())->withStatus(302)->withHeader('Location', $target);
    }

    private function canonicalBaseUrl(): ?string
    {
        try {
            return ($this->baseUrl)();
        } catch (Throwable) {
            // Before setup the table may not exist yet, and a database that is down fails louder
            // further in. A page served on the wrong host is better than no page; not logged, as
            // it would be once per request.
            return null;
        }
    }
}
