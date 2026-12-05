<?php
declare(strict_types=1);

use Cake\Routing\Route\DashedRoute;
use Cake\Routing\RouteBuilder;

/**
 * Everything the plugin serves lives under `/feedback`.
 *
 * ## Why triage is not at `/admin/feedback`
 *
 * The host application's own routes are connected before any plugin's, and this one ends its root
 * scope with `fallbacks()` — `/{controller}/{action}/*`. So `/admin/feedback` matches the host's
 * fallback as `Admin::feedback` and never reaches this plugin at all. Mounting triage inside the
 * plugin's own path avoids the collision outright, and a plugin that owns one contiguous URL space
 * is easier to reason about anyway. The `/admin` menu simply links to it.
 *
 * Triage is a plain controller rather than a prefixed one. A prefix would have been tidier, but a
 * prefixed page changes how every relative URL on it is built, and the host's chrome does not pin
 * `prefix => false` anywhere — see TriageController's own note. Gating on the controller name is
 * the same single permission rule.
 *
 * ## Why there are no fallbacks
 *
 * Every action is connected explicitly. `fallbacks()` would also expose `/feedback/reports/add/…`,
 * which bypasses the `{kind}` pattern below and would let any string through as a report kind.
 *
 * @var RouteBuilder $routes
 */
$routes->plugin('Feedback', ['path' => '/feedback'], function (RouteBuilder $routes): void {
    $routes->setRouteClass(DashedRoute::class);

    // Triage first: `/feedback/triage` would otherwise be read as a controller named "triage" by
    // the reporting routes below.
    $routes->connect('/triage', ['controller' => 'Triage', 'action' => 'index']);
    $routes->connect('/triage/view/{id}', ['controller' => 'Triage', 'action' => 'view'])
        ->setPass(['id'])
        ->setPatterns(['id' => '\d+']);
    $routes->connect('/triage/answer/{id}', ['controller' => 'Triage', 'action' => 'answer'])
        ->setPass(['id'])
        ->setPatterns(['id' => '\d+']);
    // Carries no id: it acts on whatever the board had ticked, which is the point of it.
    $routes->connect('/triage/release', ['controller' => 'Triage', 'action' => 'release']);

    // What machines talk to. Explicitly connected like everything else here — a fallback would
    // expose every public method on the controller as an action.
    //
    // `{ref}` takes `FB-0412` or `412`; the controller normalises. It is the reference a person
    // quotes and an agent brief prints, which is what ends up in a commit message.
    $routes->connect('/api/reports/{ref}', ['controller' => 'Api', 'action' => 'view'])
        ->setPass(['ref'])
        ->setPatterns(['ref' => '(?:FB-)?\d+'])
        ->setMethods(['GET']);
    // The agent brief for one report: the same document the triage screen prints, for whoever is
    // going to fix the thing. A read like the one above, so `reports:read` and GET.
    $routes->connect('/api/reports/{ref}/brief', ['controller' => 'Api', 'action' => 'brief'])
        ->setPass(['ref'])
        ->setPatterns(['ref' => '(?:FB-)?\d+'])
        ->setMethods(['GET']);
    // How many signed-in people are active, for a deployment deciding whether now is the moment.
    // The count comes from the host (`Feedback.activeUsers`); the plugin knows no users.
    $routes->connect('/api/activity', ['controller' => 'Api', 'action' => 'activity'])
        ->setMethods(['GET']);
    foreach (['status', 'released', 'note'] as $apiAction) {
        $routes->connect('/api/reports/{ref}/' . $apiAction, ['controller' => 'Api', 'action' => $apiAction])
            ->setPass(['ref'])
            ->setPatterns(['ref' => '(?:FB-)?\d+'])
            ->setMethods(['POST']);
    }
    // Anything else under /api/ is an address the API does not have. Left to fall through, it
    // reaches the host's fallback routes and its login gate, which answers a JSON caller 401
    // "session_expired" -- a token fault, to anyone reading it, and it is not one. Last of the API
    // routes, so it catches only what none of them did: a list endpoint there is not, a GET on a
    // POST route, a ref the pattern refuses.
    $routes->connect('/api/*', ['controller' => 'Api', 'action' => 'notFound']);

    // The credentials machines authenticate with. Under /triage/ because it is gated on the same
    // permission and belongs to the same job.
    $routes->connect('/triage/tokens', ['controller' => 'ApiTokens', 'action' => 'index']);
    $routes->connect('/triage/tokens/add', ['controller' => 'ApiTokens', 'action' => 'add']);
    $routes->connect('/triage/tokens/revoke/{id}', ['controller' => 'ApiTokens', 'action' => 'revoke'])
        ->setPass(['id'])
        ->setPatterns(['id' => '\d+']);
    $routes->connect('/', ['controller' => 'Reports', 'action' => 'choose']);
    $routes->connect('/new', ['controller' => 'Reports', 'action' => 'choose']);
    // The kind is in the path rather than a query string: each kind is its own form, and the URL of
    // a half-filled bug report should say which one it is.
    $routes->connect('/new/{kind}', ['controller' => 'Reports', 'action' => 'add'])
        ->setPass(['kind'])
        ->setPatterns(['kind' => 'bug|translation|enhancement|feature']);
    $routes->connect('/mine', ['controller' => 'Reports', 'action' => 'mine']);
    $routes->connect('/board', ['controller' => 'Reports', 'action' => 'board']);
    $routes->connect('/view/{id}', ['controller' => 'Reports', 'action' => 'view'])
        ->setPass(['id'])
        ->setPatterns(['id' => '\d+']);
    // Only reachable when Feedback.selfTest is on. See ReportsController::selfTest().
    $routes->connect('/self-test/{mode}', ['controller' => 'Reports', 'action' => 'selfTest'])
        ->setPass(['mode']);
    $routes->connect('/screenshot/{id}', ['controller' => 'Reports', 'action' => 'screenshot'])
        ->setPass(['id'])
        ->setPatterns(['id' => '\d+']);
});
