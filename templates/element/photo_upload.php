<?php
/**
 * Photo upload widget with Cropper.js crop-before-upload.
 *
 * Drop this inside an existing $this->Form->create() block.
 * The parent form must have ['type' => 'file'] set.
 *
 * Parameters:
 *   $entity   — Entity being edited. Its class should define PHOTO_CROP_W / PHOTO_CROP_H constants.
 *   $field    — Upload field name (default: 'photo')
 *   $dirField — Directory field name (default: 'photo_dir')
 *   $portrait — Ask for a passport-style photo (default: true for a person, false otherwise)
 *
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $entity
 * @var string $field
 * @var string $dirField
 * @var bool $portrait
 */

$field    ??= 'photo';
$dirField ??= 'photo_dir';

/*
 * A photograph of a person is asked for on different terms from a photograph of a swimsuit.
 *
 * Members were uploading group shots and artful profile pictures, which is not what the photo is
 * for: a coach on the pool deck is matching a face to a name on a phone, mid-practice, and a
 * picture in which the face is small or turned away is no use at all. Decided from the entity so
 * every screen that asks a person for their photo says the same thing without being told to.
 */
$portrait ??= $entity instanceof \App\Model\Entity\User;

$entityClass = get_class($entity);
$cropW = defined("{$entityClass}::PHOTO_CROP_W") ? $entityClass::PHOTO_CROP_W : 200;
$cropH = defined("{$entityClass}::PHOTO_CROP_H") ? $entityClass::PHOTO_CROP_H : 200;

$photoUrl = $entity->photo_url ?? null;
$hasPhoto = !empty($entity->get($field)) && !empty($entity->get($dirField));

// Unique ID prefix so multiple widgets on the same page don't collide.
$uid     = 'pw' . substr(md5(uniqid('', true)), 0, 8);
$modalId = $uid . 'Modal';

// Load Cropper.js assets once per page via CakePHP block deduplication.
$this->Html->css(
    'https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css',
    ['block' => true]
);
$this->Html->script(
    'https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js',
    ['block' => true]
);
?>
<div class="photo-upload-widget mb-3" id="<?= $uid ?>">

    <?php if ($hasPhoto): ?>
    <div id="<?= $uid ?>_currentWrap" class="mb-2">
        <label class="form-label"><?= __('Current Photo') ?></label><br>
        <img id="<?= $uid ?>_thumb"
             src="<?= h($photoUrl) ?>"
             alt="<?= __('Current photo') ?>"
             class="img-thumbnail mb-1"
             style="max-height:100px">
        <br>
        <button type="button" class="btn btn-sm btn-outline-danger mt-1" id="<?= $uid ?>_removeBtn">
            <i class="bi bi-trash"></i> <?= __('Remove Photo') ?>
        </button>
        <span id="<?= $uid ?>_removeNotice" class="text-danger small ms-2" style="display:none">
            <?= __('Photo will be removed when you save.') ?>
            <button type="button" class="btn btn-link btn-sm p-0 ms-1 align-baseline" id="<?= $uid ?>_undoBtn">
                <?= __('Undo') ?>
            </button>
        </span>
    </div>
    <?php endif; ?>

    <div>
        <label class="form-label" for="<?= $uid ?>_input">
            <?= $hasPhoto ? __('Replace Photo') : __('Upload Photo') ?>
        </label>
        <input type="file"
               name="<?= h($field) ?>"
               id="<?= $uid ?>_input"
               class="form-control"
               accept="image/*">
        <?php if ($portrait): ?>
        <div class="form-text">
            <i class="bi bi-person-bounding-box me-1" aria-hidden="true"></i>
            <strong><?= __('A head-and-shoulders photo, like a passport picture.') ?></strong>
            <?= __('Coaches use it to match a face to a name on the pool deck, from a phone, so '
                . 'the face should be facing the camera, well lit and filling most of the frame. '
                . 'A group photo or a stylised profile picture will not help them.') ?>
        </div>
        <?php endif; ?>
        <div id="<?= $uid ?>_selPreview" class="mt-2 d-flex align-items-center gap-2" style="display:none!important">
            <img id="<?= $uid ?>_selImg" src="" alt="" class="img-thumbnail" style="max-height:80px">
            <button type="button" class="btn btn-sm btn-link text-danger p-0" id="<?= $uid ?>_clearBtn">
                <?= __('Clear selection') ?>
            </button>
        </div>
    </div>

    <input type="hidden" name="remove_photo" id="<?= $uid ?>_removeField" value="">
</div>

