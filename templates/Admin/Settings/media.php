<?php
/**
 * @var \App\View\AppView $this
 * @var bool $isSuperuser Set for every page (AppController).
 * @var \App\Model\Entity\CmsMediaItem[] $mediaItems
 * @var string[] $configuredLocales
 */
$csrfToken         = $this->request->getAttribute('csrfToken');
$importUrl         = $this->Url->build(['action' => 'importMedia']);
$configuredLocales = $configuredLocales ?? ['en'];
?>

<!-- Upload panel -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title mb-0">
                    <i class="bi bi-upload me-1" aria-hidden="true"></i><?= __('Add Media') ?>
                </h3>
            </div>
            <div class="card-body p-0">

                <!-- Phase 1: drop zone -->
                <div id="dropzone-phase" class="p-4">
                    <div id="drop-zone"
                         class="rounded-3 p-5 text-center"
                         style="border:2px dashed #adb5bd; cursor:pointer; transition:border-color .15s, background .15s;"
                         role="button" tabindex="0"
                         aria-label="<?= __('Drop images here or click to browse') ?>">
                        <input type="file" id="file-input" multiple
                               accept=".jpg,.jpeg,.png,.gif,.svg,.webp,.avif"
                               class="d-none" aria-hidden="true">
                        <i class="bi bi-cloud-upload text-muted d-block mb-2" style="font-size:3rem;" aria-hidden="true"></i>
                        <p class="fw-semibold mb-1"><?= __('Drop images here or click to browse') ?></p>
                        <p class="text-muted small mb-0"><?= __('JPG, PNG, SVG, GIF, WebP, AVIF · max 20 MB per file') ?></p>
                    </div>
                </div>

                <!-- Phase 2: confirmation list -->
                <div id="confirm-phase" class="d-none">
                    <input type="file" id="add-more-input" multiple
                           accept=".jpg,.jpeg,.png,.gif,.svg,.webp,.avif"
                           class="d-none" aria-hidden="true">

                    <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom flex-wrap gap-2">
                        <span class="fw-semibold">
                            <span id="file-count">0</span> <?= __('file(s) ready to import') ?>
                        </span>
                        <div class="d-flex gap-2">
                            <button type="button" id="add-more-btn" class="btn btn-sm btn-outline-secondary">
                                <i class="bi bi-plus" aria-hidden="true"></i> <?= __('Add More') ?>
                            </button>
                            <button type="button" id="cancel-btn" class="btn btn-sm btn-secondary">
                                <?= __('Cancel') ?>
                            </button>
                            <button type="button" id="import-btn" class="btn btn-primary btn-sm">
                                <i class="bi bi-box-arrow-in-down me-1" aria-hidden="true"></i><?= __('Import All') ?>
                            </button>
                        </div>
                    </div>

                    <div id="import-error" class="alert alert-danger d-none mx-3 mt-3" role="alert"></div>

                    <!-- Confirmation table -->
                    <div class="table-responsive">
                        <table class="table table-sm table-hover align-middle mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th style="width:56px"></th>
                                    <th style="width:3.5rem"></th>
                                    <th><?= __('Name') ?> <span class="text-muted fw-normal small"><?= __('(token key)') ?></span></th>
                                    <th><?= __('Description') ?></th>
                                    <th style="width:40px"></th>
                                </tr>
                            </thead>
                            <tbody id="confirm-tbody"></tbody>
                        </table>
                    </div>
                </div>

            </div>
        </div>
    </div>
</div>

