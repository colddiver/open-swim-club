<?php
declare(strict_types=1);

namespace Feedback\Middleware;

use Cake\Core\Configure;
use Cake\Http\ServerRequest;
use Cake\Routing\Router;
use Feedback\Error\CrashCapture;
use Feedback\Inspector\InspectorInterface;
use Feedback\Inspector\LongListInspector;
use Feedback\Service\Access;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Reads the pages the application serves and files a report about what should not be there.
 *
 * The application reporting on itself, for things that are not failures: the page rendered, but a
 * design rule broke on it — a dropdown too long to choose from is the first. Nothing in the host
 * has to call anything: the plugin reads the HTML on its way out, so it works whatever the theme,
 * form library or template drew the page.
 *
 * Only an HTML answer to a signed-in reader's GET is read. Reading is cheap enough to do every
 * time — the long-list pass over a 400 KB page takes about a tenth of a millisecond, less than a
 * cache lookup that would avoid it — and a page with nothing to report costs nothing more. What an
 * inspector finds goes through `CrashCapture::observe()`, which remembers for an hour that this
 * reader was counted (so a long list costs one cache read per view, and one write per reader per
 * hour): one report per page and subject, an occurrence per reader, a regression when a resolved
 * one returns, silence once declined.
 *
 * Nothing here may break a page. Every step is wrapped, and the response is returned as it came.
 *
 * ## Who was shown the page
 *
 * `FeedbackPlugin::middleware()` appends this to the queue, so where it lands depends on the order
 * the host loads its plugins in — and a request only carries an identity *inside* authentication.
 * Open Swim Club adds CakeDC/Users after `config/plugins.php`, which puts this outside it: the request it is
 * handed has no identity, and on that alone it would read nothing, ever, without a word.
 *
 * So it asks for the request the controller actually ran with — `BaseApplication::handle()` hands
 * that to `Router::setRequest()` — and uses it when it answered the same path. That carries the
 * identity whatever the order, impersonation included, and the host has nothing to wire.
 *
 * Configure:
 *
 *   'Feedback.inspect.inspectors' => [LongListInspector::class, …],   // classes or instances
 *   'Feedback.inspect.longList'   => 50,                               // see LongListInspector
 *   'Feedback.inspect'            => false,                            // switches all of it off
 */
class PageInspectionMiddleware implements MiddlewareInterface
{
    /**
     * @param \Psr\Http\Message\ServerRequestInterface $request
     */
    public function process(
        \Psr\Http\Message\ServerRequestInterface $request,
        RequestHandlerInterface $handler,
    ): ResponseInterface {
        $response = $handler->handle($request);

        try {
            $served = $request instanceof ServerRequest ? self::served($request) : null;
            if ($served !== null && $this->worthReading($served, $response)) {
                $this->inspect($served, (string)$response->getBody());
            }
        } catch (Throwable) {
            // Deliberately silent: see the class comment.
        }

        return $response;
    }

    /**
     * @return list<\Feedback\Inspector\InspectorInterface>
     */
    public static function inspectors(): array
    {
        $configured = Configure::read('Feedback.inspect.inspectors') ?? [LongListInspector::class];
        $out = [];
        foreach ((array)$configured as $inspector) {
            if (is_string($inspector) && class_exists($inspector)) {
                $inspector = new $inspector();
            }
            if ($inspector instanceof InspectorInterface) {
                $out[] = $inspector;
            }
        }

        return $out;
    }

    /**
     * The request the page was rendered for: this one when it already knows who is signed in,
     * otherwise the one the controller ran with, as long as it is for the same page.
     */
    private static function served(ServerRequest $request): ServerRequest
    {
        if ($request->getAttribute('identity') !== null) {
            return $request;
        }
        $inner = Router::getRequest();
        if ($inner instanceof ServerRequest && $inner->getUri()->getPath() === $request->getUri()->getPath()) {
            return $inner;
        }

        return $request;
    }

    private function worthReading(ServerRequest $request, ResponseInterface $response): bool
    {
        if (Configure::read('Feedback.inspect') === false || !in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return false;
        }
        if ($response->getStatusCode() !== 200 || !str_contains(strtolower($response->getHeaderLine('Content-Type')), 'text/html')) {
            return false;
        }

        return Access::userId($request->getAttribute('identity')) !== null;
    }

    private function inspect(ServerRequest $request, string $html): void
    {
        foreach (self::inspectors() as $inspector) {
            try {
                foreach ($inspector->inspect($html, $request) as $observation) {
                    CrashCapture::observe(
                        $observation->class,
                        $request,
                        $observation->subject,
                        $observation->title,
                        $observation->summary,
                    );
                }
            } catch (Throwable) {
                // One inspector failing does not stop the others.
            }
        }
    }
}
