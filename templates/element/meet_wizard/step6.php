<?php
/**
 * Step 6: Store Products — select products available during meet swimmer registration
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \Cake\ORM\ResultSet $storeProducts
 * @var int $step
 * @var string $wizardBase
 * @var int|null $meetId
 */
$d                 = $wizardData["step6"] ?? [];
$selectedRegular   = array_map('strval', $d['regular_product_ids'] ?? []);
$selectedGroup     = array_map('strval', $d['group_product_ids'] ?? []);
$deadline          = $d['deadline'] ?? '';
$storeLocked       = !empty($wizardData['_locks']['store']);

// Partition products: in-stock = at least one variant with quantity > 0
$inStockProducts  = [];
$allProducts      = [];
foreach ($storeProducts as $product) {
    $allProducts[] = $product;
    $hasStock = false;
    foreach ($product->store_product_variants ?? [] as $v) {
        if (($v->quantity ?? 0) > 0) {
            $hasStock = true;
            break;
        }
    }
    if ($hasStock) {
        $inStockProducts[] = $product;
    }
}
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post']) ?>

<?php if ($storeLocked): ?>
<div class="alert alert-warning d-flex gap-2 align-items-start py-2 mb-3">
    <i class="bi bi-lock-fill mt-1 flex-shrink-0"></i>
    <div>
        <strong><?= __('Store product offerings are locked') ?></strong><br>
        <span class="small">
            <?= __('Swimmers have already placed store orders for this meet. To change the product offerings, you must first review and cancel/refund any existing orders.') ?>
            <?php if ($meetId): ?>
            &nbsp;<?= $this->Html->link(
                '<i class="bi bi-bag-x me-1"></i>' . __('Manage Store Orders'),
                ['controller' => 'Meets', 'action' => 'storeOrders', $meetId, 'prefix' => 'Admin/Meet'],
                ['class' => 'alert-link fw-semibold', 'escapeTitle' => false, 'target' => '_blank']
            ) ?>
            <?php endif; ?>
        </span>
    </div>
</div>
<?php endif; ?>

<p class="text-muted small">
    <?= __('Select which store products swimmers can purchase when registering for this meet.') ?>
    <?= __('In-stock items can be offered for immediate purchase; any product can be offered as a group order with a configurable deadline.') ?>
</p>

<?php if ($storeLocked): ?><fieldset disabled style="opacity:.6"><?php endif; ?>

<!-- ===== SECTION 1: Regular Store Orders ===== -->
<div class="card mb-4">
    <div class="card-header d-flex align-items-center">
        <span>
            <i class="bi bi-cart me-2" aria-hidden="true"></i>
            <strong><?= __('Regular Store Orders') ?></strong>
        </span>
        <span class="ms-auto badge bg-secondary"><?= __('In-stock items only') ?></span>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-3">
            <?= __('These products are available for immediate purchase during registration. Only products with available inventory are shown here.') ?>
        </p>

        <?php if (empty($inStockProducts)): ?>
        <div class="alert alert-info mb-0">
            <?= __('No in-stock products found.') ?>
            <?= $this->Html->link(__('Manage store products'), '/admin/store/products', ['class' => 'alert-link']) ?>
        </div>
        <?php else: ?>
        <div class="row g-3">
            <?php foreach ($inStockProducts as $product):
                $pid     = (string)$product->id;
                $checked = in_array($pid, $selectedRegular);
                // Sum available stock across all variants
                $totalStock = 0;
                foreach ($product->store_product_variants ?? [] as $v) {
                    $totalStock += (int)($v->quantity ?? 0);
                }
            ?>
            <div class="col-md-4 col-lg-3">
                <label class="card h-100 <?= $checked ? 'border-primary' : '' ?>"
                       style="cursor:pointer" id="reg-card-<?= $pid ?>">
                    <div class="card-body d-flex flex-column">
                        <?php if ($product->photo_url): ?>
                        <img src="<?= h($product->photo_url) ?>" alt=""
                             class="img-fluid rounded mb-2" style="max-height:120px;object-fit:cover">
                        <?php else: ?>
                        <div class="bg-light rounded mb-2 d-flex align-items-center justify-content-center" style="height:80px">
                            <i class="bi bi-bag fs-3 text-muted"></i>
                        </div>
                        <?php endif; ?>
                        <div class="form-check mt-auto">
                            <input class="form-check-input reg-checkbox" type="checkbox"
                                   name="regular_product_ids[]"
                                   value="<?= h($pid) ?>"
                                   id="reg-<?= $pid ?>"
                                   <?= $checked ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold" for="reg-<?= $pid ?>">
                                <?= h($product->name) ?>
                            </label>
                        </div>
                        <div class="small text-muted mt-1">
                            <?php if ((float)$product->base_price): ?>
                            <?= $this->Number->currency($product->base_price) ?>
                            &nbsp;·&nbsp;
                            <?php endif; ?>
                            <?= __n('{0} in stock', '{0} in stock', $totalStock, $totalStock) ?>
                        </div>
                    </div>
                </label>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ===== SECTION 2: Group Orders ===== -->
