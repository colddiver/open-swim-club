<?php
/**
 * One token, and the control its kind needs, for the panel below a markup editor.
 *
 * Params:
 *   $row        array     One entry from App\Service\ContentTokens::rowsFor()/library()
 *   $locales    string[]  Configured locales, in order
 *   $mediaItems array     CmsMediaItem entities, for the image and media pickers
 *   $active     bool      Whether the markup currently uses this token. An inactive row is
 *                         rendered anyway and kept hidden with its inputs disabled, so that a
 *                         token inserted into the editor can be filled in without saving first.
 *
 * @var \App\View\AppView $this
 */
$row        = $row ?? [];
$locales    = $locales ?? ['en'];
$mediaItems = $mediaItems ?? [];
$active     = $active ?? true;

$key      = (string)($row['key'] ?? '');
$kind     = (string)($row['kind'] ?? 'text');
$known    = (bool)($row['known'] ?? false);
$values   = (array)($row['values'] ?? []);
$fallback = (string)($row['fallback'] ?? '');
$media    = $row['media'] ?? null;

// A DOM id per token: keys carry dots, which are legal in an id but awkward everywhere else.
$rowId = 'tv-' . preg_replace('/[^A-Za-z0-9]+/', '-', $key);
$field = fn(string $locale): string => 'token_values[' . $key . '][' . $locale . ']';
$dis   = $active ? '' : ' disabled';

