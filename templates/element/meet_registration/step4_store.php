<?php
/**
 * Step 4 — Store Product Selection (optional step).
 *
 * Section 1: Regular Store Orders — in-stock products from meets_store_products.
 * Section 2: Group Orders — products from the meet's open group order.
 *
 * Form data format: {prefix}[productId][variantId] = quantity  (0 = not ordered)
 *
 * @var \App\View\AppView $this
 * @var array       $storeProducts      Regular StoreProduct entities
 * @var array       $groupOrderProducts Group-order StoreProduct entities
 * @var object|null $storeGroupOrder    Open StoreGroupOrder entity, or null
 * @var array       $wizardData
 * @var string      $wizardBase
 * @var int         $meetId
 * @var string      $csrfToken
 */

use App\Lib\LocalDate;

$stepStore = $wizardData['step_store'] ?? [];

// Normalise saved data: old format was [productId => variantId]; new format is [productId => [variantId => qty]]
$normalise = function (array $raw): array {
    $out = [];
    foreach ($raw as $pid => $val) {
        if (is_array($val)) {
            $out[$pid] = $val;                                   // new format
        } else {
            $vid = (int)$val;
            $out[$pid] = $vid > 0 ? [$vid => 1] : [];           // old format → qty 1
        }
    }
    return $out;
};

$savedRegular = $normalise($stepStore['store_regular'] ?? $stepStore['store'] ?? []);
$savedGroup   = $normalise($stepStore['store_group']   ?? []);

$deadlineDisplay = ($storeGroupOrder !== null && $storeGroupOrder->deadline !== null)
    ? LocalDate::moment($storeGroupOrder->deadline, \IntlDateFormatter::LONG)
    : null;

$hasRegular = !empty($storeProducts);
$hasGroup   = $storeGroupOrder !== null && !empty($groupOrderProducts);
?>
<p class="text-muted small mb-4">
    <?= __('Select the items you wish to purchase with your registration. You can choose multiple variants and adjust quantities for each.') ?>
</p>

<form method="post" action="<?= h($wizardBase) ?>/<?= $step ?>" id="store-form">
    <input type="hidden" name="_csrfToken" value="<?= h($csrfToken) ?>">

    <?php if (!$hasRegular && !$hasGroup): ?>
    <div class="alert alert-info"><?= __('No store items are currently available for this meet.') ?></div>
    <?php endif; ?>

    <?php if ($hasRegular): ?>
    <!-- ===== SECTION 1: Regular Store Orders ===== -->
    <div class="mb-4">
        <?php if ($hasGroup): ?>
        <h6 class="fw-semibold mb-1">
            <i class="bi bi-cart me-1" aria-hidden="true"></i><?= __('Available for Purchase') ?>
        </h6>
        <p class="text-muted small mb-3">
            <?= __('These in-stock items can be purchased directly with your registration.') ?>
        </p>
        <?php endif; ?>

        <?php foreach ($storeProducts as $product): ?>
        <?= $this->element('meet_registration/product_card', [
            'product'       => $product,
            'productPhotos' => $product->store_product_photos ?? [],
            'variants'      => $product->store_product_variants ?? [],
            'savedSelection'=> $savedRegular[$product->id] ?? [],
            'isGroupOrder'  => false,
            'fieldPrefix'   => 'store_regular',
            'availableByVariant' => $availableStock ?? [],
        ]) ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?php if ($hasGroup): ?>
    <!-- ===== SECTION 2: Group Orders ===== -->
    <div class="mb-4">
        <?php if ($hasRegular): ?><hr class="my-3"><?php endif; ?>
        <h6 class="fw-semibold mb-1">
            <i class="bi bi-people me-1" aria-hidden="true"></i><?= __('Group Order') ?>
        </h6>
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
            'product'       => $product,
            'productPhotos' => $product->store_product_photos ?? [],
            'variants'      => $product->store_product_variants ?? [],
            'savedSelection'=> $savedGroup[$product->id] ?? [],
            'isGroupOrder'  => true,
            'fieldPrefix'   => 'store_group',
        ]) ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <?= $this->element('store_subtotal') ?>

    <div class="d-flex gap-2 flex-wrap mt-2">
        <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> <?= __('Back') ?>
        </button>
        <button type="submit" name="_wizard_action" value="save_for_later" class="btn btn-outline-secondary">
            <i class="bi bi-floppy me-1"></i> <?= __('Save for Later') ?>
        </button>
        <button type="submit" name="_wizard_action" value="next" class="btn btn-primary ms-auto">
            <?= __('Continue to Review') ?> <i class="bi bi-arrow-right ms-1"></i>
        </button>
    </div>
</form>
