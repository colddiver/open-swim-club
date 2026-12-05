<?php
/**
 * Renders a Bootstrap row of translation form fields — one column per
 * configured locale — suitable for add/edit templates.
 *
 * Variables (passed via $this->element('translation-row', [...])):
 * @var \Cake\Datasource\EntityInterface $entity   The entity being edited
 * @var string    $field       Field name without locale (e.g. 'title', 'name')
 * @var string    $label       Human label (e.g. 'Title', 'Name')
 * @var string    $type        'text' | 'textarea' | 'rich'  (default: 'text')
 * @var bool      $required    Whether the field is required (default: false)
 * @var int       $rows        Textarea rows (default: 4)
 * @var int|null  $maxlength   Max characters (default: null = unlimited)
 * @var string[]  $configuredLocales  Available from AppController (e.g. ['en','fr'])
 */

$type        = $type ?? 'text';
$required    = $required ?? false;
$rows        = $rows ?? 4;
$maxlength   = $maxlength ?? null;
$locales     = $configuredLocales ?? ['en'];
$colWidth    = max(3, (int)floor(12 / count($locales)));
$requiredAttr = $required ? ' required' : '';
$requiredStar = $required ? ' <span class="text-danger" aria-hidden="true">*</span>' : '';
?>
<div class="row g-3 mb-3">
<?php foreach ($locales as $locale):
    $trans      = $entity->translation($locale);
    $value      = $trans->{$field} ?? '';
    $inputId    = h($field) . '-' . h($locale);
    $inputName  = "_translations[{$locale}][{$field}]";
    $langBadge  = '<span class="badge bg-secondary ms-1 fw-normal">' . strtoupper(h($locale)) . '</span>';
?>
    <div class="col-md-<?= $colWidth ?>">
        <label for="<?= $inputId ?>" class="form-label fw-semibold">
            <?= h($label) ?><?= $langBadge ?><?= $requiredStar ?>
        </label>

        <?php if ($type === 'text'): ?>
        <input
            type="text"
            id="<?= $inputId ?>"
            name="<?= h($inputName) ?>"
            class="form-control"
            value="<?= h($value) ?>"
            <?= $maxlength ? 'maxlength="' . (int)$maxlength . '"' : '' ?>
            <?= $requiredAttr ?>
        >

        <?php elseif ($type === 'url'): ?>
        <input
            type="url"
            id="<?= $inputId ?>"
            name="<?= h($inputName) ?>"
            class="form-control"
            value="<?= h($value) ?>"
            <?= $maxlength ? 'maxlength="' . (int)$maxlength . '"' : '' ?>
            <?= $requiredAttr ?>
        >

        <?php elseif ($type === 'rich'): ?>
        <textarea
            id="<?= $inputId ?>"
            name="<?= h($inputName) ?>"
            class="form-control rtEditor"
            rows="<?= (int)$rows ?>"
            <?= $requiredAttr ?>
        ><?= h($value) ?></textarea>

        <?php else: // textarea ?>
        <textarea
            id="<?= $inputId ?>"
            name="<?= h($inputName) ?>"
            class="form-control"
            rows="<?= (int)$rows ?>"
            <?= $maxlength ? 'maxlength="' . (int)$maxlength . '"' : '' ?>
            <?= $requiredAttr ?>
        ><?= h($value) ?></textarea>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>
