<?php
$this->assign('title', __('Order Statuses'));
$fields = [
    'name'                        => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'applies_to_individual_orders'=> ['label' => __('Individual Orders'), 'bool' => true],
    'applies_to_group_orders'     => ['label' => __('Group Orders'), 'bool' => true],
    'display_order'               => ['label' => __('Display Order')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Order Status'), '/admin/store/order-statuses/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('StoreOrderStatuses', $fields, $storeOrderStatuss, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
