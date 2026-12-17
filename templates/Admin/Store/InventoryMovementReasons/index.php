<?php
$this->assign('title', __('Inventory Movement Reasons'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Reason'), '/admin/store/inventory-movement-reasons/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('StoreInventoryMovementReasons', $fields, $storeInventoryMovementReasons, [
        'paginate'    => true,
        'adminPrefix' => true,
        // A reason is only a code and a name; there is no page to view one on.
        'actions'     => ['edit', 'delete'],
    ]) ?>
</div></div>
