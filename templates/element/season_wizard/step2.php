<?php
/**
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var array $feeTypes   Array of ClubFeeType entities
 */

use App\Lib\LocalDate;

$saved     = $wizardData['step2'] ?? [];
$savedFees = $saved['fees'] ?? [];

// Build fee type options + JS applies_to map
$feeTypeOptions  = ['' => __('-- Select Fee Type --')];
$feeTypeAppliesTo = []; // id => applies_to string, for JS
$govFeeTypeIdSet  = []; // governing-body fee type ids (now year-owned)
foreach ($feeTypes as $ft) {
    $feeTypeAppliesTo[$ft->id] = $ft->applies_to;
    // Governing-body fees are managed on the year (shown above), never per season.
    if (!empty($ft->is_governing_body_fee)) {
        $govFeeTypeIdSet[$ft->id] = true;
        continue;
    }
    $label = ($ft->translation('en')->description ?? $ft->description ?? $ft->code) . ' (' . $ft->code . ')';
    $feeTypeOptions[$ft->id]   = $label;
}

// Drop any stale per-season governing-body fees left in the session so they don't
// render as season fees (they are year-owned now). Removing them here means the
// next "Next" submit persists the cleaned list to the session.
$savedFees = array_filter($savedFees, fn($f) => empty($govFeeTypeIdSet[$f['fee_type_id'] ?? '']));

// Inherited governing-body fees (year-owned, editable here).
$govBodyYear   = $govBodyYear ?? null;
$govFeeTypes   = $govFeeTypes ?? [];
$govFeesByType = $govFeesByType ?? [];
$govBody       = $govBody ?? null;
$configuredLocales = \Cake\Core\Configure::read('App.configuredLocales', ['en']);
$primaryLoc = $configuredLocales[0] ?? 'en';
$bodyEntity = ($govBodyYear && !empty($govBodyYear->club_governing_body)) ? $govBodyYear->club_governing_body : $govBody;
$bodyName   = $bodyEntity ? ($bodyEntity->name ?? '') : '';
$stepUrl    = ($wizardBase ?? '/seasons/wizard') . '/2';
?>
<p class="text-muted">
    <?= __('Define the fee schedules that apply to this season. Each fee entry corresponds to a specific fee type (e.g. governing body registration, pool rental). Packages defined in step 4 will link to these fees.') ?>
</p>

<?php /* Governing-body fee editor — its OWN form (must NOT nest inside the wizard form below). */ ?>
<?php if ($govBodyYear): ?>
<div class="card border-info mb-3">
    <div class="card-header bg-info-subtle d-flex align-items-center gap-2">
        <span class="fw-semibold">
            <i class="bi bi-shield-check" aria-hidden="true"></i>
            <?= h($bodyName !== '' ? $bodyName : __('Governing body')) ?>
            <span class="text-muted small ms-1"><?= h($govBodyYear->year_label ?? '') ?>
                (<?= h(LocalDate::day($govBodyYear->start_date)) ?> &rarr; <?= h(LocalDate::day($govBodyYear->end_date)) ?>)</span>
        </span>
        <span class="d-flex gap-1 ms-auto">
            <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#wiz-add-gov-fee"><i class="bi bi-plus-lg"></i> <?= __('Quick add fee') ?></button>
            <?= $this->Html->link('<i class="bi bi-box-arrow-up-right"></i> ' . __('Manage'), '/admin/club/governing-bodies', ['class' => 'btn btn-sm btn-outline-secondary', 'target' => '_blank', 'escapeTitle' => false]) ?>
        </span>
    </div>
    <div class="card-body py-2">
        <p class="small text-muted mb-2">
            <?= __('These registration fees apply to the whole {0} season and are shared by every club season within it. Set or update the amounts here (or in the manager). Add only your club-specific fees, e.g. pool rental, below.', h(trim(($bodyName !== '' ? $bodyName . ' ' : '') . ($govBodyYear->year_label ?? '')))) ?>
        </p>
        <?php if (empty($govFeeTypes)): ?>
        <div class="alert alert-warning small mb-0"><?= __('No governing-body fee types yet — use "Quick add fee" to create one.') ?></div>
        <?php else: ?>
        <?= $this->Form->create(null, ['url' => '/admin/club/governing-body-years/save-fees/' . $govBodyYear->id]) ?>
        <input type="hidden" name="redirect" value="<?= h($stepUrl) ?>">
        <table class="table table-sm align-middle mb-2">
            <thead><tr><th><?= __('Fee') ?></th><th><?= __('Applies To') ?></th><th style="width:150px"><?= __('Amount ($)') ?></th></tr></thead>
            <tbody>
            <?php foreach ($govFeeTypes as $ft): ?>
            <?php $sched = $govFeesByType[$ft->id] ?? null; ?>
            <tr>
                <td><?= hd($ft->description ?? $ft->code ?? '') ?> <code class="small text-muted"><?= h($ft->code) ?></code></td>
                <td><span class="badge text-bg-secondary text-capitalize"><?= h($ft->applies_to) ?></span></td>
                <td><input type="number" step="0.01" min="0" class="form-control form-control-sm" name="fee[<?= (int)$ft->id ?>][amount]" value="<?= $sched ? h(number_format((float)$sched->amount, 2, '.', '')) : '' ?>" placeholder="<?= __('— not set —') ?>"></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <div class="text-end"><button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-save me-1"></i><?= __('Save governing-body fees') ?></button></div>
        <?= $this->Form->end() ?>
        <?php endif; ?>
    </div>
