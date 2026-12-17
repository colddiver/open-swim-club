<?php
/**
 * One report in triage: everything known about it, and the controls to answer it.
 *
 * No `<h1>` here: this page wears the administration layout, which renders `$title` — the
 * reference and the title — as the page heading. See TriageController::beforeFilter().
 *
 * @var \App\View\AppView $this
 * @var \Feedback\Model\Entity\FeedbackReport $report
 * @var string $brief
 * @var array $msgidHits
 * @var string|null $reporter
 */
use Feedback\Model\Table\FeedbackReportsTable;

$narrative = array_filter([
    __d('feedback', 'What happened') => $report->summary,
    __d('feedback', 'Expected instead') => $report->expected,
    __d('feedback', 'What led to it') => $report->steps,
    __d('feedback', 'Wording now') => $report->current_text,
    __d('feedback', 'Should say') => $report->suggested_text,
    __d('feedback', 'Why it would help') => $report->benefit,
]);

$statusOptions = [];
foreach (FeedbackReportsTable::STATUSES as $s) {
    $statusOptions[$s] = trim($this->element('Feedback.status_text', ['status' => $s]));
}

$declineOptions = ['' => __d('feedback', '— reason —')];
foreach (FeedbackReportsTable::DECLINE_REASONS as $r) {
    $declineOptions[$r] = [
        'needs_detail' => __d('feedback', 'Not enough information to act on'),
        'already_exists' => __d('feedback', 'The app already does this'),
        'works_as_intended' => __d('feedback', 'Working as designed'),
        'out_of_scope' => __d('feedback', 'Not something this app should do'),
        'not_feasible' => __d('feedback', 'Cannot be done'),
        'superseded' => __d('feedback', 'Overtaken by other work'),
    ][$r];
}
?>
<?= $this->element('Feedback.breadcrumbs') ?>

<p>
    <?= $this->element('Feedback.kind_label', ['kind' => $report->kind, 'autoClass' => $report->auto_class]) ?>
    <?= $this->element('Feedback.status_label', ['status' => $report->status]) ?>
    <?php if ($report->priority): ?>
        <span class="badge fw-normal text-bg-info"><?= h($report->priority) ?></span>
    <?php endif; ?>
    <span class="small text-muted ms-2">
        <?= $reporter
            ? __d('feedback', 'Reported by {0}', h($reporter))
            : __d('feedback', 'Recorded automatically') ?>
        <?= $this->element('Feedback.roles', ['roles' => $report->reporter_roles]) ?>
        &middot; <?= h($report->created?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]) ?? '') ?>
        <?php if ($report->affected_users > 1): ?>
            &middot; <strong><?= __d('feedback', '{0} people affected', $report->affected_users) ?></strong>
        <?php endif; ?>
    </span>
</p>

