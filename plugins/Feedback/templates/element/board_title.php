<?php
/**
 * A report's title as the public board shows it.
 *
 * A person's report shows their words, or triage's rewrite. One the application filed itself has a
 * title built for triage, in English, naming an exception class ("RuntimeException in
 * Meets::view"), and that went out to every member in whatever language they read. Until triage
 * gives it a public title, the board says what kind of fault it is, in the reader's language, and
 * where.
 *
 * @var \App\View\AppView $this
 * @var \Feedback\Model\Entity\FeedbackReport $report
 */
if (!$report->isAutomatic() || trim((string)$report->public_title) !== '') {
    echo h($report->display_title);

    return;
}

$where = trim((string)$report->page_route) !== '' ? (string)$report->page_route : __d('feedback', 'an unknown page');

echo h(match ((string)$report->auto_class) {
    'crash' => __d('feedback', 'An error on {0}', $where),
    'blocked_action' => __d('feedback', 'An action refused on {0}', $where),
    'broken_link' => __d('feedback', 'A broken link on {0}', $where),
    'long_list' => __d('feedback', 'A long list to scroll on {0}', $where),
    // Filed private; this is for the day triage publishes one without a public title.
    'payment' => __d('feedback', 'A payment problem'),
    default => $report->display_title,
});
