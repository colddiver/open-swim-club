<?php
/**
 * Rich-text editor element (Quill 2 + quill-table-better).
 */
/** @var array<\App\Model\Entity\CmsMediaItem> $mediaItems */
$mediaItems = \Cake\ORM\TableRegistry::getTableLocator()->get('CmsMediaItems')
    ->find('translations')
    ->where(['cms_media_item_type_id' => 1])
    ->orderBy(['CmsMediaItems_name_translation.content' => 'ASC'])
    ->all()
    ->toArray();
$hasMedia   = !empty($mediaItems);
$rteModalId = 'rte-img-modal';  // singleton — one shared modal per page
// Images are uploaded to the media library rather than kept inline: a pasted image is otherwise
// stored as a data: URI, which bloats the record and which most email programs refuse to show.
$rteUploadUrl = $this->Url->build('/media-uploads/add');
$rteCsrf      = (string)$this->request->getAttribute('csrfToken');
?>
<link href="/lib/quill-2.0.3/quill.snow.css" rel="stylesheet">
<link href="/lib/quill-table-better-1.2.3/quill-table-better.css" rel="stylesheet">
<style>
/* ── Quill container sizing ────────────────────────────────────────────────── */
.ql-container {
    height: auto !important;
}
.ql-editor {
    height: auto !important;
    min-height: 150px;
    max-height: 400px;
    overflow-y: auto !important;
}

