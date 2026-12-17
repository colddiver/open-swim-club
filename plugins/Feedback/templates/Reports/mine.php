<?php
/**
 * Everything one person has filed.
 *
 * Status is the column that matters here, not the date — the question people bring to this page is
 * "did anything happen about the thing I reported", and the answer to that is what decides whether
 * they report the next one.
 *
 * @var \App\View\AppView $this
 * @var iterable $reports
 */
?>
<?= $this->element('Feedback.breadcrumbs') ?>

<h1><?= __d('feedback', 'My reports') ?></h1>

<?php if (!count($reports)): ?>
    <p class="text-muted"><?= __d('feedback', 'You have not reported anything yet.') ?></p>
    <p><?= $this->Html->link(__d('feedback', 'Report a problem or suggest an improvement'), ['action' => 'choose']) ?></p>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
            <caption class="visually-hidden"><?= __d('feedback', 'Reports you have filed') ?></caption>
            <thead>
                <tr>
                    <th scope="col"><?= __d('feedback', 'Reference') ?></th>
                    <th scope="col"><?= __d('feedback', 'What') ?></th>
                    <th scope="col"><?= __d('feedback', 'Kind') ?></th>
                    <th scope="col"><?= __d('feedback', 'Status') ?></th>
                    <th scope="col"><?= __d('feedback', 'Filed') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($reports as $report): ?>
                <tr>
                    <th scope="row" class="fw-normal text-nowrap">
                        <?= $this->Html->link($report->reference, ['action' => 'view', $report->id]) ?>
                    </th>
                    <td><?= $this->Html->link($report->display_title, ['action' => 'view', $report->id]) ?></td>
                    <td><?= $this->element('Feedback.kind_label', [
                        'kind' => $report->kind,
                        'autoClass' => $report->auto_class,
                    ]) ?></td>
                    <td><?= $this->element('Feedback.status_label', ['status' => $report->status]) ?></td>
                    <td class="text-nowrap"><?= h($report->created?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE]) ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?= $this->element('Feedback.paging') ?>
<?php endif; ?>

<p class="mt-4">
    <?= $this->Html->link(__d('feedback', 'Report something else'), ['action' => 'choose']) ?>
    &middot;
    <?= $this->Html->link(__d('feedback', 'What everyone has reported'), ['action' => 'board']) ?>
</p>
