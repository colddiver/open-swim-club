<?php
/**
 * Step 7: Financials — registration fees + hosting costs
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var int $step
 * @var string $wizardBase
 */
$d    = $wizardData['step7'] ?? [];
$s1   = $wizardData['step1'] ?? [];

$isExternal      = (string)($s1['is_externally_hosted'] ?? '0') === '1';
$baseFee         = $s1['base_swimmer_fee'] ?? '';
$sessions        = $wizardData['step2']['sessions'] ?? [];

// Additional fees (no 'base' type — base fee is set in step 1)
$fees = $d['fees'] ?? [];

$feeTypes = [
    'per_event'   => __('Per Individual Event'),
    'per_relay'   => __('Per Relay Event'),
    'per_session' => __('Per Session'),
    'per_combo'   => __('Per Combo Entry'),
    'late'        => __('Late Registration'),
    'deck_entry'  => __('Deck Entry'),
    'spectator'   => __('Spectator'),
];
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post']) ?>

<!-- ── Section 1: Registration Fees ──────────────────────────────────────── -->
<h6 class="fw-semibold text-muted mb-2"><?= __('Registration Fees') ?></h6>

<div class="mb-3 p-3 bg-light rounded border">
    <div class="d-flex align-items-center gap-2">
        <span class="small text-muted"><?= __('Base fee (per swimmer):') ?></span>
        <?php if ($baseFee !== '' && $baseFee !== null): ?>
        <strong>$<?= h(number_format((float)$baseFee, 2)) ?></strong>
        <?php else: ?>
        <span class="text-muted fst-italic small"><?= __('Not set') ?></span>
        <?php endif; ?>
        <a href="<?= $wizardBase . '/1' ?>" class="btn btn-outline-secondary btn-sm ms-2">
            <i class="bi bi-pencil"></i> <?= __('Edit in Step 1') ?>
        </a>
    </div>
</div>

<p class="text-muted small"><?= __('Add additional fee rules (per-event, late registration, etc.). Leave empty to skip.') ?></p>
<p class="text-muted small"><?= __('Relays are entered by an administrator, so a fee per relay is kept for reference and never charged to a swimmer.') ?></p>

<div id="fees-container">
<?php foreach ($fees as $idx => $fee): ?>
<div class="row g-2 align-items-end mb-2 fee-row" data-index="<?= $idx ?>">
    <div class="col-md-4">
        <?php if ($idx === 0): ?>
        <label class="form-label small" for="fees-<?= $idx ?>-fee_type"><?= __('Fee Type') ?></label>
        <?php endif; ?>
        <select id="fees-<?= $idx ?>-fee_type" name="fees[<?= $idx ?>][fee_type]" class="form-select form-select-sm">
            <option value=""><?= __('-- Select Type --') ?></option>
            <?php foreach ($feeTypes as $val => $label): ?>
            <option value="<?= h($val) ?>"<?= ($fee['fee_type'] ?? '') === $val ? ' selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-3">
        <?php if ($idx === 0): ?>
        <label class="form-label small"><?= __('Amount') ?></label>
        <?php endif; ?>
        <div class="input-group input-group-sm">
            <span class="input-group-text">$</span>
            <input type="number" step="0.01" min="0" name="fees[<?= $idx ?>][amount]"
                   class="form-control" value="<?= h($fee['amount'] ?? '') ?>" placeholder="0.00">
        </div>
    </div>
    <div class="col-md-4">
        <?php if ($idx === 0): ?>
        <label class="form-label small" for="fees-<?= $idx ?>-label"><?= __('Label (optional)') ?></label>
        <?php endif; ?>
        <input id="fees-<?= $idx ?>-label" type="text" name="fees[<?= $idx ?>][label]"
               class="form-control form-control-sm" maxlength="200" value="<?= h($fee['label'] ?? '') ?>"
               placeholder="<?= __('e.g. Early bird discount') ?>">
    </div>
    <div class="col-md-1 text-end">
        <button type="button" class="btn btn-sm btn-outline-danger remove-fee"><i class="bi bi-trash"></i></button>
    </div>
</div>
<?php endforeach; ?>
</div>

<button type="button" id="add-fee" class="btn btn-outline-secondary btn-sm mb-3">
    <i class="bi bi-plus-lg"></i> <?= __('Add Fee Rule') ?>
