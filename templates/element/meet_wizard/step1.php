<?php
/**
 * Step 1: Basic Information
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var int $step
 * @var int $totalSteps
 * @var string $wizardBase
 * @var array $configuredLocales
 */
$d = $wizardData['step1'] ?? [];
$v = fn(string $key, $default = '') => $d[$key] ?? $default;

$isExternal        = (string)$v('is_externally_hosted', '0') === '1';
$hasClubReg        = (string)$v('has_club_registration', '0') === '1';
$isEditWizard      = $isEditWizard ?? false;
$isLastStep        = !empty($activeSteps) && $step === $activeSteps[count($activeSteps) - 1];

$ageRuleOptions = [
    'age_on_dec31'         => __('Age on December 31st of the meet year (default)'),
    'age_on_start_date'    => __('Age on the meet start date'),
    'age_on_specific_date' => __('Age on a specific date'),
];
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post', 'enctype' => 'multipart/form-data']) ?>
<div class="row g-3">

    <!-- The host's meet package -->
    <div class="col-12">
        <div class="card bg-body-tertiary border-0" id="host-package">
            <div class="card-body py-3">
                <div class="d-flex align-items-center gap-3 flex-wrap">
                    <div class="flex-grow-1">
                        <div class="fw-semibold">
                            <i class="bi bi-box-seam me-1"></i><?= $isEditWizard
                                ? __('Compare with the host’s meet package')
                                : __('Start from the host’s meet package') ?>
                        </div>
                        <div class="small text-muted"><?= $isEditWizard
                            ? __('Read the package again: where it differs from this meet, each field offers the file’s value, and new or corrected events are saved with the meet.')
                            : __('For a meet another club hosts: the zip, .ev3 or .ev3.txt, as you downloaded it. The meet’s details are filled in from it, and its events are created when you save.') ?></div>
                    </div>
                    <label class="btn btn-outline-primary btn-sm mb-0">
                        <i class="bi bi-upload me-1"></i><?= __('Choose the package') ?>
                        <input type="file" id="host-package-input" class="d-none" accept=".zip,.ev3,.hyv,.txt,.pdf">
                    </label>
                </div>
                <div id="host-package-status" class="small mt-2<?= $v('_events_token') ? '' : ' d-none' ?>">
                    <?php if ($v('_events_token')): ?>
                    <i class="bi bi-check-circle text-success me-1"></i><?= __('The host’s meet events file is read. Its events are saved with the meet.') ?>
                    <?php endif; ?>
                </div>
                <ul id="host-package-notes" class="small mt-2 mb-0 d-none"></ul>
                <div id="host-document-status" class="small mt-2 d-none" role="status"></div>
                <ul id="host-document-notes" class="small mt-2 mb-0 d-none"></ul>
            </div>
        </div>
        <input type="hidden" name="_events_token" id="events-token" value="<?= h($v('_events_token')) ?>">
    </div>

    <!-- Names -->
    <?php foreach ($configuredLocales as $locale): ?>
    <div class="col-md-6">
        <label class="form-label required" for="name-<?= h($locale) ?>">
            <?= __('Meet Name') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
        </label>
        <input type="text" name="_translations[<?= h($locale) ?>][name]" id="name-<?= h($locale) ?>"
               class="form-control" value="<?= h($d['_translations'][$locale]['name'] ?? '') ?>" required>
    </div>
    <?php endforeach; ?>

    <!-- Hosting Type -->
    <div class="col-12">
        <hr class="my-1"><p class="fw-semibold mb-0 small text-muted"><?= __('Hosting') ?></p>
    </div>
    <div class="col-12">
        <div class="d-flex gap-3">
            <div class="form-check">
                <input class="form-check-input" type="radio" name="is_externally_hosted" id="hosting-internal"
                       value="0" <?= !$isExternal ? 'checked' : '' ?> onchange="toggleExternalFields(this.value)">
                <label class="form-check-label" for="hosting-internal">
                    <i class="bi bi-house me-1"></i><?= __('Internally hosted (our club organizes this meet)') ?>
                </label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="is_externally_hosted" id="hosting-external"
                       value="1" <?= $isExternal ? 'checked' : '' ?> onchange="toggleExternalFields(this.value)">
                <label class="form-check-label" for="hosting-external">
                    <i class="bi bi-box-arrow-up-right me-1"></i><?= __('Externally hosted (another organization hosts this meet)') ?>
                </label>
            </div>
        </div>
    </div>

    <!-- External: URL -->
    <div id="external-url-wrap" class="col-12"<?= !$isExternal ? ' style="display:none"' : '' ?>>
        <div class="row g-3">
            <?php foreach ($configuredLocales as $locale): ?>
            <div class="col-md-6">
                <label class="form-label" for="url-<?= h($locale) ?>">
                    <?= __('Meet URL') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                </label>
                <input type="url" name="_translations[<?= h($locale) ?>][url]" id="url-<?= h($locale) ?>"
                       class="form-control" value="<?= h($d['_translations'][$locale]['url'] ?? '') ?>"
                       placeholder="https://">
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- External: Registration Mode -->
    <div id="external-reg-wrap" class="col-12"<?= !$isExternal ? ' style="display:none"' : '' ?>>
        <p class="fw-semibold mb-1 small text-muted"><?= __('Registration Mode') ?></p>
        <div class="form-check mb-2">
            <input class="form-check-input" type="radio" name="has_club_registration" id="reg-individual"
                   value="0" <?= !$hasClubReg ? 'checked' : '' ?> aria-describedby="reg-individual-help">
            <label class="form-check-label" for="reg-individual">
                <i class="bi bi-person me-1"></i><?= __('Individual: each swimmer enters and pays on the host’s site') ?>
            </label>
            <div class="form-text mt-0" id="reg-individual-help">
                <?= __('Nothing is collected here: members can say they are going and arrange rides.') ?>
            </div>
        </div>
        <div class="form-check">
            <input class="form-check-input" type="radio" name="has_club_registration" id="reg-club"
                   value="1" <?= $hasClubReg ? 'checked' : '' ?> aria-describedby="reg-club-help">
            <label class="form-check-label" for="reg-club">
                <i class="bi bi-people me-1"></i><?= __('Club-managed: swimmers register here, and the club sends one entry file to the host') ?>
            </label>
            <div class="form-text mt-0" id="reg-club-help">
                <?= __('Two ways in: members with a paid membership register and pay by card on this site, or a club administrator enters them and either emails a link to pay or records that they paid. On the meet’s Entry Files page you tick who goes in the file (paid swimmers are ticked) and download it for the host’s entry system.') ?>
            </div>
        </div>
    </div>

    <!-- Meet Type and Location -->
    <div class="col-12">
        <hr class="my-1"><p class="fw-semibold mb-0 small text-muted"><?= __('Meet Type and Location') ?></p>
    </div>
    <div class="col-12">
        <div class="d-flex gap-3 mb-3">
            <div class="form-check">
                <input class="form-check-input" type="radio" name="place_type_id" id="type-pool"
                       value="1" <?= ($v('place_type_id', '1') == '1') ? 'checked' : '' ?>
                       onchange="filterPlacesByType(this.value)">
                <label class="form-check-label" for="type-pool">
                    <i class="bi bi-water me-1"></i><?= __('Pool') ?>
                </label>
            </div>
            <div class="form-check">
                <input class="form-check-input" type="radio" name="place_type_id" id="type-open-water"
                       value="2" <?= ($v('place_type_id', '1') == '2') ? 'checked' : '' ?>
                       onchange="filterPlacesByType(this.value)">
                <label class="form-check-label" for="type-open-water">
                    <i class="bi bi-tsunami me-1"></i><?= __('Open Water') ?>
                </label>
            </div>
        </div>
        <div class="row g-2">
            <div class="col-md-5">
                <label class="form-label" for="place-select"><?= __('Place') ?></label>
                <div class="d-flex gap-1">
                    <select name="place_id" id="place-select" class="form-select">
                        <option value=""><?= h(__('— None —')) ?></option>
                        <?php foreach ($placesWithLanes as $f):
                            $placeCoursesData = [];
                            foreach ($f->swim_courses ?? [] as $sc) {
                                if (isset($swimCourses[$sc->id])) {
                                    $placeCoursesData[] = ['id' => $sc->id, 'name' => $swimCourses[$sc->id]];
                                }
                            }
                        ?>
                        <option value="<?= h($f->id) ?>"
                                data-place-type="<?= (int)$f->place_type_id ?>"
                                data-pool-length="<?= h($f->pool_length ?? '') ?>"
                                data-pool-length-unit="<?= h($f->pool_length_unit ?? 'm') ?>"
                                data-lanes="<?= h($f->lanes ?? '') ?>"
                                data-swim-courses="<?= h(json_encode($placeCoursesData)) ?>"
                                <?= ($v('place_id') == $f->id) ? 'selected' : '' ?>>
                            <?= h($places[$f->id] ?? '') ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button" class="btn btn-outline-secondary btn-sm flex-shrink-0" id="btn-new-place"
                            title="<?= h(__('Add new place')) ?>">
                        <i class="bi bi-plus-lg"></i>
                    </button>
                </div>
                <div id="place-info" class="mt-1 small text-muted<?= $v('place_id') ? '' : ' d-none' ?>"></div>
            </div>
            <div class="col-md-3" id="swim-course-wrap"<?= (!$v('place_id') && !$v('swim_course_id')) ? ' style="display:none"' : '' ?>>
                <label class="form-label" for="swim-course-id"><?= __('Course') ?></label>
                <select name="swim_course_id" id="swim-course-id" class="form-select">
                    <option value=""><?= h(__('-- None --')) ?></option>
                    <?php foreach ($swimCourses as $scId => $scName): ?>
                    <option value="<?= h($scId) ?>"<?= ($v('swim_course_id') == $scId) ? ' selected' : '' ?>><?= h($scName) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>

    <!-- Dates -->
    <div class="col-12"><hr class="my-1"><p class="fw-semibold mb-0 small text-muted"><?= __('Dates') ?></p></div>
    <div class="col-md-3">
        <label class="form-label" for="start-datetime"><?= __('Start') ?></label>
        <input type="datetime-local" name="start_datetime" id="start-datetime" class="form-control"
               value="<?= h(str_replace(' ', 'T', $v('start_datetime'))) ?>">
    </div>
    <div class="col-md-3">
        <label class="form-label" for="end-datetime"><?= __('End') ?></label>
        <input type="datetime-local" name="end_datetime" id="end-datetime" class="form-control"
               value="<?= h(str_replace(' ', 'T', $v('end_datetime'))) ?>">
    </div>
    <div class="col-md-3">
        <label class="form-label" for="registration-deadline"><?= __('Registration Deadline') ?></label>
        <input type="datetime-local" name="registration_deadline" id="registration-deadline" class="form-control"
               value="<?= h(str_replace(' ', 'T', $v('registration_deadline'))) ?>">
    </div>
    <div class="col-md-3">
        <label class="form-label" for="registration-change-deadline"><?= __('Change Deadline') ?></label>
        <input type="datetime-local" name="registration_change_deadline" id="registration-change-deadline" class="form-control"
               value="<?= h(str_replace(' ', 'T', $v('registration_change_deadline'))) ?>">
    </div>

    <!-- Manager -->
    <div class="col-12"><hr class="my-1"><p class="fw-semibold mb-0 small text-muted"><?= __('Meet Manager') ?></p></div>
    <div class="col-md-4">
        <label class="form-label" for="manager-name"><?= __('Name') ?></label>
        <input type="text" name="manager_name" id="manager-name" class="form-control"
               value="<?= h($v('manager_name')) ?>">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="manager-email"><?= __('Email') ?></label>
        <input type="email" name="manager_email" id="manager-email" class="form-control"
               value="<?= h($v('manager_email')) ?>">
    </div>

    <!-- Age Rule -->
    <div class="col-12"><hr class="my-1"><p class="fw-semibold mb-0 small text-muted"><?= __('Age Calculation') ?></p></div>
    <div class="col-md-5">
        <label class="form-label" for="age-rule"><?= __('Age Rule') ?></label>
        <select name="age_rule" id="age-rule" class="form-select" onchange="toggleAgeRuleDate(this.value)">
            <?php foreach ($ageRuleOptions as $val => $label): ?>
            <option value="<?= h($val) ?>"<?= $v('age_rule', 'age_on_dec31') === $val ? ' selected' : '' ?>><?= h($label) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-3" id="age-rule-date-wrap"<?= $v('age_rule', 'age_on_dec31') !== 'age_on_specific_date' ? ' style="display:none"' : '' ?>>
        <label class="form-label" for="age-rule-date"><?= __('Specific Date') ?></label>
        <input type="date" name="age_rule_date" id="age-rule-date" class="form-control"
               value="<?= h($v('age_rule_date')) ?>">
    </div>

    <!-- Base Registration Fee -->
    <div class="col-12"><hr class="my-1"><p class="fw-semibold mb-0 small text-muted"><?= __('Base Registration Fee') ?></p></div>
    <div class="col-md-4">
        <label class="form-label" for="base-swimmer-fee"><?= __('Base Fee (per swimmer)') ?></label>
        <div class="input-group">
            <span class="input-group-text">$</span>
            <input type="number" step="0.01" min="0" name="base_swimmer_fee" id="base-swimmer-fee"
                   class="form-control" value="<?= h($v('base_swimmer_fee')) ?>"
                   placeholder="0.00">
        </div>
        <?php if (!$isExternal): ?>
        <div class="form-text"><?= __('Additional fees (per-event, late, etc.) are configured in the Financials step.') ?></div>
        <?php endif; ?>
    </div>

    <!-- Meet Package -->
    <div class="col-12"><hr class="my-1"><p class="fw-semibold mb-0 small text-muted"><?= __('Meet Package') ?></p></div>
    <div class="col-md-6">
        <p class="small text-muted mb-2"><?= __('Optional — upload the meet package (PDF or document). Drag and drop a file or click to browse.') ?></p>
        <div id="pkg-dropzone"
             class="border rounded p-4 text-center"
             style="border-style:dashed!important;cursor:pointer;transition:background .15s"
             ondragover="pkgDragOver(event)"
             ondragleave="pkgDragLeave(event)"
             ondrop="pkgDrop(event)"
             onclick="document.getElementById('pkg-file-input').click()">
            <div id="pkg-idle">
                <i class="bi bi-file-earmark-pdf fs-3 text-muted"></i>
                <p class="mb-0 mt-2 text-muted small"><?= __('Drop a file here, or click to select') ?></p>
            </div>
            <div id="pkg-progress" class="d-none">
                <div class="spinner-border spinner-border-sm text-primary" role="status"></div>
                <span class="small ms-2 text-muted"><?= __('Uploading…') ?></span>
            </div>
            <div id="pkg-done" class="d-none align-items-center justify-content-center gap-2">
                <i class="bi bi-check-circle-fill text-success"></i>
                <span id="pkg-done-name" class="small fw-semibold"></span>
                <button type="button" class="btn btn-sm btn-link text-danger p-0 ms-1"
                        onclick="event.stopPropagation();pkgClear()"
                        title="<?= h(__('Remove file')) ?>">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>
            <div id="pkg-error" class="d-none text-danger small"></div>
        </div>
        <input type="file" id="pkg-file-input" accept=".pdf,.doc,.docx,.xls,.xlsx" class="d-none"
               onchange="pkgFileSelected(this.files[0])">
        <input type="hidden" name="_pkg_dir"  id="pkg-dir-input"   value="<?= h($v('_pkg_dir')) ?>">
        <input type="hidden" name="_pkg_file" id="pkg-file-hidden" value="<?= h($v('_pkg_file')) ?>">
    </div>

    <!-- Descriptions -->
    <div class="col-12">
        <div class="row g-3">
        <?php foreach ($configuredLocales as $locale): ?>
        <div class="col-md-6">
            <label class="form-label" for="description-<?= h($locale) ?>">
                <?= __('Description') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
            </label>
            <textarea name="_translations[<?= h($locale) ?>][description]" id="description-<?= h($locale) ?>"
                      class="form-control rtEditor" rows="4"><?= $d['_translations'][$locale]['description'] ?? '' ?></textarea>
        </div>
        <?php endforeach; ?>
        </div>
    </div>
    <div class="clearfix"></div>

    <!-- Published -->
    <div class="col-12">
        <div class="form-check">
            <input class="form-check-input" type="checkbox" name="is_published" id="is-published" value="1"
                   <?= !empty($v('is_published')) ? 'checked' : '' ?>>
            <label class="form-check-label" for="is-published"><?= __('Publish this meet immediately (visible to public)') ?></label>
        </div>
    </div>

