<?php
declare(strict_types=1);

namespace App\Auth;

use App\Model\Entity\User;
use ArrayAccess;
use Authentication\Authenticator\Result;
use Authentication\Authenticator\ResultInterface;
use CakeDC\Auth\Authenticator\CookieAuthenticator;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * "Remember me", for members only.
 *
 * The remember-me cookie lives a month and signs its holder back in once the session has expired,
 * so for anyone who kept it the 60-minute idle sign-out (`Session.timeout`, audit finding F11)
 * never happened: a tab left open overnight was still signed in as an admin the next day. The
 * cookie login also skips the second factor (`skipTwoFactorVerify`), so for an administrator it
 * stood in for two-factor as well, for a month at a time.
 *
 * So the accounts that can reach the admin area -- administrators, superusers and the club's
 * executives, as `config/permissions.php` grants it -- are never remembered: no cookie is issued
 * to them when they sign in, and a cookie issued before this change is refused. A member may still
 * tick the box and be remembered.
 */
class StaffAwareCookieAuthenticator extends CookieAuthenticator
{
    /**
     * @inheritDoc
     */
    public function authenticate(ServerRequestInterface $request): ResultInterface
    {
        $result = parent::authenticate($request);
        if ($result->isValid() && self::isStaff($result->getData())) {
            return new Result(null, Result::FAILURE_OTHER, ['Staff accounts are not remembered.']);
        }

        return $result;
    }

    /**
     * @inheritDoc
     */
    public function persistIdentity(ServerRequestInterface $request, ResponseInterface $response, $identity): array
    {
        if (self::isStaff($identity)) {
            // Still consume what the parent would have read, so a stashed tick does not linger
            // in the session for the next sign-in.
            $session = $request->getAttribute('session');
            $session?->delete(self::SESSION_DATA_KEY);

            return ['request' => $request, 'response' => $response];
        }

        return parent::persistIdentity($request, $response, $identity);
    }

    /**
     * Whether an identity can reach the admin area, and so must not be remembered.
     *
     * @param mixed $identity A User entity, or the array/ArrayAccess an authenticator holds.
     */
    public static function isStaff(mixed $identity): bool
    {
        if (!is_array($identity) && !$identity instanceof ArrayAccess) {
            return false;
        }
        if (!empty($identity['is_superuser']) || in_array($identity['role'] ?? null, ['admin', 'superuser'], true)) {
            return true;
        }

        return $identity instanceof User && $identity->is_executive;
    }
}
