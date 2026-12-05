<?php
/**
 * What a practice swims that a meet does not — a kick, a pull, fins — and a note.
 *
 * Shared by the stopwatch's save form and the form for entering times by hand, which ask the same
 * question. A time with a variation is filed under the event it resembles (a 50 kick free under the
 * 50 free) and is never set beside a personal best or a record, so the choice matters more than its
 * size on the form suggests. JS-driven fields, read by the script that posts the form.
 *
 * @var \App\View\AppView $this
 * @var string $prefix                       Id prefix, so both forms can sit on one page.
 * @var array<string, string> $variationLabels
 */
?>
<div class="mb-2">
    <span class="form-label fw-semibold small d-block"><?= __('Variation') ?></span>
    <div class="d-flex flex-wrap gap-2" role="radiogroup" aria-label="<?= h(__('Variation')) ?>">
        <input type="radio" class="btn-check" name="<?= h($prefix) ?>-variation" id="<?= h($prefix) ?>-variation-none" value="" checked>
        <label class="btn btn-outline-secondary btn-sm" for="<?= h($prefix) ?>-variation-none"><?= __('Full stroke') ?></label>
        <?php foreach ($variationLabels as $code => $label): ?>
        <input type="radio" class="btn-check" name="<?= h($prefix) ?>-variation"
               id="<?= h($prefix . '-variation-' . $code) ?>" value="<?= h($code) ?>">
        <label class="btn btn-outline-secondary btn-sm" for="<?= h($prefix . '-variation-' . $code) ?>"><?= h($label) ?></label>
        <?php endforeach; ?>
    </div>
    <div class="form-text"><?= __('A time with a variation is kept, but not compared with personal bests or records.') ?></div>
</div>
<div class="mb-3">
    <label class="form-label fw-semibold small" for="<?= h($prefix) ?>-note"><?= __('Note') ?></label>
    <input type="text" id="<?= h($prefix) ?>-note" class="form-control" maxlength="500"
           placeholder="<?= h(__('Optional — “with paddles”, “from a push”…')) ?>">
</div>
