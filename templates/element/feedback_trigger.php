<?php
/**
 * Where "Report a problem" appears.
 *
 * The button itself belongs to the Feedback plugin; *when to offer it* is a question about this
 * application, so it is answered here. Both layouts call this element and neither knows the rule.
 *
 * ## The rule
 *
 * **Inside `/admin`, always.** Everyone who can reach the admin panel is an administrator or an
 * elected executive, they are the people who will be asked to act on a report, and the screens
 * they use are the ones nobody else will report on.
 *
 * **Outside it, only where somebody is being asked to enter something.** A member reading the news
 * has nothing to report and a button asking them to is noise; a member three steps into meet
 * registration with a field that will not accept their child's date of birth has something worth
 * hearing, and the moment to say it is then and not later. So the list below is the input flows —
 * registering for the site, for a season, for a meet, volunteering, and buying from the store —
 * rather than every page that happens to contain a `<form>`.
 *
 * Add a flow here when you add one. A whitelist is a maintenance cost, and it is the honest one:
 * sniffing the rendered page for a `<form>` would put the button on the search box and the language
 * switcher and every list with a filter on it.
 *
 * Anonymous visitors never see it — reporting needs a session, so an anonymous button would be an
 * invitation to a sign-in page. The plugin's element checks this too.
 *
 * @var \App\View\AppView $this
 */

use Cake\Core\Plugin;

if (!Plugin::isLoaded('Feedback') || !$this->elementExists('Feedback.trigger')) {
    return;
}

$request = $this->getRequest();

if ($request->getAttribute('identity') === null) {
    return;
}

/*
 * Controller => the actions worth offering it on. Names are action names, not URL segments:
 * `/meets/complete` is `registerComplete` (see config/routes.php).
 */
$inputFlows = [
    'Users' => ['register', 'completeProfile', 'updateAccount', 'profile', 'profileSection'],
    'SeasonRegistrations' => ['register', 'resumeMembership', 'registerSession', 'registerComplete'],
    'SeasonMemberships' => ['pay'],
    'Meets' => ['register', 'registerComplete', 'volunteer', 'alreadyRegistered', 'participate'],
    'Store' => ['cart', 'checkout'],
    'StoreGroupOrders' => ['order'],
    'ClubEvents' => ['participate'],

    // Coaches, on the screens built for them. Not "input flows" in the members' sense — a coach is
    // working rather than registering — but they are the people using the newest and least-worn
    // parts of this application, at the side of a pool, on a phone. They are the likeliest to find
    // something wrong and the least likely to be sitting next to somebody who can fix it.
    'Coaching' => ['index', 'swimmer', 'workout'],
    'SeasonPractices' => ['view'],

    // The manual itself. A topic that does not answer the question somebody arrived with is a
    // defect in the same sense a broken button is, and the person best placed to notice is the one
    // reading it — who, by definition, is stuck. "The wording is wrong" and "Something could work
    // better" fit documentation as squarely as they fit the application, and the report carries the
    // topic's own URL, so triage knows which page failed to explain itself.
    'Help' => ['index', 'view'],
];

$prefix = (string)($request->getParam('prefix') ?? '');
$controller = (string)$request->getParam('controller');
$action = (string)$request->getParam('action');

$show = str_starts_with($prefix, 'Admin')
    || in_array($action, $inputFlows[$controller] ?? [], true);

if (!$show) {
    return;
}

echo $this->element('Feedback.trigger');