</button>

<template id="fee-template">
    <div class="row g-2 align-items-end mb-2 fee-row" data-index="__IDX__">
        <div class="col-md-4">
            <select name="fees[__IDX__][fee_type]" class="form-select form-select-sm">
                <option value=""><?= __('-- Select Type --') ?></option>
                <?php foreach ($feeTypes as $val => $label): ?>
                <option value="<?= h($val) ?>"><?= h($label) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-md-3">
            <div class="input-group input-group-sm">
                <span class="input-group-text">$</span>
                <input type="number" step="0.01" min="0" name="fees[__IDX__][amount]"
                       class="form-control" placeholder="0.00">
            </div>
        </div>
        <div class="col-md-4">
            <input type="text" name="fees[__IDX__][label]" class="form-control form-control-sm" maxlength="200"
                   placeholder="<?= __('e.g. Early bird discount') ?>">
        </div>
        <div class="col-md-1 text-end">
            <button type="button" class="btn btn-sm btn-outline-danger remove-fee"><i class="bi bi-trash"></i></button>
        </div>
    </div>
</template>

<!-- ── Section 2: Hosting Costs (internal meets only) ─────────────────────── -->
<?php if (!$isExternal): ?>
<hr class="my-4">
<h6 class="fw-semibold text-muted mb-2"><?= __('Hosting Costs') ?></h6>
<p class="text-muted small"><?= __('Costs borne by the club for hosting this meet. Used for financial tracking only.') ?></p>

<div class="row g-3 mb-3">
    <div class="col-md-4">
        <label class="form-label" for="per-meet-sanction-fee"><?= __('Per-Meet Sanction Fee') ?></label>
        <div class="input-group input-group-sm">
            <span class="input-group-text">$</span>
            <input type="number" step="0.01" min="0" name="per_meet_sanction_fee" id="per-meet-sanction-fee"
                   class="form-control" value="<?= h($d['per_meet_sanction_fee'] ?? '') ?>" placeholder="0.00">
        </div>
    </div>
    <div class="col-md-4">
        <label class="form-label" for="per-swimmer-fee"><?= __('Per-Swimmer Federation Fee') ?></label>
        <div class="input-group input-group-sm">
            <span class="input-group-text">$</span>
            <input type="number" step="0.01" min="0" name="per_swimmer_fee" id="per-swimmer-fee"
                   class="form-control" value="<?= h($d['per_swimmer_fee'] ?? '') ?>" placeholder="0.00">
        </div>
    </div>
</div>

<?php if (!empty($sessions)): ?>
<p class="small text-muted mb-2"><?= __('Place rental cost per session:') ?></p>
<div class="row g-2">
<?php foreach ($sessions as $idx => $session): ?>
    <?php
    $sessionLabel = '';
    foreach ($session['_translations'] ?? [] as $t) {
        if (!empty($t['name'])) { $sessionLabel = $t['name']; break; }
    }
    $sessionLabel = $sessionLabel ?: __('Session {0}', $idx + 1);
    ?>
    <div class="col-md-4">
        <label class="form-label small" for="place-cost-<?= $idx ?>"><?= h($sessionLabel) ?></label>
        <div class="input-group input-group-sm">
            <span class="input-group-text">$</span>
            <input type="number" step="0.01" min="0"
                   name="place_costs[<?= $idx ?>]"
                   id="place-cost-<?= $idx ?>"
                   class="form-control"
                   value="<?= h($d['place_costs'][$idx] ?? $session['place_hourly_cost'] ?? '') ?>"
                   placeholder="0.00">
            <span class="input-group-text"><?= __('/hr') ?></span>
        </div>
    </div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php endif; /* !$isExternal */ ?>

<script>
(function () {
    const container = document.getElementById('fees-container');
    const addBtn    = document.getElementById('add-fee');
    const tmpl      = document.getElementById('fee-template');

    addBtn.addEventListener('click', function () {
        const idx  = container.querySelectorAll('.fee-row').length;
        const html = tmpl.innerHTML.replaceAll('__IDX__', idx);
        const div  = document.createElement('div');
        div.innerHTML = html;
        container.appendChild(div.firstElementChild);
    });

    container.addEventListener('click', function (e) {
        if (e.target.closest('.remove-fee')) {
            e.target.closest('.fee-row').remove();
        }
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