</div>

<script>
// ── Age rule date toggle ──────────────────────────────────────────────────────
function toggleAgeRuleDate(val) {
    document.getElementById('age-rule-date-wrap').style.display = (val === 'age_on_specific_date') ? '' : 'none';
}

// ── External fields toggle ────────────────────────────────────────────────────
function toggleExternalFields(val) {
    var isExternal = (val === '1');
    document.getElementById('external-url-wrap').style.display = isExternal ? '' : 'none';
    document.getElementById('external-reg-wrap').style.display = isExternal ? '' : 'none';
    if (isExternal) {
        document.getElementById('is-published').checked = true;
    }
    syncWizardProgress();
}

// ── Wizard progress sync ──────────────────────────────────────────────────────
function syncWizardProgress() {
    var extRadio   = document.querySelector('[name="is_externally_hosted"]:checked');
    var regRadio   = document.querySelector('[name="has_club_registration"]:checked');
    var isExternal = extRadio && extRadio.value === '1';
    var isClubReg  = regRadio && regRadio.value === '1';
    updateWizardProgress(isExternal, isClubReg);
}

/**
 * Show/hide breadcrumb steps, renumber badges, update progress bar,
 * and swap the submit button label when this becomes the last step.
 *
 * Skip rules (mirrors _getActiveSteps() in the controller):
 *   data-skip="external"            → hidden for any external mode  (steps 5, 7)
 *   data-skip="external-individual" → hidden for external+individual (steps 2,3,4,6,8)
 */
