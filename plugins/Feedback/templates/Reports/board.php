<?php
/**
 * What everyone has reported.
 *
 * Titles and status, never names and never narrative. See ReportsController::board() for why.
 *
 * @var \App\View\AppView $this
 * @var iterable $reports
 * @var string|null $myId
 */
?>
<?= $this->element('Feedback.breadcrumbs') ?>

<h1><?= __d('feedback', 'What everyone has reported') ?></h1>

<p class="small text-muted">
    <?= __d(
        'feedback',
        'Everything reported here, with who reported it left out. Check this before reporting '
            . 'something — it may already be known, and you can see what is being done about it.',
    ) ?>
</p>

<?php if (!count($reports)): ?>
    <p class="text-muted"><?= __d('feedback', 'Nothing has been reported yet.') ?></p>
<?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle">
            <caption class="visually-hidden"><?= __d('feedback', 'Reports from everyone, open first') ?></caption>
            <thead>
                <tr>
                    <th scope="col"><?= __d('feedback', 'Reference') ?></th>
                    <th scope="col"><?= __d('feedback', 'What') ?></th>
                    <th scope="col"><?= __d('feedback', 'Kind') ?></th>
                    <th scope="col"><?= __d('feedback', 'Status') ?></th>
                    <th scope="col"><?= __d('feedback', 'Last update') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($reports as $report): ?>
                <?php $mine = $myId !== null && (string)$report->user_id === $myId; ?>
                <tr<?= $report->is_closed ? ' class="text-muted"' : '' ?>>
                    <th scope="row" class="fw-normal text-nowrap">
                        <?php // Only the reporter can open a report, so only they get a link. For
                              // everybody else the reference is just something to quote. ?>
                        <?= $mine
                            ? $this->Html->link($report->reference, ['action' => 'view', $report->id])
                            : h($report->reference) ?>
                    </th>
                    <td>
                        <?= $this->element('Feedback.board_title', ['report' => $report]) ?>
                        <?php if ($mine): ?>
                            <span class="badge fw-normal text-bg-info ms-1"><?= __d('feedback', 'Yours') ?></span>
                        <?php endif; ?>
                    </td>
                    <td><?= $this->element('Feedback.kind_label', [
                        'kind' => $report->kind,
                        'autoClass' => $report->auto_class,
                    ]) ?></td>
                    <td><?= $this->element('Feedback.status_label', ['status' => $report->status]) ?></td>
                    <td class="text-nowrap"><?= h($report->modified?->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::NONE]) ?? '') ?></td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>

    <?= $this->element('Feedback.paging') ?>
<?php endif; ?>

<p class="mt-4">
    <?= $this->Html->link(__d('feedback', 'Report something'), ['action' => 'choose']) ?>
    &middot;
    <?= $this->Html->link(__d('feedback', 'My reports'), ['action' => 'mine']) ?>
</p>