</div>

<?php /* Quick-add governing-body fee type — redirects back to this wizard step. */ ?>
<div class="modal fade" id="wiz-add-gov-fee" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <?= $this->Form->create(null, ['url' => '/admin/club/fee-types/quick-add']) ?>
            <input type="hidden" name="redirect" value="<?= h($stepUrl) ?>">
            <div class="modal-header">
                <h5 class="modal-title"><?= __('Add Governing-Body Fee') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <?php foreach ($configuredLocales as $loc): ?>
                <div class="mb-3">
                    <label class="form-label" for="translations-<?= h($loc) ?>-description"><?= __('Description') ?> <span class="badge bg-secondary"><?= strtoupper(h($loc)) ?></span></label>
                    <input id="translations-<?= h($loc) ?>-description" type="text" class="form-control" name="_translations[<?= h($loc) ?>][description]" maxlength="100" <?= $loc === $primaryLoc ? 'required' : '' ?>>
                </div>
                <?php endforeach; ?>
                <div>
                    <label class="form-label" for="wiz-applies-to"><?= __('Applies To') ?></label>
                    <select class="form-select" name="applies_to" id="wiz-applies-to">
                        <option value="swimmer"><?= __('Swimmer') ?></option>
                        <option value="coach"><?= __('Coach') ?></option>
                        <option value="club"><?= __('Club') ?></option>
                    </select>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="submit" class="btn btn-primary"><?= __('Add Fee Type') ?></button>
            </div>
            <?= $this->Form->end() ?>
        </div>
    </div>
</div>
<?php elseif ($govBody): ?>
<div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap gap-2">
    <span>
        <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
        <?= __('No {0} season covers this club season\'s dates, so its registration fees can\'t be applied here. Set one up first.', '<strong>' . h($bodyName) . '</strong>') ?>
    </span>
    <?= $this->Html->link('<i class="bi bi-box-arrow-up-right"></i> ' . __('Set up season'), '/admin/club/governing-bodies', ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'target' => '_blank', 'escapeTitle' => false]) ?>
</div>
<?php endif; ?>

<?= $this->Form->create(null, ['url' => $stepUrl, 'id' => 'wizard-step2']) ?>
<p>
    <?= $this->Html->link('<i class="bi bi-plus-circle"></i> ' . __('Manage Fee Types'), '/admin/club/fee-types', ['class' => 'btn btn-sm btn-outline-secondary', 'target' => '_blank', 'escapeTitle' => false]) ?>
</p>

