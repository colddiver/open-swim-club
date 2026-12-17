<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StorePurchaseOrder $order
 * @var array $lines
 * @var array $totals
 * @var array $margins
 */
$this->assign('title', __('Restock') . ' — ' . h($order->supplier ?: $order->ordered_on?->i18nFormat(\IntlDateFormatter::MEDIUM)));

// What a verdict means on screen. The bands come from StoreCostingService.
$verdicts = [
    'loss'   => ['class' => 'table-danger',  'badge' => 'text-bg-danger',  'label' => __('Sold at a loss')],
    'thin'   => ['class' => 'table-warning', 'badge' => 'text-bg-warning', 'label' => __('Barely covers cost')],
    'profit' => ['class' => '',              'badge' => 'text-bg-success', 'label' => __('Profitable')],
];
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->element('admin/back_button', ['default' => '/admin/store/purchase-orders']) ?>
    <div class="d-flex gap-2">
        <?php if (!$order->is_received): ?>
        <a href="#receive" class="btn btn-success"><i class="bi bi-box-arrow-in-down me-1"></i><?= __('Receive this delivery') ?></a>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/store/purchase-orders/delete/' . $order->id,
            ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this restock?')]) ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($order->is_received): ?>
<div class="alert alert-success d-flex align-items-center gap-2">
    <i class="bi bi-check-circle-fill fs-5" aria-hidden="true"></i>
    <span><?= __('Received on {0}. The stock is on the shelf and {1} is recorded against the store.',
        h($order->received_on->i18nFormat(\IntlDateFormatter::MEDIUM)), $this->Number->currency($totals['total'])) ?></span>
</div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('What it cost') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <tbody>
                        <tr><td class="ps-3 text-muted"><?= __('Goods') ?></td><td class="text-end pe-3"><?= $this->Number->currency($totals['goods']) ?></td></tr>
                        <tr><td class="ps-3 text-muted"><?= __('Tax') ?></td><td class="text-end pe-3"><?= $this->Number->currency($totals['tax']) ?></td></tr>
                        <tr><td class="ps-3 text-muted"><?= __('Shipping') ?></td><td class="text-end pe-3"><?= $this->Number->currency($totals['shipping']) ?></td></tr>
                        <tr class="table-light fw-semibold"><td class="ps-3"><?= __('Total') ?></td><td class="text-end pe-3"><?= $this->Number->currency($totals['total']) ?></td></tr>
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white small text-muted">
                <?= __('Tax and shipping are shared across the products by value: each line takes the same share of them as it does of the goods total.') ?>
            </div>
        </div>
    </div>

    <div class="col-md-8">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0 small">
                    <dt class="col-sm-3"><?= __('Supplier') ?></dt><dd class="col-sm-9"><?= h($order->supplier ?: '—') ?></dd>
                    <dt class="col-sm-3"><?= __('Reference') ?></dt><dd class="col-sm-9"><?= h($order->reference ?: '—') ?></dd>
                    <?php if ($order->store_group_order): ?>
                    <dt class="col-sm-3"><?= __('Raised for') ?></dt>
                    <dd class="col-sm-9">
                        <?= $this->Html->link(
                            hd($order->store_group_order->meet?->name
                                ?? $order->store_group_order->season?->name
                                ?? __('Group order')),
                            '/admin/store/group-orders/view/' . $order->store_group_order->id,
                            ['escapeTitle' => false]
                        ) ?>
                        <span class="badge text-bg-info ms-1"><?= __('Group order') ?></span>
                    </dd>
                    <?php endif; ?>
                    <dt class="col-sm-3"><?= __('Ordered') ?></dt><dd class="col-sm-9"><?= h($order->ordered_on?->i18nFormat(\IntlDateFormatter::MEDIUM)) ?></dd>
                    <?php if ($order->notes): ?>
                    <dt class="col-sm-3"><?= __('Notes') ?></dt><dd class="col-sm-9"><?= nl2br(h($order->notes)) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
</div>

