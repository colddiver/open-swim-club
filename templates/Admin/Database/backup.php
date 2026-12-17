<?php
/**
 * @var \App\View\AppView $this
 * @var array<int,array{name:string,size:int,modified:int}> $storedBackups
 * @var int $maxUpload The largest file the server takes, in megabytes; 0 for no limit.
 */
$csrfToken   = $this->request->getAttribute('csrfToken');
$downloadUrl = $this->Url->build(['controller' => 'Database', 'action' => 'downloadBackup']);
$validateUrl = $this->Url->build(['controller' => 'Database', 'action' => 'validateBackup']);
$restoreUrl  = $this->Url->build(['controller' => 'Database', 'action' => 'confirmRestore']);
$discardUrl  = $this->Url->build(['controller' => 'Database', 'action' => 'discardUpload']);
$storedUrl   = $this->Url->build(['controller' => 'Database', 'action' => 'downloadStoredBackup']);
$deleteUrl   = $this->Url->build(['controller' => 'Database', 'action' => 'deleteStoredBackup']);
$storedBackups = $storedBackups ?? [];
?>

<!-- ===== CREATE BACKUP ===== -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header bg-success text-white">
                <h3 class="card-title mb-0">
                    <i class="bi bi-box-arrow-down me-2" aria-hidden="true"></i><?= __('Create Backup') ?>
                </h3>
            </div>
            <div class="card-body">
                <p><?= __('Downloads a ZIP archive containing the full database and all uploaded assets.') ?></p>
                <ul>
                    <li><?= __('Full database dump (SQL)') ?></li>
                    <li><?= __('Uploaded files') ?> (<code>webroot/files/</code>)</li>
                    <li><?= __('Media library') ?> (<code>webroot/media/</code>)</li>
                </ul>
                <form method="post" action="<?= h($downloadUrl) ?>">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                    <button type="submit" class="btn btn-success">
                        <i class="bi bi-download me-1" aria-hidden="true"></i>
                        <?= __('Download Backup') ?>
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- ===== STORED BACKUPS (saved before a reset or a restore) ===== -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold">
                    <i class="bi bi-archive me-2" aria-hidden="true"></i><?= __('Stored Backups') ?>
                </span>
                <span class="badge text-bg-secondary ms-auto"><?= count($storedBackups) ?></span>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-3">
                    <?= __('Backups saved on the server automatically before a site reset or a restore. They are kept until you delete them, and each takes about as much room as the site. Download one to keep it somewhere safer.') ?>
                </p>
                <div id="stored-error" class="alert alert-danger d-none" role="alert"></div>
                <?php if (empty($storedBackups)): ?>
                    <p class="text-muted mb-0"><?= __('No stored backups yet.') ?></p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-sm align-middle mb-0">
                            <thead>
                                <tr>
                                    <th><?= __('File') ?></th>
                                    <th><?= __('Created') ?></th>
                                    <th class="text-end"><?= __('Size') ?></th>
                                    <th class="text-end"><?= __('Actions') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($storedBackups as $b): ?>
                                    <tr>
                                        <td class="font-monospace small"><?= h($b['name']) ?></td>
                                        <td class="small"><?= h(date('Y-m-d H:i', $b['modified'])) ?></td>
                                        <td class="text-end small"><?= h(number_format($b['size'] / 1048576, 1)) ?> MB</td>
                                        <td class="text-end text-nowrap">
                                            <button type="button" class="btn btn-sm btn-outline-secondary"
                                                    data-restore-stored="<?= h($b['name']) ?>"
                                                    title="<?= h(__('Restore')) ?>"
                                                    aria-label="<?= h(__('Restore {0}', $b['name'])) ?>">
                                                <i class="bi bi-arrow-counterclockwise" aria-hidden="true"></i>
                                            </button>
                                            <form method="post" action="<?= h($storedUrl) ?>" class="d-inline">
                                                <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                                                <input type="hidden" name="name" value="<?= h($b['name']) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-primary"
                                                        title="<?= h(__('Download')) ?>"
                                                        aria-label="<?= h(__('Download {0}', $b['name'])) ?>">
                                                    <i class="bi bi-download" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                            <form method="post" action="<?= h($deleteUrl) ?>" class="d-inline"
                                                  onsubmit="return confirm(<?= h(json_encode(__('Delete the backup {0}? This cannot be undone.', $b['name']))) ?>)">
                                                <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                                                <input type="hidden" name="name" value="<?= h($b['name']) ?>">
                                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                                        title="<?= h(__('Delete')) ?>"
                                                        aria-label="<?= h(__('Delete {0}', $b['name'])) ?>">
                                                    <i class="bi bi-trash" aria-hidden="true"></i>
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ===== RESTORE FROM BACKUP ===== -->
<div class="row mb-4">
    <div class="col-12">
        <div class="card border-warning">
            <div class="card-header bg-warning text-dark">
                <h3 class="card-title mb-0">
                    <i class="bi bi-arrow-counterclockwise me-2" aria-hidden="true"></i><?= __('Restore from Backup') ?>
                </h3>
            </div>
            <div class="card-body">
                <div class="alert alert-warning">
                    <strong><?= __('Warning:') ?></strong>
                    <?= __('Restoring will overwrite the current database and all site assets. This cannot be undone.') ?>
                </div>

                <!-- Drop zone -->
                <div id="backup-dropzone"
                     class="border border-2 border-dashed rounded p-4 text-center mb-3"
                     style="cursor:pointer; border-style:dashed !important;"
                     role="button"
                     tabindex="0"
                     aria-label="<?= __('Drop backup ZIP here or click to browse') ?>">
                    <i class="bi bi-file-earmark-zip fs-2 text-muted d-block mb-2" aria-hidden="true"></i>
                    <span id="dropzone-label" class="text-muted">
                        <?= __('Drop a .zip backup file here, or click to browse') ?>
                    </span>
                    <?php if ($maxUpload > 0): ?>
                    <span class="d-block small text-muted"><?= __('Up to {0} MB', $maxUpload) ?></span>
                    <?php endif; ?>
                    <input type="file" id="backup-file-input" name="backup_file" accept=".zip"
                           class="d-none" aria-label="<?= __('Select backup ZIP file') ?>">
                </div>

                <div id="backup-error" class="alert alert-danger d-none" role="alert"></div>

                <button type="button" id="validate-restore-btn" class="btn btn-warning" disabled>
                    <i class="bi bi-upload me-1" aria-hidden="true"></i>
                    <?= __('Validate & Restore') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ===== CONFIRMATION MODAL ===== -->
