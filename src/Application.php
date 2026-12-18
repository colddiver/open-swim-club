<?php
declare(strict_types=1);

/**
 * CakePHP(tm) : Rapid Development Framework (https://cakephp.org)
 * Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 *
 * Licensed under The MIT License
 * For full copyright and license information, please see the LICENSE.txt
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright (c) Cake Software Foundation, Inc. (https://cakefoundation.org)
 * @link      https://cakephp.org CakePHP(tm) Project
 * @since     3.3.0
 * @license   https://opensource.org/licenses/mit-license.php MIT License
 */
namespace App;

use App\Middleware\ActivityStampMiddleware;
use App\Middleware\CanonicalHostMiddleware;
use App\Middleware\CurrentAccountMiddleware;
use App\Middleware\JsonUnauthenticatedMiddleware;
use App\Middleware\PostOnlyRedirectMiddleware;
use App\Middleware\RoleImpersonationMiddleware;
use App\Middleware\SignInLockoutMiddleware;
use App\Middleware\UnknownPageMiddleware;
use App\Service\AuditTrail;
use App\Service\Swim\SwimServiceRegistry;
use Authentication\Middleware\AuthenticationMiddleware;
use Cake\Core\Configure;
use Cake\Core\ContainerInterface;
use Cake\Datasource\FactoryLocator;
use Cake\Error\Middleware\ErrorHandlerMiddleware;
use Cake\Http\BaseApplication;
use Cake\Http\Middleware\BodyParserMiddleware;
use Cake\Http\Middleware\CsrfProtectionMiddleware;
use Cake\Http\MiddlewareQueue;
use Cake\ORM\Locator\TableLocator;
use Cake\Routing\Middleware\AssetMiddleware;
use Cake\Routing\Middleware\RoutingMiddleware;


/**
 * Application setup class.
 *
 * This defines the bootstrapping logic and middleware layers you
 * want to use in your application.
 *
 * Authentication and Authorization are entirely delegated to the CakeDC/Users
 * plugin: the plugin's middleware() hook registers AuthenticationMiddleware
 * (via CakeDC\Users\Provider\AuthenticationServiceProvider) and the
 * Authorization middlewares (via CakeDC\Users\Loader\AuthorizationServiceLoader,
 * which builds the same MapResolver + OrmResolver + Superuser/Rbac policy stack
 * we used to assemble by hand). We do not implement
 * AuthenticationServiceProviderInterface here — that would register a second,
 * conflicting service.
 */
class Application extends BaseApplication
{
    /**
     * Load all the application configuration and bootstrap logic.
     *
     * @return void
     */
    public function bootstrap(): void
    {
        // Call parent to load bootstrap from files.
        parent::bootstrap();

        // Load our users.php config BEFORE the plugin bootstraps.
        // UsersUrl::setupConfigUrls() is called during plugin bootstrap and reads Users.controller
        // to generate all auth-related URLs.  If we load after, it uses the plugin default
        // ('CakeDC/Users.Users') and generates plugin-prefixed URLs that have no matching routes.
        Configure::write('Users.config', ['users']);

        // Proffer is loaded via config/plugins.php (auto-loaded by BaseApplication::bootstrap)
        $this->addPlugin(\CakeDC\Users\Plugin::class, ['bootstrap' => true, 'routes' => true]);
        $this->addPlugin('CakePdf', ['bootstrap' => true, 'routes' => false]);


        if (PHP_SAPI !== 'cli') {
            // The bake plugin requires fallback table classes to work properly
            FactoryLocator::add('Table', (new TableLocator())->allowFallbackClass(false));
        }

        SwimServiceRegistry::bootstrap();

        // The change history: attached to every table as it is built, and told who is acting
        // by AppController once the identity is known.
        AuditTrail::install();
    }

