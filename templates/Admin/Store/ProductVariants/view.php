<?php
$this->assign('title', __('Product Variant'));
$parentProduct = $storeProductVariant->store_product ?? null;
?>
<?php if (!empty($parentProduct->is_discontinued)): ?>
<div class="alert alert-danger d-flex align-items-center gap-2 mb-3" role="alert">
    <i class="bi bi-exclamation-triangle-fill flex-shrink-0 fs-5"></i>
    <div>
        <strong><?= __('Parent product is discontinued.') ?></strong>
        <?= __('The product this variant belongs to has been discontinued and is hidden from the store.') ?>
        <?= $this->Html->link(__('View product'), '/admin/store/products/view/' . $parentProduct->id, ['class' => 'alert-link ms-1']) ?>
    </div>
</div>
<?php endif; ?>
<div class="mb-3 d-flex gap-2">
    <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/store/product-variants/edit/' . $storeProductVariant->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/product-variants', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/store/product-variants/delete/' . $storeProductVariant->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this record?')]) ?>
</div>
<div class="card">
    <div class="card-body">
        <dl class="row">
                    <dt class="col-sm-3"><?= __('Product') ?></dt>
                    <dd class="col-sm-9"><?= h($storeProductVariant->store_product_id) ?></dd>
                    <dt class="col-sm-3"><?= __('Size') ?></dt>
                    <dd class="col-sm-9"><?= h($storeProductVariant->size) ?></dd>
                    <dt class="col-sm-3"><?= __('Colour') ?></dt>
                    <dd class="col-sm-9"><?= h($storeProductVariant->color ?? '—') ?></dd>
                    <dt class="col-sm-3"><?= __('Price') ?></dt>
                    <dd class="col-sm-9"><?= h($storeProductVariant->price) ?></dd>
                    <dt class="col-sm-3"><?= __('Quantity') ?></dt>
                    <dd class="col-sm-9"><?= h($storeProductVariant->quantity) ?></dd>
        </dl>
    </div>
</div>