function updateWizardProgress(isExternal, isClubReg) {
    var ol = document.getElementById('wizard-progress');
    if (!ol) return;

    ol.querySelectorAll('li[data-skip]').forEach(function (li) {
        var rule = li.dataset.skip;
        var hide = false;
        if (rule === 'external')            hide = isExternal;
        if (rule === 'external-individual') hide = isExternal && !isClubReg;
        // Mirrors _getActiveSteps(): a new meet read from the host's file takes its sessions and events from it.
        if ((li.dataset.step === '2' || li.dataset.step === '3') && hostPkgFromFile()) hide = hide || (isExternal && isClubReg);
        li.classList.toggle('d-none', hide);
    });

    // Renumber visible badges sequentially
    var pos = 1;
    ol.querySelectorAll('li').forEach(function (li) {
        var badge = li.querySelector('.step-badge');
        if (!badge) return;
        li.classList.contains('d-none') ? (badge.textContent = '') : (badge.textContent = pos++);
    });

    // Hide chevron on the last visible step
    var lastVisible = null;
    ol.querySelectorAll('li:not(.d-none)').forEach(function (li) { lastVisible = li; });
    ol.querySelectorAll('.step-sep').forEach(function (sep) { sep.style.display = ''; });
    if (lastVisible) {
        var sep = lastVisible.querySelector('.step-sep');
        if (sep) sep.style.display = 'none';
    }

    // Update progress bar (always on step 1 here, so position = 1)
    var totalVisible = ol.querySelectorAll('li:not(.d-none)').length;
    var pct = totalVisible > 1 ? Math.round((1 / totalVisible) * 100) : 100;
    var bar = document.getElementById('wizard-progress-bar');
    if (bar) bar.style.width = pct + '%';

    // Swap the submit button when step 1 is the only remaining step
    // (external + individual: no more steps after this one)
    var isOnlyStep = (isExternal && !isClubReg);
    var btnNext    = document.getElementById('btn-wizard-next');
    var btnSave    = document.getElementById('btn-wizard-save');
    var btnCreate  = document.getElementById('btn-wizard-create');
    if (btnNext)   btnNext.classList.toggle('d-none', isOnlyStep);
    if (btnSave)   btnSave.classList.toggle('d-none', !isOnlyStep);
    if (btnCreate) btnCreate.classList.toggle('d-none', !isOnlyStep);
}