$kindLabels = [
    'text'     => __('text'),
    'url'      => __('URL'),
    'color'    => __('colour'),
    'media'    => __('media'),
    'image'    => __('image'),
    'computed' => __('automatic'),
];
$kindIcons = [
    'text'     => 'bi-type',
    'url'      => 'bi-link-45deg',
    'color'    => 'bi-palette',
    'media'    => 'bi-image',
    'image'    => 'bi-image',
    'computed' => 'bi-magic',
];
?>
<div class="token-value-row border-top px-3 py-3<?= $active ? '' : ' d-none' ?>"
     id="<?= h($rowId) ?>"
     data-token-key="<?= h($key) ?>"
     data-token-kind="<?= h($kind) ?>">
    <div class="row g-3">

        <!-- ── Which token ─────────────────────────────────────────────────── -->
        <div class="col-md-4">
            <code class="small d-block text-break">{{<?= h($key) ?>}}</code>
            <span class="badge text-bg-light border fw-normal mt-1">
                <i class="bi <?= h($kindIcons[$kind] ?? 'bi-braces') ?> me-1" aria-hidden="true"></i>
                <?= h($kindLabels[$kind] ?? $kind) ?>
            </span>
            <?php if (!$known && $kind !== 'computed'): ?>
            <span class="badge text-bg-warning fw-normal mt-1">
                <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i><?= __('not defined') ?>
            </span>
            <?php endif; ?>
            <?php if (!empty($row['description'])): ?>
            <div class="form-text mb-0"><?= h($row['description']) ?></div>
            <?php endif; ?>
            <?php if ($known && $kind !== 'computed' && $kind !== 'image' && !empty($row['id'])): ?>
            <a class="small" target="_blank" rel="noopener"
               href="<?= $this->Url->build('/admin/tokens/edit/' . (int)$row['id']) ?>">
                <?= __('Open in the token editor') ?>
            </a>
            <?php endif; ?>
        </div>

        <!-- ── The control its kind needs ──────────────────────────────────── -->
        <div class="col-md-8">
            <?php if ($kind === 'computed'): ?>
            <p class="text-muted small mb-0">
                <i class="bi bi-magic me-1" aria-hidden="true"></i>
                <?= __('Filled in when the page is shown, from the record this widget is attached to. There is nothing stored to edit.') ?>
            </p>

            <?php elseif ($kind === 'image'): ?>
            <?php
            /*
             * An {{img.name}} is not a value with a name — it *is* the name, and the picture
             * behind it belongs to the media library. So the thing to change here is which
             * picture the markup asks for, and the control rewrites the editor rather than
             * posting a field.
             */
            $currentName = substr($key, strlen(\App\Service\ContentTokens::MEDIA_PREFIX));
            ?>
            <div class="d-flex gap-2 align-items-start">
                <?php if ($media !== null && $media->isImage()): ?>
                <img src="<?= h($media->file_path) ?>" alt=""
                     class="token-image-preview border rounded flex-shrink-0"
                     style="height:48px;width:64px;object-fit:contain;background:#f8f9fa">
                <?php else: ?>
                <span class="token-image-preview border rounded d-inline-flex align-items-center justify-content-center flex-shrink-0 text-muted"
                      style="height:48px;width:64px;background:#f8f9fa">
                    <i class="bi bi-question-lg" aria-hidden="true"></i>
                </span>
                <?php endif; ?>
                <div class="flex-grow-1">
                    <select class="form-select form-select-sm token-image-select" aria-label="<?= __('Image') ?>"<?= $dis ?>>
                        <?php if ($media === null): ?>
                        <option value="" selected><?= __('— no image by that name —') ?></option>
                        <?php endif; ?>
                        <?php foreach ($mediaItems as $m): ?>
                        <option value="<?= h($m->name) ?>" data-path="<?= h($m->file_path) ?>"
                                <?= $m->name === $currentName ? 'selected' : '' ?>><?= h($m->name) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text"><?= __('Choosing another image rewrites the placeholder in the HTML above.') ?></div>
                </div>
            </div>

            <?php elseif ($kind === 'color'): ?>
            <?php
            /*
             * Native swatch beside the text, rather than the Pickr used on the token screens.
             * Every token on the page gets a row, most of them hidden, and Pickr is a widget per
             * instance that has to be built to be useful; it also only ever hands back a hex,
             * which would quietly rewrite a token holding `var(--club-primary)` or an rgba().
             * The text field is what is saved; the swatch just writes into it.
             */
            $colorValue = (string)($values['en'] ?? '');
            $isHex      = (bool)preg_match('/^#[0-9a-f]{6}$/i', $colorValue);
            ?>
            <div class="input-group input-group-sm" style="max-width:24rem">
                <input type="color" class="form-control form-control-color token-color-swatch"
                       value="<?= $isHex ? h($colorValue) : '#000000' ?>"
                       aria-label="<?= __('Colour') ?>"<?= $dis ?>>
                <input type="text" class="form-control token-color-value font-monospace"
                       name="<?= h($field('en')) ?>" value="<?= h($colorValue) ?>"
                       placeholder="#0d6efd"<?= $dis ?>>
            </div>
            <div class="form-text"><?= __('Colour tokens hold one value for every language.') ?></div>

            <?php elseif ($kind === 'media'): ?>
            <?php $mediaValue = (string)($values['en'] ?? ''); ?>
            <div class="d-flex gap-2 align-items-start">
                <img src="<?= h($mediaValue) ?>" alt=""
                     class="token-media-preview border rounded flex-shrink-0<?= $mediaValue === '' ? ' d-none' : '' ?>"
                     style="height:48px;width:64px;object-fit:contain;background:#f8f9fa">
                <div class="flex-grow-1">
                    <select class="form-select form-select-sm token-media-select"
                            name="<?= h($field('en')) ?>" aria-label="<?= __('Image') ?>"<?= $dis ?>>
                        <option value=""><?= __('— none —') ?></option>
                        <?php $inLibrary = false; ?>
                        <?php foreach ($mediaItems as $m): ?>
                        <?php $selected = $m->file_path === $mediaValue; $inLibrary = $inLibrary || $selected; ?>
                        <option value="<?= h($m->file_path) ?>" <?= $selected ? 'selected' : '' ?>><?= h($m->name) ?></option>
                        <?php endforeach; ?>
                        <?php if (!$inLibrary && $mediaValue !== ''): ?>
                        <option value="<?= h($mediaValue) ?>" selected><?= h($mediaValue) ?></option>
                        <?php endif; ?>
                    </select>
                    <div class="form-text"><?= __('Media tokens hold one path for every language.') ?></div>
                </div>
            </div>

            <?php else: ?>
            <!-- ── text and URL: one box per language ──────────────────────── -->
            <div class="row g-2">
                <?php foreach ($locales as $locale): ?>
                <?php
                $value = (string)($values[$locale] ?? '');
                // English is the source every other language falls back to, so it is what the
                // other boxes show when they are empty -- an empty box means "not translated".
                $hint = $locale === 'en' ? '' : $fallback;
                ?>
                <div class="col-lg-6">
                    <label class="form-label small mb-1" for="<?= h($rowId . '-' . $locale) ?>">
                        <span class="badge text-bg-secondary fw-normal"><?= h(strtoupper($locale)) ?></span>
                    </label>
                    <?php if ($kind === 'url'): ?>
                    <input type="url" class="form-control form-control-sm"
                           id="<?= h($rowId . '-' . $locale) ?>"
                           name="<?= h($field($locale)) ?>"
                           value="<?= h($value) ?>"
                           placeholder="<?= h($hint) ?>"<?= $dis ?>>
                    <?php else: ?>
                    <textarea class="form-control form-control-sm" rows="2"
                              id="<?= h($rowId . '-' . $locale) ?>"
                              name="<?= h($field($locale)) ?>"
                              placeholder="<?= h($hint) ?>"<?= $dis ?>><?= h($value) ?></textarea>
                    <?php endif; ?>
                </div>
                <?php endforeach; ?>
            </div>
            <?php if (count($locales) > 1): ?>
            <div class="form-text"><?= __('Leave a language blank to show the English wording there.') ?></div>
            <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
</div>
