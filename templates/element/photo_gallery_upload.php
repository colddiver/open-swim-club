<?php
/**
 * Photo gallery upload widget.
 *
 * Displays existing photos as a drag-and-drop sortable gallery.
 * New uploads are cropped with Cropper.js before being sent via AJAX.
 * Consistent drop-zone UI with /admin/media upload widget.
 *
 * Parameters:
 *   $ownerType  — 'product' or 'variant'
 *   $ownerId    — int, the owner entity's ID (required when editing)
 *   $photos     — iterable of StoreProductPhoto entities (existing photos)
 *   $cropW      — int, crop width in px (default 600)
 *   $cropH      — int, crop height in px (default 600)
 *   $label      — string, section heading (default 'Photos')
 *   $freeCrop   — bool, let the frame be any shape (default false)
 *   $uploadUrl, $deleteUrl, $reorderUrl — override the endpoints; the store's by default
 *   $hint       — string, the line under the drop zone
 *   $lightbox   — bool, add a magnifier to each thumbnail that opens the full-screen viewer
 *                 (default false; the caller must also render the `photo_lightbox` element)
 *   $manageGate — bool, keep the delete corners out of reach behind a "Manage photos" toggle
 *                 (default false)
 *
 * @var \App\View\AppView $this
 * @var string $ownerType
 * @var int|null $ownerId
 * @var iterable $photos
 * @var int $cropW
 * @var int $cropH
 * @var string $label
 * @var bool $freeCrop
 * @var string|null $uploadUrl
 * @var string|null $deleteUrl
 * @var string|null $reorderUrl
 * @var string|null $hint
 * @var bool $lightbox
 * @var bool $manageGate
 */

$ownerType ??= 'product';
$ownerId   ??= null;
$photos    ??= [];
$cropW     ??= 600;
$cropH     ??= 600;
$label     ??= __('Photos');

/*
 * The store's endpoints unless the caller names its own.
 *
 * A practice's photos are uploaded by a coach on the pool deck, not by an administrator, so they
 * cannot go through /admin -- but everything else about the widget is the same, and a second copy
 * of four hundred lines of drag-and-drop would only rot.
 */
$uploadUrl  = $uploadUrl  ?? ($ownerId ? "/admin/store/product-photos/upload/{$ownerType}/{$ownerId}" : null);
$deleteUrl  = $deleteUrl  ?? '/admin/store/product-photos/delete/';
$reorderUrl = $reorderUrl ?? ($ownerId ? "/admin/store/product-photos/reorder/{$ownerType}/{$ownerId}" : null);
// A whiteboard is not a square. Free cropping keeps a photograph of a workout legible; a product
// shot still wants the fixed frame the gallery lays out.
$freeCrop   = $freeCrop ?? false;
$hint       = $hint ?? __('JPG, PNG, WebP · max 20 MB');
/*
 * Opt-in, so the store's product gallery renders exactly what it rendered before.
 *
 * A coach had no way at all to enlarge a photograph: the thumbnail is a <div> with a drag handler
 * on it and nothing else. The magnifier is a button rather than the thumbnail itself because the
 * thumbnail is `draggable`, and a click that is really the beginning of a drag should not open a
 * full-screen overlay on top of the reorder. FB-0040.
 */
$lightbox   = $lightbox ?? false;
/*
 * A step between looking at a photograph and destroying one. FB-0036.
 *
 * "The button to remove a photo should not be so easy to trigger (perhaps add another step like a
 * manage photos button before you can reach the delete button). In its current implementation,
 * users are likely going to click on the photo to view it full screen but will instead hit the
 * delete button." That was written before there was anything to click a photograph *for*; now
 * that FB-0040 has put a magnifier in the opposite corner, the 22-pixel target a thumb lands on
 * by accident is more likely to be the wrong one, not less.
 *
 * Opt-in, like $lightbox, so /admin/store renders exactly what it rendered before: an
 * administrator editing a product is already inside a form they opened in order to change it, and
 * the report is about neither that screen nor that posture.
 *
 * The confirm() on delete stays. This is not a replacement for it -- a confirmation answers "did
 * you mean that", and by the time it is asked the reader has already had the fright. Nor is
 * either of them the access control: PhotoOwners decides who may delete, on the server, on every
 * request.
 */
$manageGate = $manageGate ?? false;

$csrfToken = $this->request->getAttribute('csrfToken') ?? '';

// Unique prefix per widget instance
$uid     = 'pg' . substr(md5(uniqid('', true)), 0, 8);
$modalId = $uid . 'CropModal';

