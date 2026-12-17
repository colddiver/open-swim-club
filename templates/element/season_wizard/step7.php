<?php
/**
 * Step 7: Store Products — select products available during season membership registration
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \Cake\ORM\ResultSet $storeProducts
 * @var int $step
 * @var string $wizardBase
 * @var bool $editMode
 */
$d               = $wizardData['step7'] ?? [];
$selectedRegular = array_map('strval', $d['regular_product_ids'] ?? []);
$selectedGroup   = array_map('strval', $d['group_product_ids']   ?? []);
$deadline        = $d['deadline'] ?? '';
// A group order whose deadline has already passed is silently hidden from
// registrants — warn the admin loudly so it isn't missed.
$deadlineTs       = $deadline !== '' ? strtotime($deadline) : false;
$deadlineIsPast   = $deadlineTs !== false && $deadlineTs < time();
$hasGroupSelected = !empty($selectedGroup);

// Partition products: in-stock = at least one variant with quantity > 0
$inStockProducts = [];
$allProducts     = [];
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

<p class="text-muted small">
    <?= __('Select which store products members can purchase when registering for this season.') ?>
    <?= __('In-stock items can be offered for immediate purchase; any product can be offered as a group order with a configurable deadline.') ?>
</p>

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
                $totalStock = 0;
                foreach ($product->store_product_variants ?? [] as $v) {
                    $totalStock += (int)($v->quantity ?? 0);
                }
            ?>
            <div class="col-md-4 col-lg-3">
                <label class="card h-100 <?= $checked ? 'border-primary' : '' ?>"
                       style="cursor:pointer" id="reg-card-<?= $pid ?>">
                    <div class="card-body d-flex flex-column">
                        <?php if ($product->photo_url ?? null): ?>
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
                                <?= hd($product->name) ?>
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
            <?= __('Group orders allow members to collectively order products up to a set deadline. Useful for custom team gear or pre-order items.') ?>
        </p>

        <div class="mb-4">
            <label class="form-label fw-semibold" for="group-deadline">
                <?= __('Order Deadline') ?> <span id="deadline-required-star" class="text-danger" style="display:none">*</span>
            </label>
            <input type="datetime-local"
                   class="form-control"
                   style="max-width:280px"
                   id="group-deadline"
                   name="deadline"
                   value="<?= h($deadline) ?>">
            <div class="form-text" id="deadline-help">
                <?= __('Required when group products are selected. Registrations after this date will not be able to place group orders.') ?>
            </div>

            <div id="deadline-past-alert"
                 class="alert alert-danger d-flex align-items-start gap-2 mt-3 mb-0 <?= ($deadlineIsPast && $hasGroupSelected) ? '' : 'd-none' ?>"
                 role="alert">
                <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0" aria-hidden="true"></i>
                <div>
                    <strong><?= __('This group-order deadline is in the past.') ?></strong><br>
                    <?= __('Registrants will NOT see these group items or be able to order them. Set a deadline in the future to reopen the group order.') ?>
                </div>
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
                        <?php if ($product->photo_url ?? null): ?>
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
                                <?= hd($product->name) ?>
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

<script>
(function () {
    var deadlineInput = document.getElementById('group-deadline');
    var deadlineStar  = document.getElementById('deadline-required-star');
    var pastAlert     = document.getElementById('deadline-past-alert');

    function anyGroupChecked() {
        return document.querySelectorAll('.grp-checkbox:checked').length > 0;
    }

    function syncDeadlineRequired() {
        var anyChecked = anyGroupChecked();
        deadlineInput.required = anyChecked;
        deadlineStar.style.display = anyChecked ? '' : 'none';
    }

    function syncDeadlinePast() {
        var val    = deadlineInput.value;
        var isPast = val !== '' && !isNaN(new Date(val).getTime()) && new Date(val) < new Date();
        pastAlert.classList.toggle('d-none', !(isPast && anyGroupChecked()));
    }

    document.querySelectorAll('.reg-checkbox').forEach(function (cb) {
        cb.addEventListener('change', function () {
            document.getElementById('reg-card-' + this.value).classList.toggle('border-primary', this.checked);
        });
    });
    document.querySelectorAll('.grp-checkbox').forEach(function (cb) {
        cb.addEventListener('change', function () {
            document.getElementById('grp-card-' + this.value).classList.toggle('border-success', this.checked);
            syncDeadlineRequired();
            syncDeadlinePast();
        });
    });
    deadlineInput.addEventListener('input', syncDeadlinePast);

    syncDeadlineRequired(); // enforce on page load if products were pre-selected
    syncDeadlinePast();     // surface a past deadline on load
}());
</script>

<div class="d-flex gap-2 mt-4">
    <?= $this->Form->hidden('_wizard_action', ['value' => 'next', 'id' => 'wizard-action-s7']) ?>
    <button type="submit" class="btn btn-outline-secondary"
            formnovalidate onclick="document.getElementById('wizard-action-s7').value='back'">
        <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
    </button>
    <button type="submit" class="btn btn-outline-primary" formnovalidate
            onclick="document.getElementById('wizard-action-s7').value='skip'">
        <?= __('Skip this step') ?>
    </button>
    <button type="submit" class="btn btn-primary">
        <?= __('Next: Review & Create') ?> <i class="bi bi-arrow-right"></i>
    </button>
</div>
<?= $this->Form->end() ?>
