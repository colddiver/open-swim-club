<?php
declare(strict_types=1);

namespace App\Test\TestCase\Middleware;

use App\Middleware\JsonUnauthenticatedMiddleware;
use App\Test\TestCase\AppTestCase;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * A login redirect on a background fetch becomes a 401 it can actually read (audit finding F11).
 */
class JsonUnauthenticatedMiddlewareTest extends AppTestCase
{
    public function testAJsonRequestGetsA401InsteadOfALoginRedirect(): void
    {
        $request = (new ServerRequest())->withHeader('Accept', 'application/json');
        $response = $this->pass($request, $this->loginRedirect());

        $this->assertSame(401, $response->getStatusCode());
        $this->assertStringContainsString('session_expired', (string)$response->getBody());
    }

    public function testAnXhrRequestIsTreatedTheSameWay(): void
    {
        $request = (new ServerRequest())->withHeader('X-Requested-With', 'XMLHttpRequest');
        $this->assertSame(401, $this->pass($request, $this->loginRedirect())->getStatusCode());
    }

    public function testAnOrdinaryPageLoadStillRedirects(): void
    {
        // A browser navigating to a protected page should land on the login form, as before.
        $request = (new ServerRequest())->withHeader('Accept', 'text/html');
        $response = $this->pass($request, $this->loginRedirect());

        $this->assertSame(302, $response->getStatusCode());
        $this->assertStringContainsString('/login', $response->getHeaderLine('Location'));
    }

    public function testANonRedirectResponseIsUntouched(): void
    {
        $request = (new ServerRequest())->withHeader('Accept', 'application/json');
        $ok = new Response(['status' => 200]);
        $this->assertSame(200, $this->pass($request, $ok)->getStatusCode());
    }

    public function testARedirectSomewhereOtherThanLoginIsUntouched(): void
    {
        $request = (new ServerRequest())->withHeader('Accept', 'application/json');
        $elsewhere = (new Response())->withStatus(302)->withHeader('Location', '/dashboard');
        $this->assertSame(302, $this->pass($request, $elsewhere)->getStatusCode());
    }

    private function loginRedirect(): Response
    {
        return (new Response())->withStatus(302)->withHeader('Location', '/login?redirect=%2Fx');
    }

    private function pass(ServerRequestInterface $request, ResponseInterface $canned): ResponseInterface
    {
        $handler = new class ($canned) implements RequestHandlerInterface {
            public function __construct(private ResponseInterface $canned)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return $this->canned;
            }
        };

        return (new JsonUnauthenticatedMiddleware())->process($request, $handler);
    }
}