// Serialize existing photos to JSON for JS
$existingJson = json_encode(array_values(array_map(
    fn($p) => ['id' => $p->id, 'url' => $p->url, 'display_order' => $p->display_order],
    is_array($photos) ? $photos : iterator_to_array($photos)
)));

// Load Cropper.js assets once per page
$this->Html->css(
    'https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css',
    ['block' => true]
);
$this->Html->script(
    'https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js',
    ['block' => true]
);
?>
<?php if ($manageGate): ?>
<style>
/* Scoped to this instance: two widgets on one page gate independently. */
#<?= $uid ?>.pg-viewing .gallery-delete-btn { display: none; }
</style>
<?php endif; ?>
<div class="photo-gallery-upload-widget<?= $manageGate ? ' pg-viewing' : '' ?>" id="<?= $uid ?>">

    <div class="d-flex align-items-center mb-1">
        <label class="form-label fw-semibold mb-0"><?= h($label) ?></label>
        <?php if ($manageGate && $ownerId !== null): ?>
        <button type="button"
                id="<?= $uid ?>_manageBtn"
                class="btn btn-sm btn-outline-secondary ms-auto"
                aria-pressed="false">
            <i class="bi bi-pencil-square me-1" aria-hidden="true"></i><?= __('Manage photos') ?>
        </button>
        <?php endif; ?>
    </div>

    <?php if ($ownerId === null): ?>
    <div class="alert alert-info py-2 small mb-2">
        <i class="bi bi-info-circle me-1"></i>
        <?= __('Save the record first, then you can upload photos here.') ?>
    </div>
    <?php else: ?>

    <!-- Sortable photo gallery -->
    <div id="<?= $uid ?>_gallery"
         class="d-flex flex-wrap gap-2 mb-3 p-2 rounded"
         style="min-height:80px; background:#f8f9fa; border:1px solid #dee2e6;"
         role="list"
         <?php if ($lightbox): ?>data-lightbox-group="<?= $uid ?>"<?php endif; ?>
         aria-label="<?= __('Photo gallery — drag to reorder') ?>">
        <template id="<?= $uid ?>_thumbTpl">
            <div class="position-relative gallery-thumb"
                 draggable="true"
                 style="width:96px; cursor:grab;"
                 role="listitem">
                <img src="" alt="" class="img-thumbnail d-block"
                     style="width:96px; height:96px; object-fit:cover;">
                <?php if ($lightbox): ?>
                <button type="button"
                        class="btn btn-dark btn-sm position-absolute top-0 start-0 p-0 lh-1 gallery-view-btn"
                        style="width:22px; height:22px; font-size:.7rem; opacity:.75;"
                        title="<?= __('View full screen') ?>"
                        aria-label="<?= __('View full screen') ?>">
                    <i class="bi bi-arrows-fullscreen" aria-hidden="true"></i>
                </button>
                <?php endif; ?>
                <button type="button"
                        class="btn btn-danger btn-sm position-absolute top-0 end-0 p-0 lh-1 gallery-delete-btn"
                        style="width:22px; height:22px; font-size:.7rem;"
                        title="<?= __('Delete') ?>"
                        aria-label="<?= __('Delete photo') ?>">
                    <i class="bi bi-x" aria-hidden="true"></i>
                </button>
                <div class="position-absolute bottom-0 start-0 end-0 text-center"
                     style="background:rgba(0,0,0,.35); font-size:.65rem; color:#fff; padding:1px 0;">
                    <i class="bi bi-grip-horizontal" aria-hidden="true"></i>
                </div>
            </div>
        </template>

        <p id="<?= $uid ?>_emptyMsg" class="text-muted small align-self-center ms-1 mb-0">
            <?= __('No photos yet — upload below.') ?>
        </p>
    </div>

    <!-- Drop zone: outer div handles drag/drop; inner label handles click-to-browse -->
    <div id="<?= $uid ?>_dropPhase">
        <input type="file" id="<?= $uid ?>_fileInput" accept="image/*" class="d-none" aria-hidden="true">
        <div id="<?= $uid ?>_dropZone"
             class="rounded-3 text-center"
             style="border:2px dashed #adb5bd; transition:border-color .15s, background .15s;">
            <label for="<?= $uid ?>_fileInput"
                   class="d-block p-4 mb-0"
                   style="cursor:pointer;">
                <i class="bi bi-cloud-upload text-muted d-block mb-1" style="font-size:2rem;" aria-hidden="true"></i>
                <p class="small mb-0 fw-semibold"><?= __('Drop images here or click to browse') ?></p>
                <p class="text-muted small mb-0"><?= h($hint) ?></p>
            </label>
        </div>
    </div>

    <!-- Upload progress indicator -->
    <div id="<?= $uid ?>_progress" class="d-none mt-2">
        <div class="d-flex align-items-center gap-2 text-muted small">
            <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
            <?= __('Uploading…') ?>
        </div>
    </div>

    <!-- Error banner -->
    <div id="<?= $uid ?>_error" class="alert alert-danger d-none mt-2 py-2 small" role="alert"></div>

    <?php endif; ?>