// ── Meet package file upload ──────────────────────────────────────────────────
var PKG_UPLOAD_URL  = '<?= $this->Url->build(['controller' => 'Meets', 'action' => 'wizardUploadPackage', 'prefix' => 'Admin/Meet']) ?>';
var PKG_CSRF_TOKEN  = '<?= h($this->request->getAttribute('csrfToken')) ?>';

function pkgShowIdle() {
    document.getElementById('pkg-idle').classList.remove('d-none');
    document.getElementById('pkg-progress').classList.add('d-none');
    document.getElementById('pkg-done').classList.add('d-none');
    document.getElementById('pkg-error').classList.add('d-none');
}
function pkgShowProgress() {
    document.getElementById('pkg-idle').classList.add('d-none');
    document.getElementById('pkg-progress').classList.remove('d-none');
    document.getElementById('pkg-done').classList.add('d-none');
    document.getElementById('pkg-error').classList.add('d-none');
}
function pkgShowDone(filename) {
    document.getElementById('pkg-idle').classList.add('d-none');
    document.getElementById('pkg-progress').classList.add('d-none');
    var doneEl = document.getElementById('pkg-done');
    doneEl.classList.remove('d-none');
    doneEl.classList.add('d-flex');
    document.getElementById('pkg-done-name').textContent = filename;
    document.getElementById('pkg-error').classList.add('d-none');
}
function pkgShowError(msg) {
    document.getElementById('pkg-idle').classList.remove('d-none');
    document.getElementById('pkg-progress').classList.add('d-none');
    document.getElementById('pkg-done').classList.add('d-none');
    var errEl = document.getElementById('pkg-error');
    errEl.classList.remove('d-none');
    errEl.textContent = msg;
}
function pkgClear() {
    document.getElementById('pkg-dir-input').value   = '';
    document.getElementById('pkg-file-hidden').value = '';
    document.getElementById('pkg-file-input').value  = '';
    pkgShowIdle();
}
function pkgDragOver(e) {
    e.preventDefault();
    document.getElementById('pkg-dropzone').style.background = 'var(--bs-light)';
}
function pkgDragLeave(e) {
    document.getElementById('pkg-dropzone').style.background = '';
}
function pkgDrop(e) {
    e.preventDefault();
    document.getElementById('pkg-dropzone').style.background = '';
    var file = e.dataTransfer.files[0];
    if (file) pkgUpload(file);
}
function pkgFileSelected(file) {
    if (file) pkgUpload(file);
}
function pkgUpload(file) {
    pkgShowProgress();
    var fd = new FormData();
    fd.append('meet_package_file', file);
    fd.append('_csrfToken', PKG_CSRF_TOKEN);
    fetch(PKG_UPLOAD_URL, {
        method: 'POST',
        headers: {'X-Requested-With': 'XMLHttpRequest'},
        body: fd
    })
    .then(function (r) {
        // The status only: the body of a refusal is the proxy's HTML page, and it went into the
        // message as markup.
        if (!r.ok) { throw new Error('HTTP ' + r.status); }
        return r.json();
    })
    .then(function (data) {
        if (data.error) {
            pkgShowError(data.error);
        } else {
            document.getElementById('pkg-dir-input').value   = data.dir;
            document.getElementById('pkg-file-hidden').value = data.file;
            pkgShowDone(data.file);
            docRead(data.dir, data.file, {});
        }
    })
    .catch(function (err) {
        pkgShowError(String(err && err.message) === 'HTTP 413'
            ? <?= json_encode(__('That file is larger than the upload limit. Try a smaller one.')) ?>
            : <?= json_encode(__('The file could not be uploaded ({0}). Try again.')) ?>.replace('{0}', err && err.message ? err.message : err));
    });
}

