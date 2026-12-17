<?php
/**
 * One report, in full.
 *
 * Only the reporter and triagers reach this page — the board shows titles and status and no
 * narrative. So everything the reporter wrote is here, plus whatever has been done about it.
 *
 * When it has just been filed the page opens with what happens next. That is the thank-you page:
 * a real URL with the reference on it, which somebody can bookmark or paste into an email, rather
 * than a flash message on the way somewhere else.
 *
 * @var \App\View\AppView $this
 * @var \Feedback\Model\Entity\FeedbackReport $report
 * @var array $events
 * @var bool $justFiled
 * @var bool $canTriage
 */
$rows = array_filter([
    __d('feedback', 'What happened') => $report->summary,
    __d('feedback', 'Expected instead') => $report->expected,
    __d('feedback', 'What led to it') => $report->steps,
    __d('feedback', 'Wording now') => $report->current_text,
    __d('feedback', 'Should say') => $report->suggested_text,
    __d('feedback', 'Why it would help') => $report->benefit,
]);
?>
<?= $this->element('Feedback.breadcrumbs') ?>

<?php if ($justFiled): ?>
    <div class="alert alert-success">
        <h2 class="h5"><?= __d('feedback', 'Thank you — your report is filed as {0}.', $report->reference) ?></h2>
        <p class="mb-0">
            <?= __d(
                'feedback',
                'Somebody will read it and decide what happens next. You can come back to this page '
                    . 'at any time to see where it has got to, and you will see any reply here.',
            ) ?>
        </p>
    </div>
<?php endif; ?>

<h1>
    <span class="text-muted"><?= h($report->reference) ?></span>
    <?= h($report->display_title) ?>
</h1>

<p>
    <?= $this->element('Feedback.kind_label', ['kind' => $report->kind, 'autoClass' => $report->auto_class]) ?>
    <?= $this->element('Feedback.status_label', ['status' => $report->status]) ?>
    <?php if ($report->occurrence_count > 1): ?>
        <span class="badge fw-normal text-bg-warning">
            <?= __dn('feedback', 'Seen {0} time', 'Seen {0} times', $report->occurrence_count, $report->occurrence_count) ?>
        </span>
    <?php endif; ?>
    <span class="small text-muted ms-2">
        <?= __d('feedback', 'Filed {0}', $report->created?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE]) ?? '') ?>
    </span>
</p>

<?php if ($report->public_title !== null && trim((string)$report->public_title) !== ''): ?>
    <?php // Shown to the reporter, not hidden from them: their own words are still on record, and
          // discovering the retitle from the board would be worse than being told here. ?>
    <p class="small text-muted">
        <?= __d('feedback', 'You wrote: “{0}”. It is listed publicly under the title above.', h($report->title)) ?>
    </p>
<?php endif; ?>

<div class="row g-4">
    <div class="col-lg-8">
        <?php foreach ($rows as $label => $value): ?>
            <h2 class="h5"><?= h($label) ?></h2>
            <?php /*
             * Rendered as Markdown, which is what the form now writes and what the agent brief
             * already spoke. Author HTML is stripped by the converter, so nothing a reporter types
             * becomes markup on this page — see Feedback\Service\Markdown.
             */ ?>
            <div class="fb-body"><?= \Feedback\Service\Markdown::toHtml($value) ?></div>
        <?php endforeach; ?>

        <?= $this->element('Feedback.screenshots', ['report' => $report]) ?>
        <?= $this->element('Feedback.browser_log', ['report' => $report]) ?>

        <?php if ($report->isAutomatic() && $report->exception_class && $canTriage): ?>
            <h2 class="h5 mt-4"><?= __d('feedback', 'What the application recorded') ?></h2>
            <p>
                <code><?= h((string)$report->exception_class) ?></code><br>
                <?= h((string)$report->exception_message) ?>
            </p>
            <?php if ($report->exception_file): ?>
                <p class="small text-muted">
                    <code><?= h($report->exception_file) ?>:<?= (int)$report->exception_line ?></code>
                </p>
            <?php endif; ?>
            <?php if ($report->stack_trace): ?>
                <details class="mb-3">
                    <summary><?= __d('feedback', 'Stack trace') ?></summary>
                    <pre class="small mt-2" style="max-height:26em;overflow:auto;"><?= h($report->stack_trace) ?></pre>
                </details>
            <?php endif; ?>
        <?php endif; ?>

        <h2 class="h5 mt-4"><?= __d('feedback', 'What has happened since') ?></h2>
        <?php if (!$events): ?>
            <p class="text-muted"><?= __d('feedback', 'Nothing yet. It is waiting to be looked at.') ?></p>
        <?php else: ?>
            <ul class="list-unstyled">
                <?php foreach ($events as $event): ?>
                    <li class="mb-2">
                        <span class="small text-muted">
                            <?= h($event->created?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]) ?? '') ?>
                        </span>
                        &mdash; <?= $this->element('Feedback.event_text', ['event' => $event]) ?>
                        <?php if ($event->note): ?>
                            <div style="white-space:pre-wrap;"><?= h($event->note) ?></div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </div>

    <div class="col-lg-4">
        <div class="card bg-body-tertiary">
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
                        <p class="small text-muted">
                            <?= __d('feedback', 'Marked as a general report, not about this page.') ?>
                        </p>
                    <?php endif; ?>
                <?php else: ?>
                    <p class="small text-muted"><?= __d('feedback', 'No page recorded.') ?></p>
                <?php endif; ?>

                <dl class="small mb-0">
                    <?php if ($report->page_route): ?>
                        <dt><?= __d('feedback', 'Route') ?></dt>
                        <dd><code><?= h($report->page_route) ?></code></dd>
                    <?php endif; ?>
                    <dt><?= __d('feedback', 'Language') ?></dt>
                    <dd><?= h(strtoupper((string)$report->locale)) ?></dd>
                    <?php if ($report->app_version): ?>
                        <dt><?= __d('feedback', 'Version') ?></dt>
                        <dd><code><?= h($report->app_version) ?></code></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>

        <?php if ($canTriage): ?>
            <p class="mt-3">
                <?= $this->Html->link(
                    __d('feedback', 'Open in triage'),
                    ['controller' => 'Triage', 'action' => 'view', $report->id],
                    ['class' => 'btn btn-outline-secondary w-100'],
                ) ?>
            </p>
        <?php endif; ?>
    </div>
</div>

<p class="mt-4">
    <?= $this->Html->link(__d('feedback', 'My reports'), ['action' => 'mine']) ?>
    &middot;
    <?= $this->Html->link(__d('feedback', 'Report something else'), ['action' => 'choose']) ?>
</p>