<div class="modal fade" id="restoreConfirmModal" tabindex="-1"
     aria-labelledby="restoreConfirmModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title" id="restoreConfirmModalLabel">
                    <i class="bi bi-exclamation-triangle me-2" aria-hidden="true"></i>
                    <?= __('Confirm Restore') ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"
                        aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-3">
                    <dt class="col-sm-4"><?= __('Backup date') ?></dt>
                    <dd class="col-sm-8" id="modal-backup-date">—</dd>
                    <dt class="col-sm-4"><?= __('Uploaded files') ?></dt>
                    <dd class="col-sm-8" id="modal-files-count">—</dd>
                    <dt class="col-sm-4"><?= __('Media library') ?></dt>
                    <dd class="col-sm-8" id="modal-media-count">—</dd>
                </dl>
                <div class="alert alert-danger">
                    <strong><?= __('This will permanently overwrite the live database and all site assets.') ?></strong>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="restore-understand-check">
                    <label class="form-check-label" for="restore-understand-check">
                        <?= __('I understand this will permanently overwrite all current data and assets.') ?>
                    </label>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="restore-prune-check" checked>
                    <label class="form-check-label" for="restore-prune-check">
                        <?= __('Delete assets that are not in the backup') ?>
                        <span class="d-block text-muted small">
                            <?= __('Makes this site an exact copy of the backup. Uncheck to keep this site\'s existing uploads and merge the backup on top of them.') ?>
                        </span>
                    </label>
                </div>
                <div class="form-check mb-3">
                    <input class="form-check-input" type="checkbox" id="restore-save-check" checked>
                    <label class="form-check-label" for="restore-save-check">
                        <?= __('Save a backup of the site as it is now first') ?>
                        <span class="d-block text-muted small">
                            <?= __('It is kept under Stored Backups. Uncheck only if it cannot be saved and you still need to restore.') ?>
                        </span>
                    </label>
                </div>
                <div class="mb-2">
                    <label for="restore-confirm-input" class="form-label fw-semibold">
                        <?= __('Type') ?> <code>RESTORE</code> <?= __('to confirm') ?>
                    </label>
                    <input type="text" id="restore-confirm-input" class="form-control"
                           placeholder="RESTORE" autocomplete="off" style="max-width:200px">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                    <?= __('Cancel') ?>
                </button>
                <button type="button" id="modal-confirm-btn" class="btn btn-danger" disabled>
                    <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>
                    <?= __('Confirm Restore') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- Hidden form submitted by JS to trigger the actual restore -->
<form id="restore-confirm-form" method="post" action="<?= h($restoreUrl) ?>">
    <input name="_csrfToken" type="hidden" value="<?= h($csrfToken) ?>">
    <input name="confirm" type="hidden" value="RESTORE">
    <input name="prune_assets" id="restore-prune-input" type="hidden" value="1">
    <input name="save_first" id="restore-save-input" type="hidden" value="1">
    <input name="stored" id="restore-stored-input" type="hidden" value="">
</form>

