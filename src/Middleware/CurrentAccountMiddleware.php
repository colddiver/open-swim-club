<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Controller\Admin\ImpersonateController;
use App\Model\Entity\User;
use Authentication\AuthenticationServiceInterface;
use Authentication\Identity;
use Cake\Http\Response;
use Cake\ORM\TableRegistry;
use Cake\Routing\Router;
use CakeDC\Users\Utility\UsersUrl;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;

/**
 * Who is signed in, as the account is now.
 *
 * The session keeps the account as it was at sign-in, with the answers it has already given about
 * being an executive, a coach or a member. Nothing read it again, so what the club took away (or
 * gave) reached nobody until their session ended, up to twelve hours later. Here the account is read
 * once on every request, before anything asks what it may do.
 *
 * An account that was switched off or deleted is signed out, however it got in: a session, a
 * remember-me cookie, a sign-in link. One that has not confirmed its address is not switched off.
 *
 * While a superuser is signed in as somebody else, it is the superuser who must still be one, and
 * the other account may be in any state: looking into it is what that is for.
 */
class CurrentAccountMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        $identity = $request->getAttribute('identity');
        if ($identity === null) {
            return $handler->handle($request);
        }

        $id = (string)$identity->getIdentifier();
        $realId = (string)$request->getAttribute('session')?->read(ImpersonateController::REAL_USER_KEY);
        $accounts = TableRegistry::getTableLocator()->get('Users')->find()
            ->where(['Users.id IN' => array_unique(array_filter([$id, $realId]))])
            ->all()
            ->indexBy('id')
            ->toArray();

        $account = $accounts[$id] ?? null;
        // Whoever opened the session: the superuser, while they are signed in as somebody else.
        $owner = $realId === '' ? $account : $accounts[$realId] ?? null;
        $open = $owner instanceof User
            && $owner->deactivated_at === null
            && ($realId === '' || $owner->is_superuser);
        if (!$account instanceof User || !$open) {
            return $this->signOut($request);
        }

        return $handler->handle($request->withAttribute('identity', new Identity($account, $identity->getConfig())));
    }

    /**
     * Out of every authenticator, the remember-me cookie included, and to the sign-in page, which
     * says why. (JsonUnauthenticatedMiddleware makes it a 401 for a page's own background request.)
     */
    private function signOut(ServerRequestInterface $request): ResponseInterface
    {
        $request->getAttribute('session')?->destroy();
        $to = Router::url(UsersUrl::actionUrl('login', ['?' => ['reason' => 'closed']]), true);
        $response = (new Response())->withStatus(302)->withHeader('Location', $to);

        $service = $request->getAttribute('authentication');

        return $service instanceof AuthenticationServiceInterface
            ? $service->clearIdentity($request, $response)['response']
            : $response;
    }
}
