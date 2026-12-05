<?php
declare(strict_types=1);

namespace App\Test\TestCase\Middleware;

use App\Middleware\PostOnlyRedirectMiddleware;
use App\Test\TestCase\AppTestCase;
use Cake\Controller\Exception\FormProtectionException;
use Cake\Http\Exception\MethodNotAllowedException;
use Cake\Http\ServerRequest;
use Cake\Http\Session;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use Throwable;

/**
 * Dead ends that are really an expired session become a redirect and an explanation.
 *
 * Two exceptions, one remedy. A GET replayed onto a POST-only action after signing in produced
 * FB-0001 and FB-0002; a form rendered before an idle timeout and submitted after signing back in
 * produced FB-0033, because FormProtection salts its token with the session id and signing in
 * regenerates it. Both showed the person a bare framework error in the middle of their own work.
 *
 * What must not change is that neither one performs the action.
 */
class PostOnlyRedirectMiddlewareTest extends AppTestCase
{
    public function testAStaleFormTokenRedirectsInsteadOfShowingAnError(): void
    {
        $response = $this->pass(
            $this->request('POST', '/verify'),
            new FormProtectionException('Form tampering protection token validation failed.'),
        );

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testTheStaleTokenIsExplainedRatherThanLeftAMystery(): void
    {
        $session = new Session();
        $this->pass(
            $this->request('POST', '/verify')->withAttribute('session', $session),
            new FormProtectionException('nope'),
        );

        $flash = $session->read('Flash.flash');
        $this->assertNotEmpty($flash, 'the person is told what happened');
        $this->assertStringContainsString('session had expired', $flash[0]['message']);
    }

    public function testTheRefusalStillStandsAndNothingIsPerformed(): void
    {
        // The whole point of the check is that the action does not run. A redirect is a change of
        // presentation; if it ever became a way through, this is the test that should fail.
        $response = $this->pass($this->request('POST', '/verify'), new FormProtectionException('nope'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('', (string)$response->getBody(), 'no action output reaches the browser');
    }

    public function testAGetOnAPostOnlyActionStillRedirects(): void
    {
        $response = $this->pass(
            $this->request('GET', '/admin/users/resend-invite/1'),
            new MethodNotAllowedException(),
        );

        $this->assertSame(302, $response->getStatusCode());
    }

    public function testANonGetMethodNotAllowedIsStillARealError(): void
    {
        // A DELETE onto a POST-only action is a genuine fault by whatever sent it, and hiding it
        // behind a redirect would keep it from whoever wrote it.
        $this->expectException(MethodNotAllowedException::class);
        $this->pass($this->request('DELETE', '/admin/users/resend-invite/1'), new MethodNotAllowedException());
    }

    private function request(string $method, string $path): ServerRequest
    {
        return new ServerRequest(['url' => $path, 'environment' => ['REQUEST_METHOD' => $method]]);
    }

    private function pass(ServerRequest $request, Throwable $thrown): ResponseInterface
    {
        $handler = new class ($thrown) implements RequestHandlerInterface {
            public function __construct(private Throwable $thrown)
            {
            }

            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                throw $this->thrown;
            }
        };

        return (new PostOnlyRedirectMiddleware())->process($request, $handler);
    }
}
