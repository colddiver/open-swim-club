<?php
/**
 * Offered-products selector for a group order. All variants of each checked
 * product are offered (store_group_order_items). Posts group_product_ids[].
 *
 * @var \App\View\AppView $this
 * @var array $products            id => name (active products)
 * @var array $selectedProductIds  product ids currently offered
 */
$selectedProductIds = array_map('intval', $selectedProductIds ?? []);
?>
<div class="card">
    <div class="card-header fw-semibold"><i class="bi bi-box-seam me-1"></i><?= __('Products offered') ?></div>
    <div class="card-body">
        <p class="text-muted small mb-2">
            <?= __('Select the products to offer in this group order. All variants of a checked product are offered (members can pre-order even when out of stock).') ?>
        </p>
        <?php if (empty($products)): ?>
            <div class="text-muted"><?= __('No active products. Create a product first.') ?></div>
        <?php else: ?>
            <div class="row">
            <?php foreach ($products as $pid => $name): ?>
                <div class="col-md-6">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="group_product_ids[]"
                               value="<?= (int)$pid ?>" id="gop-<?= (int)$pid ?>"
                               <?= in_array((int)$pid, $selectedProductIds, true) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="gop-<?= (int)$pid ?>"><?= hd($name) ?></label>
                    </div>
                </div>
            <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>
