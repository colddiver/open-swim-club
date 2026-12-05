<?php
/**
 * "Back" that returns where you came from.
 *
 * The season manager links out to the ordinary admin edit screens -- a practice,
 * an event, an expense, a membership -- and those screens belonged to their own
 * index long before the season manager existed, so Back landed you in a list of
 * every practice in the club's history rather than the season you were working
 * on. Anything linking in can say where Back should go by appending
 * ?redirect=<local path>; anything that does not keeps the old destination.
 *
 * Local paths only: this value arrives in the query string, so it must not be
 * able to point at another site.
 *
 * @var \App\View\AppView $this
 * @var string $default  Where to go when no redirect was supplied.
 * @var string|null $label
 * @var string|null $class
 */
$redirect = (string)$this->getRequest()->getQuery('redirect');
$isLocal  = $redirect !== ''
    && str_starts_with($redirect, '/')
    && !str_starts_with($redirect, '//');

echo $this->Html->link(
    '<i class="bi bi-arrow-left"></i> ' . ($label ?? __('Back')),
    $isLocal ? $redirect : $default,
    ['class' => $class ?? 'btn btn-outline-secondary btn-sm', 'escape' => false]
);