<div class="card">
    <div class="card-header fw-semibold"><?= __('What each product really costs') ?></div>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-sm mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th><?= __('Product') ?></th>
                    <th class="text-end"><?= __('Ordered') ?></th>
                    <th class="text-end"><?= __('Received') ?></th>
                    <th class="text-end"><?= __('Unit') ?></th>
                    <th class="text-end"><?= __('Line') ?></th>
                    <th class="text-end"><?= __('Share of tax + shipping') ?></th>
                    <th class="text-end"><?= __('Landed unit cost') ?></th>
                    <th class="text-end"><?= __('Shelf price') ?></th>
                    <th class="text-end"><?= __('Card fee') ?></th>
                    <th class="text-end"><?= __('Kept per sale') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lines as $line): ?>
                <?php
                $item    = $line['item'];
                $variant = $item->store_product_variant ?? null;
                $margin  = $margins[$item->id] ?? null;
                $v       = $verdicts[$margin['verdict'] ?? 'profit'];
                ?>
                <tr class="<?= h($v['class']) ?>">
                    <td class="small">
                        <?= hd($variant->store_product->name ?? '—') ?>
                        <?php if ($variant?->variant_name): ?><span class="text-muted">— <?= h($variant->variant_name) ?></span><?php endif; ?>
                    </td>
                    <td class="text-end small"><?= (int)$item->quantity ?></td>
                    <td class="text-end small">
                        <?php if ($item->quantity_received === null): ?>
                        <span class="text-muted">—</span>
                        <?php elseif ((int)$item->quantity_received !== (int)$item->quantity): ?>
                        <?php // A short or over delivery is worth seeing, not smoothing over. ?>
                        <span class="badge text-bg-warning" title="<?= h(__('Different from what was ordered.')) ?>">
                            <?= (int)$item->quantity_received ?>
                        </span>
                        <?php else: ?>
                        <?= (int)$item->quantity_received ?>
                        <?php endif; ?>
                    </td>
                    <td class="text-end small"><?= $this->Number->currency((float)$item->unit_cost) ?></td>
                    <td class="text-end small"><?= $this->Number->currency($line['line_total']) ?></td>
                    <td class="text-end small text-muted">+ <?= $this->Number->currency($line['allocated']) ?></td>
                    <td class="text-end small fw-semibold"><?= $this->Number->currency($line['landed_unit']) ?></td>
                    <td class="text-end small"><?= $this->Number->currency($margin['price'] ?? 0) ?></td>
                    <td class="text-end small text-muted">− <?= $this->Number->currency($margin['processing'] ?? 0) ?></td>
                    <td class="text-end small">
                        <span class="badge <?= h($v['badge']) ?>" title="<?= h($v['label']) ?>">
                            <?= $this->Number->currency($margin['margin'] ?? 0) ?>
                        </span>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <div class="card-footer bg-white small text-muted">
        <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
        <?= __('“Kept per sale” is the shelf price less the landed cost and less an estimate of the payment processor’s cut. A price that covers the goods but not the card fee still loses money on every sale, which is why the fee is shown as its own column rather than folded away.') ?>
    </div>
</div>

<?php if (!$order->is_received): ?>
<div class="card mt-3" id="receive">
    <div class="card-header fw-semibold"><?= __('Receive this delivery') ?></div>
    <?= $this->Form->create(null, ['url' => '/admin/store/purchase-orders/receive/' . $order->id]) ?>
    <div class="card-body p-0">
        <p class="small text-muted px-3 pt-3 mb-2">
            <?= __('Count what is in the boxes. Stock moves by what arrived; the expense stays what the supplier charged, so a short delivery shows up as a discrepancy rather than quietly balancing itself.') ?>
        </p>
        <table class="table table-sm mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th><?= __('Product') ?></th>
                    <th class="text-end" style="width:8rem"><?= __('Ordered') ?></th>
                    <th class="text-end" style="width:9rem"><?= __('Received') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($lines as $line): ?>
                <?php $item = $line['item']; $variant = $item->store_product_variant ?? null; ?>
                <tr>
                    <td class="small">
                        <?= hd($variant->store_product->name ?? '—') ?>
                        <?php if ($variant?->variant_name): ?><span class="text-muted">— <?= h($variant->variant_name) ?></span><?php endif; ?>
                    </td>
                    <td class="text-end small"><?= (int)$item->quantity ?></td>
                    <td>
                        <input type="number" min="0" class="form-control form-control-sm text-end"
                               name="received[<?= (int)$item->id ?>]" value="<?= (int)$item->quantity ?>">
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <div class="card-footer bg-white">
        <button type="submit" class="btn btn-success"
                onclick="return confirm(<?= h(json_encode(__('Put this stock on the shelf and record %s as an expense?', $this->Number->currency($totals['total'])))) ?>)">
            <i class="bi bi-box-arrow-in-down me-1" aria-hidden="true"></i><?= __('Receive') ?>
        </button>
    </div>
    <?= $this->Form->end() ?>
</div>
<?php endif; ?>
