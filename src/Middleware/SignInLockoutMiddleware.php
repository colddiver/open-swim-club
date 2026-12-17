<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Service\RequestThrottle;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Keeps a password from being checked while sign-in is locked for that username.
 *
 * The refusal itself is UsersController::beforeFilter()'s. But an account with a second factor never
 * got that far: the plugin's TwoFactorMiddleware answers a correct password with the code screen, so
 * during a lockout the right password was the one that got a different answer. Runs before
 * authentication and takes the password out of the request, so that right and wrong go the same way.
 */
class SignInLockoutMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $data = $request->getParsedBody();
        if (
            $request instanceof ServerRequest
            && $request->is('post')
            && is_array($data)
            && is_string($data['username'] ?? null)
            && isset($data['password'])
            && $request->getParam('action') === 'login'
            && RequestThrottle::forLogin()->blocked($request, $data['username'])
        ) {
            unset($data['password']);
            $request = $request->withParsedBody($data);
        }

        return $handler->handle($request);
    }
}
