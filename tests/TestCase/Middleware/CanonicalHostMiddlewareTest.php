<?php
declare(strict_types=1);

namespace App\Test\TestCase\Middleware;

use App\Middleware\CanonicalHostMiddleware;
use App\Test\TestCase\AppTestCase;
use Cake\Http\Response;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\RequestHandlerInterface;
use RuntimeException;

/**
 * A page asked for on another name of the site moves to the one in full_base_url (FB-0046).
 */
class CanonicalHostMiddlewareTest extends AppTestCase
{
    private const CANONICAL = 'https://club.example';

    public function testAPageOnAnotherHostMovesToTheCanonicalOne(): void
    {
        $response = $this->pass($this->request('GET', 'www.club.example', '/admin/users', 'page=2'));

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame('https://club.example/admin/users?page=2', $response->getHeaderLine('Location'));
    }

    public function testTheCanonicalHostIsServedWhateverTheSchemeAndPort(): void
    {
        // Behind the TLS proxy the application sees http on an internal port. Comparing either
        // would redirect every request to itself.
        $request = $this->request('GET', 'CLUB.example', '/admin')
            ->withUri((new ServerRequest())->getUri()->withScheme('http')->withHost('club.example')->withPort(8080)->withPath('/admin'));

        $this->assertSame(200, $this->pass($request)->getStatusCode());
        $this->assertSame(200, $this->pass($this->request('GET', 'CLUB.EXAMPLE', '/admin'))->getStatusCode());
    }

    public function testAPostIsNotRedirected(): void
    {
        // A redirect would drop the body: a login form left open on the old name still posts.
        $this->assertSame(200, $this->pass($this->request('POST', 'www.club.example', '/login'))->getStatusCode());
    }

    public function testNothingHappensWithoutACanonicalAddress(): void
    {
        $request = $this->request('GET', 'www.club.example', '/');

        $this->assertSame(200, $this->pass($request, fn() => null)->getStatusCode());
        $this->assertSame(200, $this->pass($request, fn() => throw new RuntimeException('no table'))->getStatusCode());
    }

    public function testACanonicalAddressInASubdirectoryKeepsIt(): void
    {
        $request = $this->request('GET', 'www.club.example', '/club/login')->withAttribute('base', '/club');
        $response = $this->pass($request, fn() => 'https://club.example/club');

        $this->assertSame('https://club.example/club/login', $response->getHeaderLine('Location'));
    }

    private function request(string $method, string $host, string $path, string $query = ''): ServerRequest
    {
        return new ServerRequest([
            'environment' => [
                'REQUEST_METHOD' => $method,
                'HTTP_HOST' => $host,
                'REQUEST_URI' => $path . ($query !== '' ? '?' . $query : ''),
                'QUERY_STRING' => $query,
            ],
            'url' => ltrim($path, '/') . ($query !== '' ? '?' . $query : ''),
        ]);
    }

    private function pass(ServerRequestInterface $request, ?callable $baseUrl = null): ResponseInterface
    {
        $handler = new class implements RequestHandlerInterface {
            public function handle(ServerRequestInterface $request): ResponseInterface
            {
                return new Response(['status' => 200]);
            }
        };

        return (new CanonicalHostMiddleware($baseUrl ?? fn() => self::CANONICAL))->process($request, $handler);
    }
}
