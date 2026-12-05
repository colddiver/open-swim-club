<?php

use Cake\Core\Configure;

/*
 * DebugKit is skipped when something has asked for it to be.
 *
 * It keeps a panel and the whole query log in memory for every request, which is the point of it
 * and also unaffordable for `bin/cake smoke_test --debug`: that dispatches five hundred requests
 * in one process tree, with debug deliberately on so deprecations are raised at all, and reads no
 * panel. Twice it took the machine down to nothing. The command sets this; nothing else does.
 *
 * This file is included afresh for every Application, so the flag is read per request rather than
 * once at boot.
 */
$plugins = [];

if (!Configure::read('App.skipDebugKit')) {
    $plugins['DebugKit'] = [
        'onlyDebug' => true,
        'optional'  => true,
    ];
}

return $plugins + [
    'Bake' => [
        'onlyCli' => true,
        'optional' => true,
    ],
    'Migrations' => [
        'onlyCli' => true,
    ],
    'Proffer' => [],
    // No routes: the plugin's own viewer would mount at /admin/audit-stash beside Change History.
    'AuditStash' => ['routes' => false],
    'HereGeocoding' => [],
    // Routes: everything the plugin serves lives under /feedback (its own routes.php).
    // Bootstrap: registers the Exception.beforeRender listener that files crash reports.
    \Feedback\FeedbackPlugin::class => ['bootstrap' => true, 'routes' => true],
];
