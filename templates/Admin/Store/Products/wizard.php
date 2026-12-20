<?php
/**
 * @var \App\View\AppView $this
 * @var int $step
 * @var int $totalSteps
 * @var array $wizardData
 * @var string $wizardBase
 */
$this->assign('title', __('New Product Wizard'));

$stepTitles = [
    1 => __('Basic Info'),
    2 => __('Variants'),
    3 => __('Review'),
];
$d1 = $wizardData['step1'] ?? [];
$d2 = $wizardData['step2'] ?? [];
?>

<!-- Progress -->
<div class="mb-4">
    <div class="d-flex justify-content-between mb-1">
        <?php for ($i = 1; $i <= $totalSteps; $i++): ?>
        <div class="text-center flex-fill">
            <span class="badge rounded-pill <?= $i < $step ? 'text-bg-success' : ($i === $step ? 'text-bg-primary' : 'text-bg-secondary') ?> fs-6 px-3">
                <?= $i < $step ? '<i class="bi bi-check"></i>' : $i ?>
            </span>
            <div class="small mt-1 <?= $i === $step ? 'fw-semibold' : 'text-muted' ?>"><?= $stepTitles[$i] ?></div>
        </div>
        <?php endfor; ?>
    </div>
    <div class="progress" style="height:4px">
        <div class="progress-bar" style="width:<?= (($step - 1) / ($totalSteps - 1)) * 100 ?>%"></div>
    </div>
</div>

