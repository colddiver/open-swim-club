<?php
/**
 * The <body> data-* attributes that drive webroot/js/session-timeout.js (audit finding F11).
 *
 * Emitted only for a signed-in visitor, so the script stays inert for everyone else (it returns
 * early when the timeout attribute is absent). The strings are here, not in the JS, so they are
 * translated server-side like the rest of the interface; {0} in the message is where the live
 * countdown goes.
 *
 * @var \App\View\AppView $this
 */
$identity = $this->request->getAttribute('identity');
if (!$identity) {
    return;
}
$timeout = (int)(\Cake\Core\Configure::read('Session.timeout') ?: 60);
$attrs = [
    'data-session-timeout'        => (string)$timeout,
    'data-session-warn'           => '2',
    'data-session-keepalive'      => '/users/keepalive',
    'data-session-logout'         => '/logout?reason=idle',
    'data-session-signout'        => '/logout',
    'data-session-csrf'           => (string)$this->request->getAttribute('csrfToken'),
    'data-session-title'          => __('Still there?'),
    'data-session-message'        => __("You'll be signed out in {0} for inactivity."),
    'data-session-stay'           => __('Stay signed in'),
    'data-session-signout-label'  => __('Sign out now'),
];
$out = '';
foreach ($attrs as $k => $v) {
    $out .= ' ' . $k . '="' . h($v) . '"';
}
echo $out;
