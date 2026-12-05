<?php
/**
 * Token picker element.
 *
 * Params:
 *   $tokenType      string   'text'|'color'|'url'|'media'|null (null = all non-media)
 *   $tokens         array    Token entities (pre-loaded from controller)
 *   $mediaItems     array    MediaItem entities
 *   $editorVar      string   JS variable name of Monaco editor (default: 'monacoEditor')
 *   $panelId        string   Unique ID for the list collapse panel
 *   $modalId        string   Unique ID for the creation modal — pass one when something outside
 *                            this element needs to open it (default: generated)
 *   $csrfToken      string   CSRF token
 *   $configuredLocales string[] Configured locales
 *   $showCreate     bool     Show the "+" button that opens the creation modal (default: true)
 *   $insertPrefix   string   Prepended to the token string on insert (e.g. 'url(')
 *   $insertSuffix   string   Appended to the token string on insert (e.g. ')')
 *   $selectionMode  bool     When true, render checkboxes for form selection instead of Monaco insert buttons
 *   $selectionName  string   Form field name used in selection mode (default: 'media_keys[]')
 *   $showUpload     bool     Selection mode only — render a drag & drop well that uploads new
 *                            media items on the fly and selects them (default: false)
 *   $selectedValues string[] Selection mode only — media names to pre-check (default: [])
 */
$tokenType     = $tokenType ?? null;
$tokens        = $tokens ?? [];
$mediaItems    = $mediaItems ?? [];
$editorVar     = $editorVar ?? 'monacoEditor';
$showCreate    = $showCreate ?? true;
$locales       = $configuredLocales ?? ['en'];
$csrfToken     = $csrfToken ?? $this->request->getAttribute('csrfToken');
$insertPrefix  = $insertPrefix ?? '';
$insertSuffix  = $insertSuffix ?? '';
$selectionMode = $selectionMode ?? false;
$selectionName = $selectionName ?? 'media_keys[]';
$showUpload    = $showUpload ?? false;
$selectedValues = $selectedValues ?? [];
$panelId       = $panelId ?? 'token-picker-' . ($tokenType ?? 'all') . '-' . uniqid();
$tableId       = 'token-table-' . ($tokenType ?? 'all') . '-' . uniqid();
$modalId       = $modalId ?? 'token-modal-' . ($tokenType ?? 'all') . '-' . uniqid();
$pickrElId     = 'pickr-' . $panelId;

// Filter tokens by type for the list.
// null is treated as 'text' — other types each get their own picker card.
if ($tokenType === 'media') {
    $filteredTokens = [];
} else {
    $filteredTokens = array_filter($tokens, function ($t) use ($tokenType) {
        return $t->type === ($tokenType ?? 'text');
    });
}

$icons = [
    'text'  => 'bi-type',
    'color' => 'bi-palette',
    'url'   => 'bi-link-45deg',
    'media' => 'bi-image',
];
$icon = $icons[$tokenType ?? 'text'] ?? 'bi-braces';

// Existing media keys (to filter picker)
$existingMediaKeys = [];
foreach ($tokens as $t) {
    if (str_starts_with($t->token_key, 'img.')) {
        $existingMediaKeys[] = str_replace('img.', '', $t->token_key);
    }
}
$availableMedia = array_filter($mediaItems, fn($m) => !in_array($m->name, $existingMediaKeys, true));

$modalTitle = match($tokenType) {
    'color' => __('Add Colour Token'),
    'media' => __('Upload Image Token'),
    'url'   => __('Add URL Token'),
    default => __('Add Text Token'),
};
?>

