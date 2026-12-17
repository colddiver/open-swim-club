<?php
declare(strict_types=1);

namespace App\Service\Ai\Assistant;

use App\Auth\Staff;
use Authentication\IdentityInterface;
use Cake\Datasource\EntityInterface;
use Cake\Http\ServerRequest;
use Cake\Routing\Exception\MissingRouteException;
use Cake\Routing\Router;
use CakeDC\Auth\Rbac\Rbac;

/**
 * Could this person open that screen? Asked by every assistant tool before it reads anything, so
 * the assistant never tells anyone more than their own screens would.
 *
 * The answer is the application's own: the rules of config/permissions.php, through the same Rbac
 * class the request goes through, and a superuser let in as CakeDC's SuperuserPolicy lets them in.
 * A rule that looks at the request (the admin prefix, say) is shown one for the screen's URL.
 * What a screen checks for itself after that (the coaching dashboard's "coach this season") is
 * the tool's to repeat.
 */
final class ScreenAccess
{
    private static ?Rbac $rbac = null;

    /**
     * @param array<string|int, mixed> $url A route array: prefix, plugin, controller, action, passed ids
     */
    public static function allows(mixed $identity, array $url): bool
    {
        $user = $identity instanceof IdentityInterface ? $identity->getOriginalData() : $identity;
        if (!$user instanceof EntityInterface) {
            return false;
        }
        if (Staff::isSuperuser($user)) {
            return true;
        }

        $url += ['prefix' => false, 'plugin' => false];
        $pass = array_values(array_filter($url, 'is_int', ARRAY_FILTER_USE_KEY));
        try {
            $path = Router::url($url);
        } catch (MissingRouteException) {
            // A screen with no address is one nobody opens.
            return false;
        }
        $request = new ServerRequest([
            'url' => $path,
            'params' => [
                'prefix' => $url['prefix'] ?: null,
                'plugin' => $url['plugin'] ?: null,
                'controller' => $url['controller'],
                'action' => $url['action'] ?? 'index',
                'pass' => $pass,
                '_ext' => null,
            ],
        ]);
        self::$rbac ??= new Rbac();

        return self::$rbac->checkPermissions($user, $request);
    }

    /**
     * The screen's address, for the model to point the person at.
     *
     * @param array<string|int, mixed> $url
     */
    public static function url(array $url): string
    {
        return Router::url($url + ['prefix' => false, 'plugin' => false]);
    }
}
