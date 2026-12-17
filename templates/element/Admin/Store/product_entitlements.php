<?php
/**
 * Per-product ordering entitlements (who can order). Renders three checkboxes;
 * posts as entitlements[] = ['member','coach','executive'].
 *
 * @var \App\View\AppView $this
 * @var array $selectedAudiences  subset of member|coach|executive
 */
$selectedAudiences = $selectedAudiences ?? [];
$opts = [
    'member'    => __('Members (current season, once their payment is recorded)'),
    'coach'     => __('Coaches'),
    'executive' => __('Executives'),
];
?>
<div class="card">
    <div class="card-header fw-semibold"><i class="bi bi-shield-lock me-1"></i><?= __('Who can order this product') ?></div>
    <div class="card-body">
        <p class="text-muted small mb-2">
            <?= __('Leave all unchecked to allow any signed-in user. If you check one or more, only users who match at least one of them may order this product.') ?>
        </p>
        <?php foreach ($opts as $val => $label): ?>
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="entitlements[]"
                   id="ent-<?= h($val) ?>" value="<?= h($val) ?>"<?= in_array($val, $selectedAudiences, true) ? ' checked' : '' ?>>
            <label class="form-check-label" for="ent-<?= h($val) ?>"><?= h($label) ?></label>
        </div>
        <?php endforeach; ?>
    </div>
</div>