<div id="fees-container">
<?php foreach ($savedFees as $feeIdx => $fee): ?>
<div class="card card-body bg-light mb-3 fee-row" data-fee-idx="<?= $feeIdx ?>">
    <!-- Stable schedule id so saving updates this fee in place instead of
         deleting + recreating it (keeps its id for anything that references it). -->
    <input type="hidden" name="fees[<?= $feeIdx ?>][id]" value="<?= h($fee['id'] ?? '') ?>">
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label" for="fee-<?= $feeIdx ?>-type"><?= __('Fee Type') ?></label>
            <select name="fees[<?= $feeIdx ?>][fee_type_id]" id="fee-<?= $feeIdx ?>-type" class="form-select fee-type-select">
                <?php foreach ($feeTypeOptions as $ftId => $ftName): ?>
                <option value="<?= h($ftId) ?>"<?= ($fee['fee_type_id'] ?? '') == $ftId ? ' selected' : '' ?>><?= h($ftName) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <?= $this->Form->control('fees.' . $feeIdx . '.amount', [
                'type' => 'number',
                'label' => __('Amount ($)'),
                'value' => $fee['amount'] ?? 0,
                'id' => 'fee-' . $feeIdx . '-amount',
                'min' => '0',
                'step' => '0.01',
            ]) ?>
        </div>
        <div class="col-md-2">
            <label class="form-label form-label-sm" for="fee-<?= $feeIdx ?>-valid-from"><?= __('Valid From') ?></label>
            <input type="date" name="fees[<?= $feeIdx ?>][valid_from]" id="fee-<?= $feeIdx ?>-valid-from"
                   value="<?= h($fee['valid_from'] ?? '') ?>" class="form-control fee-valid-from">
        </div>
        <div class="col-md-2">
            <label class="form-label form-label-sm" for="fee-<?= $feeIdx ?>-valid-until"><?= __('Valid Until') ?></label>
            <input type="date" name="fees[<?= $feeIdx ?>][valid_until]" id="fee-<?= $feeIdx ?>-valid-until"
                   value="<?= h($fee['valid_until'] ?? '') ?>" class="form-control fee-valid-until">
        </div>
        <div class="col-md-1 d-flex align-items-end pb-1">
            <button type="button" class="btn btn-sm btn-danger remove-fee-btn" aria-label="<?= __('Remove') ?>">
                <span class="bi bi-x" aria-hidden="true"></span>
            </button>
        </div>
    </div>
    <?php
        $savedAppliesTo = $feeTypeAppliesTo[$fee['fee_type_id'] ?? ''] ?? '';
        $nonRefVisible  = ($savedAppliesTo === 'swimmer') ? '' : ' d-none';
    ?>
    <div class="row g-2 mt-1 nonref-row<?= $nonRefVisible ?>">
        <div class="col-md-2">
            <label class="form-label form-label-sm" for="fee-<?= $feeIdx ?>-nonref"><?= __('Non-Refundable ($)') ?></label>
            <input type="number" name="fees[<?= $feeIdx ?>][non_refundable_amount]" id="fee-<?= $feeIdx ?>-nonref"
                   value="<?= h($fee['non_refundable_amount'] ?? 0) ?>" class="form-control form-control-sm" min="0" step="0.01">
        </div>
        <div class="col-md-2">
            <label class="form-label form-label-sm" for="fee-<?= $feeIdx ?>-nonref-after"><?= __('Non-Refundable After') ?></label>
            <input type="date" name="fees[<?= $feeIdx ?>][non_refundable_after]" id="fee-<?= $feeIdx ?>-nonref-after"
                   value="<?= h($fee['non_refundable_after'] ?? '') ?>" class="form-control form-control-sm">
        </div>
    </div>
</div>
<?php endforeach; ?>
</div>

<button type="button" class="btn btn-secondary mb-3" id="add-fee-btn">
    <span class="bi bi-plus" aria-hidden="true"></span>
    <?= __('Add Fee') ?>
</button>

<div class="mt-3">
    <?= $this->Form->hidden('_wizard_action', ['value' => 'next', 'id' => 'wizard-action']) ?>
    <button type="submit" class="btn btn-secondary me-2"
            formnovalidate onclick="document.getElementById('wizard-action').value='back'">
        <span class="bi bi-chevron-left" aria-hidden="true"></span>
        <?= __('Back') ?>
    </button>
    <button type="submit" class="btn btn-primary">
        <span class="bi bi-chevron-right" aria-hidden="true"></span>
        <?= __('Next: Practice Schedule') ?>
    </button>
</div>
<?= $this->Form->end() ?>