// ── The host's meet package ───────────────────────────────────────────────────
var HOST_PKG_URL   = <?= json_encode($this->Url->build(['controller' => 'Meets', 'action' => 'wizardReadPackage', 'prefix' => 'Admin/Meet'])) ?>;
var IS_EDIT_WIZARD = <?= json_encode($isEditWizard) ?>;
var HOST_PKG_TEXT  = {
    reading:  <?= json_encode(__('Reading the package…')) ?>,
    read:     <?= json_encode(__('Read. Fields filled in from the host’s file are marked; where a field already said something else, the file’s value is offered under it.')) ?>,
    readEdit: <?= json_encode(__('Read. Where this meet differs from the host’s file, the file’s value is offered under the field.')) ?>,
    noEvents: <?= json_encode(__('There was no meet events file in it, so nothing was filled in.')) ?>,
    says:     <?= json_encode(__('The host’s file says: {0}')) ?>,
    use:      <?= json_encode(__('Use it')) ?>,
    rules:    <?= json_encode(__('Added as rules on the Registration Rules step: {0}')) ?>,
    rulesEdit:<?= json_encode(__('After you save, Entry Files offers anything else the file says differently, such as its limits and fees.')) ?>,
    attached: <?= json_encode(__('The meet document {0} is attached.')) ?>,
    ignored:  <?= json_encode(__('Left out of the package: {0}')) ?>,
    failed:   <?= json_encode(__('The package could not be read: {0}')) ?>,
    tentative:<?= json_encode(__('With the host’s events in, the meet need no longer be tentative: until it is published, the home page lists it with details to follow.')) ?>,
    publish:  <?= json_encode(__('Publish it')) ?>
};

function hostPkgFromFile() {
    return !IS_EDIT_WIZARD && document.getElementById('events-token').value !== '';
}

function hostPkgFormat(text, value) { return text.replace('{0}', value); }

function hostPkgStatus(icon, text) {
    var el = document.getElementById('host-package-status');
    el.textContent = '';
    var i = document.createElement('i');
    i.className = 'bi ' + icon + ' me-1';
    el.appendChild(i);
    el.appendChild(document.createTextNode(text));
    el.classList.remove('d-none');
}

function hostPkgNotes(lines) {
    var ul = document.getElementById('host-package-notes');
    ul.textContent = '';
    lines.filter(Boolean).forEach(function (line) {
        var li = document.createElement('li');
        li.textContent = line;
        ul.appendChild(li);
    });
    ul.classList.toggle('d-none', ul.children.length === 0);
}

document.getElementById('host-package-input').addEventListener('change', function () {
    if (this.files[0]) hostPkgRead(this.files[0]);
    this.value = '';
});

