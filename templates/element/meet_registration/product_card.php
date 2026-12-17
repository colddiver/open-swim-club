<?php
/**
 * Reusable product card for the registration store step.
 *
 * Form data format: {fieldPrefix}[{productId}][{variantId}] = quantity
 * Quantity is 0 (unchecked) or >= 1 (checked). The controller ignores zeros.
 *
 * @var \App\View\AppView $this
 * @var object   $product        StoreProduct entity
 * @var array    $productPhotos  StoreProductPhoto entities
 * @var array    $variants       StoreProductVariant entities
 * @var array    $savedSelection [variantId => qty] map for this product (0 = not ordered)
 * @var bool     $isGroupOrder   True = bypass stock checks, show all variants
 * @var string   $fieldPrefix    Form field prefix: 'store_regular' or 'store_group'
 * @var array|null $availableByVariant [variantId => quantity that may still be
 *                 sold]. What is on the shelf is not all for sale: some of it is
 *                 owed to people who have already ordered it. Falls back to the
 *                 raw count when a caller has not worked it out.
 */

$availableByVariant = $availableByVariant ?? [];

/** What may still be sold, which is not the same as what is in the building. */
$sellable = function (object $variant) use ($availableByVariant): ?int {
    $available = $availableByVariant[$variant->id] ?? null;

    return $available !== null ? (int)$available : $variant->quantity;
};
$displayVariants = [];
foreach ($variants as $v) {
    $stock      = $sellable($v);
    $outOfStock = ($stock !== null && $stock <= 0);
    if ($outOfStock && !$isGroupOrder) {
        continue; // hide out-of-stock variants in regular section
    }
    $displayVariants[] = $v;
}
?>
<div class="card mb-4 shadow-sm">
    <div class="row g-0">

        <?php if (!empty($productPhotos)): ?>
        <div class="col-md-3 d-flex align-items-center justify-content-center p-2">
            <img src="<?= h($productPhotos[0]->file_path) ?>"
                 alt="<?= h($productPhotos[0]->alt_text ?: ($product->name ?? '')) ?>"
                 class="img-fluid rounded"
                 style="max-height:160px;object-fit:contain">
        </div>
        <div class="col-md-9">
        <?php else: ?>
        <div class="col-12">
        <?php endif; ?>

            <div class="card-body">
                <h6 class="card-title fw-semibold mb-1"><?= hd($product->name ?? '') ?></h6>

                <?php if ($product->description): ?>
                <p class="card-text text-muted small mb-2"><?= $product->description ?></p>
                <?php endif; ?>

                <?php if (empty($variants)): ?>
                <!-- No variants: checkbox + quantity -->
                <?php
                    $noVarPrice = (float)$product->base_price;
                    $noVarSaved = (int)($savedSelection[0] ?? 0);
                ?>
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <div class="form-check mb-0">
                        <input class="form-check-input variant-cb"
                               type="checkbox"
                               id="vcb-<?= h($fieldPrefix) ?>-<?= $product->id ?>-0"
                               data-price="<?= h($noVarPrice) ?>"
                               data-qty-id="qty-<?= h($fieldPrefix) ?>-<?= $product->id ?>-0"
                               <?= $noVarSaved > 0 ? 'checked' : '' ?>>
                        <label class="form-check-label fw-semibold"
                               for="vcb-<?= h($fieldPrefix) ?>-<?= $product->id ?>-0">
                            <?= __('Add to order') ?>
                            <?php if ($noVarPrice): ?>
                            <span class="badge text-bg-secondary ms-1"><?= $this->Number->currency($noVarPrice) ?></span>
                            <?php endif; ?>
                        </label>
                    </div>
                    <div id="qty-<?= h($fieldPrefix) ?>-<?= $product->id ?>-0"
                         class="qty-wrapper <?= $noVarSaved > 0 ? '' : 'd-none' ?>">
                        <label class="visually-hidden" for="qinp-<?= h($fieldPrefix) ?>-<?= $product->id ?>-0"><?= __('Quantity') ?></label>
                        <input type="number"
                               id="qinp-<?= h($fieldPrefix) ?>-<?= $product->id ?>-0"
                               name="<?= h($fieldPrefix) ?>[<?= $product->id ?>][0]"
                               value="<?= $noVarSaved ?>"
                               min="0" max="99"
                               class="form-control form-control-sm variant-qty"
                               style="width:70px"
                               data-price="<?= h($noVarPrice) ?>">
                    </div>
                </div>

                <?php elseif (empty($displayVariants)): ?>
                <!-- All variants out of stock (regular section only) -->
                <p class="text-muted small mb-0">
                    <i class="bi bi-x-circle me-1 text-danger"></i><?= __('Currently out of stock') ?>
                </p>

                <?php else: ?>
                <!-- Variants: checkboxes with quantity inputs -->
                <div class="d-flex flex-wrap gap-2 align-items-start">
                    <?php foreach ($displayVariants as $variant): ?>
                    <?php
                        $effectivePrice = (float)($variant->effective_price ?? $product->base_price);
                        $priceLabel     = $effectivePrice ? $this->Number->currency($effectivePrice) : null;
                        $variantPhoto   = !empty($variant->store_product_photos)
                                          ? $variant->store_product_photos[0]->file_path
                                          : null;
                        $variantStock   = $sellable($variant);
                        $outOfStock     = ($variantStock !== null && $variantStock <= 0);
                        $savedQty       = (int)($savedSelection[$variant->id] ?? 0);
                        $cbId           = 'vcb-' . h($fieldPrefix) . '-' . $variant->id;
                        $qtyWrapperId   = 'qty-' . h($fieldPrefix) . '-' . $variant->id;
                        $qtyInputId     = 'qinp-' . h($fieldPrefix) . '-' . $variant->id;
                    ?>
                    <div class="border rounded p-2 text-center" style="min-width:110px;max-width:150px">
                        <?php if ($variantPhoto): ?>
                        <img src="<?= h($variantPhoto) ?>"
                             alt="<?= h($variant->label) ?>"
                             class="img-fluid rounded mb-1"
                             style="height:60px;object-fit:contain;width:100%">
                        <?php endif; ?>

                        <div class="form-check d-flex justify-content-center mb-1">
                            <input class="form-check-input variant-cb"
                                   type="checkbox"
                                   id="<?= $cbId ?>"
                                   data-price="<?= h($effectivePrice) ?>"
                                   data-qty-id="<?= $qtyWrapperId ?>"
                                   <?= $savedQty > 0 ? 'checked' : '' ?>>
                            <label class="form-check-label ms-2 small" for="<?= $cbId ?>">
                                <strong><?= hd($variant->label) ?></strong>
                                <?php if ($priceLabel): ?>
                                <br><span class="text-muted"><?= $priceLabel ?></span>
                                <?php endif; ?>
                                <?php if ($outOfStock && $isGroupOrder): ?>
                                <br><span class="text-warning small"><?= __('Pre-order') ?></span>
                                <?php endif; ?>
                            </label>
                        </div>

                        <div id="<?= $qtyWrapperId ?>"
                             class="qty-wrapper <?= $savedQty > 0 ? '' : 'd-none' ?>">
                            <label class="visually-hidden" for="<?= $qtyInputId ?>"><?= __('Quantity') ?></label>
                            <input type="number"
                                   id="<?= $qtyInputId ?>"
                                   name="<?= h($fieldPrefix) ?>[<?= $product->id ?>][<?= $variant->id ?>]"
                                   value="<?= $savedQty ?>"
                                   min="0" max="99"
                                   class="form-control form-control-sm variant-qty text-center"
                                   data-price="<?= h($effectivePrice) ?>">
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>

            </div>
        </div>
    </div>
</div>