<!-- Cropper.js modal for this widget -->
<div class="modal fade" id="<?= $modalId ?>" tabindex="-1" aria-hidden="true" data-bs-backdrop="static" data-bs-keyboard="false">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= __('Crop Photo') ?></h5>
                <button type="button" class="btn-close" id="<?= $uid ?>_cancelCrop" aria-label="<?= __('Cancel') ?>"></button>
            </div>
            <div class="modal-body p-0" style="background:#111; max-height:65vh; overflow:hidden">
                <img id="<?= $uid ?>_cropSrc" src="" alt="" style="display:block; max-width:100%">
            </div>
            <div class="modal-footer">
                <small class="text-muted me-auto">
                    <?= __('Drag to reposition · scroll to zoom') ?>
                </small>
                <button type="button" class="btn btn-secondary" id="<?= $uid ?>_cancelCrop2">
                    <?= __('Cancel') ?>
                </button>
                <button type="button" class="btn btn-primary" id="<?= $uid ?>_useCrop">
                    <i class="bi bi-scissors"></i> <?= __('Crop & Use') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<?php
$initJs = <<<JS
(function () {
    'use strict';
    var uid     = '{$uid}';
    var cropW   = {$cropW};
    var cropH   = {$cropH};
    var modalId = '{$modalId}';

    var fileInput    = document.getElementById(uid + '_input');
    var cropSrc      = document.getElementById(uid + '_cropSrc');
    var useCropBtn   = document.getElementById(uid + '_useCrop');
    var selPreview   = document.getElementById(uid + '_selPreview');
    var selImg       = document.getElementById(uid + '_selImg');
    var clearBtn     = document.getElementById(uid + '_clearBtn');
    var removeField  = document.getElementById(uid + '_removeField');
    var removeBtn    = document.getElementById(uid + '_removeBtn');
    var undoBtn      = document.getElementById(uid + '_undoBtn');
    var removeNotice = document.getElementById(uid + '_removeNotice');
    var thumb        = document.getElementById(uid + '_thumb');
    var modalEl      = document.getElementById(modalId);

    var bsModal  = modalEl ? new bootstrap.Modal(modalEl) : null;
    var cropper  = null;
    var pending  = null;

    function showPreview(blob) {
        selImg.src = URL.createObjectURL(blob);
        selPreview.style.display = '';
        selPreview.style.removeProperty('display'); // remove the !important override
    }

    function cancelCrop() {
        if (cropper) { cropper.destroy(); cropper = null; }
        if (bsModal) bsModal.hide();
        fileInput.value = '';
        pending = null;
    }

    if (fileInput) {
        fileInput.addEventListener('change', function () {
            var file = this.files[0];
            if (!file) return;
            pending = file;
            var reader = new FileReader();
            reader.onload = function (e) {
                cropSrc.src = e.target.result;
                if (bsModal) bsModal.show();
            };
            reader.readAsDataURL(file);
        });
    }

    if (modalEl) {
        modalEl.addEventListener('shown.bs.modal', function () {
            if (cropper) cropper.destroy();
            cropper = new Cropper(cropSrc, {
                aspectRatio: cropW / cropH,
                viewMode: 1,
                autoCropArea: 0.95,
                movable: true,
                zoomable: true,
                rotatable: false,
                scalable: false
            });
        });
        modalEl.addEventListener('hidden.bs.modal', function () {
            if (cropper) { cropper.destroy(); cropper = null; }
        });
        document.getElementById(uid + '_cancelCrop').addEventListener('click', cancelCrop);
        document.getElementById(uid + '_cancelCrop2').addEventListener('click', cancelCrop);
    }

    if (useCropBtn) {
        useCropBtn.addEventListener('click', function () {
            if (!cropper || !pending) return;
            cropper.getCroppedCanvas({ width: cropW, height: cropH })
                .toBlob(function (blob) {
                    var name = pending.name.replace(/\.[^.]+\$/, '.jpg');
                    var croppedFile = new File([blob], name, { type: 'image/jpeg' });
                    var dt = new DataTransfer();
                    dt.items.add(croppedFile);
                    fileInput.files = dt.files;
                    showPreview(blob);
                    if (bsModal) bsModal.hide();
                }, 'image/jpeg', 0.92);
        });
    }

    if (clearBtn) {
        clearBtn.addEventListener('click', function () {
            fileInput.value = '';
            selPreview.style.display = 'none';
            selImg.src = '';
            pending = null;
        });
    }

    if (removeBtn) {
        removeBtn.addEventListener('click', function () {
            removeField.value = '1';
            if (thumb) thumb.style.display = 'none';
            removeBtn.style.display = 'none';
            if (removeNotice) removeNotice.style.display = '';
        });
    }

    if (undoBtn) {
        undoBtn.addEventListener('click', function () {
            removeField.value = '';
            if (thumb) thumb.style.display = '';
            removeBtn.style.display = '';
            if (removeNotice) removeNotice.style.display = 'none';
        });
    }
})();
JS;
$this->Html->scriptBlock($initJs, ['block' => true]);
?>
