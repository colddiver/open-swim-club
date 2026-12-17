<?php
/**
 * @var \App\View\AppView $this
 * @var iterable $products
 */
$this->assign('title', __('Products'));
$fields = [
    'name'            => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'base_price'      => ['label' => __('Base Price'), 'format' => 'currency'],
    'is_active'       => ['label' => __('Active'), 'format' => 'bool'],
    'is_discontinued' => ['label' => __('Discontinued'), 'format' => 'bool'],
];
?>
<div class="d-flex justify-content-end gap-2 mb-3">
    <?= $this->Html->link('<i class="bi bi-magic"></i> ' . __('New Product (Wizard)'), '/admin/store/products/wizard', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('Quick Add'), '/admin/store/products/add', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('StoreProducts', $fields, $products, ['paginate' => true, 'search' => 'name', 'adminPrefix' => true]) ?>
</div></div>
