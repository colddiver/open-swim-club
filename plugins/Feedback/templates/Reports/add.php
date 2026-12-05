<?php
/**
 * One kind's form.
 *
 * Every field is a **question in plain language**, not a noun. "What did you expect to happen?"
 * gets an answer; "Expected behaviour" gets a shrug. This is the whole of the AI-readiness feature
 * — four specific questions produce four specific answers, where one Description box produces
 * "the page is broken".
 *
 * @var \App\View\AppView $this
 * @var \Feedback\Model\Entity\FeedbackReport $report
 * @var string $kind
 * @var array $context
 * @var bool $screenshots
 * @var array{bad: string, good: string, why: string} $examples
 * @var string|null $captureKey
 */
$labels = [
    'bug' => [
        'title' => __d('feedback', 'In one line, what is broken?'),
        'summary' => __d('feedback', 'What happened?'),
        'expected' => __d('feedback', 'What did you expect to happen instead?'),
        'steps' => __d('feedback', 'What did you do just before it happened?'),
    ],
    'translation' => [
        'title' => __d('feedback', 'In one line, what is wrong?'),
        'summary' => __d('feedback', 'What is wrong with the wording?'),
        'current_text' => __d('feedback', 'The wording exactly as it appears now'),
        'suggested_text' => __d('feedback', 'What should it say?'),
    ],
    'enhancement' => [
        'title' => __d('feedback', 'In one line, what could work better?'),
        'summary' => __d('feedback', 'What are you doing today, and what is slow or confusing about it?'),
        'benefit' => __d('feedback', 'What would better look like?'),
    ],
    'feature' => [
        'title' => __d('feedback', 'In one line, what is missing?'),
        'summary' => __d('feedback', 'What are you trying to achieve?'),
        'benefit' => __d('feedback', 'How do you manage without it today?'),
    ],
][$kind];

$hints = [
    'steps' => __d('feedback', 'Even "I pressed Save" helps. It is usually the last thing you did.'),
    'current_text' => __d('feedback', 'Copy and paste it if you can — an exact phrase can be searched for.'),
    'benefit' => __d('feedback', 'Who else does this, and how often?'),
];

$from = $context['page_url'] ?? null;
$pageTitle = $context['page_title'] ?? null;
?>
<?= $this->element('Feedback.breadcrumbs') ?>

<h1><?= h($this->get('title')) ?></h1>

<?= $this->element('Feedback.kind_guidance', ['examples' => $examples]) ?>

<?php
// The context travels in the query string, not the form, so it survives a validation-failure
// re-render without being something the reporter could edit.
//
// `about` has to be carried too: it is how an account of what somebody was doing finds its way
// back to the failure the application recorded, and dropping it on POST silently breaks that link
// while leaving everything else working.
$carry = array_filter([
    'from' => $from,
    'title' => $pageTitle,
    'about' => $this->getRequest()->getQuery('about'),
    // The key the page's console was stored under, so a re-render after a refusal still finds it.
    'capture' => $captureKey,
]);
?>
<?= $this->Form->create($report, ['url' => ['action' => 'add', $kind, '?' => $carry]]) ?>