</div>

<!-- Cropper.js modal -->
<?php if ($ownerId !== null): ?>
<div class="modal fade" id="<?= $modalId ?>" tabindex="-1" aria-hidden="true"
     data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= __('Crop Photo') ?></h5>
                <button type="button" class="btn-close" id="<?= $uid ?>_cancelCrop1" aria-label="<?= __('Cancel') ?>"></button>
            </div>
            <div class="modal-body p-0" style="background:#111; max-height:65vh; overflow:hidden">
                <img id="<?= $uid ?>_cropSrc" src="" alt="" style="display:block; max-width:100%">
            </div>
            <div class="modal-footer">
                <small class="text-muted me-auto"><?= __('Drag to reposition · scroll to zoom') ?></small>
                <button type="button" class="btn btn-secondary" id="<?= $uid ?>_cancelCrop2"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="<?= $uid ?>_useCrop">
                    <i class="bi bi-scissors me-1"></i><?= __('Crop & Upload') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<?php
/*
 * Strings for the JS heredoc, as JSON rather than as `addslashes`.
 *
 * `json_encode()` produces the quotes as well, so these are pasted below without any of their own
 * -- which is the project convention and the only one that survives a translator's newline or
 * backslash. French is full of apostrophes; `addslashes` happened to cope with those and with
 * nothing else.
 */
$jsStrUploadFailed   = json_encode(__('Upload failed.'));
$jsStrNetworkError   = json_encode(__('Network error. Please try again.'));
$jsStrDeleteConfirm  = json_encode(__('Delete this photo?'));
$jsStrDeleteFailed   = json_encode(__('Could not delete photo.'));
$jsStrOrderFailed    = json_encode(__('Could not save order.'));
$jsStrNetworkOrder   = json_encode(__('Network error while saving order.'));
$jsStrNotAnImage     = json_encode(__('That file is not an image and was not uploaded.'));
$jsStrCouldNotRead   = json_encode(__('That photo could not be read on this device. Try a smaller one.'));
$jsStrManage         = json_encode(__('Manage photos'));
$jsStrManageDone     = json_encode(__('Done managing'));
$freeCropJs          = $freeCrop ? 'true' : 'false';

