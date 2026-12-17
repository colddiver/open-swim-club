<?php
/**
 * @var \App\View\AppView $this
 * @var iterable $orders
 * @var array $totals
 */
$this->assign('title', __('Restocking'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Store Manager'),
        '/admin/store/manager', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<div class="d-flex justify-content-between align-items-center mb-3">
    <p class="text-muted small mb-0">
        <?= __('What the club ordered and what it cost all in, so a shelf price can be checked against the real cost of the goods rather than the invoice line.') ?>
    </p>
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Restock'), '/admin/store/purchase-orders/add', ['class' => 'btn btn-primary btn-sm text-nowrap ms-3', 'escapeTitle' => false]) ?>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="table table-hover table-sm mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th><?= __('Ordered') ?></th>
                    <th><?= __('Supplier') ?></th>
                    <th><?= __('Reference') ?></th>
                    <th class="text-end"><?= __('Goods') ?></th>
                    <th class="text-end"><?= __('Tax + shipping') ?></th>
                    <th class="text-end"><?= __('Total') ?></th>
                    <th><?= __('Status') ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php $empty = true; foreach ($orders as $o): $empty = false; $t = $totals[$o->id]; ?>
                <tr>
                    <td class="text-nowrap small"><?= h($o->ordered_on?->i18nFormat(\IntlDateFormatter::MEDIUM)) ?></td>
                    <td class="small"><?= h($o->supplier ?: '—') ?></td>
                    <td class="small text-muted"><?= h($o->reference ?: '—') ?></td>
                    <td class="text-end small"><?= $this->Number->currency($t['goods']) ?></td>
                    <td class="text-end small text-muted"><?= $this->Number->currency($t['tax'] + $t['shipping']) ?></td>
                    <td class="text-end small fw-semibold"><?= $this->Number->currency($t['total']) ?></td>
                    <td>
                        <?= $o->received_on
                            ? '<span class="badge text-bg-success">' . __('Received') . '</span>'
                            : '<span class="badge text-bg-warning">' . __('On order') . '</span>' ?>
                    </td>
                    <td class="text-end">
                        <?= $this->Html->link(__x('verb', 'Open'), '/admin/store/purchase-orders/view/' . $o->id, ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if ($empty): ?>
                <tr><td colspan="8" class="text-center text-muted py-4"><?= __('No restocks recorded yet.') ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
<?= $this->element('paging') ?>
