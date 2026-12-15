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
 *
 * When AI translation is connected (Docs/ai-assistance.md, section 4.1), each field gets a
 * Translate button, from whichever language has text, and webroot/js/ai-translate.js adds the form's
 * *Translate empty fields* button above the first row. Every input carries `data-ai-field`,
 * `data-ai-locale` and `data-ai-type` either way; they cost nothing with AI off.
 */

$type        = $type ?? 'text';
$required    = $required ?? false;
$rows        = $rows ?? 4;
$maxlength   = $maxlength ?? null;
$locales     = $configuredLocales ?? ['en'];
$colWidth    = max(3, (int)floor(12 / count($locales)));
$requiredAttr = $required ? ' required' : '';
$requiredStar = $required ? ' <span class="text-danger" aria-hidden="true">*</span>' : '';

// Asked once per page, not once per row: a form has up to a dozen rows.
$aiTranslation = $this->get('_aiTranslation');
if ($aiTranslation === null) {
    $aiTranslation = \App\Service\Ai\AiSettings::load()->isEnabled('translation');
    $this->set('_aiTranslation', $aiTranslation);
}
// A URL is the same in every language, so it is never offered for translation.
$aiTranslatable = $aiTranslation && $type !== 'url' && count($locales) > 1;
$aiAttrs = fn(string $locale): string => sprintf(
    'data-ai-field="%s" data-ai-locale="%s" data-ai-type="%s"',
    h($field),
    h($locale),
    h($type === 'url' ? 'url' : $type),
);
?>
<?php if ($aiTranslatable) {
    echo $this->element('ai_translate_script', ['locales' => $locales]);
} ?>
<div class="row g-3 mb-3"<?= $aiTranslatable ? ' data-ai-row' : '' ?>>
<?php foreach ($locales as $locale):
    $trans      = $entity->translation($locale);
    $value      = $trans->{$field} ?? '';
    $inputId    = h($field) . '-' . h($locale);
    $inputName  = "_translations[{$locale}][{$field}]";
    $langBadge  = '<span class="badge bg-secondary ms-1 fw-normal">' . strtoupper(h($locale)) . '</span>';
?>
    <div class="col-md-<?= $colWidth ?>">
        <div class="d-flex align-items-baseline">
            <label for="<?= $inputId ?>" class="form-label fw-semibold">
                <?= h($label) ?><?= $langBadge ?><?= $requiredStar ?>
            </label>
            <?php if ($aiTranslatable): ?>
            <button type="button" class="btn btn-link btn-sm py-0 ms-auto" data-ai-translate-one="<?= $inputId ?>" hidden>
                <i class="bi bi-translate me-1" aria-hidden="true"></i><span></span>
            </button>
            <?php endif; ?>
        </div>

        <?php if ($type === 'text'): ?>
        <input
            type="text"
            id="<?= $inputId ?>"
            name="<?= h($inputName) ?>"
            <?= $aiAttrs($locale) ?>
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
            <?= $aiAttrs($locale) ?>
            class="form-control"
            value="<?= h($value) ?>"
            <?= $maxlength ? 'maxlength="' . (int)$maxlength . '"' : '' ?>
            <?= $requiredAttr ?>
        >

        <?php elseif ($type === 'rich'): ?>
        <textarea
            id="<?= $inputId ?>"
            name="<?= h($inputName) ?>"
            <?= $aiAttrs($locale) ?>
            class="form-control rtEditor"
            rows="<?= (int)$rows ?>"
            <?= $requiredAttr ?>
        ><?= h($value) ?></textarea>

        <?php else: // textarea ?>
        <textarea
            id="<?= $inputId ?>"
            name="<?= h($inputName) ?>"
            <?= $aiAttrs($locale) ?>
            class="form-control"
            rows="<?= (int)$rows ?>"
            <?= $maxlength ? 'maxlength="' . (int)$maxlength . '"' : '' ?>
            <?= $requiredAttr ?>
        ><?= h($value) ?></textarea>
        <?php endif; ?>
    </div>
<?php endforeach; ?>
</div>