<!-- ── Token picker card ──────────────────────────────────────────────────── -->
<div class="card mb-3 token-picker-card" data-token-type="<?= h($tokenType ?? 'all') ?>">
    <div class="card-header d-flex align-items-center">
        <a class="d-flex align-items-center gap-1 text-decoration-none text-reset flex-grow-1"
           role="button" data-bs-toggle="collapse" data-bs-target="#<?= h($panelId) ?>" aria-expanded="true">
            <i class="bi bi-chevron-down me-1" aria-hidden="true"></i>
            <h3 class="card-title mb-0">
                <i class="bi <?= h($icon) ?> me-1" aria-hidden="true"></i>
                <?= match($tokenType) {
                    'color' => __('Color Tokens'),
                    'url'   => __('URL Tokens'),
                    'media' => __('Media Tokens'),
                    default => __('Text Tokens'),
                } ?>
            </h3>
        </a>
        <?php if ($showCreate): ?>
        <button type="button"
                class="btn btn-xs btn-primary py-0 px-1 ms-auto"
                data-bs-toggle="modal" data-bs-target="#<?= h($modalId) ?>"
                title="<?= __('Create new token') ?>">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>
        </button>
        <?php endif; ?>
    </div>

    <!-- Token list -->
    <div class="collapse show" id="<?= h($panelId) ?>">
        <div class="card-body p-0">
            <?php if ($tokenType === 'media' && $selectionMode): ?>
            <!-- ── Selection mode: checkboxes for wizard forms ─────────── -->
            <div class="p-2">
                <?php if ($showUpload): ?>
                <!-- Drop well: uploads to the media library and selects on the fly -->
                <div id="<?= h($panelId) ?>-drop"
                     class="border rounded p-3 text-center text-muted mb-2"
                     style="border-style:dashed!important;cursor:pointer;">
                    <i class="bi bi-cloud-upload fs-4 d-block mb-1" aria-hidden="true"></i>
                    <?= __('Drop images here to add them, or') ?>
                    <label for="<?= h($panelId) ?>-files" class="text-primary"
                           style="cursor:pointer;"><?= __('choose files') ?></label>
                    <input type="file" id="<?= h($panelId) ?>-files" class="d-none" multiple
                           accept=".jpg,.jpeg,.png,.gif,.svg,.webp,.avif">
                    <div class="form-text mb-0">
                        <?= __('New images are added to the media library and selected automatically.') ?>
                    </div>
                    <div id="<?= h($panelId) ?>-progress" class="mt-1 fw-semibold small d-none"></div>
                </div>
                <div id="<?= h($panelId) ?>-upload-error" class="alert alert-danger d-none py-2 small"></div>
                <?php endif; ?>

                <p id="<?= h($tableId) ?>-empty"
                   class="text-center text-muted py-3 mb-0<?= empty($mediaItems) ? '' : ' d-none' ?>">
                    <?= __('No media items.') ?>
                    <?php if (!$showUpload): ?>
                    <a href="<?= $this->Url->build('/admin/media') ?>"><?= __('Add some') ?></a>
                    <?php endif; ?>
                </p>
                <div class="row g-2" id="<?= h($tableId) ?>">
                    <?php foreach ($mediaItems as $m): ?>
                    <?php $isSelected = in_array($m->name, $selectedValues, true); ?>
                    <div class="col-6 col-sm-4">
                        <label class="picker-select-item d-block position-relative" style="cursor:pointer">
                            <input type="checkbox"
                                   name="<?= h($selectionName) ?>"
                                   value="<?= h($m->name) ?>"
                                   class="picker-select-check d-none"
                                   <?= $isSelected ? 'checked' : '' ?>>
                            <div class="card border-2 h-100<?= $isSelected ? ' border-primary' : '' ?>">
                                <div class="overflow-hidden bg-light" style="height:60px">
                                    <?php if ($m->isImage()): ?>
                                    <img src="<?= h($m->file_path) ?>" alt="<?= h($m->name) ?>"
                                         class="w-100 h-100" style="object-fit:cover">
                                    <?php else: ?>
                                    <div class="d-flex align-items-center justify-content-center h-100 text-muted">
                                        <i class="bi bi-file-earmark-image fs-3"></i>
                                    </div>
                                    <?php endif; ?>
                                </div>
                                <div class="p-1 text-center">
                                    <small class="text-truncate d-block" title="<?= h($m->name) ?>">
                                        <?= h($m->name) ?>
                                    </small>
                                </div>
                                <div class="picker-check-badge position-absolute top-0 end-0 m-1<?= $isSelected ? '' : ' d-none' ?>">
                                    <span class="badge bg-primary rounded-circle" style="padding:3px 5px">
                                        <i class="bi bi-check-lg"></i>
                                    </span>
                                </div>
                            </div>
                        </label>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php elseif ($tokenType === 'media'): ?>
            <!-- ── Insert mode: table with Monaco insert buttons ────────── -->
            <div style="max-height:280px;overflow-y:auto;">
                <table class="table table-sm table-hover mb-0" id="<?= h($tableId) ?>">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th style="width:50px"></th>
                            <th><?= __('Token') ?></th>
                            <th style="width:40px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($mediaItems as $m): ?>
                        <tr>
                            <td class="p-1">
                                <?php if ($m->isImage()): ?>
                                    <img src="<?= h($m->file_path) ?>" alt="<?= h($m->name) ?>"
                                         style="height:32px;width:40px;object-fit:contain;">
                                <?php else: ?>
                                    <i class="bi bi-file-earmark-image text-muted" aria-hidden="true"></i>
                                <?php endif; ?>
                            </td>
                            <td><code class="small">{{img.<?= h($m->name) ?>}}</code></td>
                            <td>
                                <button type="button"
                                        class="btn btn-xs btn-outline-secondary py-0 px-1 copy-token-btn"
                                        data-token="<?= h($insertPrefix) ?>{{img.<?= h($m->name) ?>}}<?= h($insertSuffix) ?>"
                                        data-editor="<?= h($editorVar) ?>"
                                        title="<?= __('Insert into editor') ?>">
                                    <i class="bi bi-cursor-text" aria-hidden="true"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($mediaItems)): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3">
                            <?= __('No media items.') ?>
                            <a href="<?= $this->Url->build('/admin/media') ?>"><?= __('Add some') ?></a>
                        </td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div style="max-height:280px;overflow-y:auto;">
                <table class="table table-sm table-hover mb-0" id="<?= h($tableId) ?>">
                    <thead class="table-light sticky-top">
                        <tr>
                            <th><?= __('Key') ?></th>
                            <th><?= __('EN') ?></th>
                            <th style="width:40px"></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($filteredTokens as $t):
                            $allTrans = $t->get('_translations') ?? [];
                            $enVal    = $allTrans['en']->value ?? $t->value ?? '';
                        ?>
                        <tr>
                            <td><code class="small"><?= h($t->token_key) ?></code></td>
                            <td class="text-muted small text-truncate" style="max-width:120px"
                                title="<?= h($enVal) ?>">
                                <?php if ($t->type === 'color' && $enVal): ?>
                                    <span class="d-inline-block rounded me-1" aria-hidden="true"
                                          style="width:14px;height:14px;background:<?= h($enVal) ?>;border:1px solid #ccc;vertical-align:middle"></span>
                                <?php endif; ?>
                                <?= h($enVal) ?>
                            </td>
                            <td>
                                <button type="button"
                                        class="btn btn-xs btn-outline-secondary py-0 px-1 copy-token-btn"
                                        data-token="<?= h($insertPrefix) ?>{{<?= h($t->token_key) ?>}}<?= h($insertSuffix) ?>"
                                        data-editor="<?= h($editorVar) ?>"
                                        title="<?= __('Insert into editor') ?>">
                                    <i class="bi bi-cursor-text" aria-hidden="true"></i>
                                </button>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($filteredTokens)): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3"><?= __('No tokens defined.') ?></td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if ($showCreate): ?>
