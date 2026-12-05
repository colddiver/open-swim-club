<?php
/**
 * A field hidden from people and offered to scripts.
 *
 * Hidden by CSS rather than type="hidden", because a bot that skips hidden inputs will still
 * fill in a visible text field. aria-hidden and tabindex keep it away from screen readers and
 * keyboard navigation. Pick a $name outside the browsers' autofill schema (not `website`, not
 * `url`) so no real visitor's browser ever completes it for them.
 *
 * @var \App\View\AppView $this
 * @var string $name The field name the controller checks.
 */
$id = 'hp-' . preg_replace('/[^a-z0-9]+/i', '-', $name);
?>
<div class="d-none" aria-hidden="true">
    <label for="<?= h($id) ?>"><?= __('Leave this field empty') ?></label>
    <input type="text" id="<?= h($id) ?>" name="<?= h($name) ?>" value="" tabindex="-1" autocomplete="off">
</div>
