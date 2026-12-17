<?php
/**
 * Searchable user picker — a text box filters the user list client-side and a
 * hidden field carries the selected user id (the value the form submits).
 *
 * Mirrors the picker used in season wizard step 6. Include the companion
 * `user_autocomplete_script` element ONCE per page (with the same $users map)
 * to wire up the behaviour.
 *
 * @var \App\View\AppView $this
 * @var string $name        Form field name for the submitted user id (e.g. 'user_id')
 * @var array  $users       [id => full name] options to search
 * @var string $selId       Optional pre-selected user id
 * @var string $label       Optional field label (omit for no label)
 * @var bool   $required    Optional (default false) — enforced via the script's submit guard
 * @var string $placeholder Optional input placeholder
 * @var string $id          Optional id for the text box, for a `<label for for="' . h($id) . '">` written outside
 * @var string $class       Optional wrapper spacing (default 'mb-3'); '' when the caller spaces it
 */
$users       = $users ?? [];
$selId       = (string)($selId ?? '');
$selName     = $selId !== '' ? ($users[$selId] ?? '') : '';
$label       = $label ?? null;
$required    = !empty($required);
$placeholder = $placeholder ?? __('Search name…');
$id          = $id ?? null;
$class       = $class ?? 'mb-3';
?>
<div class="<?= h(trim($class . ' user-ac position-relative')) ?>">
    <?php if ($label !== null): ?>
    <label class="form-label"><?= h($label) ?><?= $required ? ' <span class="text-danger">*</span>' : '' ?></label>
    <?php endif; ?>
    <input type="text" class="form-control user-ac-input" autocomplete="off"<?= $id !== null ? ' id="' . h($id) . '"' : '' ?>
           placeholder="<?= h($placeholder) ?>" value="<?= h($selName) ?>">
    <input type="hidden" name="<?= h($name) ?>" class="user-ac-hidden"
           value="<?= h($selId) ?>"<?= $required ? ' data-required="1"' : '' ?>>
    <div class="user-ac-list list-group position-absolute w-100 shadow-sm d-none"
         style="z-index:1050;max-height:240px;overflow-y:auto"></div>
</div>
