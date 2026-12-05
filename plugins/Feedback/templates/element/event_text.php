<?php
/**
 * One entry of a report's history, as a sentence in the reader's language.
 *
 * Events store codes (`status` → `in_progress`, `publish` → `listed`), and both pages that list them
 * printed those codes: a French reporter read "Statut changé en in_progress". The wording lives
 * here once, for the reporter's page and the triage page alike.
 *
 * @var \App\View\AppView $this
 * @var \Feedback\Model\Entity\FeedbackReportEvent $event
 */
$value = (string)$event->to_value;
$priorities = [
    'low' => __d('feedback', 'Low'),
    'normal' => __d('feedback', 'Normal'),
    'high' => __d('feedback', 'High'),
    'critical' => __d('feedback', 'Critical'),
];

echo match ($event->event_type) {
    'status' => __d(
        'feedback',
        'Status changed to {0}',
        h(trim($this->element('Feedback.status_text', ['status' => $value]))),
    ),
    'note' => __d('feedback', 'Note'),
    'priority' => __d('feedback', 'Priority set to {0}', h($priorities[$value] ?? $value)),
    'publish' => match ($value) {
        'listed' => __d('feedback', 'Listed on the public board'),
        'withheld' => __d('feedback', 'Taken off the public board'),
        'retitled' => __d('feedback', 'Given a public title'),
        'original title' => __d('feedback', 'Public title removed'),
        default => h($value),
    },
    'resolution' => __d('feedback', 'Resolution updated'),
    'version' => __d('feedback', 'Included in version {0}', h($value)),
    'telegram_notified' => __d('feedback', 'Announced in the team chat'),
    default => h((string)$event->event_type),
};
