<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreProduct $product
 * @var array  $reasons           [id => name]
 * @var array  $configuredLocales e.g. ['en', 'fr']
 */
$this->assign('title', __('{0}: {1}', __('Adjust Quantities'), hd($product->name ?? '')));
$variants  = $product->store_product_variants ?? [];
$locales   = $configuredLocales ?? ['en'];
$csrfToken = (string)$this->request->getAttribute('csrfToken');
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back to Product'), '/admin/store/products/view/' . $product->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<?= $this->Form->create(null, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">

    <!-- Variant adjustment table -->
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold d-flex align-items-center">
                <span><?= __('Variant Quantities') ?></span>
                <span class="text-muted fw-normal small ms-auto"><?= hd($product->name ?? '') ?></span>
            </div>
            <?php if (empty($variants)): ?>
            <div class="card-body">
                <p class="text-muted mb-0"><?= __('This product has no variants.') ?></p>
            </div>
            <?php else: ?>
            <div class="card-body p-0">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width:52px"></th>
                            <th><?= __('Variant') ?></th>
                            <th class="text-center" style="width:110px"><?= __('Current Qty') ?></th>
                            <th class="text-center" style="width:140px"><?= __('Adjustment') ?></th>
                            <th class="text-center" style="width:110px"><?= __('New Qty') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($variants as $variant): ?>
                    <?php
                        $photo   = $variant->store_product_photos[0]->file_path ?? null;
                        $label   = trim(($variant->size ?? '') . ' ' . ($variant->color ?? '')) ?: __('Default');
                        $currQty = (int)($variant->quantity ?? 0);
                    ?>
                    <tr>
                        <td class="text-center ps-3">
                            <?php if ($photo): ?>
                            <img src="<?= h($photo) ?>" alt="" class="img-thumbnail"
                                 style="width:40px;height:40px;object-fit:cover">
                            <?php else: ?>
                            <i class="bi bi-bag fs-5 text-muted"></i>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="fw-semibold"><?= hd($label) ?></span>
                            <?php if ($variant->price): ?>
                            <br><small class="text-muted"><?= $this->Number->currency($variant->price) ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <span class="badge text-bg-secondary fs-6 font-monospace curr-qty"
                                  data-qty="<?= $currQty ?>"><?= $currQty ?></span>
                        </td>
                        <td class="text-center">
                            <input type="number"
                                   name="adjustments[<?= $variant->id ?>]"
                                   value="0"
                                   class="form-control form-control-sm text-center font-monospace adj-input"
                                   data-variant="<?= $variant->id ?>"
                                   data-curr="<?= $currQty ?>"
                                   style="width:110px;margin:0 auto"
                                   step="1">
                        </td>
                        <td class="text-center">
                            <span class="badge fs-6 font-monospace new-qty text-bg-secondary"
                                  id="new-qty-<?= $variant->id ?>"><?= $currQty ?></span>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Reason -->
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Reason') ?></div>
            <div class="card-body">
                <label class="form-label" for="reason-id">
                    <?= __('Reason for adjustment') ?> <span class="text-danger">*</span>
                </label>
                <div class="input-group">
                    <select name="reason_id" id="reason-id" class="form-select" required>
                        <option value=""><?= __('-- Select a reason --') ?></option>
                        <?php foreach ($reasons as $id => $name): ?>
                        <option value="<?= h($id) ?>"><?= h($name) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-outline-secondary" id="add-reason-btn"
                            data-bs-toggle="modal" data-bs-target="#newReasonModal"
                            title="<?= __('Add a new reason') ?>">
                        <i class="bi bi-plus-lg"></i>
                    </button>
                </div>
                <div class="form-text"><?= __('This reason will be recorded for all variant adjustments in this batch.') ?></div>
            </div>
        </div>
    </div>

<!-- ── New Reason Modal ─────────────────────────────────────────────────────── -->
<div class="modal fade" id="newReasonModal" tabindex="-1" aria-labelledby="newReasonModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="newReasonModalLabel">
                    <i class="bi bi-plus-circle me-1"></i><?= __('New Inventory Movement Reason') ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <div id="reason-modal-error" class="alert alert-danger d-none" role="alert"></div>
                <?php foreach ($locales as $locale): ?>
                <div class="mb-3">
                    <label class="form-label" for="new-reason-name-<?= h($locale) ?>">
                        <?= __('Name') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                    </label>
                    <input type="text"
                           id="new-reason-name-<?= h($locale) ?>"
                           class="form-control reason-name-input"
                           data-locale="<?= h($locale) ?>"
                           placeholder="<?= h(__('e.g. Restock, Damage, Shrinkage')) ?>">
                </div>
                <?php endforeach; ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="save-reason-btn">
                    <span id="save-reason-spinner" class="spinner-border spinner-border-sm me-1 d-none"></span>
                    <i class="bi bi-check-lg me-1" id="save-reason-icon"></i><?= __('Save Reason') ?>
                </button>
            </div>
        </div>
    </div>