<div class="row g-4">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-body">
                <?php foreach ($narrative as $label => $value): ?>
                    <h2 class="h5"><?= h($label) ?></h2>
                    <?php /*
                     * Rendered as Markdown, which is what the form now writes and what the agent brief
                     * already spoke. Author HTML is stripped by the converter, so nothing a reporter types
                     * becomes markup on this page — see Feedback\Service\Markdown.
                     */ ?>
                    <div class="fb-body"><?= \Feedback\Service\Markdown::toHtml($value) ?></div>
                <?php endforeach; ?>

                <?php if ($report->isAutomatic() && $report->exception_class): ?>
                    <h2 class="h5 mt-4"><?= __d('feedback', 'What the application recorded') ?></h2>
                    <?php if ($report->auto_class === 'broken_link' && $report->referer): ?>
                        <?php // Leading with the referer for a broken link, because that is where the fix
                              // goes: it names the template that built the bad link, which the URL that
                              // failed cannot. ?>
                        <div class="alert alert-info">
                            <?= __d('feedback', 'The bad link is on {0}, not on the page that failed.', [
                                '<code>' . h($report->referer) . '</code>',
                            ]) ?>
                        </div>
                    <?php endif; ?>
                    <p>
                        <code><?= h((string)$report->exception_class) ?></code>
                        <?php if ($report->http_status): ?>
                            <span class="badge text-bg-secondary"><?= (int)$report->http_status ?></span>
                        <?php endif; ?>
                        <br>
                        <?= h((string)$report->exception_message) ?>
                    </p>
                    <?php if ($report->exception_file): ?>
                        <p class="small"><code><?= h($report->exception_file) ?>:<?= (int)$report->exception_line ?></code></p>
                    <?php endif; ?>
                    <?php if ($report->stack_trace): ?>
                        <details class="mb-3">
                            <summary><?= __d('feedback', 'Stack trace') ?></summary>
                            <pre class="small mt-2" style="max-height:30em;overflow:auto;"><?= h($report->stack_trace) ?></pre>
                        </details>
                    <?php endif; ?>
                <?php endif; ?>

                <?php $occurrences = $report->feedback_report_occurrences ?? []; ?>
                <?php if ($occurrences): ?>
                    <h2 class="h5 mt-4"><?= __d('feedback', 'When it happened') ?></h2>
                    <ul class="small">
                        <?php foreach (array_slice($occurrences, 0, 5) as $occ): ?>
                            <li>
                                <?= h($occ->occurred_at?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]) ?? '') ?>
                                <?php if ($occ->page_url): ?>
                                    &mdash; <code><?= h($occ->page_url) ?></code>
                                <?php endif; ?>
                                <?= $this->element('Feedback.roles', ['roles' => $occ->user_roles]) ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                    <?php if (count($occurrences) > 5): ?>
                        <details>
                            <summary class="small"><?= __d('feedback', '{0} more', count($occurrences) - 5) ?></summary>
                            <ul class="small mt-2">
                                <?php foreach (array_slice($occurrences, 5) as $occ): ?>
                                    <li>
                                        <?= h($occ->occurred_at?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]) ?? '') ?>
                                        <?= $this->element('Feedback.roles', ['roles' => $occ->user_roles]) ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endif; ?>
                <?php endif; ?>

                <?php if ($msgidHits): ?>
                    <h2 class="h5 mt-4"><?= __d('feedback', 'Where this wording lives') ?></h2>
                    <p class="small text-muted">
                        <?= __d('feedback', 'Matched against the translation catalogues. Every candidate is listed — none is a guess.') ?>
                    </p>
                    <ul class="small">
                        <?php foreach ($msgidHits as $hit): ?>
                            <li>
                                <code><?= h($hit['msgid']) ?></code>
                                <span class="text-muted">
                                    — <?= h($hit['catalogue']) ?>.po (<?= h($hit['locale']) ?>,
                                    <?= h($hit['how']) ?>)
                                </span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php elseif ($report->kind === 'translation'): ?>
                    <h2 class="h5 mt-4"><?= __d('feedback', 'Where this wording lives') ?></h2>
                    <p class="small text-muted">
                        <?php // Not a failure — it is the answer. Status names, event types and place
                              // names are stored text, and knowing that is knowing where the fix goes. ?>
                        <?= __d(
                            'feedback',
                            'No match in the translation catalogues. The wording is most likely stored data '
                                . 'rather than interface text, so the fix is a record rather than a catalogue entry.',
                        ) ?>
                    </p>
                <?php endif; ?>

                <h2 class="h5 mt-4"><?= __d('feedback', 'For an agent') ?></h2>
                <p class="small text-muted">
                    <?= __d('feedback', 'This report as a brief that can be pasted straight into an AI coding agent.') ?>
                </p>
                <p>
                    <button type="button" class="btn btn-outline-secondary btn-sm" id="fb-copy-brief">
                        <i class="bi bi-clipboard me-1" aria-hidden="true"></i>
                        <?= __d('feedback', 'Copy as agent prompt') ?>
                    </button>
                    <?= $this->Html->link(
                        __d('feedback', 'Open as plain text'),
                        ['action' => 'view', $report->id, '?' => ['format' => 'md']],
                        ['class' => 'btn btn-link btn-sm', 'target' => '_blank', 'rel' => 'noopener'],
                    ) ?>
                    <span class="small text-muted ms-2" id="fb-copy-said" role="status"></span>
                </p>
                <details class="mb-3">
                    <summary class="small"><?= __d('feedback', 'Show the brief') ?></summary>
                    <pre id="fb-brief" class="small mt-2" style="max-height:26em;overflow:auto;white-space:pre-wrap;"><?= h($brief) ?></pre>
                </details>

                <h2 class="h5 mt-4"><?= __d('feedback', 'Trail') ?></h2>
                <?php $events = $report->feedback_report_events ?? []; ?>
                <?php if (!$events): ?>
                    <p class="text-muted"><?= __d('feedback', 'Nothing yet.') ?></p>
                <?php else: ?>
                    <ul class="list-unstyled">
                        <?php foreach ($events as $event): ?>
                            <li class="mb-2">
                                <span class="small text-muted">
                                    <?= h($event->created?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]) ?? '') ?>
                                </span>
                                &mdash; <?= $this->element('Feedback.event_text', ['event' => $event]) ?>
                                <?php if (!$event->is_visible_to_reporter): ?>
                                    <span class="badge text-bg-secondary"><?= __d('feedback', 'internal') ?></span>
                                <?php endif; ?>
                                <?php if ($event->note): ?>
                                    <div style="white-space:pre-wrap;"><?= h($event->note) ?></div>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>

                <?= $this->element('Feedback.screenshots', ['report' => $report]) ?>
                <?= $this->element('Feedback.browser_log', ['report' => $report]) ?>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><span><?= __d('feedback', 'Answer this report') ?></span></div>
            <div class="card-body">
                <?= $this->Form->create(null, ['url' => ['action' => 'answer', $report->id]]) ?>

                <?= $this->Form->control('status', [
                    'label' => __d('feedback', 'Status'),
                    'options' => $statusOptions,
                    'value' => $report->status,
                ]) ?>

                <?= $this->Form->control('decline_reason', [
                    'label' => __d('feedback', 'If declining, why'),
                    'options' => $declineOptions,
                    'value' => $report->decline_reason,
                ]) ?>

                <?php // The follow-up that stops "working as designed" being the end of it. If a
                      // competent person used the app wrong, the interface invited them to — so the
                      // decline offers to become a wording or documentation change instead. ?>
                <div class="alert alert-info small" id="fb-wai-prompt" style="display:none;">
                    <?= __d(
                        'feedback',
                        'Working as designed is rarely the whole story. If somebody competent used it '
                            . 'this way, something invited them to — is there a wording, layout or '
                            . 'documentation change worth raising?',
                    ) ?>
                </div>

                <?= $this->Form->control('priority', [
                    'label' => __d('feedback', 'Priority'),
                    'options' => [
                        '' => __d('feedback', '— not set —'),
                        'low' => __d('feedback', 'Low'),
                        'normal' => __d('feedback', 'Normal'),
                        'high' => __d('feedback', 'High'),
                        'critical' => __d('feedback', 'Critical'),
                    ],
                    'value' => $report->priority,
                ]) ?>

                <?= $this->Form->control('note', [
                    'label' => __d('feedback', 'Note'),
                    'type' => 'textarea',
                    'rows' => 4,
                ]) ?>
                <p class="small text-muted">
                    <?= __d('feedback', 'Required when declining, marking a duplicate, or saying it could not be reproduced.') ?>
                </p>

                <?= $this->Form->control('internal', [
                    'type' => 'checkbox',
                    'label' => __d('feedback', 'Internal note — do not show this to the reporter'),
                    'hiddenField' => false,
                ]) ?>

                <hr>

                <?= $this->Form->control('public_title', [
                    'label' => __d('feedback', 'Title on the shared list'),
                    'value' => $report->public_title,
                    'placeholder' => $report->title,
                ]) ?>
                <p class="small text-muted">
                    <?= __d('feedback', 'Leave empty to use what the reporter wrote. Their original is always kept.') ?>
                </p>

                <?php // `hiddenField` off on both: the action reads these as "present or absent",
                      // and CakePHP's companion hidden field would post a 0 that is never absent. ?>
                <?= $this->Form->control('is_public', [
                    'type' => 'checkbox',
                    'label' => __d('feedback', 'List this on the shared board'),
                    'checked' => (bool)$report->is_public,
                    'hiddenField' => false,
                ]) ?>

                <?= $this->Form->button(__d('feedback', 'Save'), ['class' => 'btn btn-primary w-100 mt-3']) ?>
                <?= $this->Form->end() ?>
            </div>
        </div>

        <div class="card bg-body-tertiary mt-3">
            <div class="card-body">
                <h2 class="h6"><?= __d('feedback', 'Where') ?></h2>
                <?php if ($report->page_url): ?>
                    <p class="small mb-2">
                        <?php if ($report->page_title): ?><strong><?= h($report->page_title) ?></strong><br><?php endif; ?>
                        <?php if (\Feedback\Service\PageContext::isLocalPath($report->page_url)): ?>
                            <?= $this->Html->link($report->page_url, $report->page_url, ['class' => 'small text-break']) ?>
                        <?php else: ?>
                            <code class="small text-break"><?= h($report->page_url) ?></code>
                        <?php endif; ?>
                    </p>
                    <?php if (!$report->url_is_relevant): ?>
                        <p class="small text-muted"><?= __d('feedback', 'The reporter said this is not about that page.') ?></p>
                    <?php endif; ?>
                <?php endif; ?>
                <dl class="small mb-0">
                    <?php if ($report->page_route): ?>
                        <dt><?= __d('feedback', 'Route') ?></dt><dd><code><?= h($report->page_route) ?></code></dd>
                    <?php endif; ?>
                    <dt><?= __d('feedback', 'Language') ?></dt><dd><?= h(strtoupper((string)$report->locale)) ?></dd>
                    <?php if ($report->app_version): ?>
                        <dt><?= __d('feedback', 'Version') ?></dt><dd><code><?= h($report->app_version) ?></code></dd>
                    <?php endif; ?>
                    <?php if ($report->viewport): ?>
                        <dt><?= __d('feedback', 'Window') ?></dt><dd><?= h($report->viewport) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
