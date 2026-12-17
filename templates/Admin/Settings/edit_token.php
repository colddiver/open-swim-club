<?php
/**
 * @var \App\View\AppView $this
 * @var array{label: string, url: array}|null $owner the block that owns this token, if any
 * @var \App\Model\Entity\CmsToken $token
 * @var string[] $configuredLocales
 * @var array $mediaItems
 */
$locales    = $configuredLocales ?? ['en'];
$allTrans   = $token->get('_translations') ?? [];
$csrfToken  = $this->request->getAttribute('csrfToken');
$tokenType  = $token->type ?? 'text';
?>
<div class="row">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <?= __('Edit Token: {0}', '<code>' . h($token->token_key) . '</code>') ?>
                    <span class="badge bg-secondary ms-2"><?= h($tokenType) ?></span>
                </h3>
            </div>
            <div class="card-body">
                <form method="post" action="<?= $this->Url->build(['action' => 'editToken', $token->id]) ?>">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>

                    <!-- Token Key (always shown) -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="edit-token-key"><?= __('Token Key') ?></label>
                        <?php if ($token->owner !== null): ?>
                        <?php // Its block finds it by this key; the controller ignores a changed one too. ?>
                        <input type="text" id="edit-token-key" class="form-control" value="<?= h($token->token_key) ?>" readonly>
                        <div class="form-text">
                            <?= __('Written by the visual editor of {0}, which finds it by this key.', h($owner['label'] ?? $token->owner)) ?>
                            <?php if (!empty($owner['url'])): ?>
                            <a href="<?= $this->Url->build($owner['url']) ?>"><?= __('Change it there') ?></a>
                            <?php endif; ?>
                        </div>
                        <?php else: ?>
                        <input type="text" id="edit-token-key" name="token_key"
                               class="form-control" value="<?= h($token->token_key) ?>" required>
                        <div class="form-text"><?= __('Dot notation, e.g. site.name or footer.contact.heading') ?></div>
                        <?php endif; ?>
                    </div>

                    <!-- Type: hidden (can't change type of existing token) -->
                    <input type="hidden" name="type" value="<?= h($tokenType) ?>">

                    <?php if ($tokenType === 'color'): ?>
                    <!-- ── Color widget ──────────────────────────────── -->
                    <?php $colorVal = $allTrans['en']->value ?? ''; ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= __('Color Value') ?></label>
                        <div class="d-flex align-items-center gap-3">
                            <div id="edit-color-pickr"></div>
                            <div>
                                <input type="hidden" id="edit-color-value" name="_translations[en][value]"
                                       value="<?= h($colorVal) ?>">
                                <code id="edit-color-display"><?= h($colorVal ?: '#000000') ?></code>
                            </div>
                        </div>
                        <div class="form-text"><?= __('Color tokens save a single value (language-neutral).') ?></div>
                    </div>

                    <?php elseif ($tokenType === 'media'): ?>
                    <!-- ── Media widget ──────────────────────────────── -->
                    <?php $mediaVal = $allTrans['en']->value ?? ''; ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= __('Image') ?></label>
                        <?php if ($mediaVal): ?>
                        <div class="mb-2">
                            <img src="<?= h($mediaVal) ?>" alt="<?= h($token->token_key) ?>"
                                 class="img-thumbnail" style="max-height:120px;">
                            <div class="form-text"><?= __('Current: {0}', h($mediaVal)) ?></div>
                        </div>
                        <?php endif; ?>
                        <input type="hidden" name="_translations[en][value]" id="edit-media-value"
                               value="<?= h($mediaVal) ?>">
                        <p class="text-muted small"><?= __('Select a replacement image from the media library:') ?></p>
                        <div class="row g-2">
                            <?php foreach ($mediaItems as $m): ?>
                            <div class="col-4 col-md-2">
                                <label class="media-pick-card border rounded p-1 d-block"
                                       style="cursor:pointer"
                                       title="<?= h($m->name) ?>">
                                    <input type="radio" name="media_replace_pick" value="<?= h($m->file_path) ?>"
                                           class="visually-hidden edit-media-pick-radio"
                                           <?= $mediaVal === $m->file_path ? 'checked' : '' ?>>
                                    <?php if ($m->isImage()): ?>
                                    <img src="<?= h($m->file_path) ?>" alt="<?= h($m->name) ?>"
                                         class="img-fluid rounded" style="height:48px;width:100%;object-fit:cover;">
                                    <?php else: ?>
                                    <div class="text-center py-1 text-muted"><i class="bi bi-file-earmark-image"></i></div>
                                    <?php endif; ?>
                                    <p class="small text-center mb-0 text-truncate" style="font-size:.7rem"><?= h($m->name) ?></p>
                                </label>
                            </div>
                            <?php endforeach; ?>
                        </div>

                    <?php elseif ($tokenType === 'url'): ?>
                    <!-- ── URL widget ────────────────────────────────── -->
                    <?php
                    // Detect if values differ across locales (already multilingual)
                    $urlVals = [];
                    foreach ($locales as $loc) {
                        $urlVals[$loc] = $allTrans[$loc]->value ?? $allTrans['en']->value ?? '';
                    }
                    $isMultilingual = count(array_unique($urlVals)) > 1;
                    ?>
                    <div class="mb-3 d-flex flex-wrap gap-3">
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="edit-url-multilingual" role="switch"
                                   <?= $isMultilingual ? 'checked' : '' ?>>
                            <label class="form-check-label" for="edit-url-multilingual">
                                <?= __('Multilingual URLs') ?>
                            </label>
                        </div>
                        <div class="form-check form-switch">
                            <input class="form-check-input" type="checkbox" id="edit-url-internal" role="switch">
                            <label class="form-check-label" for="edit-url-internal">
                                <?= __('Internal URL (CakePHP route)') ?>
                            </label>
                        </div>
                    </div>

                    <div id="edit-url-single-section" <?= $isMultilingual ? 'class="d-none"' : '' ?>>
                        <div class="mb-2" id="edit-url-external-single" <?= $isMultilingual ? 'class="d-none"' : '' ?>>
                            <?= $this->Form->control('_translations.en.value', [
                                'type' => 'url',
                                'label' => __('URL'),
                                'value' => $urlVals['en'] ?? '',
                                'id' => 'edit-url-single-input',
                            ]) ?>
                        </div>
                        <div class="mb-2 d-none" id="edit-url-internal-single">
                            <div class="row g-2">
                                <div class="col">
                                    <label class="form-label form-label-sm" for="edit-url-ctrl"><?= __('Controller') ?></label>
                                    <input type="text" id="edit-url-ctrl" class="form-control form-control-sm edit-url-builder" data-field="controller">
                                </div>
                                <div class="col">
                                    <label class="form-label form-label-sm" for="edit-url-action"><?= __('Action') ?></label>
                                    <input type="text" id="edit-url-action" class="form-control form-control-sm edit-url-builder" data-field="action">
                                </div>
                                <div class="col">
                                    <label class="form-label form-label-sm" for="edit-url-id"><?= __('Param') ?></label>
                                    <input type="text" id="edit-url-id" class="form-control form-control-sm edit-url-builder" data-field="id">
                                </div>
                            </div>
                            <div class="mt-1 text-muted small"><?= __('Preview:') ?> <code id="edit-url-preview">/</code></div>
                        </div>
                    </div>

                    <div id="edit-url-multi-section" <?= !$isMultilingual ? 'class="d-none"' : '' ?>>
                        <?php foreach ($locales as $loc): ?>
                        <div class="mb-2">
                            <?= $this->Form->control('_translations.' . $loc . '.value', [
                                'type' => 'url',
                                'label' => ['text' => __('URL') . ' <span class="badge bg-secondary fw-normal">' . strtoupper(h($loc)) . '</span>', 'escape' => false],
                                'value' => $urlVals[$loc] ?? '',
                            ]) ?>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <?php else: ?>
                    <!-- ── Text widget (default) ─────────────────────── -->
                    <?php foreach ($locales as $i => $loc):
                        $val = $allTrans[$loc]->value ?? $allTrans['en']->value ?? '';
                    ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <label class="form-label fw-semibold mb-0" for="edit-val-<?= h($loc) ?>">
                                <?= __('Value') ?> <span class="badge bg-secondary fw-normal ms-1"><?= strtoupper(h($loc)) ?></span>
                            </label>
                            <button type="button"
                                    class="btn btn-xs btn-outline-secondary py-0 px-1 rte-toggle-btn"
                                    data-target="edit-val-<?= h($loc) ?>"
                                    title="<?= __('Switch to rich text editor') ?>">
                                <i class="bi bi-text-paragraph me-1" aria-hidden="true"></i><?= __('Rich Text') ?>
                            </button>
                        </div>
                        <textarea id="edit-val-<?= h($loc) ?>"
                                  name="_translations[<?= h($loc) ?>][value]"
                                  class="form-control token-text-area"
                                  rows="3"><?= h($val) ?></textarea>
                    </div>
                    <?php endforeach; ?>
                    <?php endif; ?>

                    <!-- Description (always shown) -->
                    <?= $this->Form->control('description', [
                        'type' => 'text',
                        'label' => __('Description'),
                        'value' => $token->description,
                        'id' => 'edit-description',
                    ]) ?>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-1" aria-hidden="true"></i><?= __('Save') ?>
                        </button>
                        <a href="<?= $this->Url->build(['action' => 'tokens']) ?>" class="btn btn-secondary">
                            <?= __('Cancel') ?>
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header"><h3 class="card-title"><?= __('About Tokens') ?></h3></div>
            <div class="card-body small text-muted">
                <p><?= __('Tokens are referenced in theme block HTML as <code>{{token.key}}</code>.') ?></p>
                <p><?= __('The value for the visitor\'s active language is substituted at render time. If no translation exists for a locale, the <strong>EN</strong> value is used as a fallback.') ?></p>
                <p class="mb-0"><strong><?= __('Types:') ?></strong></p>
                <ul class="mb-0">
                    <li><code>text</code> — <?= __('Plain text or HTML snippet') ?></li>
                    <li><code>url</code> — <?= __('Link URL') ?></li>
                    <li><code>color</code> — <?= __('CSS colour value used in Styles') ?></li>
                    <li><code>media</code> — <?= __('Image from the media library') ?></li>
                </ul>
            </div>
        </div>
    </div>
</div>

<?php if ($tokenType === 'color'): ?>
<?= $this->element('color_picker', [
    'pickrElId' => 'edit-color-pickr',
    'inputId'   => 'edit-color-value',
    'displayId' => 'edit-color-display',
]) ?>
<?php endif; ?>

<?php if ($tokenType === 'media'): ?>
<script>
document.querySelectorAll('.edit-media-pick-radio').forEach(function (radio) {
    radio.closest('.media-pick-card').classList.toggle('border-primary', radio.checked);
    radio.addEventListener('change', function () {
        document.querySelectorAll('.edit-media-pick-radio').forEach(function (r) {
            r.closest('.media-pick-card').classList.toggle('border-primary', r.checked);
        });
        var hidden = document.getElementById('edit-media-value');
        if (hidden) hidden.value = radio.value;
    });
});
</script>
<?php endif; ?>

<?php if ($tokenType === 'url'): ?>
<script>
(function () {
    var multiSwitch    = document.getElementById('edit-url-multilingual');
    var internalSwitch = document.getElementById('edit-url-internal');
    var singleSection  = document.getElementById('edit-url-single-section');
    var multiSection   = document.getElementById('edit-url-multi-section');
    var extSingle      = document.getElementById('edit-url-external-single');
    var intSingle      = document.getElementById('edit-url-internal-single');

    function syncVisibility() {
        var multi    = multiSwitch.checked;
        var internal = internalSwitch.checked;
        singleSection.classList.toggle('d-none', multi);
        multiSection.classList.toggle('d-none', !multi);
        if (!multi) {
            extSingle.classList.toggle('d-none', internal);
            intSingle.classList.toggle('d-none', !internal);
        }
    }
    multiSwitch.addEventListener('change', syncVisibility);
    internalSwitch.addEventListener('change', syncVisibility);

    function buildUrl(ctrl, action, id) {
        var parts = [];
        if (ctrl)   parts.push(ctrl.toLowerCase().replace(/([A-Z])/g, (m,c,i)=>(i?'-':'')+c.toLowerCase()).replace(/^-/,''));
        if (action) parts.push(action.toLowerCase().replace(/([A-Z])/g, (m,c,i)=>(i?'-':'')+c.toLowerCase()).replace(/^-/,''));
        if (id)     parts.push(id);
        return '/' + parts.join('/');
    }

    document.querySelectorAll('.edit-url-builder').forEach(function (el) {
        el.addEventListener('input', function () {
            var vals = {};
            document.querySelectorAll('.edit-url-builder').forEach(function (i) { vals[i.dataset.field] = i.value.trim(); });
            var url = buildUrl(vals.controller||'', vals.action||'', vals.id||'');
            var preview = document.getElementById('edit-url-preview');
            var hidden  = document.getElementById('edit-url-single-input');
            if (preview) preview.textContent = url;
            if (hidden && internalSwitch.checked) hidden.value = url;
        });
    });
}());
</script>
<?php endif; ?>

<?php if ($tokenType === 'text'): ?>
<!-- Rich text editor toggle for text tokens -->
<link href="/lib/quill-2.0.3/quill.snow.css" rel="stylesheet">
<script src="/lib/quill-2.0.3/quill.js"></script>
<script>
(function () {
    var quillInstances = {};

    document.querySelectorAll('.rte-toggle-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var targetId = btn.dataset.target;
            var textarea = document.getElementById(targetId);
            if (!textarea) return;

            if (quillInstances[targetId]) {
                // Switch back to plain textarea
                textarea.value = quillInstances[targetId].root.innerHTML;
                quillInstances[targetId].container.parentNode.removeChild(quillInstances[targetId].container);
                delete quillInstances[targetId];
                textarea.style.display = '';
                btn.innerHTML = '<i class="bi bi-text-paragraph me-1" aria-hidden="true"></i>' + <?= json_encode(h(__('Rich Text'))) ?>;
                btn.classList.remove('btn-primary');
                btn.classList.add('btn-outline-secondary');
            } else {
                // Switch to Quill editor
                textarea.style.display = 'none';
                var editorDiv = document.createElement('div');
                textarea.parentNode.insertBefore(editorDiv, textarea);

                quillInstances[targetId] = new Quill(editorDiv, {
                    theme: 'snow',
                    modules: {
                        toolbar: [
                            [{ header: [1,2,3,false] }],
                            ['bold','italic','underline'],
                            ['blockquote'],
                            [{ list:'ordered' },{ list:'bullet' }],
                            ['link','clean']
                        ]
                    }
                });
                // Through Quill, not innerHTML, which would run the handlers in it.
                if (textarea.value.trim() !== '') {
                    quillInstances[targetId].setContents(
                        quillInstances[targetId].clipboard.convert({html: textarea.value + '<p><br></p>', text: '\n'})
                    );
                }

                textarea.form.addEventListener('submit', function () {
                    if (quillInstances[targetId]) {
                        textarea.value = quillInstances[targetId].root.innerHTML;
                    }
                }, { once: true });

                btn.innerHTML = '<i class="bi bi-textarea-t me-1" aria-hidden="true"></i>' + <?= json_encode(h(__('Plain Text'))) ?>;
                btn.classList.remove('btn-outline-secondary');
                btn.classList.add('btn-primary');
            }
        });
    });
}());
</script>
<?php endif; ?>
