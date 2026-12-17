<?php
/**
 * The form that applies a rebate to a membership, and its live preview.
 *
 * Shared by the membership's view and edit screens. Each used to carry its own
 * copy, and when addRebate() learned to take a percentage (rebate_mode + value)
 * only the view's copy was updated: the edit screen kept posting `amount`, which
 * the controller no longer reads, so every rebate entered there arrived as zero
 * and was refused. Reported as FB-0044.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonMembership $membership
 * @var array $rebateTypesData
 * @var float $packageFee
 * @var float $rebatesTotal
 * @var string $returnTo 'view' or 'edit' -- which screen addRebate() sends the registrar back to
 */
?>
<?= $this->Form->create(null, ['url' => $this->Back->along('/admin/season/memberships/add-rebate/' . $membership->id)]) ?>
<input type="hidden" name="return_to" value="<?= h($returnTo) ?>">

<div class="mb-2">
    <label class="form-label form-label-sm mb-0" for="rebate-type"><?= __('Rebate Type') ?></label>
    <select name="season_rebate_type_id" id="rebate-type" class="form-select form-select-sm" required>
        <option value=""><?= __('-- Select Type --') ?></option>
        <?php foreach ($rebateTypesData ?? [] as $rtId => $rt): ?>
        <option value="<?= h($rtId) ?>"
                data-is-pct="<?= $rt['is_percentage'] ? '1' : '0' ?>"
                data-amount="<?= h($rt['amount']) ?>"
                data-max="<?= h($rt['max_amount'] ?? '') ?>"><?= hd($rt['name']) ?></option>
        <?php endforeach; ?>
    </select>
</div>

<div class="row g-2 mb-2">
    <div class="col-5">
        <label class="form-label form-label-sm mb-0" for="rebate-mode"><?= __('Given as') ?></label>
        <select name="rebate_mode" id="rebate-mode" class="form-select form-select-sm">
            <option value="amount"><?= __('Amount ($)') ?></option>
            <option value="percent"><?= __('Percentage (%)') ?></option>
        </select>
    </div>
    <div class="col-7">
        <label class="form-label form-label-sm mb-0" for="rebate-value"><?= __('Value') ?></label>
        <input type="number" name="value" id="rebate-value" class="form-control form-control-sm"
               min="0.01" step="0.01" required>
    </div>
</div>

<div class="mb-2">
    <label class="form-label form-label-sm mb-0" for="rebate-notes"><?= __('Reason') ?></label>
    <textarea name="notes" id="rebate-notes" class="form-control form-control-sm" rows="2"
              placeholder="<?= __('Shown to the member in the email and on their registration.') ?>"></textarea>
</div>

<p class="small text-muted mb-2" id="rebate-preview" aria-live="polite"></p>

<button type="submit" class="btn btn-sm btn-success">
    <i class="bi bi-check2 me-1" aria-hidden="true"></i><?= __('Apply Rebate & Notify Member') ?>
</button>
<?= $this->Form->end() ?>

<?php // Live preview so the registrar sees the resulting balance before saving. ?>
<script>
(function () {
    var type = document.getElementById('rebate-type');
    if (!type) { return; }
    var mode = document.getElementById('rebate-mode');
    var val  = document.getElementById('rebate-value');
    var out  = document.getElementById('rebate-preview');
    var fee  = <?= json_encode((float)$packageFee) ?>;
    var already = <?= json_encode((float)$rebatesTotal) ?>;

    function money(n) { return '$' + n.toFixed(2); }

    function refresh() {
        var v = parseFloat(val.value);
        if (isNaN(v) || v <= 0) { out.textContent = ''; return; }
        var amount = mode.value === 'percent' ? Math.round(fee * v / 100 * 100) / 100 : v;
        var total  = Math.round((fee - already - amount) * 100) / 100;
        out.textContent = total < 0
            ? <?= json_encode(__('That is more than the fee still carries — the rebate cannot exceed {0}.')) ?>
                  .replace('{0}', money(fee - already))
            : <?= json_encode(__('Rebate {0} — new total {1}')) ?>
                  .replace('{0}', money(amount)).replace('{1}', money(total));
        out.className = total < 0 ? 'small text-danger mb-2' : 'small text-muted mb-2';
    }

    // Picking a seeded type pre-fills its configured value and mode.
    type.addEventListener('change', function () {
        var o = this.options[this.selectedIndex];
        if (!o.value) { return; }
        var isPct = o.dataset.isPct === '1';
        var amt   = parseFloat(o.dataset.amount) || 0;
        if (amt > 0) { mode.value = isPct ? 'percent' : 'amount'; val.value = amt; }
        refresh();
    });
    mode.addEventListener('change', refresh);
    val.addEventListener('input', refresh);
})();
</script>