<!-- ── Creation modal ─────────────────────────────────────────────────────── -->
<div class="modal fade" id="<?= h($modalId) ?>" tabindex="-1"
     aria-labelledby="<?= h($modalId) ?>-label" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="<?= h($modalId) ?>-label">
                    <i class="bi <?= h($icon) ?> me-1" aria-hidden="true"></i><?= $modalTitle ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"
                        aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">

                <?php if ($tokenType === 'media'): ?>
                <!-- ── Media upload ──────────────────────────────────── -->
                <form id="<?= h($modalId) ?>-form"
                      enctype="multipart/form-data" novalidate
                      class="token-picker-upload-form"
                      data-editor="<?= h($editorVar) ?>"
                      data-table="<?= h($tableId) ?>"
                      data-modal="<?= h($modalId) ?>">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="<?= h($modalId) ?>-name"><?= __('Name') ?></label>
                        <input type="text" id="<?= h($modalId) ?>-name" name="name"
                               class="form-control"
                               placeholder="<?= __('e.g. hero-banner') ?>"
                               pattern="[a-z0-9._-]+"
                               title="<?= __('Lowercase letters, numbers, dots, dashes and underscores only') ?>"
                               required>
                        <div class="form-text"><?= __('Token will be: {{img.name}}') ?></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="<?= h($modalId) ?>-desc"><?= __('Description') ?></label>
                        <input type="text" id="<?= h($modalId) ?>-desc" name="description"
                               class="form-control">
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= __('File') ?></label>
                        <div id="<?= h($modalId) ?>-drop"
                             class="border rounded p-4 text-center text-muted"
                             style="border-style:dashed!important;cursor:pointer;">
                            <i class="bi bi-cloud-upload fs-3 d-block mb-1"></i>
                            <?= __('Drag & drop or') ?>
                            <label for="<?= h($modalId) ?>-file" class="text-primary" style="cursor:pointer;"><?= __('choose file') ?></label>
                            <input type="file" id="<?= h($modalId) ?>-file" name="media_file"
                                   class="d-none"
                                   accept=".jpg,.jpeg,.png,.gif,.svg,.webp,.avif">
                            <div id="<?= h($modalId) ?>-filename" class="mt-1 fw-semibold small d-none"></div>
                        </div>
                        <div class="form-text"><?= __('JPG, PNG, SVG, GIF, WebP, AVIF') ?></div>
                    </div>
                    <div class="picker-upload-error alert alert-danger d-none py-2 small mb-0"></div>
                </form>

                <?php elseif ($tokenType === 'color'): ?>
                <!-- ── Color token ───────────────────────────────────── -->
                <form id="<?= h($modalId) ?>-form" novalidate
                      class="token-picker-create-form"
                      data-insert-prefix="<?= h($insertPrefix) ?>"
                      data-insert-suffix="<?= h($insertSuffix) ?>"
                      data-type="color"
                      data-editor="<?= h($editorVar) ?>"
                      data-table="<?= h($tableId) ?>"
                      data-modal="<?= h($modalId) ?>">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                    <input type="hidden" name="type" value="color">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="<?= h($modalId) ?>-key"><?= __('Token Key') ?></label>
                        <input type="text" id="<?= h($modalId) ?>-key" name="token_key"
                               class="form-control" placeholder="<?= __('e.g. club.accent') ?>" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold"><?= __('Colour') ?></label>
                        <div class="d-flex align-items-center gap-3">
                            <div id="<?= h($pickrElId) ?>"></div>
                            <div>
                                <input type="hidden" name="_translations[en][value]"
                                       id="<?= h($pickrElId) ?>-value" class="picker-color-value" value="#000000">
                                <code id="<?= h($pickrElId) ?>-display" class="picker-color-display">#000000</code>
                            </div>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label" for="<?= h($modalId) ?>-desc"><?= __('Description') ?></label>
                        <input type="text" id="<?= h($modalId) ?>-desc" name="description" class="form-control">
                    </div>
                    <div class="picker-create-error alert alert-danger d-none py-2 small mb-0"></div>
                </form>

                <?php else: ?>
                <!-- ── Text / URL token ──────────────────────────────── -->
                <form id="<?= h($modalId) ?>-form" novalidate
                      class="token-picker-create-form"
                      data-insert-prefix="<?= h($insertPrefix) ?>"
                      data-insert-suffix="<?= h($insertSuffix) ?>"
                      data-type="<?= h($tokenType ?? 'text') ?>"
                      data-editor="<?= h($editorVar) ?>"
                      data-table="<?= h($tableId) ?>"
                      data-modal="<?= h($modalId) ?>">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                    <input type="hidden" name="type" value="<?= h($tokenType ?? 'text') ?>">
                    <div class="mb-3">
                        <label class="form-label fw-semibold" for="<?= h($modalId) ?>-key"><?= __('Token Key') ?></label>
                        <input type="text" id="<?= h($modalId) ?>-key" name="token_key"
                               class="form-control" placeholder="<?= __('e.g. site.phone') ?>" required>
                    </div>
                    <?php foreach ($locales as $loc): ?>
                    <div class="mb-3">
                        <label class="form-label" for="<?= h($modalId) ?>-val-<?= h($loc) ?>">
                            <?= __('Value') ?> <span class="badge bg-secondary fw-normal"><?= strtoupper(h($loc)) ?></span>
                        </label>
                        <input type="text" id="<?= h($modalId) ?>-val-<?= h($loc) ?>"
                               name="_translations[<?= h($loc) ?>][value]"
                               class="form-control">
                    </div>
                    <?php endforeach; ?>
                    <div class="mb-3">
                        <label class="form-label" for="<?= h($modalId) ?>-desc"><?= __('Description') ?></label>
                        <input type="text" id="<?= h($modalId) ?>-desc" name="description" class="form-control">
                    </div>
                    <div class="picker-create-error alert alert-danger d-none py-2 small mb-0"></div>
                </form>
                <?php endif; ?>

            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="submit" form="<?= h($modalId) ?>-form" class="btn btn-primary">
                    <i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= __('Add & Insert') ?>
                </button>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<script>
