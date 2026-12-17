<?php
/**
 * The triage queue.
 *
 * Sorted new-first, then by how many people it affected — **not** by arrival time. A queue sorted
 * newest-first trains people to work the top of it, and the thing forty people hit this morning is
 * not usually the thing filed most recently.
 *
 * No `<h1>` here: this page wears the administration layout, which renders `$title` as the page
 * heading. See TriageController::beforeFilter().
 *
 * @var \App\View\AppView $this
 * @var iterable $reports
 * @var array $filters
 * @var array{new: int, open: int, crashes: int} $counts
 */
$quick = function (string $label, array $params, int $count = 0) {
    $active = true;
    foreach ($params as $key => $value) {
        if ((string)$this->getRequest()->getQuery($key, '') !== (string)$value) {
            $active = false;
            break;
        }
    }

    return $this->Html->link(
        h($label) . ($count ? ' <span class="badge text-bg-light border ms-1">' . $count . '</span>' : ''),
        ['action' => 'index', '?' => array_filter($params)],
        ['escapeTitle' => false, 'class' => 'btn btn-sm ' . ($active ? 'btn-primary' : 'btn-outline-secondary')],
    );
};
?>
<?= $this->element('Feedback.breadcrumbs') ?>

<div class="d-flex flex-wrap gap-2 mb-3">
    <?= $quick(__d('feedback', 'Needs triage'), ['status' => 'new'], $counts['new']) ?>
    <?= $quick(__d('feedback', 'Open'), [], $counts['open']) ?>
    <?php // The set a deploy closes out, so releasing a version starts with one press. ?>
    <?= $quick(__d('feedback', 'Awaiting release'), ['status' => 'resolved'], $counts['resolved'] ?? 0) ?>
    <?= $quick(__d('feedback', 'Crashes'), ['auto_class' => 'crash'], $counts['crashes']) ?>
    <?= $quick(__d('feedback', 'Broken links'), ['auto_class' => 'broken_link']) ?>
    <?= $quick(__d('feedback', 'Long lists'), ['auto_class' => 'long_list']) ?>
    <?= $quick(__d('feedback', 'Payments'), ['auto_class' => 'payment']) ?>
    <?= $quick(__d('feedback', 'Everything'), ['show' => 'all']) ?>
    <?= $this->Html->link(
        __d('feedback', 'API tokens'),
        ['controller' => 'ApiTokens', 'action' => 'index'],
        ['class' => 'btn btn-sm btn-link ms-auto'],
    ) ?>
</div>

<?= $this->Form->create(null, ['type' => 'get', 'class' => 'row g-2 align-items-end mb-3']) ?>
    <div class="col-sm-5">
        <?= $this->Form->control('q', [
            'label' => __d('feedback', 'Search'),
            'value' => $filters['q'],
            'placeholder' => __d('feedback', 'Reference, words, or a page…'),
        ]) ?>
    </div>
    <div class="col-sm-3">
        <?= $this->Form->control('kind', [
            'label' => __d('feedback', 'Kind'),
            'options' => [
                '' => __d('feedback', 'Any kind'),
                'bug' => __d('feedback', 'Broken'),
                'translation' => __d('feedback', 'Wording'),
                'enhancement' => __d('feedback', 'Could be better'),
                'feature' => __d('feedback', 'Missing'),
            ],
            'value' => $filters['kind'],
        ]) ?>
    </div>
    <div class="col-sm-4 mb-3">
        <?= $this->Form->button(__d('feedback', 'Search'), ['class' => 'btn btn-outline-secondary']) ?>
        <?= $this->Html->link(__d('feedback', 'Clear'), ['action' => 'index'], ['class' => 'btn btn-link']) ?>
    </div>
<?= $this->Form->end() ?>

<?php if (!count($reports)): ?>
    <p class="text-muted"><?= __d('feedback', 'Nothing here.') ?></p>