function hostPkgRead(file) {
    hostPkgStatus('bi-hourglass-split', HOST_PKG_TEXT.reading);
    var fd = new FormData();
    fd.append('meet_package', file);
    fd.append('_csrfToken', PKG_CSRF_TOKEN);
    fetch(HOST_PKG_URL, {method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'}, body: fd})
    .then(function (r) {
        if (!r.ok) { throw new Error('HTTP ' + r.status); }
        return r.json();
    })
    .then(function (data) {
        if (data.error) {
            hostPkgStatus('bi-exclamation-triangle text-danger', hostPkgFormat(HOST_PKG_TEXT.failed, data.error));
            hostPkgNotes([]);
            return;
        }
        var notes = [];
        if (data.dir && data.file) {
            document.getElementById('pkg-dir-input').value   = data.dir;
            document.getElementById('pkg-file-hidden').value = data.file;
            pkgShowDone(data.file);
            notes.push(hostPkgFormat(HOST_PKG_TEXT.attached, data.file));
        }
        if (data.token) {
            document.getElementById('events-token').value = data.token;
            hostPkgFill(data.fields || {});
            var s = data.summary || {};
            notes.unshift(s.events, s.place, s.deadline);
            if (IS_EDIT_WIZARD) {
                notes.push(HOST_PKG_TEXT.rulesEdit);
            } else if ((s.limits || []).length) {
                notes.push(hostPkgFormat(HOST_PKG_TEXT.rules, s.limits.join(' ')));
            }
            hostPkgStatus('bi-check-circle text-success', IS_EDIT_WIZARD ? HOST_PKG_TEXT.readEdit : HOST_PKG_TEXT.read);
        } else {
            hostPkgStatus('bi-info-circle', HOST_PKG_TEXT.noEvents);
        }
        if ((data.ignored || []).length) notes.push(hostPkgFormat(HOST_PKG_TEXT.ignored, data.ignored.join(', ')));
        hostPkgNotes(notes);
        if (data.token) hostPkgOfferPublish();
        syncWizardProgress();
        if (data.dir && data.file) docRead(data.dir, data.file, data.token ? (data.fields || {}) : {});
    })
    .catch(function (err) {
        hostPkgStatus('bi-exclamation-triangle text-danger', hostPkgFormat(HOST_PKG_TEXT.failed, String(err && err.message)));
    });
}

/** A meet whose events are known is no longer tentative: offer to tick "publish", not tick it. */
function hostPkgOfferPublish() {
    var box = document.getElementById('is-published');
    if (!box || box.checked) return;
    var ul = document.getElementById('host-package-notes');
    var li = document.createElement('li');
    li.appendChild(document.createTextNode(HOST_PKG_TEXT.tentative + ' '));
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn-link btn-sm p-0 align-baseline';
    btn.textContent = HOST_PKG_TEXT.publish;
    btn.addEventListener('click', function () {
        box.checked = true;
        box.dispatchEvent(new Event('change', {bubbles: true}));
        li.remove();
        ul.classList.toggle('d-none', ul.children.length === 0);
    });
    li.appendChild(btn);
    ul.appendChild(li);
    ul.classList.remove('d-none');
}

/**
 * The file's values into step 1: a blank field takes it, a field that says something else is
 * offered it. Hosting first, then the place before the course, since a place resets the courses.
 */
function hostPkgFill(fields) {
    document.querySelectorAll('.host-pkg-says').forEach(function (el) { el.remove(); });
    document.querySelectorAll('.host-pkg-filled').forEach(function (el) { el.classList.remove('host-pkg-filled', 'border-success'); });
    // The end before the start: a start typed into an empty end copies itself there.
    var first = ['is_externally_hosted', 'has_club_registration', 'place_id', 'swim_course_id', 'end_datetime'];
    var names = first.filter(function (n) { return n in fields; })
        .concat(Object.keys(fields).filter(function (n) { return first.indexOf(n) < 0; }));
    names.forEach(function (name) {
        var want = String(fields[name]);
        var els = document.querySelectorAll('[name="' + name + '"]');
        if (!els.length) return;
        if (els[0].type === 'radio') {
            var target = Array.prototype.find.call(els, function (e) { return e.value === want; });
            if (!target || target.checked) return;
            var choose = function () { target.checked = true; target.dispatchEvent(new Event('change', {bubbles: true})); };
            if (!IS_EDIT_WIZARD) { choose(); return; }
            var label = document.querySelector('label[for="' + target.id + '"]');
            hostPkgSuggest(target, label ? label.textContent.trim() : want, choose);
            return;
        }
        var el = els[0];
        var blank = el.value === '' || (!IS_EDIT_WIZARD && name === 'age_rule');
        if (blank) {
            if (hostPkgSet(el, want)) el.classList.add('host-pkg-filled', 'border-success');
            return;
        }
        if (hostPkgSame(el, want)) return;
        hostPkgSuggest(el, hostPkgDisplay(el, want), function () { hostPkgSet(el, want); });
    });
}

function hostPkgSet(el, want) {
    if (el.tagName === 'SELECT' && !Array.prototype.some.call(el.options, function (o) { return o.value === want && !o.disabled; })) {
        return false;
    }
    el.value = want;
    if (el.id === 'swim-course-id' && _courseWrap) _courseWrap.style.display = '';
    el.dispatchEvent(new Event('change', {bubbles: true}));
    if (el._mhSync) el._mhSync();
    return true;
}

/** A date and time as the form holds them; the page's date picker may make the input a text one. */
var HOST_PKG_DATETIME = /^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/;

/** Dates are compared by the day: the file's times are only a first guess. */
function hostPkgSame(el, want) {
    if (HOST_PKG_DATETIME.test(want)) return el.value.substring(0, 10) === want.substring(0, 10);
    if (el.type === 'number') return parseFloat(el.value) === parseFloat(want);
    return el.value.trim() === want.trim();
}

function hostPkgDisplay(el, want) {
    if (el.tagName === 'SELECT') {
        var opt = Array.prototype.find.call(el.options, function (o) { return o.value === want; });
        return opt ? opt.textContent.trim() : want;
    }
    return HOST_PKG_DATETIME.test(want) ? want.replace('T', ' ') : want;
}

function hostPkgSuggest(el, display, apply, says) {
    var holder = el.closest('[class*="col-"]') || el.parentNode;
    var note = document.createElement('div');
    note.className = 'form-text text-warning-emphasis host-pkg-says';
    var icon = document.createElement('i');
    icon.className = 'bi bi-arrow-left-right me-1';
    note.appendChild(icon);
    note.appendChild(document.createTextNode(hostPkgFormat(says || HOST_PKG_TEXT.says, display) + ' '));
    var btn = document.createElement('button');
    btn.type = 'button';
    btn.className = 'btn btn-link btn-sm p-0 align-baseline';
    btn.textContent = HOST_PKG_TEXT.use;
    btn.addEventListener('click', function () { apply(); note.remove(); });
    note.appendChild(btn);
    holder.appendChild(note);
}

// ── The meet document, read by a model (with AI connected for reading documents) ─
var DOC_READ_URL = <?= json_encode($this->Url->build(['controller' => 'Meets', 'action' => 'wizardReadDocument', 'prefix' => 'Admin/Meet'])) ?>;
var DOC_READS    = <?= json_encode(!$isEditWizard && \App\Service\Ai\AiSettings::load()->isEnabled('extraction')) ?>;
var DOC_TEXT = {
    reading:  <?= json_encode(__('A model is reading the meet document. This can take a minute; you can go on filling in the form.')) ?>,
    read:     <?= json_encode(__('Read the meet document. Fields it filled are marked, with the words they came from; where a field already said something else, the document’s value is offered under it.')) ?>,
    later:    <?= json_encode(__('It also has proposals for later steps: {0}.')) ?>,
    scanned:  <?= json_encode(__('The document is a scan: the words are from the model’s transcription of it.')) ?>,
    dropped:  <?= json_encode(__('{0} value(s) were left out because the words given for them are not in the document, or they could not be right.')) ?>,
    says:     <?= json_encode(__('The meet document says: {0}')) ?>,
    differs:  <?= json_encode(__('{0}: the events file says {1}, the document says {2}. The file’s is kept.')) ?>,
    failed:   <?= json_encode(__('The meet document was not read: {0}')) ?>,
    from:     <?= json_encode(__('From the document: “{0}”')) ?>,
    steps:    <?= json_encode([2 => __('Sessions'), 3 => __('Events'), 4 => __('Registration Rules'), 7 => __('Financials')]) ?>
};

function docStatus(icon, text) {
    var el = document.getElementById('host-document-status');
    el.textContent = '';
    var i = document.createElement('i');
    i.className = 'bi ' + icon + ' me-1';
    el.appendChild(i);
    el.appendChild(document.createTextNode(text));
    el.classList.remove('d-none');
}

function docNotes(lines) {
    var ul = document.getElementById('host-document-notes');
    ul.textContent = '';
    lines.filter(Boolean).forEach(function (line) {
        var li = document.createElement('li');
        li.textContent = line;
        ul.appendChild(li);
    });
    ul.classList.toggle('d-none', ul.children.length === 0);
}

function docRead(dir, file, fileFields) {
    if (!DOC_READS) return;
    docStatus('bi-hourglass-split', DOC_TEXT.reading);
    docNotes([]);
    var fd = new FormData();
    fd.append('dir', dir);
    fd.append('file', file);
    fd.append('_csrfToken', PKG_CSRF_TOKEN);
    fetch(DOC_READ_URL, {method: 'POST', headers: {'X-Requested-With': 'XMLHttpRequest'}, body: fd})
    .then(function (r) {
        if (!r.ok) { throw new Error('HTTP ' + r.status); }
        return r.json();
    })
    .then(function (data) {
        if (data.ai === 'off') {
            document.getElementById('host-document-status').classList.add('d-none');
            return;
        }
        if (data.ai !== 'ok') {
            docStatus('bi-exclamation-triangle text-warning', hostPkgFormat(DOC_TEXT.failed, data.error || ''));
            return;
        }
        var notes = docFill(data.fields || {}, data.quotes || {}, fileFields || {});
        var later = (data.steps || []).map(function (n) { return DOC_TEXT.steps[n]; }).filter(Boolean);
        if (later.length) notes.unshift(hostPkgFormat(DOC_TEXT.later, later.join(', ')));
        if (data.scanned) notes.unshift(DOC_TEXT.scanned);
        if (data.dropped) notes.push(hostPkgFormat(DOC_TEXT.dropped, data.dropped));
        docStatus('bi-check-circle text-success', DOC_TEXT.read);
        docNotes(notes.concat(data.notes || []));
        syncWizardProgress();
    })
    .catch(function (err) {
        docStatus('bi-exclamation-triangle text-warning', hostPkgFormat(DOC_TEXT.failed, String(err && err.message)));
    });
}

/**
 * The document's values into step 1. The events file wins: a field it gave keeps its value, and
 * a different one in the document is a note. Otherwise a blank field takes the document's value
 * and a filled one is offered it, each with the words it came from under the field.
 */
function docFill(fields, quotes, fileFields) {
    document.querySelectorAll('.doc-quote').forEach(function (el) { el.remove(); });
    var notes = [];
    var first = ['place_id', 'swim_course_id', 'end_datetime'];
    var names = first.filter(function (n) { return n in fields; })
        .concat(Object.keys(fields).filter(function (n) { return first.indexOf(n) < 0; }));
    names.forEach(function (name) {
        var want = String(fields[name]);
        var el = document.querySelector('[name="' + name + '"]');
        if (!el || el.type === 'radio') return;
        if (name in fileFields) {
            if (!hostPkgSame({value: String(fileFields[name]), type: el.type}, want)) {
                var label = document.querySelector('label[for="' + el.id + '"]');
                notes.push(DOC_TEXT.differs.replace('{0}', label ? label.textContent.trim() : name)
                    .replace('{1}', hostPkgDisplay(el, String(fileFields[name])))
                    .replace('{2}', hostPkgDisplay(el, want)));
            }
            return;
        }
        var blank = el.value === '' || name === 'age_rule';
        if (blank) {
            if (!hostPkgSet(el, want)) return;
            el.classList.add('host-pkg-filled', 'border-info');
        } else if (hostPkgSame(el, want)) {
            return;
        } else {
            hostPkgSuggest(el, hostPkgDisplay(el, want), function () { hostPkgSet(el, want); }, DOC_TEXT.says);
        }
        if (quotes[name]) {
            var holder = el.closest('[class*="col-"]') || el.parentNode;
            var q = document.createElement('div');
            q.className = 'form-text fst-italic doc-quote';
            q.textContent = hostPkgFormat(DOC_TEXT.from, quotes[name]);
            holder.appendChild(q);
        }
    });

    return notes;
}

// ── Place select ──────────────────────────────────────────────────────────────
var _placeSelect    = document.getElementById('place-select');
var _courseSelect   = document.getElementById('swim-course-id');
var _courseWrap     = document.getElementById('swim-course-wrap');
var _courseDefaultHtml = _courseSelect ? _courseSelect.innerHTML : '';

function filterPlacesByType(typeId) {
    if (!_placeSelect) return;
    var currentVal     = _placeSelect.value;
    var currentHidden  = false;
    _placeSelect.querySelectorAll('option').forEach(function (opt) {
        if (!opt.value) return; // keep "— None —"
        var matches  = opt.dataset.placeType === String(typeId);
        opt.hidden   = !matches;
        opt.disabled = !matches;
        if (!matches && opt.value === currentVal) currentHidden = true;
    });
    if (currentHidden) {
        _placeSelect.value = '';
        onPlaceChanged();
    }
}

function onPlaceChanged() {
    if (!_placeSelect) return;
    var id  = _placeSelect.value;
    var opt = _placeSelect.options[_placeSelect.selectedIndex];
    if (!id || !opt || !opt.value) {
        document.getElementById('place-info').classList.add('d-none');
        if (_courseWrap) _courseWrap.style.display = 'none';
        return;
    }
    var poolLength = opt.dataset.poolLength     || '';
    var poolUnit   = opt.dataset.poolLengthUnit || 'm';
    var lanes      = opt.dataset.lanes          || '';
    var parts = [];
    if (poolLength) parts.push(poolLength + poolUnit);
    if (lanes)      parts.push(lanes + ' ' + <?= json_encode(__('lanes')) ?>);
    var infoEl = document.getElementById('place-info');
    infoEl.textContent = parts.join(' · ');
    infoEl.classList.toggle('d-none', parts.length === 0);
    var courses = [];
    try { courses = JSON.parse(opt.dataset.swimCourses || '[]'); } catch (e) {}
    if (courses && courses.length > 0) {
        _courseSelect.innerHTML = '<option value=""><?= h(__('-- None --')) ?></option>';
        courses.forEach(function (c) {
            var o = document.createElement('option');
            o.value = c.id;
            o.textContent = c.name;
            _courseSelect.appendChild(o);
        });
        if (courses.length === 1) _courseSelect.value = String(courses[0].id);
    } else {
        _courseSelect.innerHTML = _courseDefaultHtml;
    }
    if (_courseWrap) _courseWrap.style.display = '';
}

if (_placeSelect) {
    _placeSelect.addEventListener('change', onPlaceChanged);
}

// ── New Place button ──────────────────────────────────────────────────────────
document.getElementById('btn-new-place').addEventListener('click', function () {
    var typeRadio = document.querySelector('[name="place_type_id"]:checked');
    var typeId    = typeRadio ? parseInt(typeRadio.value, 10) : 1;
    window.PlaceQuickAdd.open({ typeId: typeId }, function (data) {
        var placeCoursesData = [];
        (data.swim_courses || []).forEach(function (c) {
            placeCoursesData.push({ id: c.id, name: c.name });
        });
        var opt = document.createElement('option');
        opt.value = String(data.id);
        opt.textContent = data.name;
        opt.dataset.placeType      = String(data.place_type_id || typeId);
        opt.dataset.poolLength     = String(data.pool_length || '');
        opt.dataset.poolLengthUnit = String(data.pool_length_unit || 'm');
        opt.dataset.lanes          = String(data.lanes || '');
        opt.dataset.swimCourses    = JSON.stringify(placeCoursesData);
        _placeSelect.appendChild(opt);
        _placeSelect.value = String(data.id);
        onPlaceChanged();
    });
});

// ── Init on DOM ready ─────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[name="has_club_registration"]').forEach(function (radio) {
        radio.addEventListener('change', syncWizardProgress);
    });
    syncWizardProgress();

    // Restore package file indicator if values are already set (edit wizard / back navigation)
    var existingFile = document.getElementById('pkg-file-hidden').value;
    if (existingFile) pkgShowDone(existingFile);

    // Init place select: filter by current type, restore info/course on back navigation
    var initTypeRadio = document.querySelector('[name="place_type_id"]:checked');
    if (initTypeRadio) filterPlacesByType(initTypeRadio.value);
    if (_placeSelect && _placeSelect.value) onPlaceChanged();
});