</div>

    <!-- Submit -->
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary" <?= empty($variants) || empty($reasons) ? 'disabled' : '' ?>>
            <i class="bi bi-check-lg me-1"></i><?= __('Apply Adjustments') ?>
        </button>
        <?= $this->Html->link(__('Cancel'), '/admin/store/products/view/' . $product->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>

<script>
(function () {
    // ── Live "new qty" preview ────────────────────────────────────────────────
    document.querySelectorAll('.adj-input').forEach(function (input) {
        function update() {
            var curr   = parseInt(input.dataset.curr, 10) || 0;
            var delta  = parseInt(input.value, 10) || 0;
            var newQty = Math.max(0, curr + delta);
            var badge  = document.getElementById('new-qty-' + input.dataset.variant);
            if (!badge) { return; }
            badge.textContent = newQty;
            badge.className   = 'badge fs-6 font-monospace new-qty ' + (
                delta > 0 ? 'text-bg-success' :
                delta < 0 ? 'text-bg-danger'  : 'text-bg-secondary'
            );
        }
        input.addEventListener('input', update);
        update();
    });

    // ── Quick-add reason via AJAX ─────────────────────────────────────────────
    var CSRF        = <?= json_encode($csrfToken) ?>;
    var QUICK_URL   = '/admin/store/inventory-movement-reasons/quick-add';

    var modal       = document.getElementById('newReasonModal');
    var saveBtn     = document.getElementById('save-reason-btn');
    var spinner     = document.getElementById('save-reason-spinner');
    var icon        = document.getElementById('save-reason-icon');
    var errorEl     = document.getElementById('reason-modal-error');
    var reasonSel   = document.getElementById('reason-id');

    // Clear fields and errors each time the modal opens
    if (modal) {
        modal.addEventListener('show.bs.modal', function () {
            errorEl.classList.add('d-none');
            errorEl.textContent = '';
            modal.querySelectorAll('.reason-name-input').forEach(function (inp) {
                inp.value = '';
                inp.classList.remove('is-invalid');
            });
        });

        // Focus first name input when modal is fully shown
        modal.addEventListener('shown.bs.modal', function () {
            var first = modal.querySelector('.reason-name-input');
            if (first) { first.focus(); }
        });
    }

    if (saveBtn) {
        saveBtn.addEventListener('click', function () {
            errorEl.classList.add('d-none');

            // Collect names from all locale inputs
            var fd = new FormData();
            fd.append('_csrfToken', CSRF);
            var hasName = false;
            modal.querySelectorAll('.reason-name-input').forEach(function (inp) {
                var locale = inp.dataset.locale;
                var val    = inp.value.trim();
                if (val) { hasName = true; }
                fd.append('_translations[' + locale + '][name]', val);
            });

            if (!hasName) {
                errorEl.textContent = <?= json_encode(__('Please enter a name for the reason.')) ?>;
                errorEl.classList.remove('d-none');
                return;
            }

            // Show spinner
            saveBtn.disabled = true;
            spinner.classList.remove('d-none');
            icon.classList.add('d-none');

            fetch(QUICK_URL, { method: 'POST', body: fd })
                .then(function (r) { return r.json(); })
                .then(function (json) {
                    if (json.success) {
                        // Add new option and select it
                        var opt = document.createElement('option');
                        opt.value       = json.id;
                        opt.textContent = json.name;
                        opt.selected    = true;
                        reasonSel.appendChild(opt);

                        // Close modal
                        bootstrap.Modal.getInstance(modal).hide();
                    } else {
                        errorEl.textContent = json.error || <?= json_encode(__('An error occurred.')) ?>;
                        errorEl.classList.remove('d-none');
                    }
                })
                .catch(function () {
                    errorEl.textContent = <?= json_encode(__('Could not connect. Please try again.')) ?>;
                    errorEl.classList.remove('d-none');
                })
                .finally(function () {
                    saveBtn.disabled = false;
                    spinner.classList.add('d-none');
                    icon.classList.remove('d-none');
                });
        });
    }
}());
</script>
