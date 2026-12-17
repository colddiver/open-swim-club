<?php
/**
 * @var \App\View\AppView $this
 * @var iterable $orders
 */
$this->assign('title', __('Orders'));
$fields = [
    'user.full_name'               => ['label' => __('Buyer'), 'hd' => true, 'sortable' => false],
    'season.name'                  => ['label' => __('Season'), 'hd' => true, 'sortable' => false],
    'store_order_status.name'      => ['label' => __('Status'), 'hd' => true, 'sortable' => false],
    'total'                        => ['label' => __('Total'), 'format' => 'currency'],
    'created'                      => ['label' => __('Date'), 'format' => 'date'],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Order'), '/admin/store/orders/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('StoreOrders', $fields, $orders, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