document.getElementById('start-datetime').addEventListener('change', function () {
    var endInput = document.getElementById('end-datetime');
    if (this.value && !endInput.value) {
        endInput.value = this.value;
        if (endInput._mhSync) endInput._mhSync();
    }
});
</script>

<!-- Navigation — buttons are shown/hidden by updateWizardProgress() JS as well -->
<div class="d-flex gap-2 mt-4">
    <?php /* Next button: hidden server-side when already on the last step */ ?>
    <button type="submit" name="_wizard_action" value="next"
            id="btn-wizard-next"
            class="btn btn-primary<?= $isLastStep ? ' d-none' : '' ?>">
        <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
    </button>
    <?php if ($isEditWizard): ?>
    <button type="submit" name="_wizard_action" value="save"
            id="btn-wizard-save"
            class="btn btn-success<?= !$isLastStep ? ' d-none' : '' ?>">
        <i class="bi bi-floppy me-1"></i> <?= __('Save Changes') ?>
    </button>
    <?php else: ?>
    <button type="submit" name="_wizard_action" value="create"
            id="btn-wizard-create"
            class="btn btn-success<?= !$isLastStep ? ' d-none' : '' ?>">
        <i class="bi bi-check-lg me-1"></i> <?= __('Create Meet') ?>
    </button>
    <?php endif; ?>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>

<?= $this->element('place_quick_add_modal', ['placeTypes' => $placeTypes, 'swimCourses' => $swimCourses]) ?>