(function () {
    // ── Copy-token buttons: insert into Monaco editor (delegated; bind once
    //    per page — this element's script is emitted once per picker) ───────
    if (!window.__tokenPickerClickBound) {
        window.__tokenPickerClickBound = true;
        document.addEventListener('click', function (e) {
            var btn = e.target.closest('.copy-token-btn');
            if (!btn) return;
            var token  = btn.dataset.token;
            var editor = window[btn.dataset.editor || '<?= h($editorVar) ?>'];
            if (editor && typeof editor.executeEdits === 'function') {
                var sel = editor.getSelection();
                editor.executeEdits('', [{ range: sel, text: token, forceMoveMarkers: true }]);
                editor.focus();
            }
        });
    }

    // ── AJAX: text/url/color token creation ───────────────────────────────
    document.querySelectorAll('.token-picker-create-form').forEach(function (form) {
        if (form.dataset.tpBound) return;   // avoid rebinding (script runs once per picker)
        form.dataset.tpBound = '1';
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var errDiv        = form.querySelector('.picker-create-error');
            var data          = new FormData(form);
            var csrf          = form.querySelector('[name="_csrfToken"]').value;
            var tableId       = form.dataset.table;
            var editorVarName = form.dataset.editor;
            var insPrefix     = form.dataset.insertPrefix || '';
            var insSuffix     = form.dataset.insertSuffix || '';
            var modalId       = form.dataset.modal;

            fetch('<?= $this->Url->build('/admin/tokens') ?>', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                body: data,
            })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (json.success) {
                    var newKey  = json.token.token_key;
                    var enVal   = data.get('_translations[en][value]') || '';
                    var tbody   = document.querySelector('#' + tableId + ' tbody');
                    if (tbody) {
                        var empty = tbody.querySelector('td[colspan]');
                        if (empty) empty.closest('tr').remove();
                        var tr = document.createElement('tr');
                        tr.innerHTML = '<td><code class="small">' + escHtml(newKey) + '</code></td>'
                            + '<td class="text-muted small text-truncate" style="max-width:120px">' + escHtml(enVal) + '</td>'
                            + '<td><button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1 copy-token-btn"'
                            + ' data-token="' + escHtml(insPrefix) + '{{' + escHtml(newKey) + '}}' + escHtml(insSuffix) + '"'
                            + ' data-editor="' + escHtml(editorVarName) + '">'
                            + '<i class="bi bi-cursor-text" aria-hidden="true"></i></button></td>';
                        tbody.appendChild(tr);
                    }
                    var editor = window[editorVarName];
                    if (editor && typeof editor.executeEdits === 'function') {
                        var sel = editor.getSelection();
                        editor.executeEdits('', [{ range: sel, text: insPrefix + '{{' + newKey + '}}' + insSuffix, forceMoveMarkers: true }]);
                        editor.focus();
                    }
                    // Somewhere else on the page may be showing this token — say it now exists.
                    document.dispatchEvent(new CustomEvent('token-picker:created', {
                        detail: { key: newKey, kind: form.dataset.type || 'text' },
                    }));
                    form.reset();
                    if (errDiv) errDiv.classList.add('d-none');
                    var modalEl = document.getElementById(modalId);
                    if (modalEl) bootstrap.Modal.getInstance(modalEl)?.hide();
                } else {
                    var msgs = flattenErrors(json.errors || {});
                    if (errDiv) {
                        errDiv.textContent = msgs.length ? msgs.join('; ') : '<?= addslashes(__('Could not save token.')) ?>';
                        errDiv.classList.remove('d-none');
                    }
                }
            })
            .catch(function () {
                if (errDiv) {
                    errDiv.textContent = '<?= addslashes(__('Request failed.')) ?>';
                    errDiv.classList.remove('d-none');
                }
            });
        });
    });

    // ── AJAX: media upload ────────────────────────────────────────────────
    // Scope to THIS picker's own form (the drop-zone element ids below are
    // built from this script's modalId), and bind once.
    [document.getElementById('<?= h($modalId) ?>-form')].filter(function (f) {
        return f && f.classList.contains('token-picker-upload-form') && !f.dataset.tpBound;
    }).forEach(function (form) {
        form.dataset.tpBound = '1';
        // Drag-drop zone
        var dropZone  = document.getElementById('<?= h($modalId) ?>-drop');
        var fileInput = document.getElementById('<?= h($modalId) ?>-file');
        var fileLabel = document.getElementById('<?= h($modalId) ?>-filename');

        if (dropZone && fileInput) {
            dropZone.addEventListener('click', function (e) {
                if (!e.target.closest('label') && e.target !== fileInput) fileInput.click();
            });
            fileInput.addEventListener('change', function () {
                if (this.files.length > 0 && fileLabel) {
                    fileLabel.textContent = this.files[0].name;
                    fileLabel.classList.remove('d-none');
                    dropZone.classList.add('border-primary');
                }
            });
            ['dragover','dragenter'].forEach(function (ev) {
                dropZone.addEventListener(ev, function (e) {
                    e.preventDefault();
                    dropZone.classList.add('border-primary', 'bg-light');
                });
            });
            ['dragleave','dragend'].forEach(function (ev) {
                dropZone.addEventListener(ev, function () {
                    dropZone.classList.remove('border-primary', 'bg-light');
                });
            });
            dropZone.addEventListener('drop', function (e) {
                e.preventDefault();
                dropZone.classList.remove('bg-light');
                if (e.dataTransfer.files.length > 0) {
                    fileInput.files = e.dataTransfer.files;
                    if (fileLabel) {
                        fileLabel.textContent = e.dataTransfer.files[0].name;
                        fileLabel.classList.remove('d-none');
                    }
                    dropZone.classList.add('border-primary');
                }
            });
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (!form.checkValidity()) { form.reportValidity(); return; }
            var errDiv        = form.querySelector('.picker-upload-error');
            var submitBtn     = document.querySelector('[form="<?= h($modalId) ?>-form"]');
            var data          = new FormData(form);
            var csrf          = form.querySelector('[name="_csrfToken"]').value;
            var tableId       = form.dataset.table;
            var editorVarName = form.dataset.editor;
            var modalId       = form.dataset.modal;

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span><?= addslashes(__('Uploading…')) ?>';
            }

            fetch('<?= $this->Url->build('/admin/media/upload') ?>', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': csrf },
                body: data,
            })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (json.success) {
                    var m     = json.item;
                    var key   = 'img.' + m.name;
                    var isImg = (m.mime_type || '').startsWith('image/');
                    var tbody = document.querySelector('#' + tableId + ' tbody');
                    if (tbody) {
                        var empty = tbody.querySelector('td[colspan]');
                        if (empty) empty.closest('tr').remove();
                        var tr = document.createElement('tr');
                        tr.innerHTML = '<td class="p-1">'
                            + (isImg ? '<img src="' + escHtml(m.file_path) + '" alt="" style="height:32px;width:40px;object-fit:contain;">'
                                     : '<i class="bi bi-file-earmark-image text-muted"></i>')
                            + '</td>'
                            + '<td><code class="small">{{' + escHtml(key) + '}}</code></td>'
                            + '<td><button type="button" class="btn btn-xs btn-outline-secondary py-0 px-1 copy-token-btn"'
                            + ' data-token="<?= h($insertPrefix) ?>{{' + escHtml(key) + '}}<?= h($insertSuffix) ?>"'
                            + ' data-editor="' + escHtml(editorVarName) + '">'
                            + '<i class="bi bi-cursor-text" aria-hidden="true"></i></button></td>';
                        tbody.appendChild(tr);
                    }
                    var editor = window[editorVarName];
                    if (editor && typeof editor.executeEdits === 'function') {
                        var sel = editor.getSelection();
                        editor.executeEdits('', [{ range: sel, text: '<?= h($insertPrefix) ?>{{' + key + '}}<?= h($insertSuffix) ?>', forceMoveMarkers: true }]);
                        editor.focus();
                    }
                    document.dispatchEvent(new CustomEvent('token-picker:created', {
                        detail: { key: key, kind: 'image' },
                    }));
                    form.reset();
                    if (fileLabel) fileLabel.classList.add('d-none');
                    if (dropZone)  dropZone.classList.remove('border-primary');
                    if (errDiv) errDiv.classList.add('d-none');
                    var modalEl = document.getElementById(modalId);
                    if (modalEl) bootstrap.Modal.getInstance(modalEl)?.hide();
                } else {
                    if (errDiv) {
                        errDiv.textContent = json.error || '<?= addslashes(__('Upload failed.')) ?>';
                        errDiv.classList.remove('d-none');
                    }
                }
            })
            .catch(function () {
                if (errDiv) {
                    errDiv.textContent = '<?= addslashes(__('Request failed.')) ?>';
                    errDiv.classList.remove('d-none');
                }
            })
            .finally(function () {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = '<i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= addslashes(__('Add & Insert')) ?>';
                }
            });
        });
    });

    // ── Selection mode: toggle checkbox cards ─────────────────────────────
    // Delegated on the grid so cards added by the drop well work too.
    <?php if ($selectionMode): ?>
    var selectGrid = document.getElementById('<?= h($tableId) ?>');
    if (selectGrid) {
        selectGrid.addEventListener('click', function (e) {
            var label = e.target.closest('.picker-select-item');
            if (!label) return;
            e.preventDefault();
            setSelected(label, !label.querySelector('.picker-select-check').checked);
        });
    }

    function setSelected(label, checked) {
        var cb    = label.querySelector('.picker-select-check');
        var card  = label.querySelector('.card');
        var badge = label.querySelector('.picker-check-badge');
        cb.checked = checked;
        card.classList.toggle('border-primary', checked);
        if (badge) badge.classList.toggle('d-none', !checked);
        // Assigning .checked fires nothing on its own — announce it so hosts
        // (e.g. the carousel caption panel) can react to the selection.
        cb.dispatchEvent(new Event('change', { bubbles: true }));
    }
    <?php endif; ?>

    // ── Selection mode: drop well that uploads media on the fly ───────────
    <?php if ($selectionMode && $showUpload): ?>
    (function () {
        var dropWell = document.getElementById('<?= h($panelId) ?>-drop');
        var fileIn   = document.getElementById('<?= h($panelId) ?>-files');
        var progress = document.getElementById('<?= h($panelId) ?>-progress');
        var errDiv   = document.getElementById('<?= h($panelId) ?>-upload-error');
        var emptyMsg = document.getElementById('<?= h($tableId) ?>-empty');
        var allowed  = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'avif'];
        if (!dropWell || !fileIn || !selectGrid) return;

        dropWell.addEventListener('click', function (e) {
            if (!e.target.closest('label')) fileIn.click();
        });
        fileIn.addEventListener('change', function () {
            var files = this.files;
            this.value = '';            // allow re-picking the same file later
            uploadAll(files);
        });
        ['dragover', 'dragenter'].forEach(function (ev) {
            dropWell.addEventListener(ev, function (e) {
                e.preventDefault();
                dropWell.classList.add('border-primary', 'bg-light');
            });
        });
        ['dragleave', 'dragend'].forEach(function (ev) {
            dropWell.addEventListener(ev, function () {
                dropWell.classList.remove('border-primary', 'bg-light');
            });
        });
        dropWell.addEventListener('drop', function (e) {
            e.preventDefault();
            dropWell.classList.remove('border-primary', 'bg-light');
            uploadAll(e.dataTransfer.files);
        });

        // Derive a token-safe name from the file name: "Hero Banner 2.JPG" → "hero-banner-2".
        // The server de-duplicates it against existing media names (auto_unique).
        function slugify(fileName) {
            var base = String(fileName).replace(/\.[^.]+$/, '').toLowerCase();
            base = base.replace(/[^a-z0-9._-]+/g, '-').replace(/^[-.]+|[-.]+$/g, '');
            return base || 'image';
        }

        function showError(msg) {
            if (!errDiv) return;
            errDiv.textContent = msg;
            errDiv.classList.remove('d-none');
        }

        function addCard(item) {
            var isImg = (item.mime_type || '').indexOf('image/') === 0;
            var col   = document.createElement('div');
            col.className = 'col-6 col-sm-4';
            col.innerHTML = '<label class="picker-select-item d-block position-relative" style="cursor:pointer">'
                + '<input type="checkbox" name="<?= h($selectionName) ?>" value="' + escHtml(item.name) + '"'
                + ' class="picker-select-check d-none">'
                + '<div class="card border-2 h-100">'
                + '<div class="overflow-hidden bg-light" style="height:60px">'
                + (isImg
                    ? '<img src="' + escHtml(item.file_path) + '" alt="" class="w-100 h-100" style="object-fit:cover">'
                    : '<div class="d-flex align-items-center justify-content-center h-100 text-muted">'
                      + '<i class="bi bi-file-earmark-image fs-3"></i></div>')
                + '</div>'
                + '<div class="p-1 text-center"><small class="text-truncate d-block" title="' + escHtml(item.name) + '">'
                + escHtml(item.name) + '</small></div>'
                + '<div class="picker-check-badge position-absolute top-0 end-0 m-1 d-none">'
                + '<span class="badge bg-primary rounded-circle" style="padding:3px 5px">'
                + '<i class="bi bi-check-lg"></i></span></div>'
                + '</div></label>';
            selectGrid.appendChild(col);
            if (emptyMsg) emptyMsg.classList.add('d-none');
            setSelected(col.querySelector('.picker-select-item'), true);   // newly uploaded → selected
        }

        function uploadOne(file) {
            var ext = (file.name.split('.').pop() || '').toLowerCase();
            if (allowed.indexOf(ext) === -1) {
                showError('<?= addslashes(__('File type not allowed:')) ?> ' + file.name);
                return Promise.resolve();
            }
            var data = new FormData();
            data.append('name', slugify(file.name));
            data.append('auto_unique', '1');
            data.append('media_file', file);

            return fetch('<?= $this->Url->build('/admin/media/upload') ?>', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': '<?= h($csrfToken) ?>' },
                body: data,
            })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (json.success) {
                    addCard(json.item);
                } else {
                    showError((json.error || '<?= addslashes(__('Upload failed.')) ?>') + ' (' + file.name + ')');
                }
            })
            .catch(function () {
                showError('<?= addslashes(__('Request failed.')) ?>' + ' (' + file.name + ')');
            });
        }

        // Sequential: keeps slide order predictable and lets the server
        // de-duplicate names one upload at a time.
        function uploadAll(fileList) {
            var files = Array.prototype.slice.call(fileList || []);
            if (!files.length) return;
            if (errDiv) errDiv.classList.add('d-none');

            var done = 0;
            function tick() {
                if (!progress) return;
                var current = Math.min(done + 1, files.length);
                progress.textContent = '<?= addslashes(__('Uploading')) ?> ' + current + '/' + files.length + '…';
                progress.classList.remove('d-none');
            }
            tick();

            files.reduce(function (chain, file) {
                return chain.then(function () {
                    return uploadOne(file).then(function () { done++; tick(); });
                });
            }, Promise.resolve()).then(function () {
                if (progress) progress.classList.add('d-none');
            });
        }
    }());
    <?php endif; ?>

    function escHtml(str) {
        return String(str).replace(/&/g,'&amp;').replace(/</g,'&lt;').replace(/>/g,'&gt;').replace(/"/g,'&quot;');
    }

    // Recursively collect all leaf-level strings from a (possibly nested) errors object.
    // e.g. {token_key:{unique:"A token with this key already exists."}}
    //   or {_translations:{en:{value:{...}}}}
    function flattenErrors(obj, prefix) {
        var msgs = [];
        Object.keys(obj || {}).forEach(function (field) {
            var val = obj[field];
            if (typeof val === 'string') {
                msgs.push(prefix ? prefix + ': ' + val : val);
            } else if (val && typeof val === 'object') {
                // One level of field-name context (skip internal CakePHP keys like '_translations')
                var label = (prefix || (field.charAt(0) !== '_' ? field : null));
                flattenErrors(val, label).forEach(function (m) { msgs.push(m); });
            }
        });
        return msgs;
    }
}());
</script>

<?php if ($tokenType === 'color'): ?>
<?= $this->element('color_picker', [
    'pickrElId' => $pickrElId,
    'inputId'   => $pickrElId . '-value',
    'displayId' => $pickrElId . '-display',
    'lazyInit'  => true,
    'modalId'   => $modalId,
]) ?>
<?php endif; ?>