<script>
(function () {
    var CSRF        = <?= json_encode($csrfToken) ?>;
    var VALIDATE_URL = <?= json_encode($validateUrl) ?>;
    var DISCARD_URL = <?= json_encode($discardUrl) ?>;
    var MAX_UPLOAD  = <?= json_encode($maxUpload) ?>;

    var dropzone    = document.getElementById('backup-dropzone');
    var fileInput   = document.getElementById('backup-file-input');
    var dzLabel     = document.getElementById('dropzone-label');
    var validateBtn = document.getElementById('validate-restore-btn');
    var errorBox    = document.getElementById('backup-error');
    var storedError = document.getElementById('stored-error');
    var selectedFile = null;

    // --- Drop zone interactions ---
    dropzone.addEventListener('click', function () { fileInput.click(); });
    dropzone.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { fileInput.click(); }
    });
    dropzone.addEventListener('dragover', function (e) {
        e.preventDefault();
        dropzone.classList.add('border-warning');
    });
    dropzone.addEventListener('dragleave', function () {
        dropzone.classList.remove('border-warning');
    });
    dropzone.addEventListener('drop', function (e) {
        e.preventDefault();
        dropzone.classList.remove('border-warning');
        var files = e.dataTransfer.files;
        if (files.length > 0) { setFile(files[0]); }
    });
    fileInput.addEventListener('change', function () {
        if (fileInput.files.length > 0) { setFile(fileInput.files[0]); }
    });

    function setFile(file) {
        selectedFile = file;
        dzLabel.textContent = file.name;
        dzLabel.classList.remove('text-muted');
        // Said here: past the limit the server refuses the upload without an answer this page can read.
        var tooLarge = MAX_UPLOAD > 0 && file.size > MAX_UPLOAD * 1048576;
        validateBtn.disabled = tooLarge;
        if (tooLarge) {
            showError(<?= json_encode(__('The file is larger than this server accepts ({0} MB).', $maxUpload)) ?>);
        } else {
            hideError();
        }
    }

    function showError(msg, box) {
        box = box || errorBox;
        box.textContent = msg;
        box.classList.remove('d-none');
    }

    function hideError() {
        [errorBox, storedError].forEach(function (box) {
            box.classList.add('d-none');
            box.textContent = '';
        });
    }

    // --- Validate & show modal ---
    // `stored` is the name of a backup on the server, or '' for the uploaded file.
    function validate(button, stored, box) {
        var fd = new FormData();
        fd.append('_csrfToken', CSRF);
        if (stored) {
            fd.append('stored', stored);
        } else {
            fd.append('backup_file', selectedFile);
        }

        hideError();
        oscBusy.button(button, true);
        fetch(VALIDATE_URL, { method: 'POST', body: fd })
            .then(function (r) { return r.json(); })
            .then(function (json) {
                oscBusy.button(button, false);
                if (json.valid) {
                    document.getElementById('restore-stored-input').value = stored;
                    showModal(json);
                } else {
                    showError(json.error || <?= json_encode(__('Validation failed.')) ?>, box);
                }
            })
            .catch(function (e) {
                oscBusy.button(button, false);
                showError(<?= json_encode(__('Network error:')) ?> + ' ' + e.message, box);
            });
    }

    validateBtn.addEventListener('click', function () {
        if (selectedFile) { validate(validateBtn, '', errorBox); }
    });
    document.querySelectorAll('[data-restore-stored]').forEach(function (button) {
        button.addEventListener('click', function () {
            validate(button, button.dataset.restoreStored, storedError);
        });
    });

    // --- Modal ---
    var restoreModal     = new bootstrap.Modal(document.getElementById('restoreConfirmModal'));
    var modalConfirmBtn  = document.getElementById('modal-confirm-btn');
    var understandCheck  = document.getElementById('restore-understand-check');
    var confirmInput     = document.getElementById('restore-confirm-input');

    function updateConfirmButton() {
        modalConfirmBtn.disabled = !(understandCheck.checked && confirmInput.value.trim() === 'RESTORE');
    }

    understandCheck.addEventListener('change', updateConfirmButton);
    confirmInput.addEventListener('input', updateConfirmButton);

    function showModal(json) {
        document.getElementById('modal-backup-date').textContent  = json.date ? new Date(json.date).toLocaleString() : '—';
        document.getElementById('modal-files-count').textContent  = json.asset_counts ? json.asset_counts.files : '—';
        document.getElementById('modal-media-count').textContent  = json.asset_counts ? json.asset_counts.media : '—';

        // Reset modal state
        understandCheck.checked  = false;
        confirmInput.value       = '';
        modalConfirmBtn.disabled = true;

        restoreModal.show();
    }

    // Closed without restoring: the server need not keep the upload, a copy of the whole database.
    document.getElementById('restoreConfirmModal').addEventListener('hidden.bs.modal', function () {
        if (document.getElementById('restore-stored-input').value === '') {
            var fd = new FormData();
            fd.append('_csrfToken', CSRF);
            fetch(DISCARD_URL, { method: 'POST', body: fd, keepalive: true }).catch(function () {});
        }
    });

    modalConfirmBtn.addEventListener('click', function () {
        document.getElementById('restore-prune-input').value =
            document.getElementById('restore-prune-check').checked ? '1' : '0';
        document.getElementById('restore-save-input').value =
            document.getElementById('restore-save-check').checked ? '1' : '0';
        oscBusy.button(modalConfirmBtn, true);
        document.getElementById('restore-confirm-form').submit();
    });
})();
</script>
