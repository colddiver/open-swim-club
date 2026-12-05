<?php
/**
 * Step 4 — Optional store products.
 *
 * Form data format: store_regular[productId][variantId] = quantity
 *
 * @var \App\View\AppView $this
 * @var object   $season
 * @var iterable $storeProducts      StoreProduct entities (with StoreProductVariants, StoreProductPhotos)
 * @var array    $savedRegular       [productId => [variantId => qty]] saved regular selection
 * @var array    $groupOrderProducts Group-order StoreProduct entities
 * @var object|null $storeGroupOrder Open StoreGroupOrder entity, or null
 * @var array    $savedGroup         [productId => [variantId => qty]] saved group selection
 * @var string   $wizardBase
 * @var array    $wizardData
 * @var int      $storeStep  Step number this form posts back to (3 when the season has no waiver)
 */
$savedRegular       = $savedRegular ?? [];
$savedGroup         = $savedGroup ?? [];
$storeGroupOrder    = $storeGroupOrder ?? null;
$groupOrderProducts = $groupOrderProducts ?? [];

$hasRegular = !empty($storeProducts) && count($storeProducts) > 0;
$hasGroup   = $storeGroupOrder !== null && !empty($groupOrderProducts);
$hasAny     = $hasRegular || $hasGroup;

$deadlineDisplay = ($storeGroupOrder !== null && $storeGroupOrder->deadline !== null)
    ? $storeGroupOrder->deadline->i18nFormat(\IntlDateFormatter::LONG)
    : null;
?>
<p class="text-muted small mb-4">
    <?= __('Select the items you wish to purchase with your registration. You can choose multiple variants and adjust quantities for each.') ?>
</p>

<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $storeStep, 'id' => 'reg-step4']) ?>

<?php if (!$hasAny): ?>
<div class="alert alert-info"><?= __('No store items are currently available for this season.') ?></div>
<?php else: ?>

<?php if ($hasRegular): ?>
<div class="mb-4">
    <?php if ($hasGroup): ?>
    <h6 class="fw-semibold mb-1"><i class="bi bi-cart me-1" aria-hidden="true"></i><?= __('Available for Purchase') ?></h6>
    <p class="text-muted small mb-3"><?= __('These in-stock items can be purchased directly with your registration.') ?></p>
    <?php endif; ?>
    <?php foreach ($storeProducts as $product): ?>
    <?= $this->element('meet_registration/product_card', [
        'product'        => $product,
        'productPhotos'  => $product->store_product_photos ?? [],
        'variants'       => $product->store_product_variants ?? [],
        'savedSelection' => $savedRegular[$product->id] ?? [],
        'isGroupOrder'   => false,
        'fieldPrefix'    => 'store_regular',
        'availableByVariant' => $availableStock ?? [],
    ]) ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($hasGroup): ?>
<div class="mb-4">
    <?php if ($hasRegular): ?><hr class="my-3"><?php endif; ?>
    <h6 class="fw-semibold mb-1"><i class="bi bi-people me-1" aria-hidden="true"></i><?= __('Group Order') ?></h6>
    <div class="alert alert-info py-2 small mb-3">
        <i class="bi bi-bag-check me-1"></i>
        <?php if ($deadlineDisplay): ?>
            <?= __('These items are offered as a group order. You can order even if an item shows no stock — orders are collected until {0} and fulfilled together by the club.', '<strong>' . h($deadlineDisplay) . '</strong>') ?>
        <?php else: ?>
            <?= __('These items are offered as a group order. You can order even if an item shows no stock — orders are fulfilled together by the club.') ?>
        <?php endif; ?>
    </div>
    <?php foreach ($groupOrderProducts as $product): ?>
    <?= $this->element('meet_registration/product_card', [
        'product'        => $product,
        'productPhotos'  => $product->store_product_photos ?? [],
        'variants'       => $product->store_product_variants ?? [],
        'savedSelection' => $savedGroup[$product->id] ?? [],
        'isGroupOrder'   => true,
        'fieldPrefix'    => 'store_group',
    ]) ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<!-- Running subtotal -->
<div class="alert alert-secondary py-2 small mb-3" id="store-subtotal-alert">
    <?= __('Store subtotal:') ?>
    <strong id="store-subtotal"><?= $this->Number->currency(0) ?></strong>
</div>

<?php endif; ?>

<div class="d-flex gap-2 flex-wrap mt-2">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary" formnovalidate>
        <i class="bi bi-arrow-left me-1"></i><?= __('Back') ?>
    </button>
    <button type="submit" name="_wizard_action" value="save_for_later" class="btn btn-outline-secondary" formnovalidate>
        <i class="bi bi-floppy me-1"></i><?= __('Save for Later') ?>
    </button>
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary ms-auto">
        <?= __('Continue to Review') ?><i class="bi bi-arrow-right ms-1"></i>
    </button>
</div>

<?= $this->Form->end() ?>

<?php if ($hasAny): ?>
<script>
(function () {
    document.querySelectorAll('.variant-cb').forEach(function (cb) {
        cb.addEventListener('change', function () {
            var wrapper = document.getElementById(this.dataset.qtyId);
            if (!wrapper) return;
            var inp = wrapper.querySelector('.variant-qty');
            if (this.checked) {
                wrapper.classList.remove('d-none');
                if (inp && (parseInt(inp.value, 10) || 0) < 1) { inp.value = 1; }
            } else {
                wrapper.classList.add('d-none');
                if (inp) { inp.value = 0; }
            }
            updateSubtotal();
        });
    });

    document.querySelectorAll('.variant-qty').forEach(function (inp) {
        inp.addEventListener('input', updateSubtotal);
    });

    function computeSubtotal() {
        var total = 0;
        document.querySelectorAll('.variant-cb:checked').forEach(function (cb) {
            var wrapper = document.getElementById(cb.dataset.qtyId);
            if (!wrapper) return;
            var inp   = wrapper.querySelector('.variant-qty');
            var qty   = inp ? (parseInt(inp.value, 10) || 1) : 1;
            var price = parseFloat(cb.dataset.price) || 0;
            total += price * qty;
        });
        return total;
    }

    function formatCurrency(amount) {
        return amount.toLocaleString('<?= $this->request->getParam('lang') ?: 'en-CA' ?>', {
            style: 'currency', currency: 'CAD', minimumFractionDigits: 2
        });
    }

    function updateSubtotal() {
        var el = document.getElementById('store-subtotal');
        if (el) { el.textContent = formatCurrency(computeSubtotal()); }
    }

    updateSubtotal();
}());
</script>
<?php endif; ?>