<?php else: ?>
    <?php
    /*
     * The table is a form, so a deploy can close out everything it shipped in one press.
     *
     * Releasing is the one status change that belongs to a set rather than to a report: a version
     * goes out and everything fixed in it is released at the same moment. The rest are judgements
     * made while reading one report, and they stay on the report's own screen.
     *
     * Outside the filter form above, which is a GET and would swallow this one.
     */
    ?>
    <?= $this->Form->create(null, ['url' => ['action' => 'release'], 'id' => 'release-form']) ?>
    <?= $this->Form->hidden('q', ['value' => $filters['q']]) ?>
    <?= $this->Form->hidden('kind', ['value' => $filters['kind']]) ?>
    <?= $this->Form->hidden('status', ['value' => $filters['status']]) ?>
    <?= $this->Form->hidden('auto_class', ['value' => $filters['auto_class']]) ?>
    <?= $this->Form->hidden('priority', ['value' => $filters['priority']]) ?>
    <?= $this->Form->hidden('show', ['value' => $this->request->getQuery('show', '')]) ?>
    <div class="card">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0">
                    <caption class="visually-hidden"><?= __d('feedback', 'Reports awaiting triage') ?></caption>
                    <thead>
                        <tr>
                            <th scope="col" style="width:2.5rem;">
                                <input type="checkbox" class="form-check-input" id="tick-all"
                                       aria-label="<?= h(__d('feedback', 'Tick every report shown')) ?>">
                            </th>
                            <th scope="col"><?= __d('feedback', 'Reference') ?></th>
                            <th scope="col"><?= __d('feedback', 'What') ?></th>
                            <th scope="col"><?= __d('feedback', 'Kind') ?></th>
                            <th scope="col"><?= __d('feedback', 'Status') ?></th>
                            <th scope="col" class="text-end"><?= __d('feedback', 'People') ?></th>
                            <th scope="col"><?= __d('feedback', 'Where') ?></th>
                            <th scope="col"><?= __d('feedback', 'Filed') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($reports as $report): ?>
                        <tr>
                            <td>
                                <?php // Already-released rows are not offered: ticking one would do
                                      // nothing, and a tick that does nothing is a lie. ?>
                                <?php if ($report->status !== 'released'): ?>
                                    <input type="checkbox" class="form-check-input report-tick" name="ids[]"
                                           value="<?= (int)$report->id ?>" id="report-<?= (int)$report->id ?>"
                                           aria-label="<?= h(__d('feedback', 'Include {0}', $report->reference)) ?>">
                                <?php endif; ?>
                            </td>
                            <th scope="row" class="fw-normal text-nowrap">
                                <?= $this->Html->link($report->reference, ['action' => 'view', $report->id]) ?>
                            </th>
                            <td>
                                <?= $this->Html->link($report->display_title, ['action' => 'view', $report->id]) ?>
                                <?php if (!$report->is_public): ?>
                                    <i class="bi bi-eye-slash text-muted ms-1" aria-hidden="true"
                                       title="<?= h(__d('feedback', 'Withheld from the shared list')) ?>"></i>
                                <?php endif; ?>
                            </td>
                            <td><?= $this->element('Feedback.kind_label', [
                                'kind' => $report->kind,
                                'autoClass' => $report->auto_class,
                            ]) ?></td>
                            <td><?= $this->element('Feedback.status_label', ['status' => $report->status]) ?></td>
                            <td class="text-end">
                                <?php // The number that should drive priority, so it is a column rather than
                                      // something you find by opening the report. ?>
                                <?= $report->affected_users > 1
                                    ? '<strong>' . (int)$report->affected_users . '</strong>'
                                    : '<span class="text-muted">1</span>' ?>
                            </td>
                            <td class="small">
                                <?php if ($report->page_route): ?>
                                    <code><?= h($report->page_route) ?></code>
                                <?php elseif ($report->page_url): ?>
                                    <span class="text-muted"><?= h($report->page_url) ?></span>
                                <?php else: ?>
                                    <span class="text-muted">&mdash;</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-nowrap"><?= h($report->created?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE]) ?? '') ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <div class="card-footer bg-white">
            <div class="row g-2 align-items-end">
                <div class="col-sm-6">
                    <label class="form-label small mb-1" for="release-note">
                        <?= __d('feedback', 'A line for everybody in this batch (optional)') ?>
                    </label>
                    <?= $this->Form->text('note', [
                        'class' => 'form-control form-control-sm',
                        'id' => 'release-note',
                        'placeholder' => __d('feedback', 'for example: went out in 1.6.4'),
                    ]) ?>
                </div>
                <div class="col-sm-6 d-flex flex-wrap gap-2 align-items-center">
                    <?= $this->Form->button(
                        '<i class="bi bi-box-seam me-1" aria-hidden="true"></i>'
                            . __d('feedback', 'Mark the ticked reports released'),
                        ['class' => 'btn btn-sm btn-primary', 'escapeTitle' => false, 'id' => 'release-btn', 'disabled' => true],
                    ) ?>
                    <span class="small text-muted" id="release-count"></span>
                    <div class="form-check ms-auto">
                        <?= $this->Form->checkbox('internal', ['class' => 'form-check-input', 'id' => 'release-internal', 'hiddenField' => false]) ?>
                        <label class="form-check-label small" for="release-internal">
                            <?= __d('feedback', 'Keep the note to ourselves') ?>
                        </label>
                    </div>
                </div>
            </div>
            <p class="form-text mb-0">
                <?= __d('feedback', 'Each one is recorded and answered separately, exactly as if it had been released on its own.') ?>
            </p>
        </div>
    </div>
    <?= $this->Form->end() ?>

    <script>
    (function () {
        'use strict';
        var ticks = Array.prototype.slice.call(document.querySelectorAll('.report-tick'));
        var all   = document.getElementById('tick-all');
        var btn   = document.getElementById('release-btn');
        var count = document.getElementById('release-count');
        if (!btn) { return; }

        // Whole sentences with a placeholder, never fragments joined in English order.
        var ONE  = <?= json_encode(__d('feedback', 'One ticked.')) ?>;
        var MANY = <?= json_encode(__d('feedback', '{0} ticked.')) ?>;

        function refresh() {
            var n = ticks.filter(function (t) { return t.checked; }).length;
            btn.disabled = (n === 0);
            count.textContent = n === 0 ? '' : (n === 1 ? ONE : MANY.replace('{0}', String(n)));
            if (all) {
                all.checked = (n > 0 && n === ticks.length);
                all.indeterminate = (n > 0 && n < ticks.length);
            }
        }

        ticks.forEach(function (t) { t.addEventListener('change', refresh); });
        if (all) {
            all.addEventListener('change', function () {
                ticks.forEach(function (t) { t.checked = all.checked; });
                refresh();
            });
        }
        refresh();
    })();
    </script>

    <div class="mt-3"><?= $this->element('Feedback.paging') ?></div>
<?php endif; ?>
