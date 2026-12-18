<?php
/**
 * Routes configuration.
 *
 * Only routes that DON'T follow CakePHP conventions live here:
 *   - URL aliases that point to a controller with a different name
 *     (e.g. /news → ClubNewsArticles, /admin/site-settings → Settings::siteSettings)
 *   - Routes with a regex constraint or non-trivial parameter pattern
 *   - Actions whose name doesn't match the URL path (e.g. /meets/complete → registerComplete)
 *
 * Everything else is left to fallbacks() + DashedRoute, which together cover the
 * standard `/{controller}/{action}/*` shape — including URL→camelCase action
 * conversion (e.g. /widgets/set-position/123 → Widgets::setPosition(123)).
 */

use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

return function (RouteBuilder $routes): void {
    $routes->setRouteClass(DashedRoute::class);

    // Plugin routes: /login, /logout, /register, /profile, /users/* etc.
    $routes->loadPlugin('CakeDC/Users');

    /*
     * Site Administration — /admin
     */
    $routes->prefix('Admin', ['path' => '/admin'], function (RouteBuilder $builder): void {

        // Dashboard (root of /admin)
        $builder->connect('/', ['controller' => 'Settings', 'action' => 'index']);

        // ── Settings sub-pages (URL aliases on SettingsController) ────────────
        $builder->connect('/site-settings',     ['controller' => 'Settings', 'action' => 'siteSettings']);
        $builder->connect('/system',            ['controller' => 'Settings', 'action' => 'system']);
        $builder->connect('/branding',          ['controller' => 'Settings', 'action' => 'branding']);
        $builder->connect('/branding/upload',   ['controller' => 'Settings', 'action' => 'uploadBranding']);
        $builder->connect('/branding/reset',    ['controller' => 'Settings', 'action' => 'resetBranding']);
        $builder->connect('/media',             ['controller' => 'Settings', 'action' => 'media']);
        $builder->connect('/media/upload',      ['controller' => 'Settings', 'action' => 'uploadMedia']);
        $builder->connect('/media/import',      ['controller' => 'Settings', 'action' => 'importMedia']);
        $builder->connect('/media/edit/*',      ['controller' => 'Settings', 'action' => 'editMedia']);
        $builder->connect('/media/delete/*',    ['controller' => 'Settings', 'action' => 'deleteMedia']);
        $builder->connect('/tokens',            ['controller' => 'Settings', 'action' => 'tokens']);
        $builder->connect('/tokens/edit/*',     ['controller' => 'Settings', 'action' => 'editToken']);
        $builder->connect('/tokens/delete/*',   ['controller' => 'Settings', 'action' => 'deleteToken']);
        $builder->connect('/tokens/usages/*',   ['controller' => 'Settings', 'action' => 'tokenUsages']);
        $builder->connect('/styles',            ['controller' => 'Settings', 'action' => 'siteStyles']);
        $builder->connect('/styles/deploy',     ['controller' => 'Settings', 'action' => 'deploySiteStyles']);
        $builder->connect('/theme-blocks',           ['controller' => 'Settings', 'action' => 'themeBlocks']);
        $builder->connect('/theme-blocks/edit/*',    ['controller' => 'Settings', 'action' => 'editThemeBlock']);
        $builder->connect('/theme-blocks/restore/*', ['controller' => 'Settings', 'action' => 'restoreThemeBlock']);
        $builder->connect('/pages',             ['controller' => 'Settings', 'action' => 'pageContent']);

        // ── Backup pages (URL aliases on DatabaseController) ──────────────────
        $builder->connect('/backup',           ['controller' => 'Database', 'action' => 'backup']);
        $builder->connect('/backup/download',  ['controller' => 'Database', 'action' => 'downloadBackup']);
        $builder->connect('/backup/stored/download', ['controller' => 'Database', 'action' => 'downloadStoredBackup']);
        $builder->connect('/backup/stored/delete', ['controller' => 'Database', 'action' => 'deleteStoredBackup']);
        $builder->connect('/backup/validate',  ['controller' => 'Database', 'action' => 'validateBackup']);
        $builder->connect('/backup/discard', ['controller' => 'Database', 'action' => 'discardUpload']);
        $builder->connect('/backup/restore',   ['controller' => 'Database', 'action' => 'confirmRestore']);

        // ── Widget sub-resources (URL aliases — sibling URLs but distinct controllers) ──
        $builder->connect('/widgets/types',           ['controller' => 'WidgetTypes',     'action' => 'index']);
        $builder->connect('/widgets/types/create',    ['controller' => 'WidgetTypes',     'action' => 'create']);
        $builder->connect('/widgets/types/edit/*',    ['controller' => 'WidgetTypes',     'action' => 'edit']);
        $builder->connect('/widgets/types/delete/*',  ['controller' => 'WidgetTypes',     'action' => 'delete']);
        $builder->connect('/widgets/templates',          ['controller' => 'WidgetTemplates', 'action' => 'index']);
        $builder->connect('/widgets/templates/create',   ['controller' => 'WidgetTemplates', 'action' => 'create']);
        $builder->connect('/widgets/templates/edit/*',   ['controller' => 'WidgetTemplates', 'action' => 'edit']);
        $builder->connect('/widgets/templates/delete/*', ['controller' => 'WidgetTemplates', 'action' => 'delete']);

        // ── Domain prefix scopes ──────────────────────────────────────────────
        // Each scope binds controllers in src/Controller/Admin/<Name>/ to /admin/<path>/*.
        $builder->prefix('Club',    ['path' => '/club'],    fn(RouteBuilder $b) => $b->fallbacks());
        $builder->prefix('Season',  ['path' => '/season'],  fn(RouteBuilder $b) => $b->fallbacks());
        $builder->prefix('Store',   ['path' => '/store'],   fn(RouteBuilder $b) => $b->fallbacks());
        $builder->prefix('Swim',    ['path' => '/swim'],    function (RouteBuilder $b): void {
            // /admin/swim/meet-import/42 reads as "this meet", not as an action named 42,
            // which is what fallbacks() would make of it.
            $b->connect(
                '/meet-import/{meetId}',
                ['controller' => 'MeetImport', 'action' => 'index'],
                ['meetId' => '\d+', 'pass' => ['meetId']]
            );
            $b->fallbacks();
        });
        $builder->prefix('Meet',    ['path' => '/meet'],    fn(RouteBuilder $b) => $b->fallbacks());
        $builder->prefix('Cms',     ['path' => '/cms'],     fn(RouteBuilder $b) => $b->fallbacks());
        $builder->prefix('Email',   ['path' => '/email'],   fn(RouteBuilder $b) => $b->fallbacks());
        $builder->prefix('Payment', ['path' => '/payment'], fn(RouteBuilder $b) => $b->fallbacks());

        // Non-domain admin fallback (Settings, Database, Widgets, Users, Facilities,
        // Impersonate, Locations, etc. — anything in src/Controller/Admin/ directly).
        $builder->fallbacks();
    });

    /*
     * Public routes
     */
    $routes->scope('/', function (RouteBuilder $builder): void {

        /*
         * Icons iOS asks for at the document root whether or not anything links to them.
         *
         * Safari requests /apple-touch-icon.png and its -precomposed twin directly, ignoring the
         * <link rel="apple-touch-icon"> in the layout. With nothing there each one reached the
         * router, which read "apple-touch-icon.png" as a controller name and threw -- filed in
         * production as two broken links nobody had linked to. Pointed at the branded icon rather
         * than copied, so replacing the club's icon in the admin changes these too.
         */
        $builder->redirect('/apple-touch-icon.png', '/img/apple-touch-icon.png');
        $builder->redirect('/apple-touch-icon-precomposed.png', '/img/apple-touch-icon.png');

        // Home page + static CakePHP pages
        $builder->connect('/', ['controller' => 'Pages', 'action' => 'display', 'home']);
        $builder->connect('/pages/*', 'Pages::display');
        $builder->connect('/privacy',      ['controller' => 'Pages', 'action' => 'display', 'privacy']);
        $builder->connect('/about',        ['controller' => 'Pages', 'action' => 'display', 'about']);
        $builder->connect('/contact',      ['controller' => 'Pages', 'action' => 'display', 'contact']);
        $builder->connect('/club-records', ['controller' => 'Pages', 'action' => 'clubRecords']);
        $builder->connect('/coaches',      ['controller' => 'Pages', 'action' => 'coaches']);
        $builder->connect('/contact/submit', ['controller' => 'Pages', 'action' => 'submitContact']);

        // ── Help ──────────────────────────────────────────────────────────────
        // The manual. Not under /admin, because coaches need it and have no admin panel — the
        // admin sidebar links here rather than the other way round. `{slug}` is pinned to the
        // shape of a topic directory so a stray path cannot reach the file lookup.
        $builder->connect('/help', ['controller' => 'Help', 'action' => 'index']);
        $builder->connect('/help/{slug}', ['controller' => 'Help', 'action' => 'view'])
            ->setPass(['slug'])
            ->setPatterns(['slug' => '[a-z0-9]+(?:-[a-z0-9]+)*']);

        // ── Short URL aliases (path → differently-named controller) ───────────
        // Members-only uploaded files, served behind a sign-in check (audit finding F3). See
        // App\Controller\MediaController and the `internal` rule in docker/nginx.conf.
        $builder->connect('/image/member/*', ['controller' => 'Media', 'action' => 'member']);
        $builder->connect('/image/coach/*', ['controller' => 'Media', 'action' => 'coach']);
        $builder->connect('/image/content/*', ['controller' => 'Media', 'action' => 'content']);
        $builder->connect('/image/club-asset/*', ['controller' => 'Media', 'action' => 'clubAsset']);

        // Keep-alive for the idle-timeout script (audit finding F11). Not one of CakeDC's own
        // /users actions, so it needs a route of its own.
        $builder->connect('/users/keepalive', ['controller' => 'Users', 'action' => 'keepalive']);

        // Member opt-in enrolment for two-factor (audit finding F10); admins are enrolled through
        // the login flow's verify step instead.
        $builder->connect('/users/two-factor-setup', ['controller' => 'Users', 'action' => 'twoFactorSetup']);
        // A coach's own: being paid to their bank account. The invitation links here.
        $builder->connect('/payout-setup', ['controller' => 'PayoutSetup', 'action' => 'index']);
        // Re-authentication before a destructive tool (audit finding F12).
        $builder->connect('/users/step-up', ['controller' => 'Users', 'action' => 'stepUp']);
        // Confirm a new email address from the link mailed to it (audit finding F9).
        $builder->connect('/users/confirm-email-change/*', ['controller' => 'Users', 'action' => 'confirmEmailChange']);
        $builder->connect('/users/cancel-email-change', ['controller' => 'Users', 'action' => 'cancelEmailChange']);

        // Reset a user's 2FA (recovery / member turn-off). The plugin's own route carries no id;
        // this one does, so a superuser can reset another account and the URL is unambiguous.
        $builder->connect(
            '/users/two-factor-reset/*',
            ['controller' => 'Users', 'action' => 'resetOneTimePasswordAuthenticator'],
        );

        $builder->connect('/news',           ['controller' => 'ClubNewsArticles', 'action' => 'index']);
        $builder->connect('/news/view/*',    ['controller' => 'ClubNewsArticles', 'action' => 'view']);
        $builder->connect('/events',         ['controller' => 'ClubEvents',       'action' => 'index']);
        $builder->connect('/events/view/*',  ['controller' => 'ClubEvents',       'action' => 'view']);
        $builder->connect('/workouts',           ['controller' => 'ClubWorkouts', 'action' => 'index']);
        $builder->connect('/workouts/view/*',    ['controller' => 'ClubWorkouts', 'action' => 'view']);

        // CMS-managed content pages (slug regex)
        $builder->connect('/content/{slug}', ['controller' => 'Content', 'action' => 'view'],
            ['slug' => '[a-z0-9\-]+', 'pass' => ['slug']]);

        // Stripe payments
        $builder->connect('/csp-report', ['controller' => 'CspReports', 'action' => 'add']);
        $builder->connect('/payments/webhook', ['controller' => 'Payments', 'action' => 'webhook']);
        // The sandbox's events, for test meets on a site whose own keys are live (SandboxStripe).
        $builder->connect('/payments/webhook/sandbox', ['controller' => 'Payments', 'action' => 'webhookSandbox']);

        // Meet pages where action name differs from URL path
        $builder->connect('/meets/complete/*',    ['controller' => 'Meets', 'action' => 'registerComplete']);

        // Season self-registration wizard (action name differs from URL path,
        // and /seasons/* maps to SeasonRegistrationsController — a URL alias).
        // /seasons itself routes to SeasonsController::index via the fallback below.
        $builder->connect('/seasons/register',             ['controller' => 'SeasonRegistrations', 'action' => 'register']);
        $builder->connect('/seasons/register/*',           ['controller' => 'SeasonRegistrations', 'action' => 'register']);
        $builder->connect('/seasons/registration-complete/*', ['controller' => 'SeasonRegistrations', 'action' => 'registerComplete']);
        $builder->connect('/seasons/register-session/*',    ['controller' => 'SeasonRegistrations', 'action' => 'registerSession']);
        $builder->connect('/seasons/payment-intent/*',     ['controller' => 'SeasonRegistrations', 'action' => 'paymentIntent']);
        $builder->connect('/seasons/payment-return/*',     ['controller' => 'SeasonRegistrations', 'action' => 'paymentReturn']);
        $builder->connect('/seasons/resend-confirmation/*', ['controller' => 'SeasonRegistrations', 'action' => 'resendConfirmation']);
        $builder->connect('/seasons/membership/*',         ['controller' => 'SeasonRegistrations', 'action' => 'resumeMembership']);

        // Public group-order wizard (action name differs from URL path).
        $builder->connect('/store/group-order/{id}/payment-intent',  ['controller' => 'StoreGroupOrders', 'action' => 'paymentIntent'], ['pass' => ['id']]);
        $builder->connect('/store/group-order/{id}/payment-return',  ['controller' => 'StoreGroupOrders', 'action' => 'paymentReturn'], ['pass' => ['id']]);
        $builder->connect('/store/group-order/{id}/{step}',          ['controller' => 'StoreGroupOrders', 'action' => 'order'], ['pass' => ['id', 'step'], 'step' => '\d+']);
        $builder->connect('/store/group-order/{id}',                 ['controller' => 'StoreGroupOrders', 'action' => 'order'], ['pass' => ['id']]);

        // Everything else (Meets, Coaching, ClubEvents::participate, Setup,
        // Users AJAX endpoints, etc.) is handled by fallbacks() + DashedRoute.
        $builder->fallbacks();
    });
};
