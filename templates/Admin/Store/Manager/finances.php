<?php
/**
 * @var \App\View\AppView $this
 * @var array $totals
 * @var array $products
 * @var iterable $restocks
 * @var iterable $expenseRows
 * @var iterable $revenueRows
 * @var \App\Model\Entity\Season|null $season
 * @var array $seasonList
 * @var string|null $chosen
 */
$this->assign('title', __('Store Finances'));

$fmt = function (float $v, bool $sign = false): string {
    $prefix = $v < 0 ? '−' : ($sign && $v > 0 ? '+' : '');

    return $prefix . '$' . number_format(abs($v), 2);
};
$verdicts = [
    'loss'   => ['row' => 'table-danger',  'badge' => 'text-bg-danger',  'label' => __('Sold at a loss')],
    'thin'   => ['row' => 'table-warning', 'badge' => 'text-bg-warning', 'label' => __('Barely covers cost')],
    'profit' => ['row' => '',              'badge' => 'text-bg-success', 'label' => __('Profitable')],
];
$netClass = $totals['net'] >= 0 ? 'text-success' : 'text-danger';
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Store Manager'),
        '/admin/store/manager', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h5 class="mb-0 fw-semibold"><?= __('Store Finances') ?></h5>
        <small class="text-muted">
            <?= $season
                ? __('For the {0} season', hd($season->name))
                : __('All time') ?>
        </small>
    </div>
    <div class="d-flex gap-2 align-items-center">
        <?= $this->Form->create(null, ['type' => 'get', 'url' => '/admin/store/manager/finances', 'class' => 'd-flex gap-2 align-items-center']) ?>
        <?= $this->Form->control('season', [
            'options'   => ['all' => __('All time')] + $seasonList,
            'value'     => $chosen ?? $season?->id,
            'label'     => false,
            'class'     => 'form-select form-select-sm',
            'onchange'  => 'this.form.submit()',
            // The default container adds a bottom margin, which in a toolbar
            // makes everything beside it stretch to match.
            'templates' => ['inputContainer' => '<div class="{{type}}{{required}}">{{content}}</div>'],
        ]) ?>
        <?= $this->Form->end() ?>
        <?= $this->Html->link('<i class="bi bi-box-seam me-1"></i>' . __('Restocking'), '/admin/store/purchase-orders', ['class' => 'btn btn-sm btn-outline-secondary text-nowrap', 'escapeTitle' => false]) ?>
    </div>
</div>

<?php /* ── Summary ── */ ?>
<div class="row g-3 mb-4">
    <?php
    $cards = [
        ['label' => __('Sales'),       'value' => $fmt($totals['sales']),    'sub' => __('Net of refunds'),     'class' => 'text-success'],
        ['label' => __('Card fees'),   'value' => $fmt($totals['fees']),     'sub' => __('Kept by the processor'), 'class' => 'text-danger'],
        ['label' => __('Restocking'),  'value' => $fmt($totals['expenses']), 'sub' => __('Goods, tax, shipping'), 'class' => 'text-danger'],
        ['label' => __('Net'),         'value' => $fmt($totals['net'], true), 'sub' => null, 'class' => $netClass],
    ];
    foreach ($cards as $c): ?>
    <div class="col-6 col-md-3">
        <div class="card text-center h-100">
            <div class="card-body py-2">
                <div class="fs-4 fw-bold <?= $c['class'] ?>"><?= $c['value'] ?></div>
                <div class="small fw-semibold"><?= $c['label'] ?></div>
                <?php if ($c['sub']): ?><div class="text-muted" style="font-size:.75rem"><?= $c['sub'] ?></div><?php endif; ?>
            </div>
        </div>
    </div>
    <?php endforeach; ?>
</div>

<?php /* ── The books, laid out the way the season and meet screens lay theirs out ── */ ?>
<?php
$backHere = '/admin/store/manager/finances' . ($chosen !== null ? '?season=' . urlencode((string)$chosen) : '');

$revenueLines = [$this->Finance->computed(
    __('Store sales'),
    __('Paid through the site, net of refunds'),
    (float)$totals['sales'],
    'success'
)];
$revenueLines = array_merge(
    $revenueLines,
    $this->Finance->ledgerLines($revenueRows, 'revenues', $backHere)
);