<?php if ($step === 1): ?>
<!-- ── STEP 1: Basic Info ─────────────────────────────────── -->
<?= $this->Form->create(null, ['url' => $wizardBase . '/1', 'method' => 'post', 'type' => 'file']) ?>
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
                        <label class="form-label" for="base-price"><?= __('Base Price ($)') ?></label>
                        <input type="number" name="base_price" id="base-price" class="form-control"
                               value="<?= h($d1['base_price'] ?? '') ?>" min="0" step="0.01">
                        <div class="form-text"><?= __('Default price — can be overridden per variant.') ?></div>
                    </div>
                    <div class="col-md-6 d-flex align-items-end pb-2">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_active" id="is-active" value="1"
                                   <?= ($d1['is_active'] ?? '1') ? 'checked' : '' ?>>
                            <label class="form-check-label" for="is-active"><?= __('Active (visible in store)') ?></label>
                        </div>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label"><?= __('Product Photo') ?> <small class="text-muted"><?= __('(optional — can be added later)') ?></small></label>
                    <?php if (!empty($d1['_tmp_photo_client_name'])): ?>
                    <div class="alert alert-success py-2 mb-2 small">
                        <i class="bi bi-check-circle"></i>
                        <?= __('Photo selected: {0}. Choose another to replace it, or leave this blank to keep it.', h($d1['_tmp_photo_client_name'])) ?>
                    </div>
                    <?php endif; ?>
                    <?= $this->element('photo_upload', ['entity' => $product]) ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $product,
                    'field'    => 'description',
                    'label'    => __('Description'),
                    'type'     => 'textarea',
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
            <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
        </button>
        <?= $this->Html->link(__('Cancel'), '/admin/store/products', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>

<?php elseif ($step === 2): ?>
<!-- ── STEP 2: Variants ───────────────────────────────────── -->
<?= $this->Form->create(null, ['url' => $wizardBase . '/2', 'method' => 'post']) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold d-flex align-items-center">
                <?= __('Variants') ?>
                <button type="button" class="btn btn-sm btn-outline-primary ms-auto" id="addVariantRow">
                    <i class="bi bi-plus-lg"></i> <?= __('Add Row') ?>
                </button>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                <table class="table table-sm mb-0" id="variantsTable">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Size') ?></th>
                            <?php // Colour is translated, so it is asked once per language. ?>
                            <?php foreach ($configuredLocales as $locale): ?>
                            <th><?= __('Colour ({0})', strtoupper($locale)) ?></th>
                            <?php endforeach; ?>
                            <th><?= __('Price Override ($)') ?></th>
                            <th><?= __('Stock Qty') ?></th>
                            <th style="width:40px"></th>
                        </tr>
                    </thead>
                    <tbody id="variantRows">
                        <?php
                        $existingVariants = $d2['variants'] ?? [['size'=>'','price'=>'','quantity'=>'']];
                        foreach ($existingVariants as $vi => $vd):
                        ?>
                        <tr class="variant-row">
                            <td><input type="text" name="variants[<?= $vi ?>][size]" class="form-control form-control-sm" value="<?= h($vd['size'] ?? '') ?>" placeholder="<?= __('e.g. Large') ?>"></td>
                            <?php foreach ($configuredLocales as $locale): ?>
                            <td><input type="text" name="variants[<?= $vi ?>][_translations][<?= h($locale) ?>][color]" class="form-control form-control-sm" value="<?= h($vd['_translations'][$locale]['color'] ?? '') ?>" placeholder="<?= __('e.g. Red') ?>" aria-label="<?= __('Colour ({0})', strtoupper($locale)) ?>"></td>
                            <?php endforeach; ?>
                            <td><input type="number" name="variants[<?= $vi ?>][price]" class="form-control form-control-sm" value="<?= h($vd['price'] ?? '') ?>" min="0" step="0.01" placeholder="<?= h($d1['base_price'] ?? '') ?>"></td>
                            <td><input type="number" name="variants[<?= $vi ?>][quantity]" class="form-control form-control-sm" value="<?= h($vd['quantity'] ?? 0) ?>" min="0"></td>
                            <td><button type="button" class="btn btn-sm btn-outline-danger remove-variant-row" title="<?= __('Remove') ?>"><i class="bi bi-x-lg"></i></button></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <p class="p-3 mb-0 text-muted small">
                    <i class="bi bi-info-circle"></i>
                    <?= __('Leave both Size and Colour blank to create a single default variant. Variant photos can be added after the product is created.') ?>
                </p>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
        </button>
        <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
            <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
        </button>
    </div>
</div>
<?= $this->Form->end() ?>

<script>
(function () {
    var rowIndex = <?= count($existingVariants) ?>;
    var basePricePlaceholder = '<?= h($d1['base_price'] ?? '') ?>';
    var locales = <?= json_encode(array_values($configuredLocales)) ?>;
    var colourPlaceholder = <?= json_encode(__('e.g. Red')) ?>;
    var colourLabel = <?= json_encode(__('Colour ({0})')) ?>;

    function colourCells(idx) {
        return locales.map(function (locale) {
            var input = document.createElement('input');
            input.type = 'text';
            input.name = 'variants[' + idx + '][_translations][' + locale + '][color]';
            input.className = 'form-control form-control-sm';
            input.placeholder = colourPlaceholder;
            input.setAttribute('aria-label', colourLabel.replace('{0}', locale.toUpperCase()));
            return '<td>' + input.outerHTML + '</td>';
        }).join('');
    }

    function makeRow(idx) {
        return '<tr class="variant-row">' +
            '<td><input type="text" name="variants[' + idx + '][size]" class="form-control form-control-sm" placeholder="' + <?= json_encode(h(__('e.g. Large'))) ?> + '"></td>' +
            colourCells(idx) +
            '<td><input type="number" name="variants[' + idx + '][price]" class="form-control form-control-sm" min="0" step="0.01" placeholder="' + basePricePlaceholder + '"></td>' +
            '<td><input type="number" name="variants[' + idx + '][quantity]" class="form-control form-control-sm" value="0" min="0"></td>' +
            '<td><button type="button" class="btn btn-sm btn-outline-danger remove-variant-row" title="' + <?= json_encode(h(__('Remove'))) ?> + '"><i class="bi bi-x-lg"></i></button></td>' +
            '</tr>';
    }

    document.getElementById('addVariantRow').addEventListener('click', function () {
        document.getElementById('variantRows').insertAdjacentHTML('beforeend', makeRow(rowIndex++));
    });

    document.getElementById('variantRows').addEventListener('click', function (e) {
        var btn = e.target.closest('.remove-variant-row');
        if (btn) {
            var rows = document.querySelectorAll('#variantRows .variant-row');
            if (rows.length > 1) {
                btn.closest('tr').remove();
            }
        }
    });
})();
</script>

<?php elseif ($step === 3): ?>
<!-- ── STEP 3: Review ─────────────────────────────────────── -->
<?= $this->Form->create(null, ['url' => $wizardBase . '/3', 'method' => 'post']) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Product Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <?php foreach ($configuredLocales as $locale): ?>
                    <dt class="col-sm-4"><?= __('Name ({0})', strtoupper($locale)) ?></dt>
                    <dd class="col-sm-8"><?= h($d1['_translations'][$locale]['name'] ?? '—') ?></dd>
                    <?php endforeach; ?>
                    <dt class="col-sm-4"><?= __('Base Price') ?></dt>
                    <dd class="col-sm-8"><?= !empty($d1['base_price']) ? $this->Number->currency($d1['base_price']) : '—' ?></dd>
                    <dt class="col-sm-4"><?= __('Active') ?></dt>
                    <dd class="col-sm-8"><?= !empty($d1['is_active']) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-4"><?= __('Photo') ?></dt>
                    <dd class="col-sm-8"><?= !empty($d1['_tmp_photo_client_name']) ? '<span class="badge text-bg-success">' . h($d1['_tmp_photo_client_name']) . '</span>' : '<span class="text-muted">' . __('None') . '</span>' ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Variants') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr><th><?= __('Size') ?></th><th><?= __('Colour') ?></th><th><?= __('Price Override') ?></th><th><?= __('Stock') ?></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($d2['variants'] ?? [] as $vd): ?>
                        <?php
                        $colours = array_filter(array_map(fn($t) => trim((string)($t['color'] ?? '')), $vd['_translations'] ?? []));
                        if (empty($vd['size']) && !$colours) continue;
                        ?>
                        <tr>
                            <td><?= h($vd['size'] ?: '—') ?></td>
                            <td><?= $colours ? h(implode(' / ', array_unique($colours))) : '—' ?></td>
                            <td><?= $vd['price'] ? $this->Number->currency($vd['price']) : '<span class="text-muted small">' . __('base') . '</span>' ?></td>
                            <td><?= h($vd['quantity'] ?? 0) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
        </button>
        <button type="submit" name="_wizard_action" value="create" class="btn btn-success">
            <i class="bi bi-check-lg"></i> <?= __('Create Product') ?>
        </button>
    </div>
</div>
<?= $this->Form->end() ?>
<?php endif; ?>
