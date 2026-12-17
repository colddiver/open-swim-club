<?php
/**
 * A season's, a meet's or the store's books, laid out the same way.
 *
 * Revenues first, then expenses, then what is left -- the order a treasurer
 * reads, and the one every screen here now uses, whatever it is reporting on.
 * Lines come from the Finance helper: recorded ones carry edit and delete,
 * computed ones carry neither, because they are the sum of something the club
 * already knows and cannot be typed over here.
 *
 * @var \App\View\AppView $this
 * @var list<array<string, mixed>> $revenues
 * @var list<array<string, mixed>> $expenses
 * @var float|null $revenueTotal   Overrides the sum of the lines when the total
 *                                 is known independently.
 * @var float|null $expenseTotal
 * @var string|null $addRevenueUrl
 * @var string|null $addExpenseUrl
 * @var bool $locked
 * @var string|null $revenueNote
 * @var string|null $expenseNote
 * @var list<array<string, mixed>>|null $projections Costs the club can see coming
 *      but has not been invoiced for. Kept out of the totals above: a projection
 *      is not a number anyone has agreed to.
 * @var string|null $projectionNote
 * @var string|null $netLabel
 */
$revenues      = $revenues ?? [];
$expenses      = $expenses ?? [];
$revenueTotal  = $revenueTotal ?? $this->Finance->total($revenues);
$expenseTotal  = $expenseTotal ?? $this->Finance->total($expenses);
$net           = round($revenueTotal - $expenseTotal, 2);
$locked          = (bool)($locked ?? false);
$netLabel        = $netLabel ?? __('Net');
$projections     = $projections ?? [];
$projectionTotal = $this->Finance->total($projections);

$sections = [
    [
        'title'  => __('Revenues'),
        'total_label' => __('Total revenues'),
        'icon'   => 'bi-arrow-down-circle',
        'lines'  => $revenues,
        'total'  => $revenueTotal,
        'tone'   => 'success',
        'addUrl' => $addRevenueUrl ?? null,
        'addTitle' => __('Add Revenue'),
        'note'   => $revenueNote ?? null,
        'empty'  => __('Nothing recorded yet.'),
    ],
    [
        'title'  => __('Expenses'),
        'total_label' => __('Total expenses'),
        'icon'   => 'bi-arrow-up-circle',
        'lines'  => $expenses,
        'total'  => $expenseTotal,
        'tone'   => 'danger',
        'addUrl' => $addExpenseUrl ?? null,
        'addTitle' => __('Add Expense'),
        'note'   => $expenseNote ?? null,
        'empty'  => __('Nothing recorded yet.'),
    ],
];

