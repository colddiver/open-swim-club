<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Model\Entity\User;
use Authentication\Identity;
use Cake\Core\Configure;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Debug-only middleware that replaces the authenticated identity's role
 * properties with session-stored overrides before the RBAC runs.
 *
 * Only active when Configure::read('debug') is true AND the real user
 * is a superuser (to prevent privilege escalation in production).
 */
class RoleImpersonationMiddleware implements MiddlewareInterface
{
    public const SESSION_KEY = 'debug.role_override';

    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (Configure::read('debug')) {
            $request = $this->applyOverride($request);
        }

        return $handler->handle($request);
    }

    private function applyOverride(ServerRequestInterface $request): ServerRequestInterface
    {
        $identity = $request->getAttribute('identity');
        if ($identity === null) {
            return $request;
        }

        $user = $identity instanceof Identity ? $identity->getOriginalData() : $identity;
        if (!$user instanceof User) {
            return $request;
        }

        // Only superusers may use impersonation — never allow privilege escalation.
        if (!($user->is_superuser ?? false)) {
            return $request;
        }

        $override = $request->getSession()->read(self::SESSION_KEY);
        if (empty($override) || !is_array($override)) {
            return $request;
        }

        // Clone the entity so the real DB record is never mutated.
        $impersonated = clone $user;
        $impersonated->applyRoleOverrides($override);

        // Re-wrap in an Identity so downstream middleware sees the same interface.
        $newIdentity = new Identity($impersonated, $identity->getConfig());

        return $request->withAttribute('identity', $newIdentity);
    }
}
