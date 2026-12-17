<?php
$this->assign('title', __('Edit Group Order'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/group-orders/view/' . $storeGroupOrder->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($storeGroupOrder, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('meet_id', ['options' => $meets, 'empty' => __('— No meet —'), 'label' => __('Meet')]) ?>
                <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('— No season —'), 'label' => __('Season')]) ?>
                <?= $this->Form->control('store_order_status_id', ['options' => $storeOrderStatuses, 'empty' => false, 'label' => __('Status')]) ?>
                <?= $this->Form->control('deadline', ['type' => 'datetime-local', 'label' => __('Deadline')]) ?>
                <?= $this->Form->control('min_total_amount', ['label' => __('Min Total Amount')]) ?>
                <?= $this->Form->control('min_total_quantity', ['label' => __('Min Total Quantity')]) ?>
            </div>
        </div>
    </div>
    <div class="col-12">
        <?= $this->element('Admin/Store/group_order_products', ['products' => $products, 'selectedProductIds' => $selectedProductIds]) ?>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/store/group-orders/view/' . $storeGroupOrder->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
