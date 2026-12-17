<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Error\UnknownPageException;
use Cake\Controller\Controller;
use Cake\Controller\ControllerFactory;
use Cake\Controller\Exception\MissingActionException;
use Cake\Core\Container;
use Cake\Http\Exception\MissingControllerException;
use Cake\Http\ServerRequest;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Server\MiddlewareInterface;
use Psr\Http\Server\RequestHandlerInterface;
use ReflectionMethod;

/**
 * An address that leads nowhere is not found, before anybody is asked to sign in for it.
 *
 * The fallback routes make a controller and an action of any address, and the permissions refuse the
 * ones they do not know: every wrong address was sent to the sign-in page. So a search engine kept the
 * addresses of an older site for years, a 302 being no reason to forget them, and a person with a
 * mistyped link was asked for a password.
 *
 * It runs once it is known who is asking. For somebody signed in it is the framework's own exception,
 * which the Feedback plugin files as a broken link; for anybody else it is one that is not logged, since
 * crawlers send thousands.
 */
class UnknownPageMiddleware implements MiddlewareInterface
{
    public function process(ServerRequestInterface $request, RequestHandlerInterface $handler): ResponseInterface
    {
        if (!$request instanceof ServerRequest || $request->getParam('controller') === null) {
            return $handler->handle($request);
        }

        try {
            $class = (new ControllerFactory(new Container()))->getControllerClass($request);
        } catch (MissingControllerException) {
            $class = null;
        }
        $action = (string)$request->getParam('action');
        if ($class !== null && self::isAction($class, $action)) {
            return $handler->handle($request);
        }

        if ($request->getAttribute('identity') === null) {
            throw new UnknownPageException();
        }
        $asked = [
            'controller' => $request->getParam('controller'),
            'action' => $action,
            'prefix' => $request->getParam('prefix'),
            'plugin' => $request->getParam('plugin'),
        ];
        throw $class === null ? new MissingControllerException($asked) : new MissingActionException($asked);
    }

    /**
     * As Controller::isAction() decides, without making a controller.
     *
     * @param class-string $class
     */
    private static function isAction(string $class, string $action): bool
    {
        if (method_exists(Controller::class, $action) || !method_exists($class, $action)) {
            return false;
        }
        $method = new ReflectionMethod($class, $action);

        return $method->isPublic() && $method->getName() === $action;
    }
}