if ($projections) {
    $sections[] = [
        'title'  => __('Still to come'),
        'total_label' => __('Total projected'),
        'icon'   => 'bi-hourglass-split',
        'lines'  => $projections,
        'total'  => $projectionTotal,
        'tone'   => 'secondary',
        'addUrl' => null,
        'addTitle' => null,
        'note'   => $projectionNote ?? null,
        'empty'  => __('Nothing outstanding.'),
    ];
}
?>
<?php foreach ($sections as $section): ?>
<div class="card mb-4">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold">
            <i class="bi <?= h($section['icon']) ?> me-1 text-<?= h($section['tone']) ?>" aria-hidden="true"></i>
            <?= $section['title'] ?>
        </span>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <span class="fw-bold text-<?= h($section['tone']) ?>">
                <?= $this->Finance->money($section['total']) ?>
            </span>
            <?php if ($section['addUrl'] && !$locked): ?>
            <?= $this->Html->link(
                '<i class="bi bi-plus-lg"></i>',
                $section['addUrl'],
                ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false, 'title' => $section['addTitle']]
            ) ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th style="width:7rem"><?= __('Date') ?></th>
                    <th style="width:11rem"><?= __('Type') ?></th>
                    <th><?= __('Description') ?></th>
                    <th class="text-end" style="width:8rem"><?= __('Amount') ?></th>
                    <th style="width:5rem"></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($section['lines'])): ?>
                <tr><td colspan="5" class="text-muted text-center py-3"><?= $section['empty'] ?></td></tr>
                <?php endif; ?>
                <?php foreach ($section['lines'] as $line): ?>
                <tr class="<?= !empty($line['tone']) ? 'table-' . h($line['tone']) . '-subtle' : '' ?>">
                    <td class="small text-nowrap <?= empty($line['date']) ? 'text-muted' : '' ?>">
                        <?php
                        // A date column hands over a Cake\I18n\Date, which is a
                        // ChronosDate rather than a DateTimeInterface; both know
                        // how to format themselves for the reader's locale.
                        $lineDate = $line['date'] ?? null;
                        echo is_object($lineDate) && method_exists($lineDate, 'i18nFormat')
                            ? h($lineDate->i18nFormat(\IntlDateFormatter::MEDIUM))
                            : h((string)($lineDate ?? '—'));
                        ?>
                    </td>
                    <td class="small"><?= hd((string)$line['type']) ?></td>
                    <td class="small">
                        <?php // Wrapped, not truncated: a line that says which coach and at
                              // what rate is worth reading to the end. ?>
                        <span title="<?= h($line['title'] ?? $line['description'] ?? '') ?>">
                            <?= hd((string)($line['description'] ?? '') ?: '—') ?>
                        </span>
                        <?php if (!empty($line['computed'])): ?>
                        <i class="bi bi-calculator text-muted ms-1" aria-hidden="true"
                           title="<?= h(__('Calculated from records elsewhere, so it cannot be edited here.')) ?>"></i>
                        <?php endif; ?>
                        <?php if (!empty($line['details'])): ?>
                        <?php if (count($line['details']) === 1): ?>
                        <div class="text-muted"><?= hd((string)reset($line['details'])) ?></div>
                        <?php else: ?>
                        <ul class="list-unstyled mb-0 mt-1 text-muted">
                            <?php foreach ($line['details'] as $detail): ?>
                            <li><i class="bi bi-dot" aria-hidden="true"></i><?= hd((string)$detail) ?></li>
                            <?php endforeach; ?>
                        </ul>
                        <?php endif; ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end small text-<?= h($section['tone']) ?>">
                        <?= $this->Finance->money((float)$line['amount']) ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?php if (!empty($line['edit_url'])): ?>
                        <?= $this->Html->link('<i class="bi bi-pencil"></i>', $line['edit_url'],
                            ['class' => 'btn btn-xs btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                        <?php endif; ?>
                        <?php if (!empty($line['delete_url'])): ?>
                        <?= $this->Form->postLink('<i class="bi bi-trash"></i>', $line['delete_url'],
                            ['class' => 'btn btn-xs btn-outline-danger', 'escapeTitle' => false,
                             'title' => __('Delete'), 'confirm' => __('Delete this line?')]) ?>
                        <?php endif; ?>
                        <?php if (empty($line['edit_url']) && empty($line['delete_url'])): ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="table-light">
                <tr>
                    <td colspan="3" class="fw-semibold"><?= $section['total_label'] ?></td>
                    <td class="text-end fw-bold text-<?= h($section['tone']) ?>">
                        <?= $this->Finance->money($section['total']) ?>
                    </td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
        </div>
    </div>
    <?php if ($section['note']): ?>
    <div class="card-footer bg-white small text-muted">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i><?= $section['note'] ?>
    </div>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<?php /* ── The bottom line ── */ ?>
<div class="card mb-4">
    <div class="card-body py-3">
        <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">
            <div class="d-flex gap-4 flex-wrap">
                <div>
                    <div class="text-muted small"><?= __('Total revenues') ?></div>
                    <div class="fw-semibold text-success"><?= $this->Finance->money($revenueTotal) ?></div>
                </div>
                <div>
                    <div class="text-muted small"><?= __('Total expenses') ?></div>
                    <div class="fw-semibold text-danger"><?= $this->Finance->money($expenseTotal) ?></div>
                </div>
            </div>
            <?php if ($projections): ?>
            <div>
                <div class="text-muted small"><?= __('Still to come') ?></div>
                <div class="fw-semibold text-secondary"><?= $this->Finance->money($projectionTotal) ?></div>
            </div>
            <?php endif; ?>
            <div class="text-end">
                <div class="text-muted small"><?= $netLabel ?></div>
                <div class="fs-4 fw-bold <?= $net >= 0 ? 'text-success' : 'text-danger' ?>">
                    <?= $this->Finance->money($net, true) ?>
                </div>
                <?php if ($projections): ?>
                <?php $withProjections = round($net - $projectionTotal, 2); ?>
                <div class="small <?= $withProjections >= 0 ? 'text-success' : 'text-danger' ?>">
                    <?= __('{0} once the costs above land',
                        $this->Finance->money($withProjections, true)) ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
