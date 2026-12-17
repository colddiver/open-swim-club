<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreProductVariant $storeProductVariant
 * @var array $storeProducts
 */
$product = $storeProductVariant->store_product;
$this->assign('title', __('Edit Variant') . ($product ? ': ' . hd($product->name) : ''));
?>
<?php if (!empty($product->is_discontinued)): ?>
<div class="alert alert-danger d-flex align-items-center gap-2 mb-3" role="alert">
    <i class="bi bi-exclamation-triangle-fill flex-shrink-0 fs-5"></i>
    <div>
        <strong><?= __('Parent product is discontinued.') ?></strong>
        <?= __('The product this variant belongs to has been discontinued and is hidden from the store.') ?>
        <?= $this->Html->link(__('View product'), '/admin/store/products/view/' . $product->id, ['class' => 'alert-link ms-1']) ?>
    </div>
</div>
<?php endif; ?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/products/view/' . $storeProductVariant->store_product_id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($storeProductVariant, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Variant Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('store_product_id', ['options' => $storeProducts, 'label' => __('Product')]) ?>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('size', ['label' => __('Size'), 'placeholder' => __('e.g. Large')]) ?>
                    </div>
                </div>
                <?= $this->element('translation-row', [
                    'entity'   => $storeProductVariant,
                    'field'    => 'color',
                    'label'    => __('Colour'),
                    'type'     => 'text',
                    'required' => false,
                ]) ?>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label" for="price"><?= __('Price Override ($)') ?></label>
                        <input type="number" name="price" id="price" class="form-control" value="<?= h($storeProductVariant->price ?? '') ?>" min="0" step="0.01" placeholder="<?= $product ? h($product->base_price ?? '') : '' ?>">
                        <div class="form-text"><?= __('Leave blank to use the product base price.') ?></div>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('quantity', [
                            'type' => 'number',
                            'label' => __('Stock Qty'),
                            'value' => $storeProductVariant->quantity ?? 0,
                            'id' => 'quantity',
                            'min' => '0',
                        ]) ?>
                        <?= $this->Form->hidden('quantity_shown', ['value' => $storeProductVariant->quantity ?? 0]) ?>
                    </div>
                </div>
                <?= $this->element('photo_gallery_upload', [
                    'ownerType' => 'variant',
                    'ownerId'   => $storeProductVariant->id,
                    'photos'    => $storeProductVariant->store_product_photos ?? [],
                    'label'     => __('Variant Photos'),
                ]) ?>
                <?= $this->element('Admin/Store/photo_alt_links', ['photos' => $storeProductVariant->store_product_photos ?? []]) ?>
                <?php if (empty($storeProductVariant->store_product_photos) && $product?->photo_url): ?>
                <p class="text-muted small mt-1">
                    <i class="bi bi-info-circle"></i>
                    <?= __('No variant photos — the product photo is used as fallback.') ?>
                </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/store/products/view/' . $storeProductVariant->store_product_id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
