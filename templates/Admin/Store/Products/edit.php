<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreProduct $product
 */
$this->assign('title', __('{0}: {1}', __('Edit Product'), hd($product->name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/products/view/' . $product->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($product, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Product Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $product,
                    'field'     => 'name',
                    'label'     => __('Name'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 100,
                ]) ?>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('base_price', ['type' => 'number', 'label' => __('Base Price ($)'), 'min' => 0, 'step' => '0.01']) ?>
                    </div>
                    <div class="col-md-6 d-flex flex-column gap-2 align-items-start pb-1">
                        <div class="form-check">
                            <input type="hidden" name="is_active" value="0">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is-active" value="1"
                                <?= ($product->is_active ?? true) ? ' checked' : '' ?>
                                <?= !empty($product->is_discontinued) ? ' disabled' : '' ?>>
                            <label class="form-check-label" for="is-active"><?= __('Active (visible in store)') ?></label>
                        </div>
                        <div class="form-check">
                            <input type="hidden" name="is_discontinued" value="0">
                            <input class="form-check-input" type="checkbox" name="is_discontinued" id="is-discontinued" value="1"<?= !empty($product->is_discontinued) ? ' checked' : '' ?>>
                            <label class="form-check-label text-danger" for="is-discontinued">
                                <strong><?= __('Discontinued') ?></strong>
                                <span class="fw-normal"><?= __('(permanently retired — forces product inactive)') ?></span>
                            </label>
                        </div>
                        <div id="discontinued-warning" class="alert alert-danger py-1 px-2 mb-0 small<?= empty($product->is_discontinued) ? ' d-none' : '' ?>">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i><?= __('This product is discontinued and hidden from the store.') ?>
                        </div>
                    </div>
                </div>
                <?= $this->element('photo_gallery_upload', [
                    'ownerType' => 'product',
                    'ownerId'   => $product->id,
                    'photos'    => $product->store_product_photos ?? [],
                ]) ?>
                <?= $this->element('Admin/Store/photo_alt_links', ['photos' => $product->store_product_photos ?? []]) ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <?= $this->element('Admin/Store/product_entitlements', ['selectedAudiences' => $selectedAudiences ?? []]) ?>
    </div>
    <div class="col-12">
        <?= $this->element('ai_draft_panel', [
            'surface' => \App\Service\Ai\Drafting\Surfaces::PRODUCT,
            'help' => 'managing-the-store',
            'fields' => ['description'],
            'record' => $product->id,
            'hint' => __('For example: technical suit for racing, fits snug, sizes run small'),
        ]) ?>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $product,
                    'field'    => 'description',
                    'label'    => __('Description'),
                    'type'     => 'rich',
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/store/products/view/' . $product->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
<script>
(function () {
    var discontinued = document.getElementById('is-discontinued');
    var active       = document.getElementById('is-active');
    var warning      = document.getElementById('discontinued-warning');

    function applyDiscontinued(isDiscontinued) {
        if (isDiscontinued) {
            active.checked  = false;
            active.disabled = true;
            warning.classList.remove('d-none');
        } else {
            active.disabled = false;
            warning.classList.add('d-none');
        }
    }

    discontinued.addEventListener('change', function () {
        applyDiscontinued(this.checked);
    });

    // Apply on load in case the page renders with is_discontinued already checked
    applyDiscontinued(discontinued.checked);
}());
</script>