<div class="card mb-4">
    <div class="card-header d-flex align-items-center">
        <span>
            <i class="bi bi-people me-2" aria-hidden="true"></i>
            <strong><?= __('Group Orders') ?></strong>
        </span>
        <span class="ms-auto badge bg-secondary"><?= __('All active products') ?></span>
    </div>
    <div class="card-body">
        <p class="text-muted small mb-3">
            <?= __('Group orders allow swimmers to collectively order products up to a set deadline. Useful for custom team gear or pre-order items.') ?>
        </p>

        <div class="mb-4">
            <label class="form-label fw-semibold" for="group-deadline">
                <?= __('Order Deadline') ?>
            </label>
            <input type="datetime-local"
                   class="form-control"
                   style="max-width:280px"
                   id="group-deadline"
                   name="deadline"
                   value="<?= h($deadline) ?>">
            <div class="form-text">
                <?= __('Registrations after this date will not be able to place group orders. Leave blank to allow ordering at any time.') ?>
            </div>
        </div>

        <?php if (empty($allProducts)): ?>
        <div class="alert alert-info mb-0">
            <?= __('No active store products found.') ?>
            <?= $this->Html->link(__('Add a product'), '/admin/store/products/add', ['class' => 'alert-link']) ?>
            <?= __('first, then come back to this step.') ?>
        </div>
        <?php else: ?>
        <div class="row g-3">
            <?php foreach ($allProducts as $product):
                $pid     = (string)$product->id;
                $checked = in_array($pid, $selectedGroup);
            ?>
            <div class="col-md-4 col-lg-3">
                <label class="card h-100 <?= $checked ? 'border-success' : '' ?>"
                       style="cursor:pointer" id="grp-card-<?= $pid ?>">
                    <div class="card-body d-flex flex-column">
                        <?php if ($product->photo_url): ?>
                        <img src="<?= h($product->photo_url) ?>" alt=""
                             class="img-fluid rounded mb-2" style="max-height:120px;object-fit:cover">
                        <?php else: ?>
                        <div class="bg-light rounded mb-2 d-flex align-items-center justify-content-center" style="height:80px">
                            <i class="bi bi-bag fs-3 text-muted"></i>
                        </div>
                        <?php endif; ?>
                        <div class="form-check mt-auto">
                            <input class="form-check-input grp-checkbox" type="checkbox"
                                   name="group_product_ids[]"
                                   value="<?= h($pid) ?>"
                                   id="grp-<?= $pid ?>"
                                   <?= $checked ? 'checked' : '' ?>>
                            <label class="form-check-label fw-semibold" for="grp-<?= $pid ?>">
                                <?= h($product->name) ?>
                            </label>
                        </div>
                        <?php if ((float)$product->base_price): ?>
                        <div class="small text-muted mt-1"><?= $this->Number->currency($product->base_price) ?></div>
                        <?php endif; ?>
                    </div>
                </label>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if ($storeLocked): ?></fieldset><?php endif; ?>

<script>
(function () {
    document.querySelectorAll('.reg-checkbox').forEach(function (cb) {
        cb.addEventListener('change', function () {
            var card = document.getElementById('reg-card-' + this.value);
            card.classList.toggle('border-primary', this.checked);
        });
    });
    document.querySelectorAll('.grp-checkbox').forEach(function (cb) {
        cb.addEventListener('change', function () {
            var card = document.getElementById('grp-card-' + this.value);
            card.classList.toggle('border-success', this.checked);
        });
    });
})();
</script>

<div class="d-flex gap-2 mt-4">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
    </button>
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
        <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
    </button>
</div>
<?= $this->Form->end() ?>