<template id="fee-row-tpl">
<div class="card card-body bg-light mb-3 fee-row" data-fee-idx="__IDX__">
    <input type="hidden" name="fees[__IDX__][id]" value="">
    <div class="row g-2 align-items-end">
        <div class="col-md-5">
            <label class="form-label" for="fee-__IDX__-type"><?= __('Fee Type') ?></label>
            <select name="fees[__IDX__][fee_type_id]" id="fee-__IDX__-type" class="form-select fee-type-select">
                <?php foreach ($feeTypeOptions as $ftId => $ftName): ?>
                <option value="<?= h($ftId) ?>"><?= h($ftName) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-2">
            <label class="form-label" for="fee-__IDX__-amount"><?= __('Amount ($)') ?></label>
            <input type="number" name="fees[__IDX__][amount]" id="fee-__IDX__-amount"
                   value="0" class="form-control" min="0" step="0.01">
        </div>
        <div class="col-md-2">
            <label class="form-label form-label-sm" for="fee-__IDX__-valid-from"><?= __('Valid From') ?></label>
            <input type="date" name="fees[__IDX__][valid_from]" id="fee-__IDX__-valid-from"
                   value="" class="form-control fee-valid-from">
        </div>
        <div class="col-md-2">
            <label class="form-label form-label-sm" for="fee-__IDX__-valid-until"><?= __('Valid Until') ?></label>
            <input type="date" name="fees[__IDX__][valid_until]" id="fee-__IDX__-valid-until"
                   value="" class="form-control fee-valid-until">
        </div>
        <div class="col-md-1 d-flex align-items-end pb-1">
            <button type="button" class="btn btn-sm btn-danger remove-fee-btn" aria-label="<?= __('Remove') ?>">
                <span class="bi bi-x" aria-hidden="true"></span>
            </button>
        </div>
    </div>
    <div class="row g-2 mt-1 nonref-row d-none">
        <div class="col-md-2">
            <label class="form-label form-label-sm" for="fee-__IDX__-nonref"><?= __('Non-Refundable ($)') ?></label>
            <input type="number" name="fees[__IDX__][non_refundable_amount]" id="fee-__IDX__-nonref"
                   value="0" class="form-control form-control-sm" min="0" step="0.01">
        </div>
        <div class="col-md-2">
            <label class="form-label form-label-sm" for="fee-__IDX__-nonref-after"><?= __('Non-Refundable After') ?></label>
            <input type="date" name="fees[__IDX__][non_refundable_after]" id="fee-__IDX__-nonref-after"
                   value="" class="form-control form-control-sm">
        </div>
    </div>
</div>
</template>

<script>
(function () {
    'use strict';

    var APPLIES_TO = <?= json_encode($feeTypeAppliesTo) ?>;

    var container = document.getElementById('fees-container');
    var tpl       = document.getElementById('fee-row-tpl');
    var idx       = <?= json_encode(count($savedFees)) ?>;

    function toggleNonRef(row, feeTypeId) {
        var nonRefRow = row.querySelector('.nonref-row');
        if (APPLIES_TO[feeTypeId] === 'swimmer') {
            nonRefRow.classList.remove('d-none');
        } else {
            nonRefRow.classList.add('d-none');
        }
    }

    function bindRow(row) {
        row.querySelector('.remove-fee-btn').addEventListener('click', function () { row.remove(); });

        var select = row.querySelector('.fee-type-select');
        select.addEventListener('change', function () {
            toggleNonRef(row, this.value);
        });
    }

    function getLastDates() {
        var rows = container.querySelectorAll('.fee-row');
        if (!rows.length) return { from: '', until: '' };
        var last = rows[rows.length - 1];
        return {
            from:  last.querySelector('.fee-valid-from').value,
            until: last.querySelector('.fee-valid-until').value,
        };
    }

    container.querySelectorAll('.fee-row').forEach(bindRow);

    document.getElementById('add-fee-btn').addEventListener('click', function () {
        var html = tpl.innerHTML.replace(/__IDX__/g, String(idx));
        var tmp  = document.createElement('div');
        tmp.innerHTML = html;
        var row  = tmp.firstElementChild;

        // Pre-fill dates from the last existing row
        var dates = getLastDates();
        row.querySelector('.fee-valid-from').value  = dates.from;
        row.querySelector('.fee-valid-until').value = dates.until;

        bindRow(row);
        container.appendChild(row);
        idx++;
    });
}());
</script>