$js = <<<JS
(function () {
    'use strict';

    var UID        = '{$uid}';
    var MODAL_ID   = '{$modalId}';
    var CSRF       = '{$csrfToken}';
    var CROP_W     = {$cropW};
    var CROP_H     = {$cropH};
    var FREE_CROP  = {$freeCropJs};
    var UPLOAD_URL = '{$uploadUrl}';
    var DELETE_URL = '{$deleteUrl}';
    var REORDER_URL= '{$reorderUrl}';

    var MSG_UPLOAD_FAILED = {$jsStrUploadFailed};
    var MSG_NETWORK       = {$jsStrNetworkError};
    var MSG_DELETE_ASK    = {$jsStrDeleteConfirm};
    var MSG_DELETE_FAILED = {$jsStrDeleteFailed};
    var MSG_ORDER_FAILED  = {$jsStrOrderFailed};
    var MSG_ORDER_NETWORK = {$jsStrNetworkOrder};
    var MSG_NOT_AN_IMAGE  = {$jsStrNotAnImage};
    var MSG_UNREADABLE    = {$jsStrCouldNotRead};
    var MSG_MANAGE        = {$jsStrManage};
    var MSG_MANAGE_DONE   = {$jsStrManageDone};

    var gallery      = document.getElementById(UID + '_gallery');
    var emptyMsg     = document.getElementById(UID + '_emptyMsg');
    var dropZone     = document.getElementById(UID + '_dropZone');
    var fileInput    = document.getElementById(UID + '_fileInput');
    var progressEl   = document.getElementById(UID + '_progress');
    var errorEl      = document.getElementById(UID + '_error');
    var modalEl      = document.getElementById(MODAL_ID);
    var cropSrc      = document.getElementById(UID + '_cropSrc');
    var useCropBtn   = document.getElementById(UID + '_useCrop');
    var thumbTpl     = document.getElementById(UID + '_thumbTpl');
    var manageBtn    = document.getElementById(UID + '_manageBtn');
    var widgetEl     = document.getElementById(UID);

    var bsModal = null;
    var cropper = null;
    var pendingFile = null;

    /*
     * One cropper at a time, and nothing dropped on the floor.
     *
     * The drop handler used to take `files[0]` and say nothing about the rest, so a coach who
     * photographed the whiteboard in three shots and dragged all three got one of them, with no
     * error and nothing in the gallery to suggest anything had been lost. They are queued instead
     * and cropped one after another. Each upload is also waited for before the next crop opens, so
     * the server numbers them in the order the coach chose them rather than in whatever order the
     * requests happen to land. FB-0038.
     */
    var queue = [];
    var uploading = false;

    // Move modal to <body> so AdminLTE's overflow/transform containers don't trap it
    if (modalEl) {
        document.body.appendChild(modalEl);
        bsModal = new bootstrap.Modal(modalEl);
    }

    // ── Render existing photos ──────────────────────────────────────────────
    var existingPhotos = {$existingJson};
    existingPhotos.forEach(function (p) { addThumb(p.id, p.url); });
    updateEmptyMsg();

    // ── Drop zone ────────────────────────────────────────────────────────────
    if (dropZone) {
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
            enqueue(e.dataTransfer ? e.dataTransfer.files : null);
        });
    }

    if (fileInput) {
        fileInput.addEventListener('change', function () {
            enqueue(this.files);
            this.value = '';
        });
    }

    // ── The queue ────────────────────────────────────────────────────────────
    function enqueue(files) {
        if (!files || files.length === 0) return;

        var refused = 0;
        Array.prototype.forEach.call(files, function (f) {
            // An empty type is what several mobile pickers report for a photograph, so it is not
            // evidence against one; anything that names itself as something other than an image is.
            if (f.type && f.type.indexOf('image/') !== 0) { refused++; return; }
            queue.push(f);
        });
        if (refused > 0) setError(MSG_NOT_AN_IMAGE);

        nextInQueue();
    }

    function nextInQueue() {
        if (pendingFile || uploading || queue.length === 0) return;
        openCropper(queue.shift());
    }

    // ── Cropper.js ───────────────────────────────────────────────────────────
    function openCropper(file) {
        pendingFile = file;
        var reader = new FileReader();
        reader.onload = function (e) {
            cropSrc.src = e.target.result;
            if (bsModal) bsModal.show();
        };
        reader.onerror = function () {
            // Unhandled, this meant the dialog simply never opened and nothing anywhere said why.
            pendingFile = null;
            setError(MSG_UNREADABLE);
            nextInQueue();
        };
        reader.readAsDataURL(file);
    }

    function cancelCrop() {
        if (cropper) { cropper.destroy(); cropper = null; }
        pendingFile = null;
        if (bsModal) bsModal.hide(); else nextInQueue();
    }

    /** The crop could not be produced: say so, give the button back, and move on. */
    function failCrop() {
        pendingFile = null;
        if (useCropBtn) useCropBtn.disabled = false;
        setError(MSG_UNREADABLE);
        if (bsModal) bsModal.hide(); else nextInQueue();
    }

    if (modalEl) {
        modalEl.addEventListener('shown.bs.modal', function () {
            if (cropper) cropper.destroy();
            cropper = new Cropper(cropSrc, {
                aspectRatio: FREE_CROP ? NaN : CROP_W / CROP_H,
                viewMode: 1,
                autoCropArea: 0.95,
                movable: true,
                zoomable: true,
                rotatable: false,
                scalable: false,
            });
        });
        // The queue advances from here rather than from whatever hid the dialog: Bootstrap ignores
        // a show() that arrives while it is still hiding.
        modalEl.addEventListener('hidden.bs.modal', function () {
            if (cropper) { cropper.destroy(); cropper = null; }
            nextInQueue();
        });
        document.getElementById(UID + '_cancelCrop1').addEventListener('click', cancelCrop);
        document.getElementById(UID + '_cancelCrop2').addEventListener('click', cancelCrop);
    }

    if (useCropBtn) {
        useCropBtn.addEventListener('click', function () {
            if (!cropper || !pendingFile) return;
            useCropBtn.disabled = true;

            /*
             * Both of these can be null, and neither used to be checked.
             *
             * `getCroppedCanvas()` returns null whenever the cropper is not ready, which is what
             * happens when the browser could not decode the file that was chosen -- and nothing
             * stopped such a file being chosen, since the drop zone took whatever it was handed.
             * `null.toBlob(...)` threw, the exception went nowhere, and `disabled` on the line
             * above was only ever cleared inside the callback that never ran: a dead button on a
             * dialog with a static backdrop, nothing shown and nothing logged, until the page was
             * reloaded.
             *
             * `toBlob()` calls back with null when the browser will not encode the canvas -- iOS
             * Safari past its memory ceiling, which is the phone the coach is holding. And
             * `new File([null], ...)` does not throw: null stringifies, so what was posted was a
             * four-byte file reading "null", which the server quite rightly refused as "That is
             * not an image file." A confidently wrong answer about a perfectly good photograph,
             * and the best explanation there is for FB-0038.
             */
            var canvas = cropper.getCroppedCanvas(FREE_CROP
                ? { maxWidth: 2000, maxHeight: 2000 }
                : { width: CROP_W, height: CROP_H });
            if (!canvas) { failCrop(); return; }

            // Read before the callback, which may run after a cancel has cleared pendingFile.
            var name = pendingFile.name ? pendingFile.name.replace(/\.[^.]+\$/, '.jpg') : 'photo.jpg';

            canvas.toBlob(function (blob) {
                if (!blob) { failCrop(); return; }
                var croppedFile = new File([blob], name, { type: 'image/jpeg' });
                pendingFile = null;
                useCropBtn.disabled = false;
                uploading = true;
                if (bsModal) bsModal.hide();
                uploadPhoto(croppedFile);
            }, 'image/jpeg', 0.92);
        });
    }

    // ── Upload ────────────────────────────────────────────────────────────────
    function uploadPhoto(file) {
        setError('');
        uploading = true;
        progressEl.classList.remove('d-none');

        var fd = new FormData();
        fd.append('_csrfToken', CSRF);
        fd.append('photo', file);

        fetch(UPLOAD_URL, { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (json.success && json.photo) {
                    addThumb(json.photo.id, json.photo.url);
                    updateEmptyMsg();
                } else {
                    setError(json.error || MSG_UPLOAD_FAILED);
                }
            })
            .catch(function () {
                setError(MSG_NETWORK);
            })
            .finally(function () {
                progressEl.classList.add('d-none');
                uploading = false;
                nextInQueue();
            });
    }

    // ── Thumbnail rendering ───────────────────────────────────────────────────
    function addThumb(id, filePath) {
        var node = thumbTpl.content.cloneNode(true);
        var wrap = node.querySelector('.gallery-thumb');
        wrap.dataset.photoId = id;

        var img = wrap.querySelector('img');
        img.src = filePath;
        img.alt = '';

        var btn = wrap.querySelector('.gallery-delete-btn');
        btn.addEventListener('click', function () { deletePhoto(id, wrap); });

        /*
         * The magnifier, when this caller asked for one.
         *
         * `photo_lightbox` listens on the document for a click on anything carrying
         * `data-lightbox-src`, so this button only has to name the file; it works for a thumbnail
         * created here after that element's script has already run, and the set the arrows page
         * through is read from the gallery at open time, so reordering and deleting stay right
         * without either side knowing about the other.
         */
        var viewBtn = wrap.querySelector('.gallery-view-btn');
        if (viewBtn) { viewBtn.setAttribute('data-lightbox-src', filePath); }

        gallery.appendChild(node);
    }

    function updateEmptyMsg() {
        var thumbs = gallery.querySelectorAll('.gallery-thumb');
        emptyMsg.style.display = thumbs.length === 0 ? '' : 'none';
    }

    /*
     * ── Manage mode ──────────────────────────────────────────────────────────
     *
     * One class on the widget, which the stylesheet above turns into "no delete corners". The
     * thumbnails are cloned from a <template> as photographs arrive, so a class on the container
     * is the only thing that is right for the ones that do not exist yet as well as the ones that
     * do. Dragging to reorder is left alone: it is reversible, the reporter liked it, and nothing
     * about it is destructive. FB-0036.
     */
    function setManaging(on) {
        if (!manageBtn || !widgetEl) { return; }
        widgetEl.classList.toggle('pg-viewing', !on);
        manageBtn.setAttribute('aria-pressed', on ? 'true' : 'false');
        manageBtn.classList.toggle('btn-outline-secondary', !on);
        manageBtn.classList.toggle('btn-secondary', on);
        manageBtn.innerHTML = '';
        var icon = document.createElement('i');
        icon.className = (on ? 'bi bi-check2 me-1' : 'bi bi-pencil-square me-1');
        icon.setAttribute('aria-hidden', 'true');
        manageBtn.appendChild(icon);
        // textContent, not innerHTML: the label is translated and French is full of apostrophes.
        manageBtn.appendChild(document.createTextNode(on ? MSG_MANAGE_DONE : MSG_MANAGE));
    }

    if (manageBtn) {
        manageBtn.addEventListener('click', function () {
            setManaging(manageBtn.getAttribute('aria-pressed') === 'true' ? false : true);
        });
    }
    // ── Delete ────────────────────────────────────────────────────────────────
    function deletePhoto(id, wrapEl) {
        if (!confirm(MSG_DELETE_ASK)) return;

        var fd = new FormData();
        fd.append('_csrfToken', CSRF);

        fetch(DELETE_URL + id, { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (json.success) {
                    wrapEl.remove();
                    updateEmptyMsg();
                } else {
                    setError(json.error || MSG_DELETE_FAILED);
                }
            })
            .catch(function () {
                setError(MSG_NETWORK);
            });
    }

    // ── Drag-and-drop reorder ─────────────────────────────────────────────────
    var dragSrc = null;

    gallery.addEventListener('dragstart', function (e) {
        dragSrc = e.target.closest('.gallery-thumb');
        if (!dragSrc) return;
        dragSrc.style.opacity = '.4';
        e.dataTransfer.effectAllowed = 'move';
    });
    gallery.addEventListener('dragend', function (e) {
        var el = e.target.closest('.gallery-thumb');
        if (el) el.style.opacity = '';
        // Cleared, or the next photograph dragged in from outside would be treated as this one
        // being dragged again.
        dragSrc = null;
    });
    gallery.addEventListener('dragover', function (e) {
        e.preventDefault();
        /*
         * Only a drag that began on a thumbnail reorders anything.
         *
         * `dragstart` does not fire for a file dragged in from the desktop or the camera roll, so
         * `dragSrc` is null for one -- and `insertBefore(null, target)` threw a TypeError on every
         * tick of the drag. The gallery is a large grey panel directly above the drop zone and is
         * an easy thing to aim at by mistake. FB-0038.
         */
        if (!dragSrc) {
            e.dataTransfer.dropEffect = 'copy';
            return;
        }
        e.dataTransfer.dropEffect = 'move';
        var target = e.target.closest('.gallery-thumb');
        if (!target || target === dragSrc) return;
        var rect   = target.getBoundingClientRect();
        var before = e.clientX < rect.left + rect.width / 2;
        if (before) {
            gallery.insertBefore(dragSrc, target);
        } else {
            gallery.insertBefore(dragSrc, target.nextSibling);
        }
    });
    gallery.addEventListener('drop', function (e) {
        e.preventDefault();
        // A photograph dropped here was discarded without a word while a reorder that moved
        // nothing was posted in its place. It goes to the cropper, like one dropped below.
        if (e.dataTransfer && e.dataTransfer.files && e.dataTransfer.files.length > 0) {
            enqueue(e.dataTransfer.files);
            return;
        }
        if (!dragSrc) return;
        saveOrder();
    });

    function saveOrder() {
        var thumbs = gallery.querySelectorAll('.gallery-thumb');
        var ids = Array.from(thumbs).map(function (t) { return parseInt(t.dataset.photoId); });

        var fd = new FormData();
        fd.append('_csrfToken', CSRF);
        ids.forEach(function (id, i) { fd.append('ids[' + i + ']', id); });

        fetch(REORDER_URL, { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                if (!json.success) setError(json.error || MSG_ORDER_FAILED);
            })
            .catch(function () {
                setError(MSG_ORDER_NETWORK);
            });
    }

    // ── Helpers ───────────────────────────────────────────────────────────────
    function setError(msg) {
        if (msg) {
            errorEl.textContent = msg;
            errorEl.classList.remove('d-none');
        } else {
            errorEl.classList.add('d-none');
            errorEl.textContent = '';
        }
    }
}());
JS;
$this->Html->scriptBlock($js, ['block' => true]);
?>
<?php endif; ?>