</div>

<p class="mt-3"><?= $this->Html->link(__d('feedback', 'Back to the queue'), ['action' => 'index']) ?></p>

<script>
(function () {
    'use strict';

    var reason = document.getElementById('decline-reason');
    var prompt = document.getElementById('fb-wai-prompt');
    if (!reason || !prompt) { return; }

    var update = function () {
        prompt.style.display = reason.value === 'works_as_intended' ? '' : 'none';
    };
    reason.addEventListener('change', update);
    update();
})();
</script>

<script>
(function () {
    'use strict';

    var button = document.getElementById('fb-copy-brief');
    var brief = document.getElementById('fb-brief');
    var said = document.getElementById('fb-copy-said');
    if (!button || !brief) { return; }

    button.addEventListener('click', function () {
        var text = brief.textContent;

        var done = function (ok) {
            // Says which happened rather than assuming success: the clipboard API is refused
            // outright in some configurations, and a button that always claims to have worked is
            // worse than one that admits it did not.
            said.textContent = ok
                ? <?= json_encode(__d('feedback', 'Copied.')) ?>
                : <?= json_encode(__d('feedback', 'Could not copy — select the text below instead.')) ?>;
            if (!ok) {
                var d = document.querySelector('#fb-brief').closest('details');
                if (d) { d.open = true; }
            }
        };

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(text).then(function () { done(true); }, function () { done(false); });
        } else {
            done(false);
        }
    });
})();
</script>