<!-- Gallery list -->
<div class="card">
    <div class="card-header">
        <h3 class="card-title mb-0">
            <i class="bi bi-images me-1" aria-hidden="true"></i><?= __('Library') ?>
            <span class="badge bg-secondary ms-1"><?= count($mediaItems) ?></span>
        </h3>
    </div>
    <?php if (empty($mediaItems)): ?>
    <div class="card-body">
        <p class="text-muted mb-0">
            <?= __('No media items yet. Upload your first images above.') ?>
        </p>
    </div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:56px"></th>
                    <th><?= __('Name / Token') ?></th>
                    <th><?= __('Description') ?></th>
                    <th><?= __('Size') ?></th>
                    <th style="width:90px"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($mediaItems as $item): ?>
                <tr>
                    <td class="p-1 text-center">
                        <?php if ($item->isImage()): ?>
                            <img src="<?= h($item->file_path) ?>"
                                 alt="<?= h($item->name) ?>"
                                 style="width:48px;height:48px;object-fit:contain;"
                                 loading="lazy">
                        <?php else: ?>
                            <i class="bi bi-file-earmark-image text-muted fs-4" aria-hidden="true"></i>
                        <?php endif; ?>
                    </td>
                    <td>
                        <span class="fw-semibold"><?= h($item->name) ?></span><br>
                        <code class="small text-muted">{{img.<?= h($item->name) ?>}}</code>
                    </td>
                    <td class="text-muted small"><?= h($item->description) ?></td>
                    <td class="text-muted small text-nowrap"><?= h($item->formattedSize()) ?></td>
                    <td class="text-end text-nowrap">
                        <a href="<?= $this->Url->build(['action' => 'editMedia', $item->id]) ?>"
                           class="btn btn-xs btn-outline-secondary py-0 px-1 me-1"
                           title="<?= __('Edit') ?>">
                            <i class="bi bi-pencil" aria-hidden="true"></i>
                        </a>
                        <?php if ($isSuperuser): ?>
                        <form method="post" class="d-inline"
                              action="<?= $this->Url->build(['action' => 'deleteMedia', $item->id]) ?>"
                              onsubmit="return confirm(<?= h(json_encode(__('Delete "{0}"? This cannot be undone.', $item->name))) ?>)">
                            <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                            <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-1" title="<?= __('Delete') ?>">
                                <i class="bi bi-trash" aria-hidden="true"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<script>