$expenseLines = $this->Finance->ledgerLines($expenseRows, 'expenses', $backHere);
if ($totals['fees'] > 0) {
    $expenseLines[] = $this->Finance->computed(
        __('Processing fees'),
        __('Kept by the online payment processor'),
        (float)$totals['fees'],
        'warning'
    );
}
?>
<?= $this->element('admin/finance_report', [
    'revenues'      => $revenueLines,
    'expenses'      => $expenseLines,
    'revenueTotal'  => round((float)$totals['sales'] + (float)$totals['manual_revenue'], 2),
    'expenseTotal'  => round((float)$totals['expenses'] + (float)$totals['fees'], 2),
    'addRevenueUrl' => '/admin/season/revenues/add?model=Store&redirect=' . urlencode($backHere),
    'addExpenseUrl' => '/admin/season/expenses/add?model=Store&redirect=' . urlencode($backHere),
    'expenseNote'   => __('Restocking is recorded here automatically when an order is marked received, at what the supplier charged including tax and shipping.'),
    'netLabel'      => __('Net for the store'),
]) ?>

<div class="row g-3">
    <?php /* ── Per-product health ── */ ?>
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Is each product worth selling?') ?></div>
            <div class="card-body p-0">
                <div class="table-responsive">
                <table class="table table-sm mb-0 align-middle">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Product') ?></th>
                            <th class="text-end"><?= __('In stock') ?></th>
                            <th class="text-end"><?= __('Last landed cost') ?></th>
                            <th class="text-end"><?= __('Shelf price') ?></th>
                            <th class="text-end"><?= __('Card fee') ?></th>
                            <th class="text-end"><?= __('Kept per sale') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($products)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3"><?= __('No products on sale.') ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($products as $p): ?>
                        <?php $v = $verdicts[$p['margin']['verdict'] ?? 'profit']; ?>
                        <tr class="<?= $p['margin'] ? h($v['row']) : '' ?>">
                            <td class="small">
                                <?= hd($p['name']) ?>
                                <?php if ($p['variant']->variant_name): ?><span class="text-muted">— <?= h($p['variant']->variant_name) ?></span><?php endif; ?>
                            </td>
                            <td class="text-end small"><?= (int)$p['variant']->quantity ?></td>
                            <td class="text-end small">
                                <?= $p['landed'] === null
                                    ? '<span class="text-muted" title="' . h(__('No restock recorded through the store yet, so its cost is unknown.')) . '">' . __('unknown') . '</span>'
                                    : $this->Number->currency($p['landed']) ?>
                            </td>
                            <td class="text-end small"><?= $this->Number->currency($p['price']) ?></td>
                            <td class="text-end small text-muted">− <?= $this->Number->currency($p['fee']) ?></td>
                            <td class="text-end small">
                                <?php if ($p['margin']): ?>
                                <span class="badge <?= h($v['badge']) ?>" title="<?= h($v['label']) ?>">
                                    <?= $this->Number->currency($p['margin']['margin']) ?>
                                </span>
                                <?php else: ?>
                                <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            </div>
            <div class="card-footer bg-white small text-muted">
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                <?= __('Cost comes from the most recent restock that was actually received. A product never restocked here has no cost on record, and is left unknown rather than assumed free.') ?>
            </div>
        </div>
    </div>

    <?php /* ── Recent restocks ── */ ?>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Recent restocks') ?></span>
                <?= $this->Html->link('<i class="bi bi-plus-lg"></i>', '/admin/store/purchase-orders/add', ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escapeTitle' => false, 'title' => __('New Restock')]) ?>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <tbody>
                        <?php $none = true; foreach ($restocks as $r): $none = false; ?>
                        <tr>
                            <td class="ps-3 small">
                                <?= $this->Html->link(
                                    h($r->supplier ?: __('Restock')),
                                    '/admin/store/purchase-orders/view/' . $r->id,
                                    ['escapeTitle' => false]
                                ) ?>
                                <small class="text-muted d-block"><?= h($r->ordered_on?->i18nFormat(\IntlDateFormatter::MEDIUM)) ?></small>
                            </td>
                            <td class="text-end pe-3">
                                <?= $r->received_on
                                    ? '<span class="badge text-bg-success">' . __('Received') . '</span>'
                                    : '<span class="badge text-bg-warning">' . __('On order') . '</span>' ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if ($none): ?>
                        <tr><td class="text-center text-muted py-3"><?= __('No restocks recorded yet.') ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