    /**
     * Setup the middleware queue your application will use.
     *
     * @param \Cake\Http\MiddlewareQueue $middlewareQueue The middleware queue to setup.
     * @return \Cake\Http\MiddlewareQueue The updated middleware queue.
     */
    public function middleware(MiddlewareQueue $middlewareQueue): MiddlewareQueue
    {
        $middlewareQueue
            // Catch any exceptions in the lower layers,
            // and make an error page/response
            ->add(new ErrorHandlerMiddleware(Configure::read('Error'), $this))

            // A page asked for on another name of the site (www.) moves to the one in
            // full_base_url before a session cookie is set on the wrong host (FB-0046).
            ->add(new CanonicalHostMiddleware())

            // Handle plugin/theme assets like CakePHP normally does.
            ->add(new AssetMiddleware([
                'cacheTime' => Configure::read('Asset.cacheTime'),
            ]))

            // Add routing middleware.
            // If you have a large number of routes connected, turning on routes
            // caching in production could improve performance.
            // See https://github.com/CakeDC/cakephp-cached-routing
            ->add(new RoutingMiddleware($this))

            // Turn the authorization layer's redirect-to-login into a 401 for a background fetch
            // whose session has expired (audit finding F11). Added here so it wraps the CakeDC
            // Authentication/Authorization middleware the plugin appends after this queue, and so
            // sees the redirect they produce on the way back out.
            ->add(new JsonUnauthenticatedMiddleware())

            // Parse various types of encoded request bodies so that they are
            // available as array through $request->getData()
            // https://book.cakephp.org/5/en/controllers/middleware.html#body-parser-middleware
            ->add(new BodyParserMiddleware())

            // Cross Site Request Forgery (CSRF) Protection Middleware
            // https://book.cakephp.org/5/en/security/csrf.html#cross-site-request-forgery-csrf-middleware
            ->add(
                // NOTE: skipCheckCallback is NOT a constructor config option — it
                // must be set via the ->skipCheckCallback() method, otherwise it
                // is silently ignored and the Stripe webhook POST (which carries
                // no CSRF cookie/token) is rejected with a 403.
                // Secure in production for the same reason as the session cookie in app.php;
                // SameSite so a cross-site form cannot carry the token even if it somehow had it.
                (new CsrfProtectionMiddleware([
                    'httponly' => true,
                    'secure' => env('APP_ENV') === 'prod',
                    'samesite' => 'Lax',
                ]))
                    ->skipCheckCallback(function (\Psr\Http\Message\ServerRequestInterface $request): bool {
                        $path = $request->getUri()->getPath();

                        // The Feedback plugin's machine API, for the same reason as the webhook
                        // above. CSRF protection exists because cookies are *ambient* — a browser
                        // attaches them to any request to the origin, including one a hostile page
                        // caused. A bearer token is not ambient: nothing sends it automatically, so
                        // there is no forged request to defend against, and a page able to make the
                        // browser send that header could read the token instead.
                        //
                        // Unlike the webhook this endpoint changes state, so the token is the whole
                        // of the protection. FeedbackApiTest asserts the matching property: with no
                        // token it answers 401 and moves nothing.
                        // A browser's report of what the security policy would have refused carries
                        // nothing either, and only adds a line to the log.
                        return $path === '/payments/webhook'
                            || $path === '/payments/webhook/sandbox'
                            || $path === '/csp-report'
                            || str_starts_with($path, '/feedback/api/');
                    })
            )

            // A GET that reaches a POST-only action redirects instead of dead-ending on 405.
            // Added here, so it wraps the controller and can catch what the controller throws.
            // See App\Middleware\PostOnlyRedirectMiddleware for the whole of why.
            ->add(new PostOnlyRedirectMiddleware());

        // Authentication + Authorization middleware are appended by the CakeDC/Users
        // plugin via its middleware() hook (see CakeDC\Users\Loader\MiddlewareQueueLoader).

        return $middlewareQueue;
    }

    /**
     * Allow the plugins to mutate the middleware queue (CakeDC/Users appends
     * AuthenticationMiddleware and the Authorization middlewares here), then
     * slot RoleImpersonationMiddleware in immediately after AuthenticationMiddleware
     * so it can override the identity for debugging, and ActivityStampMiddleware beside it
     * so it can see who is signed in.
     *
     * @inheritDoc
     */
    public function pluginMiddleware(MiddlewareQueue $middleware): MiddlewareQueue
    {
        $middleware = parent::pluginMiddleware($middleware);
        // Before the password is checked: see SignInLockoutMiddleware.
        $middleware->insertBefore(AuthenticationMiddleware::class, new SignInLockoutMiddleware());
        // Goes by who is asking, and comes before the permissions. The last of these four to run.
        $middleware->insertAfter(AuthenticationMiddleware::class, new UnknownPageMiddleware());
        $middleware->insertAfter(AuthenticationMiddleware::class, new RoleImpersonationMiddleware());
        // Needs the identity, so after authentication too. See ActivityStampMiddleware.
        $middleware->insertAfter(AuthenticationMiddleware::class, new ActivityStampMiddleware());
        // Inserted last, so it comes first: the others go by the account it reads.
        $middleware->insertAfter(AuthenticationMiddleware::class, new CurrentAccountMiddleware());

        return $middleware;
    }


    /**
     * Register application container services.
     *
     * @param \Cake\Core\ContainerInterface $container The Container to update.
     * @return void
     * @link https://book.cakephp.org/5/en/development/dependency-injection.html#dependency-injection
     */
    public function services(ContainerInterface $container): void
    {
    }
}