(function () {
    var CSRF        = '<?= h($csrfToken) ?>';
    var IMPORT_URL  = '<?= h($importUrl) ?>';
    var ALLOWED_EXT = ['jpg','jpeg','png','gif','svg','webp','avif'];
    var LOCALES     = <?= json_encode(array_values($configuredLocales)) ?>;

    var selectedFiles = []; // [{file, previewUrl}]

    var dropZonePhase = document.getElementById('dropzone-phase');
    var confirmPhase  = document.getElementById('confirm-phase');
    var dropZone      = document.getElementById('drop-zone');
    var fileInput     = document.getElementById('file-input');
    var addMoreInput  = document.getElementById('add-more-input');
    var confirmTbody  = document.getElementById('confirm-tbody');
    var fileCountEl   = document.getElementById('file-count');
    var importBtn     = document.getElementById('import-btn');
    var errorDiv      = document.getElementById('import-error');

    function getExt(name) {
        var m = name.match(/\.([^.]+)$/);
        return m ? m[1].toLowerCase() : '';
    }
    function isAllowed(file) {
        return ALLOWED_EXT.indexOf(getExt(file.name)) !== -1;
    }
    function sanitizeName(filename) {
        return filename
            .replace(/\.[^.]+$/, '')
            .toLowerCase()
            .replace(/[^a-z0-9]+/g, '-')
            .replace(/^-+|-+$/g, '');
    }
    function setPhase(phase) {
        dropZonePhase.classList.toggle('d-none', phase !== 'drop');
        confirmPhase.classList.toggle('d-none', phase !== 'confirm');
    }

    function addFiles(fileList) {
        Array.from(fileList).forEach(function (f) {
            if (isAllowed(f)) {
                selectedFiles.push({
                    file: f,
                    previewUrl: f.type.startsWith('image/') ? URL.createObjectURL(f) : null,
                });
            }
        });
        if (selectedFiles.length > 0) {
            setPhase('confirm');
            renderList();
        }
    }

    function removeFile(idx) {
        if (selectedFiles[idx] && selectedFiles[idx].previewUrl) {
            URL.revokeObjectURL(selectedFiles[idx].previewUrl);
        }
        selectedFiles.splice(idx, 1);
        selectedFiles.length === 0 ? setPhase('drop') : renderList();
    }

    function renderList() {
        fileCountEl.textContent = selectedFiles.length;
        confirmTbody.innerHTML = '';

        selectedFiles.forEach(function (item, i) {
            var defaultName = sanitizeName(item.file.name);
            var rowCount    = LOCALES.length;

            LOCALES.forEach(function (locale, li) {
                var tr = document.createElement('tr');
                tr.dataset.fileIdx  = i;
                tr.dataset.locale   = locale;

                var previewCell = '';
                var removeCell  = '';

                if (li === 0) {
                    previewCell =
                        '<td class="p-1 text-center" style="width:56px;" rowspan="' + rowCount + '">' +
                            (item.previewUrl
                                ? '<img src="' + escHtml(item.previewUrl) + '" alt="" style="width:48px;height:48px;object-fit:contain;">'
                                : '<i class="bi bi-file-earmark-image text-muted fs-4" aria-hidden="true"></i>') +
                        '</td>';
                    removeCell =
                        '<td class="text-center" rowspan="' + rowCount + '">' +
                            '<button type="button" class="btn btn-sm btn-outline-danger remove-btn py-0 px-1" data-idx="' + i + '"' +
                                    ' aria-label="' + <?= json_encode(h(__('Remove'))) ?> + '">' +
                                '<i class="bi bi-x" aria-hidden="true"></i>' +
                            '</button>' +
                        '</td>';
                }

                tr.innerHTML =
                    previewCell +
                    '<td class="text-center"><span class="badge bg-secondary">' + escHtml(locale.toUpperCase()) + '</span></td>' +
                    '<td>' +
                        '<input type="text" class="form-control form-control-sm item-name" ' +
                               'data-file-idx="' + i + '" data-locale="' + escHtml(locale) + '"' +
                               ' value="' + escHtml(defaultName) + '"' +
                               ' placeholder="' + <?= json_encode(__('name')) ?> + '"' +
                               (li === 0 ? ' required' : '') + '>' +
                        (li === 0 ? '<div class="form-text token-hint mt-0" id="hint-' + i + '">{{img.' + escHtml(defaultName) + '}}</div>' : '') +
                    '</td>' +
                    '<td>' +
                        '<input type="text" class="form-control form-control-sm item-desc" ' +
                               'data-file-idx="' + i + '" data-locale="' + escHtml(locale) + '"' +
                               ' placeholder="' + <?= json_encode(h(__('optional'))) ?> + '">' +
                    '</td>' +
                    removeCell;

                confirmTbody.appendChild(tr);
            });
        });

        // Live token hint (from first locale's name input only)
        confirmTbody.querySelectorAll('.item-name').forEach(function (input) {
            input.addEventListener('input', function () {
                var fileIdx = this.dataset.fileIdx;
                var locale  = this.dataset.locale;
                if (locale === LOCALES[0]) {
                    var hint = document.getElementById('hint-' + fileIdx);
                    if (hint) hint.textContent = '{{img.' + this.value + '}}';
                }
            });
        });

        // Remove buttons
        confirmTbody.querySelectorAll('.remove-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                removeFile(parseInt(this.dataset.idx));
            });
        });
    }

    // Drop zone
    dropZone.addEventListener('dragover', function (e) {
        e.preventDefault();
        this.style.borderColor = '#0d6efd';
        this.style.background  = '#f0f4ff';
    });
    dropZone.addEventListener('dragleave', function () {
        this.style.borderColor = '#adb5bd';
        this.style.background  = '';
    });
    dropZone.addEventListener('drop', function (e) {
        e.preventDefault();
        this.style.borderColor = '#adb5bd';
        this.style.background  = '';
        addFiles(e.dataTransfer.files);
    });
    dropZone.addEventListener('click', function () { fileInput.click(); });
    dropZone.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); fileInput.click(); }
    });
    fileInput.addEventListener('change', function () { addFiles(this.files); this.value = ''; });

    // Add more
    document.getElementById('add-more-btn').addEventListener('click', function () { addMoreInput.click(); });
    addMoreInput.addEventListener('change', function () { addFiles(this.files); this.value = ''; });

    // Cancel
    document.getElementById('cancel-btn').addEventListener('click', function () {
        selectedFiles.forEach(function (item) { if (item.previewUrl) URL.revokeObjectURL(item.previewUrl); });
        selectedFiles = [];
        confirmTbody.innerHTML = '';
        errorDiv.classList.add('d-none');
        setPhase('drop');
    });

    // Import
    importBtn.addEventListener('click', function () {
        errorDiv.classList.add('d-none');

        var nameInputs = Array.from(confirmTbody.querySelectorAll('.item-name'));

        // Validate required name fields (first locale per file)
        var valid = true;
        nameInputs.forEach(function (input) {
            var isFirstLocale = input.dataset.locale === LOCALES[0];
            if (!isFirstLocale) return;
            var ok = /^[a-z0-9._-]+$/.test(input.value.trim());
            input.classList.toggle('is-invalid', !ok);
            if (!ok) valid = false;
        });
        // Also validate other locales if filled in
        nameInputs.forEach(function (input) {
            var val = input.value.trim();
            if (val === '') return;
            var ok = /^[a-z0-9._-]+$/.test(val);
            input.classList.toggle('is-invalid', !ok);
            if (!ok) valid = false;
        });

        if (!valid) {
            errorDiv.textContent = <?= json_encode(__('All names must be lowercase letters, numbers, dots, dashes or underscores.')) ?>;
            errorDiv.classList.remove('d-none');
            return;
        }

        var formData = new FormData();
        formData.append('_csrfToken', CSRF);

        // Append each file once (keyed by file index)
        selectedFiles.forEach(function (item, idx) {
            formData.append('files[' + idx + ']', item.file);
        });

        // Append per-locale translations: tr[fileIdx][locale][name|description]
        confirmTbody.querySelectorAll('.item-name').forEach(function (input) {
            var fileIdx = input.dataset.fileIdx;
            var locale  = input.dataset.locale;
            var val     = input.value.trim();
            // Fall back to first-locale name for empty non-primary locales
            if (val === '' && locale !== LOCALES[0]) {
                var primary = confirmTbody.querySelector('.item-name[data-file-idx="' + fileIdx + '"][data-locale="' + LOCALES[0] + '"]');
                val = primary ? primary.value.trim() : '';
            }
            formData.append('tr[' + fileIdx + '][' + locale + '][name]', val);
        });
        confirmTbody.querySelectorAll('.item-desc').forEach(function (input) {
            formData.append('tr[' + input.dataset.fileIdx + '][' + input.dataset.locale + '][description]', input.value.trim());
        });

        importBtn.disabled = true;
        importBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>' + <?= json_encode(h(__('Importing…'))) ?>;

        fetch(IMPORT_URL, { method: 'POST', body: formData })
            .then(function (r) {
                if (!r.ok && r.status === 413) {
                    throw new Error(<?= json_encode(__('The total upload size exceeds the server limit. Try uploading fewer files at once.')) ?>);
                }
                return r.json();
            })
            .then(function (json) {
                if (json.errors && json.errors.length > 0) {
                    errorDiv.innerHTML = json.errors.map(escHtml).join('<br>');
                    errorDiv.classList.remove('d-none');
                }
                if (json.saved > 0) {
                    window.location.href = json.redirect;
                } else {
                    importBtn.disabled = false;
                    importBtn.innerHTML = '<i class="bi bi-box-arrow-in-down me-1" aria-hidden="true"></i>' + <?= json_encode(h(__('Import All'))) ?>;
                }
            })
            .catch(function (err) {
                errorDiv.textContent = err.message || <?= json_encode(__('Network error. Please try again.')) ?>;
                errorDiv.classList.remove('d-none');
                importBtn.disabled = false;
                importBtn.innerHTML = '<i class="bi bi-box-arrow-in-down me-1" aria-hidden="true"></i>' + <?= json_encode(h(__('Import All'))) ?>;
            });
    });
}());
</script>
