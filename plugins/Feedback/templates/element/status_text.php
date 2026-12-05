<?php
/**
 * One status, as plain words.
 *
 * Separate from `status_label` so the wording lives in exactly one place: the label element wraps
 * this in its coloured span, and a `<select>` — which cannot contain markup — uses it directly.
 * Two copies of these nine phrases would drift, and the one that drifted would be the select.
 *
 * @var \App\View\AppView $this
 * @var string $status
 */
echo [
    'new' => __d('feedback', 'New'),
    'triaged' => __d('feedback', 'Triaged'),
    'accepted' => __d('feedback', 'Accepted'),
    'in_progress' => __d('feedback', 'In progress'),
    // Done, but the reporter cannot see it yet — which is why it is not simply "Fixed".
    'resolved' => __d('feedback', 'Fixed, not yet released'),
    'released' => __d('feedback', 'Released'),
    'declined' => __d('feedback', 'Declined'),
    'duplicate' => __d('feedback', 'Duplicate'),
    'cannot_reproduce' => __d('feedback', 'Could not reproduce'),
][$status] ?? $status;
