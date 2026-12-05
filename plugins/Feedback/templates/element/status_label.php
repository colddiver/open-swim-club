<?php
/**
 * One status, as a coloured badge.
 *
 * Colour carries meaning rather than decorating: green is finished and visible to the reporter,
 * blue is being worked on, amber is waiting on somebody, grey is an answered "no".
 *
 * The words come from `status_text` so they cannot drift from the ones the select offers.
 *
 * @var \App\View\AppView $this
 * @var string $status
 */
$classes = [
    'new' => 'text-bg-warning',
    'triaged' => 'text-bg-info',
    'accepted' => 'text-bg-info',
    'in_progress' => 'text-bg-primary',
    'resolved' => 'text-bg-info',
    'released' => 'text-bg-success',
    'declined' => 'text-bg-secondary',
    'duplicate' => 'text-bg-secondary',
    'cannot_reproduce' => 'text-bg-secondary',
];
?>
<span class="badge fw-normal <?= h($classes[$status] ?? 'text-bg-secondary') ?>"><?=
    h(trim($this->element('Feedback.status_text', ['status' => $status])))
?></span>
