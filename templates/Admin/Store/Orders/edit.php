<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreOrder $order
 * @var array $seasons
 * @var array $users
 * @var array $statuses
 */
$this->assign('title', __('Edit Order') . ' #' . substr($order->id, 0, 8) . '…');
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/orders/view/' . $order->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($order) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Order Details') ?></div>
            <div class="card-body">
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'selId' => $order->user_id ?? '', 'label' => __('Buyer'), 'required' => true]) ?>
                <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
                <?= $this->Form->control('store_order_status_id', ['options' => $statuses, 'empty' => __('-- Select --'), 'label' => __('Status')]) ?>
                <?= $this->Form->control('total', ['type' => 'number', 'label' => __('Total ($)'), 'min' => 0, 'step' => '0.01']) ?>
            </div>
        </div>
    </div>
    <?php if (!empty($order->store_order_items)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Items') ?> <small class="text-muted fw-normal"><?= __('(read-only — manage via order items)') ?></small></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr><th><?= __('Product') ?></th><th><?= __('Variant') ?></th><th><?= __('Qty') ?></th><th><?= __('Unit Price') ?></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($order->store_order_items as $item): ?>
                        <tr>
                            <td><?= hd($item->store_product_variant?->store_product?->name ?? '—') ?></td>
                            <td><?= h($item->store_product_variant?->label ?? '—') ?></td>
                            <td><?= h($item->quantity) ?></td>
                            <td><?= $item->unit_price ? $this->Number->currency($item->unit_price) : '—' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/store/orders/view/' . $order->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
<?= $this->Form->end() ?>