/* ── Bootstrap 5 typography inside the editor content area ────────────────── */
/* Base text */
.ql-editor {
    font-family: var(--bs-body-font-family, system-ui, -apple-system, "Segoe UI", sans-serif);
    font-size: var(--bs-body-font-size, 1rem);
    line-height: var(--bs-body-line-height, 1.5);
    color: var(--bs-body-color, #212529);
    background-color: var(--bs-body-bg, #fff);
}

/* Paragraphs */
.ql-editor p {
    margin-top: 0;
    margin-bottom: 1rem;
}

/* Headings */
.ql-editor h1,
.ql-editor h2,
.ql-editor h3,
.ql-editor h4,
.ql-editor h5,
.ql-editor h6 {
    font-family: var(--bs-headings-font-family, inherit);
    font-weight: var(--bs-headings-font-weight, 500);
    line-height: var(--bs-headings-line-height, 1.2);
    color: var(--bs-headings-color, inherit);
    margin-top: 0;
    margin-bottom: 0.5rem;
}
.ql-editor h1 { font-size: calc(1.375rem + 1.5vw); }
.ql-editor h2 { font-size: calc(1.325rem + 0.9vw); }
.ql-editor h3 { font-size: calc(1.3rem  + 0.6vw); }
.ql-editor h4 { font-size: calc(1.275rem + 0.3vw); }
.ql-editor h5 { font-size: 1.25rem; }
.ql-editor h6 { font-size: 1rem; }

/* Inline formatting */
.ql-editor strong { font-weight: bolder; }
.ql-editor em     { font-style: italic; }
.ql-editor s      { text-decoration: line-through; }

/* Links */
.ql-editor a {
    color: var(--bs-link-color, #0d6efd);
    text-decoration: underline;
}
.ql-editor a:hover {
    color: var(--bs-link-hover-color, #0a58ca);
}

/* Blockquote — Bootstrap-style left-border */
.ql-editor blockquote {
    padding: 0.375rem 1rem;
    margin: 0 0 1rem 0;
    border-left: 0.25rem solid var(--bs-border-color, #dee2e6);
    color: var(--bs-secondary-color, #6c757d);
    background: transparent;
    font-style: normal;
}

/* Lists — match Bootstrap 2 rem left padding */
.ql-editor ol,
.ql-editor ul {
    padding-left: 2rem;
    margin-top: 0;
    margin-bottom: 1rem;
}
.ql-editor li {
    margin-bottom: 0.25rem;
}

/* Tables — Bootstrap .table look */
.ql-editor table {
    width: 100%;
    margin-bottom: 1rem;
    vertical-align: top;
    border-collapse: collapse;
    caption-side: bottom;
}
.ql-editor table td,
.ql-editor table th {
    padding: 0.5rem;
    border: 1px solid var(--bs-border-color, #dee2e6);
    vertical-align: top;
}
.ql-editor table th {
    font-weight: var(--bs-headings-font-weight, 500);
    background-color: var(--bs-tertiary-bg, #f8f9fa);
}

/* Code (inline) */
.ql-editor code {
    font-family: var(--bs-font-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace);
    font-size: 0.875em;
    color: var(--bs-code-color, #d63384);
    background-color: var(--bs-tertiary-bg, #f8f9fa);
    padding: 0.1em 0.25em;
    border-radius: var(--bs-border-radius-sm, 0.2rem);
}

/* Images inserted via the editor */
.ql-editor img {
    max-width: 100%;
    height: auto;
    cursor: pointer;
}
.ql-editor img:hover {
    outline: 2px solid var(--bs-primary, #0d6efd);
    outline-offset: 1px;
}
.ql-editor img.rte-img-selected {
    outline: 2px solid var(--bs-primary, #0d6efd);
    outline-offset: 1px;
}

/* An image on its way to the media library */
.ql-editor img[data-rte-uploading] {
    opacity: 0.4;
}

/* Alignment */
.ql-editor .ql-align-center { text-align: center; }
.ql-editor .ql-align-right  { text-align: right; }
.ql-editor .ql-align-justify { text-align: justify; }

/* ── RTE image picker modal: media grid ────────────────────────────────────── */
.rte-media-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(90px, 1fr));
    gap: 0.5rem;
    max-height: 280px;
    overflow-y: auto;
}
.rte-media-item {
    cursor: pointer;
    border: 2px solid transparent;
    border-radius: var(--bs-border-radius, 0.375rem);
    overflow: hidden;
    text-align: center;
    padding: 4px;
    transition: border-color .15s;
}
.rte-media-item:hover  { border-color: var(--bs-primary, #0d6efd); }
.rte-media-item.active { border-color: var(--bs-primary, #0d6efd); background: var(--bs-primary-bg-subtle, #cfe2ff); }
.rte-media-item img {
    width: 100%;
    height: 60px;
    object-fit: contain;
    display: block;
}
.rte-media-item span {
    display: block;
    font-size: 0.65rem;
    color: var(--bs-secondary-color, #6c757d);
    overflow: hidden;
    text-overflow: ellipsis;
    white-space: nowrap;
    margin-top: 2px;
}
</style>
<script src="/lib/quill-2.0.3/quill.js"></script>
<script src="/lib/quill-table-better-1.2.3/quill-table-better.js"></script>

<!-- ── Image picker modal (singleton, shared by all editors on the page) ───── -->
<div class="modal fade" id="<?= h($rteModalId) ?>" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-image me-2"></i><?= __('Insert Image') ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= h(__('Close')) ?>"></button>
            </div>
            <div class="modal-body">
                <!-- Tabs -->
                <ul class="nav nav-tabs mb-3" id="<?= h($rteModalId) ?>-tabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active" id="<?= h($rteModalId) ?>-url-tab"
                                data-bs-toggle="tab" data-bs-target="#<?= h($rteModalId) ?>-url-pane"
                                type="button" role="tab">
                            <i class="bi bi-link-45deg me-1"></i><?= __('From URL') ?>
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="<?= h($rteModalId) ?>-upload-tab"
                                data-bs-toggle="tab" data-bs-target="#<?= h($rteModalId) ?>-upload-pane"
                                type="button" role="tab">
                            <i class="bi bi-upload me-1"></i><?= __('Upload') ?>
                        </button>
                    </li>
                    <?php if ($hasMedia): ?>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link" id="<?= h($rteModalId) ?>-media-tab"
                                data-bs-toggle="tab" data-bs-target="#<?= h($rteModalId) ?>-media-pane"
                                type="button" role="tab">
                            <i class="bi bi-images me-1"></i><?= __('CMS Media') ?>
                        </button>
                    </li>
                    <?php endif; ?>
                </ul>

                <div class="tab-content">
                    <!-- URL tab -->
                    <div class="tab-pane fade show active" id="<?= h($rteModalId) ?>-url-pane" role="tabpanel">
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="<?= h($rteModalId) ?>-url-input">
                                <?= __('Image URL') ?>
                            </label>
                            <input type="url" id="<?= h($rteModalId) ?>-url-input"
                                   class="form-control"
                                   placeholder="https://example.com/image.jpg">
                            <div class="form-text">
                                <?= __('The full address of the image itself, starting with https:// — not a Google Drive or Dropbox sharing page. To use a picture from your computer, use the Upload tab.') ?>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="<?= h($rteModalId) ?>-alt-input">
                                <?= __('Alt text') ?>
                            </label>
                            <input type="text" id="<?= h($rteModalId) ?>-alt-input"
                                   class="form-control"
                                   placeholder="<?= h(__('Describe the image (for accessibility)')) ?>">
                        </div>
                    </div>

                    <!-- Upload tab -->
                    <div class="tab-pane fade" id="<?= h($rteModalId) ?>-upload-pane" role="tabpanel">
                        <div class="mb-3">
                            <label class="form-label fw-semibold" for="<?= h($rteModalId) ?>-file-input">
                                <?= __('Image file') ?>
                            </label>
                            <input type="file" id="<?= h($rteModalId) ?>-file-input" class="form-control"
                                   accept="image/png,image/jpeg,image/gif,image/webp,image/avif">
                            <div class="form-text">
                                <?= __('PNG, JPEG, GIF, WebP or AVIF. The image is added to the Media Library, so you can use it again later.') ?>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label" for="<?= h($rteModalId) ?>-upload-alt-input">
                                <?= __('Alt text') ?>
                            </label>
                            <input type="text" id="<?= h($rteModalId) ?>-upload-alt-input"
                                   class="form-control"
                                   placeholder="<?= h(__('Describe the image (for accessibility)')) ?>">
                        </div>
                        <div class="text-danger small d-none" id="<?= h($rteModalId) ?>-upload-error"></div>
                    </div>

                    <?php if ($hasMedia): ?>
                    <!-- CMS Media tab -->
                    <div class="tab-pane fade" id="<?= h($rteModalId) ?>-media-pane" role="tabpanel">
                        <div class="rte-media-grid" id="<?= h($rteModalId) ?>-media-grid">
                            <?php foreach ($mediaItems as $m): ?>
                            <?php if (!$m->isImage()) continue; ?>
                            <div class="rte-media-item"
                                 data-src="<?= h($m->file_path) ?>"
                                 data-alt="<?= h($m->alt_text ?: $m->name) ?>"
                                 title="<?= h($m->name) ?>">
                                <img src="<?= h($m->file_path) ?>" alt="<?= h($m->name) ?>">
                                <span><?= h($m->name) ?></span>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php
                        $imageCount = count(array_filter($mediaItems, fn($m) => $m->isImage()));
                        if ($imageCount === 0):
                        ?>
                        <p class="text-center text-muted py-3 mb-0">
                            <?= __('No image media items found.') ?>
                            <a href="<?= $this->Url->build('/admin/media') ?>"><?= __('Upload some') ?></a>
                        </p>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <div class="modal-footer">
                <span class="form-text me-auto">
                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i><?= __('You can also paste or drag a picture straight into the text; it is uploaded the same way.') ?>
                </span>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="<?= h($rteModalId) ?>-insert-btn">
                    <i class="bi bi-image me-1"></i><?= __('Insert') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── Image properties modal (singleton) ────────────────────────────────── -->
<div class="modal fade" id="rte-img-props-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-image me-2"></i><?= __('Image Properties') ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= h(__('Close')) ?>"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="rte-img-props-alt"><?= __('Alt text') ?></label>
                    <input type="text" id="rte-img-props-alt" class="form-control form-control-sm"
                           placeholder="<?= h(__('Describe the image')) ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="rte-img-props-width"><?= __('Width') ?></label>
                    <input type="text" id="rte-img-props-width" class="form-control form-control-sm"
                           placeholder="<?= h(__('e.g. 300px or 50%')) ?>">
                    <div class="form-text"><?= __('Leave empty to keep original size.') ?></div>
                </div>
                <div class="mb-0">
                    <label class="form-label fw-semibold" for="rte-img-props-align"><?= __('Alignment') ?></label>
                    <select id="rte-img-props-align" class="form-select form-select-sm">
                        <option value="none"><?= __('None (inline)') ?></option>
                        <option value="center"><?= __('Center') ?></option>
                        <option value="left"><?= __('Float left') ?></option>
                        <option value="right"><?= __('Float right') ?></option>
                    </select>
                </div>
            </div>
            <div class="modal-footer gap-2">
                <button type="button" class="btn btn-outline-danger btn-sm me-auto" id="rte-img-props-delete-btn">
                    <i class="bi bi-trash me-1"></i><?= __('Remove') ?>
                </button>
                <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary btn-sm" id="rte-img-props-save-btn">
                    <i class="bi bi-check-lg me-1"></i><?= __('Apply') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    Quill.register({'modules/table-better': QuillTableBetter}, true);

    // ── Quill instance registry (for textarea sync after direct DOM edits) ───
    var _quillInstances = []; // [{ quill, textarea }]

    function syncTextarea(img) {
        _quillInstances.forEach(function (inst) {
            if (inst.quill.root.contains(img)) {
                var html = inst.quill.root.innerHTML;
                inst.textarea.value = (html === '<p><br></p>') ? '' : html;
            }
        });
    }

    // ── Image properties modal ────────────────────────────────────────────────
    var _activeImg   = null;
    var _propsModal  = null;

    function getPropsModal() {
        if (!_propsModal) {
            var el = document.getElementById('rte-img-props-modal');
            if (el) _propsModal = new bootstrap.Modal(el);
        }
        return _propsModal;
    }

    function openImageProps(img) {
        _activeImg = img;

        // Read current values
        document.getElementById('rte-img-props-alt').value = img.getAttribute('alt') || '';

        var w = img.style.width || img.getAttribute('width') || '';
        document.getElementById('rte-img-props-width').value = w;

        var align = 'none';
        if (img.style.float === 'left')       align = 'left';
        else if (img.style.float === 'right') align = 'right';
        else if (img.style.display === 'block' && img.style.marginLeft === 'auto') align = 'center';
        document.getElementById('rte-img-props-align').value = align;

        getPropsModal().show();
    }

    function applyImageProps() {
        if (!_activeImg) return;

        _activeImg.setAttribute('alt', document.getElementById('rte-img-props-alt').value);

        var w = document.getElementById('rte-img-props-width').value.trim();
        _activeImg.style.width = w || '';
        _activeImg.removeAttribute('width');

        // Clear existing alignment styles
        _activeImg.style.float        = '';
        _activeImg.style.display      = '';
        _activeImg.style.marginLeft   = '';
        _activeImg.style.marginRight  = '';
        _activeImg.style.marginBottom = '';

        var align = document.getElementById('rte-img-props-align').value;
        if (align === 'center') {
            _activeImg.style.display    = 'block';
            _activeImg.style.marginLeft = 'auto';
            _activeImg.style.marginRight = 'auto';
        } else if (align === 'left') {
            _activeImg.style.float        = 'left';
            _activeImg.style.marginRight  = '1rem';
            _activeImg.style.marginBottom = '0.5rem';
        } else if (align === 'right') {
            _activeImg.style.float        = 'right';
            _activeImg.style.marginLeft   = '1rem';
            _activeImg.style.marginBottom = '0.5rem';
        }

        syncTextarea(_activeImg);
        _activeImg.classList.remove('rte-img-selected');
        _activeImg = null;
        getPropsModal().hide();
    }

    function deleteImage() {
        if (!_activeImg) return;
        var img = _activeImg;
        _activeImg = null;
        getPropsModal().hide();
        // Remove after modal closes to avoid layout flash
        setTimeout(function () {
            var parent = img.parentNode;
            if (parent) {
                parent.removeChild(img);
                syncTextarea(parent);
            }
        }, 150);
    }

    document.addEventListener('DOMContentLoaded', function () {
        var saveBtn   = document.getElementById('rte-img-props-save-btn');
        var deleteBtn = document.getElementById('rte-img-props-delete-btn');
        if (saveBtn)   saveBtn.addEventListener('click', applyImageProps);
        if (deleteBtn) deleteBtn.addEventListener('click', deleteImage);

        // Clear selection highlight when props modal closes without saving
        var propsEl = document.getElementById('rte-img-props-modal');
        if (propsEl) {
            propsEl.addEventListener('hidden.bs.modal', function () {
                if (_activeImg) {
                    _activeImg.classList.remove('rte-img-selected');
                    _activeImg = null;
                }
            });
        }
    });

    // ── Uploading images to the media library ────────────────────────────────
    // Every way a picture can enter the editor ends here: the Upload tab, a file
    // pasted or dropped (Quill's uploader), and an image that arrives inline as a
    // data: URI inside pasted HTML. Inline images are what broke email — Gmail
    // will not show them — so they are swapped for the uploaded file's address.
    var UPLOAD_URL  = <?= json_encode($rteUploadUrl) ?>;
    var CSRF_TOKEN  = <?= json_encode($rteCsrf) ?>;
    var IMAGE_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp', 'image/avif'];
    var IMAGE_EXT   = {'image/png': 'png', 'image/jpeg': 'jpg', 'image/gif': 'gif', 'image/webp': 'webp', 'image/avif': 'avif'};
    var MSG = {
        uploading: <?= json_encode(__('Uploading the image to the Media Library…')) ?>,
        failed:    <?= json_encode(__('The image could not be uploaded ({0}) and was removed from the text. Try again with the image button.')) ?>,
        refused:   <?= json_encode(__('The image could not be uploaded and was removed from the text. Check that you are still signed in, then try again with the image button.')) ?>,
        notImage:  <?= json_encode(__('Only PNG, JPEG, GIF, WebP and AVIF images can be inserted.')) ?>
    };

    // Media names double as {{img.name}} tokens, so derive a token-safe one from
    // the file name (as the media library's own drop well does). The server
    // de-duplicates it (auto_unique). A clipboard image is always "image.png".
    function mediaName(fileName) {
        var base = String(fileName || '').replace(/\.[^.]+$/, '').toLowerCase();
        base = base.replace(/[^a-z0-9._-]+/g, '-').replace(/^[-.]+|[-.]+$/g, '');
        return (!base || base === 'image') ? 'pasted-image' : base;
    }

    // Resolves with the uploaded image's path; rejects with a message for the user.
    function uploadImage(file) {
        if (IMAGE_TYPES.indexOf(file.type) === -1) {
            return Promise.reject(MSG.notImage);
        }
        // The server goes by the extension, and a pasted image may have none.
        var fileName = file.name && /\.[a-z0-9]+$/i.test(file.name)
            ? file.name
            : 'pasted-image.' + IMAGE_EXT[file.type];
        var data = new FormData();
        data.append('name', mediaName(fileName));
        data.append('auto_unique', '1');
        data.append('media_file', file, fileName);

        return fetch(UPLOAD_URL, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': CSRF_TOKEN },
            body: data,
            credentials: 'same-origin'
        })
        .then(function (r) {
            // A refused request is redirected to an HTML page, not answered in JSON.
            return r.json().catch(function () { return null; });
        }, function () {
            return null;
        })
        .then(function (json) {
            if (json && json.success && json.item && json.item.file_path) {
                return json.item.file_path;
            }
            throw (json && json.error) ? MSG.failed.replace('{0}', json.error) : MSG.refused;
        });
    }

    function dataUriToFile(uri) {
        var m = /^data:([^;,]+)(;base64)?,([\s\S]*)$/.exec(uri || '');
        if (!m || IMAGE_TYPES.indexOf(m[1]) === -1) {
            return null;
        }
        var raw   = m[2] ? atob(m[3]) : decodeURIComponent(m[3]);
        var bytes = new Uint8Array(raw.length);
        for (var i = 0; i < raw.length; i++) {
            bytes[i] = raw.charCodeAt(i);
        }

        return new File([bytes], 'pasted-image.' + IMAGE_EXT[m[1]], { type: m[1] });
    }

    // One line under each editor saying what the uploads are doing.
    function setStatus(quill, text, isError) {
        var el = quill.rteStatus;
        if (!el) {
            return;
        }
        el.textContent = text || '';
        el.classList.toggle('d-none', !text);
        el.classList.toggle('text-danger', !!isError);
        el.classList.toggle('text-muted', !isError);
    }

    function syncQuill(quill) {
        _quillInstances.forEach(function (inst) {
            if (inst.quill === quill) {
                var html = quill.root.innerHTML;
                inst.textarea.value = (html === '<p><br></p>') ? '' : html;
            }
        });
    }

    // Quill's uploader: files pasted or dropped into the editor.
    function uploadFiles(quill, index, files) {
        var chain = Promise.resolve();
        Array.prototype.slice.call(files).forEach(function (file) {
            chain = chain.then(function () {
                setStatus(quill, MSG.uploading, false);
                return uploadImage(file).then(function (path) {
                    quill.insertEmbed(index, 'image', path, Quill.sources.USER);
                    index += 1;
                    setStatus(quill, '', false);
                }, function (message) {
                    setStatus(quill, message, true);
                });
            });
        });
        chain.then(function () {
            quill.setSelection(index, Quill.sources.SILENT);
        });
    }

    // Images that arrived inline, inside pasted HTML (from a web page, Word…).
    function uploadInlineImages(quill) {
        quill.root.querySelectorAll('img[src^="data:"]:not([data-rte-uploading])').forEach(function (img) {
            img.setAttribute('data-rte-uploading', '1');
            setStatus(quill, MSG.uploading, false);
            var file = dataUriToFile(img.getAttribute('src'));
            (file ? uploadImage(file) : Promise.reject(MSG.notImage))
                .then(function (path) {
                    img.setAttribute('src', path);
                    img.removeAttribute('data-rte-uploading');
                    setStatus(quill, '', false);
                }, function (message) {
                    img.remove();
                    setStatus(quill, message, true);
                })
                .then(function () {
                    quill.update(Quill.sources.USER);
                    syncQuill(quill);
                });
        });
    }

    // ── Shared image insert modal state ──────────────────────────────────────
    var _activeQuill     = null;
    var _selectedMediaSrc = null;
    var _selectedMediaAlt = null;
    var _modal           = null;

    function getModal() {
        if (!_modal) {
            var el = document.getElementById('<?= h($rteModalId) ?>');
            if (el) _modal = new bootstrap.Modal(el);
        }
        return _modal;
    }

    function openImageModal(quill) {
        _activeQuill      = quill;
        _selectedMediaSrc = null;
        _selectedMediaAlt = null;

        // Reset URL inputs
        var urlInput = document.getElementById('<?= h($rteModalId) ?>-url-input');
        var altInput = document.getElementById('<?= h($rteModalId) ?>-alt-input');
        if (urlInput) urlInput.value = '';
        if (altInput) altInput.value = '';
        ['file-input', 'upload-alt-input'].forEach(function (suffix) {
            var el = document.getElementById('<?= h($rteModalId) ?>-' + suffix);
            if (el) el.value = '';
        });
        var uploadError = document.getElementById('<?= h($rteModalId) ?>-upload-error');
        if (uploadError) uploadError.classList.add('d-none');

        // Deselect any previously selected media item
        document.querySelectorAll('#<?= h($rteModalId) ?>-media-grid .rte-media-item.active')
            .forEach(function (el) { el.classList.remove('active'); });

        // Switch to URL tab by default
        var urlTabBtn = document.getElementById('<?= h($rteModalId) ?>-url-tab');
        if (urlTabBtn) {
            var bsTab = bootstrap.Tab.getOrCreateInstance(urlTabBtn);
            bsTab.show();
        }

        var m = getModal();
        if (m) m.show();
    }

    function insertImage(src, alt) {
        if (!_activeQuill || !src) return;
        var range = _activeQuill.getSelection(true);
        _activeQuill.insertEmbed(range.index, 'image', src, Quill.sources.USER);
        // Set alt text on the inserted image node
        if (alt) {
            var imgs = _activeQuill.root.querySelectorAll('img[src="' + CSS.escape(src) + '"]');
            if (imgs.length) imgs[imgs.length - 1].setAttribute('alt', alt);
        }
        _activeQuill.setSelection(range.index + 1, Quill.sources.SILENT);
        var m = getModal();
        if (m) m.hide();
    }

    // Insert button handler
    document.addEventListener('DOMContentLoaded', function () {
        var insertBtn = document.getElementById('<?= h($rteModalId) ?>-insert-btn');
        if (insertBtn) {
            insertBtn.addEventListener('click', function () {
                var uploadPane = document.getElementById('<?= h($rteModalId) ?>-upload-pane');
                if (uploadPane && uploadPane.classList.contains('active')) {
                    var fileInput   = document.getElementById('<?= h($rteModalId) ?>-file-input');
                    var uploadAlt   = document.getElementById('<?= h($rteModalId) ?>-upload-alt-input');
                    var uploadError = document.getElementById('<?= h($rteModalId) ?>-upload-error');
                    var file = fileInput && fileInput.files ? fileInput.files[0] : null;
                    if (!file) return;
                    uploadError.classList.add('d-none');
                    insertBtn.disabled = true;
                    uploadImage(file).then(function (path) {
                        insertImage(path, uploadAlt ? uploadAlt.value.trim() : '');
                    }, function (message) {
                        uploadError.textContent = message;
                        uploadError.classList.remove('d-none');
                    }).then(function () {
                        insertBtn.disabled = false;
                    });
                    return;
                }

                // Determine active tab
                var mediaTabPane = document.getElementById('<?= h($rteModalId) ?>-media-pane');
                var onMediaTab   = mediaTabPane && mediaTabPane.classList.contains('active');

                if (onMediaTab) {
                    if (_selectedMediaSrc) {
                        insertImage(_selectedMediaSrc, _selectedMediaAlt || '');
                    }
                } else {
                    var urlInput = document.getElementById('<?= h($rteModalId) ?>-url-input');
                    var altInput = document.getElementById('<?= h($rteModalId) ?>-alt-input');
                    var src = urlInput ? urlInput.value.trim() : '';
                    var alt = altInput ? altInput.value.trim() : '';
                    if (src) insertImage(src, alt);
                }
            });
        }

        // Media grid item selection
        document.querySelectorAll('#<?= h($rteModalId) ?>-media-grid .rte-media-item').forEach(function (item) {
            item.addEventListener('click', function () {
                document.querySelectorAll('#<?= h($rteModalId) ?>-media-grid .rte-media-item')
                    .forEach(function (el) { el.classList.remove('active'); });
                item.classList.add('active');
                _selectedMediaSrc = item.dataset.src;
                _selectedMediaAlt = item.dataset.alt || '';
            });
        });

        // Also allow double-click to immediately insert from media grid
        document.querySelectorAll('#<?= h($rteModalId) ?>-media-grid .rte-media-item').forEach(function (item) {
            item.addEventListener('dblclick', function () {
                _selectedMediaSrc = item.dataset.src;
                _selectedMediaAlt = item.dataset.alt || '';
                insertImage(_selectedMediaSrc, _selectedMediaAlt);
            });
        });

        // Allow pressing Enter in URL field to insert
        var urlInput = document.getElementById('<?= h($rteModalId) ?>-url-input');
        if (urlInput) {
            urlInput.addEventListener('keydown', function (e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    if (insertBtn) insertBtn.click();
                }
            });
        }
    });

    // ── Initialize editors. Exposed as window.initRteInContainer(root) so rows
    //    added at runtime (e.g. season-wizard package/event rows) reuse this exact
    //    config — including the table-better module. Without it, dynamically-built
    //    editors lacked table-better while quill-table-better's global list handler
    //    expects it, crashing on list-apply ("cannot destructure cellSelection"). ─
    window.initRteInContainer = function (root) {
    (root || document).querySelectorAll('textarea.rtEditor:not(.rte-initialized), textarea.summernote:not(.rte-initialized)').forEach(function (textarea) {
        textarea.classList.add('rte-initialized');
        var editorDiv = document.createElement('div');
        textarea.style.display = 'none';
        textarea.parentNode.insertBefore(editorDiv, textarea);

        var quill = new Quill(editorDiv, {
            theme: 'snow',
            modules: {
                toolbar: {
                    container: [
                        [{ header: [1, 2, 3, 4, 5, 6, false] }],
                        ['bold', 'italic', 'underline', 'strike'],
                        [{ align: [] }],
                        ['blockquote'],
                        [{ list: 'ordered' }, { list: 'bullet' }],
                        ['link', 'image', { 'table-better': '' }, 'clean']
                    ],
                    handlers: {
                        image: function () {
                            openImageModal(quill);
                        }
                    }
                },
                uploader: {
                    mimetypes: IMAGE_TYPES,
                    handler: function (range, files) {
                        uploadFiles(quill, range.index, files);
                    }
                },
                'table-better': {
                    language: 'en_US',
                    menus: ['column', 'row', 'merge', 'table', 'cell', 'wrap', 'delete'],
                    toolbarTable: true
                }
            }
        });

        // Replace the text with this HTML. Never setContents(): it empties every table, so that opening a
        // page with one and saving it lost the table.
        quill.setHtml = function (html, source) {
            var Delta = Quill.import('delta');
            var delta = quill.clipboard.convert({html: (html || '') + '<p><br></p>', text: '\n'});
            quill.updateContents(new Delta().delete(quill.getLength()).concat(delta), source || 'api');
        };

        // Given to Quill rather than put in the page first: an element's handlers run as soon as it
        // is made from markup, before Quill has thrown away what it does not know.
        if (textarea.value.trim() !== '') {
            quill.setHtml(textarea.value, 'silent');
            quill.history.clear();
        }

        // Register instance for textarea sync after direct DOM edits
        _quillInstances.push({ quill: quill, textarea: textarea });
        // Other scripts on the page reach the editor through its textarea: the AI translate
        // buttons (webroot/js/ai-translate.js) fill a rich field with quill.setHtml().
        textarea.quill = quill;

        quill.rteStatus = document.createElement('div');
        quill.rteStatus.className = 'form-text d-none';
        quill.rteStatus.setAttribute('role', 'status');
        textarea.parentNode.insertBefore(quill.rteStatus, textarea);

        // Only what the user brings in: content loaded from the database is left
        // alone, so opening an old page never creates media items by itself.
        quill.on('text-change', function (delta, oldDelta, source) {
            if (source === Quill.sources.USER) {
                uploadInlineImages(quill);
            }
        });

        // Click on an image inside the editor → open properties modal
        editorDiv.addEventListener('click', function (e) {
            if (e.target.tagName === 'IMG') {
                e.preventDefault();
                e.stopPropagation();
                // Clear any previous selection highlight
                editorDiv.querySelectorAll('img.rte-img-selected')
                    .forEach(function (el) { el.classList.remove('rte-img-selected'); });
                e.target.classList.add('rte-img-selected');
                openImageProps(e.target);
            }
        });

        // Keep textarea in sync on every edit so native `required` validation
        // sees the actual content (the submit-event sync fires too late).
        quill.on('text-change', function () {
            var html = quill.root.innerHTML;
            // Quill's empty state is '<p><br></p>' — treat that as truly empty
            // so `required` validation correctly rejects blank editors.
            textarea.value = (html === '<p><br></p>') ? '' : html;
        });

        // The browser cannot point at a field it does not show: without this, a required editor left
        // empty stopped the form and said nothing.
        textarea.addEventListener('invalid', function (e) {
            e.preventDefault();
            quill.rteStatus.textContent = textarea.validationMessage;
            quill.rteStatus.classList.remove('d-none');
            quill.rteStatus.classList.add('text-danger');
            if (textarea.form.querySelector(':invalid:not(fieldset)') === textarea) {
                quill.focus();
                editorDiv.scrollIntoView({ block: 'center' });
            }
        });
        quill.on('text-change', function () {
            if (textarea.value !== '' && quill.rteStatus.classList.contains('text-danger')) {
                quill.rteStatus.textContent = '';
                quill.rteStatus.classList.add('d-none');
                quill.rteStatus.classList.remove('text-danger');
            }
        });

        // Also sync on submit as a belt-and-suspenders fallback.
        textarea.form.addEventListener('submit', function () {
            textarea.value = quill.root.innerHTML;
        });
    });
    };

    window.initRteInContainer(document);
}());
</script>