<div class="row g-4">
    <div class="col-lg-8">
        <?= $this->Form->control('title', [
            'label' => $labels['title'],
            'maxlength' => 200,
            'required' => true,
        ]) ?>

        <?= $this->Form->control('summary', [
            'label' => $labels['summary'],
            'type' => 'textarea',
            'rows' => 5,
            'required' => true,
        ]) ?>
        <?php // A hint, never a validation error. A short report beats an abandoned one, and
              // blocking on a word count only teaches people to pad. ?>
        <p class="small text-muted mb-3" id="fb-length-hint" style="display:none;">
            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
            <?= __d('feedback', 'Reports this short usually need a follow-up question before anyone can act on them.') ?>
        </p>

        <?php foreach (\Feedback\Controller\ReportsController::KIND_FIELDS[$kind] as $field): ?>
            <?= $this->Form->control($field, [
                'label' => $labels[$field],
                'type' => 'textarea',
                'rows' => $field === 'current_text' || $field === 'suggested_text' ? 3 : 4,
            ]) ?>
            <?php if (isset($hints[$field])): ?>
                <p class="small text-muted mb-3"><?= h($hints[$field]) ?></p>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php if ($screenshots): ?>
            <?= $this->element('Feedback.screenshot_field') ?>
        <?php endif; ?>

        <?php /*
         * Every long-form field gets the editor. The short `title` deliberately does not — it is one
         * line, it is shown as text everywhere, and formatting it would only produce headings inside
         * a heading.
         */ ?>
        <?= $this->element('Feedback.markdown_editor', [
            'fields' => array_merge(['summary'], \Feedback\Controller\ReportsController::KIND_FIELDS[$kind]),
        ]) ?>
    </div>

    <div class="col-lg-4">
        <div class="card bg-body-tertiary">
            <div class="card-body">
                <h2 class="h6"><?= __d('feedback', 'What is attached automatically') ?></h2>

                <?php if ($from): ?>
                    <p class="small mb-2">
                        <?php if ($pageTitle): ?>
                            <strong><?= h($pageTitle) ?></strong><br>
                        <?php endif; ?>
                        <code class="text-break"><?= h($from) ?></code>
                    </p>

                    <?php // Asked, not assumed. A general suggestion tagged to whatever screen somebody
                          // happened to be on sends the developer to the wrong file — and that is a
                          // quarter of reports, not an edge case. ?>
                    <?= $this->Form->control('url_is_relevant', [
                        'type' => 'radio',
                        'label' => __d('feedback', 'Is your report about that page?'),
                        'options' => [
                            '1' => __d('feedback', 'Yes — it is about that page'),
                            '0' => __d('feedback', 'No — this is a general report'),
                        ],
                        'value' => $this->request->getData('url_is_relevant') === '0' ? '0' : '1',
                        'hiddenField' => false,
                    ]) ?>
                <?php else: ?>
                    <p class="small text-muted"><?= __d('feedback', 'No page — you opened this directly.') ?></p>
                <?php endif; ?>

                <ul class="small list-unstyled mb-0 text-muted">
                    <li><?= __d('feedback', 'Your name, so we can come back to you') ?></li>
                    <li><?= __d('feedback', 'The language you are reading in') ?></li>
                    <li><?= __d('feedback', 'Your browser and window size') ?></li>
                    <li><?= __d('feedback', 'Which version of the app you are on') ?></li>
                </ul>
                <p class="small text-muted mt-2 mb-0">
                    <?= __d('feedback', 'Nothing you typed into the page is captured.') ?>
                </p>

                <?php /*
                 * What the page's console and requests showed, offered rather than taken: shown only
                 * when the recorder handed something over, ticked by default, and readable in full
                 * before it is sent. Filled in by the script below.
                 *
                 * A plain checkbox rather than Form->control(): it is JS-driven, appears only when the
                 * script finds a snapshot, and is unlocked from FormProtection below.
                 */ ?>
                <?php if ($captureKey !== null): ?>
                    <div id="fb-browser-log" class="mt-3" hidden>
                        <div class="form-check mb-1">
                            <input type="checkbox" class="form-check-input" name="include_browser_log"
                                   id="fb-include-browser-log" value="1" checked>
                            <label class="form-check-label small" for="fb-include-browser-log">
                                <?= __d('feedback', 'What the page’s console and requests showed') ?>
                                (<span data-fb-log-count></span>)
                            </label>
                        </div>
                        <?php // Said, because the sentence above it is otherwise not quite true: a search
                              // box's request carries what was typed into it. ?>
                        <p class="small text-muted mb-1">
                            <?= __d('feedback', 'The addresses of slow requests can include what you searched for. Untick to leave all of it out.') ?>
                        </p>
                        <details class="small">
                            <summary><?= __d('feedback', 'See what will be sent') ?></summary>
                            <pre data-fb-log-preview class="mt-2" style="max-height:20em;overflow:auto;font-size:11px;white-space:pre-wrap;"></pre>
                        </details>
                        <input type="hidden" name="browser_log" id="fb-browser-log-data" value="">
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php
// Written by the script below, and FormProtection hashes a hidden field's *value* — a hidden field
// that JavaScript changes fails the check every time.
$this->Form->unlockField('viewport');
$this->Form->unlockField('browser_log');
$this->Form->unlockField('include_browser_log');
?>
<input type="hidden" name="viewport" id="fb-viewport" value="">

<div class="mt-4">
    <?= $this->Form->button(__d('feedback', 'Send report'), ['class' => 'btn btn-primary']) ?>
    <?= $this->Html->link(__d('feedback', 'Cancel'), ['action' => 'choose'], ['class' => 'btn btn-outline-secondary ms-2']) ?>
</div>

<?= $this->Form->end() ?>

<?php if ($captureKey !== null): ?>
    <?= $this->Html->script('Feedback.console-recorder') ?>
<?php endif; ?>
<script>
(function () {
    'use strict';

    // The snapshot the recorder stored when the reporter clicked through. Nothing found — another
    // browser, storage switched off, more than an hour gone — and the box simply stays hidden.
    var box = document.getElementById('fb-browser-log');
    var log = box && window.feedbackRecorder
        ? window.feedbackRecorder.take(<?= json_encode((string)$captureKey, JSON_HEX_TAG) ?>)
        : null;
    if (box && log && ((log.entries || []).length || (log.requests || []).length)) {
        var messages = (log.entries || []).length;
        var requests = (log.requests || []).length;
        box.querySelector('[data-fb-log-count]').textContent =
            <?= json_encode(__d('feedback', '{0} messages, {1} requests'), JSON_HEX_TAG) ?>
                .replace('{0}', messages).replace('{1}', requests);
        var s = function (ms) { return '+' + (ms / 1000).toFixed(1) + 's'; };
        var lines = (log.entries || []).map(function (e) {
            return s(e.t) + '  ' + e.kind + '  ' + e.message + (e.source ? '  (' + e.source + ')' : '');
        });
        (log.requests || []).forEach(function (r) {
            lines.push(r.state + '  ' + r.method + ' ' + r.url + '  ' + (r.status === null ? '—' : r.status)
                + '  ' + (r.duration / 1000).toFixed(1) + 's');
        });
        box.querySelector('[data-fb-log-preview]').textContent = lines.join('\n');
        document.getElementById('fb-browser-log-data').value = JSON.stringify(log);
        box.hidden = false;
    }

    var vp = document.getElementById('fb-viewport');
    if (vp) { vp.value = window.innerWidth + 'x' + window.innerHeight; }

    // The length hint appears only once there is something to be short, so an empty form does not
    // open by nagging.
    var summary = document.getElementById('summary');
    var hint = document.getElementById('fb-length-hint');
    if (summary && hint) {
        var update = function () {
            var n = summary.value.trim().length;
            hint.style.display = (n > 0 && n < 120) ? '' : 'none';
        };
        summary.addEventListener('input', update);
        summary.addEventListener('blur', update);
    }
})();
</script>
