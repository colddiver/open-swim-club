<?php
/**
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var array $clubRoles   [id => name]
 * @var array $coachRoles  [id => name]
 * @var array $users       [id => 'LastName, FirstName']
 * @var array $coachPackages  [{id, name, fee, practice_groups: [{id, name, color}]}, ...]
 * @var array $previousCoachBios  user_id => [locale => biography] from earlier seasons
 */
$saved        = $wizardData['step6'] ?? [];
$savedExecs   = $saved['executives'] ?? [];
$savedCoaches = $saved['coaches']    ?? [];

$clubRolesOptions  = ['' => __('-- Select Role --')] + (is_array($clubRoles) ? $clubRoles : (method_exists($clubRoles, 'toArray') ? $clubRoles->toArray() : []));
$coachRolesOptions = ['' => __('-- Select Role --')] + (is_array($coachRoles) ? $coachRoles : (method_exists($coachRoles, 'toArray') ? $coachRoles->toArray() : []));
$usersOptions      = ['' => __('-- Select User --')] + (is_array($users) ? $users : (method_exists($users, 'toArray') ? $users->toArray() : []));

// $coachPackages is passed from the controller; it's already an array of arrays.
// Index 0 = "None" option.
$coachPkgOptions = ['' => __('-- None (no swimmer membership) --')];
foreach ($coachPackages ?? [] as $cp) {
    $label = $cp['name'];
    if (isset($cp['fee'])) {
        $label .= ' (' . ($cp['fee'] == 0 ? __('Free') : '$' . number_format((float)$cp['fee'], 2)) . ')';
    }
    $coachPkgOptions[$cp['id']] = $label;
}

// Users for the autocomplete (id => name), without the placeholder entry.
$usersAcMap = is_array($users) ? $users : (method_exists($users, 'toArray') ? $users->toArray() : []);

// Renders a searchable user picker: a text box for filtering + a hidden field
// carrying the selected user id (the value the form actually submits).
$renderUserAc = function (string $fieldName, string $selId) use ($usersAcMap) {
    $selName = $selId !== '' ? ($usersAcMap[$selId] ?? '') : '';
    ob_start(); ?>
    <div class="user-ac position-relative">
        <input type="text" class="form-control user-ac-input" autocomplete="off"
               placeholder="<?= __('Search name…') ?>" value="<?= h($selName) ?>">
        <input type="hidden" name="<?= h($fieldName) ?>" class="user-ac-hidden" value="<?= h($selId) ?>">
        <div class="user-ac-list list-group position-absolute w-100 shadow-sm d-none"
             style="z-index:1050;max-height:240px;overflow-y:auto"></div>
    </div>
    <?php return (string)ob_get_clean();
};
?>
<?= $this->Form->create(null, ['url' => ($wizardBase ?? '/seasons/wizard') . '/6', 'id' => 'wizard-step6']) ?>

<div class="alert alert-info" role="note">
    <?= __('This step is optional. You can skip it and add executives and coaches later from the season page.') ?>
</div>

<!-- ── Club Executives ──────────────────────────────────────────────────────── -->
<fieldset>
    <legend><?= __('Club Executives') ?></legend>
    <p class="form-text text-muted"><?= __('Add the club executives (board members) for this season.') ?></p>

    <div id="executives-container">
    <?php foreach ($savedExecs as $eIdx => $exec): ?>
    <div class="row mb-2 executive-row" data-exec-idx="<?= $eIdx ?>">
        <div class="col-md-5">
            <div class="mb-3">
                <label class="visually-hidden" for="exec-<?= $eIdx ?>-role"><?= __('Role') ?></label>
                <div class="input-group">
                    <select id="exec-<?= $eIdx ?>-role"
                            name="executives[<?= $eIdx ?>][club_role_id]"
                            class="form-control club-role-select">
                        <?php foreach ($clubRolesOptions as $rId => $rName): ?>
                        <option value="<?= h($rId) ?>"<?= (string)($exec['club_role_id'] ?? '') === (string)$rId ? ' selected' : '' ?>><?= h($rName) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <span class="input-group-text">
                        <button type="button" class="btn btn-secondary btn-sm" onclick="showAddRoleModal()">
                            <span class="bi bi-plus" aria-hidden="true"></span>
                            <span class="visually-hidden"><?= __('New Role') ?></span>
                        </button>
                    </span>
                </div>
            </div>
        </div>
        <div class="col-md-5">
            <div class="mb-3">
                <label class="visually-hidden"><?= __('User') ?></label>
                <?= $renderUserAc("executives[{$eIdx}][user_id]", (string)($exec['user_id'] ?? '')) ?>
            </div>
        </div>
        <div class="col-md-2">
            <button type="button" class="btn btn-sm btn-danger remove-exec-btn">
                <span class="bi bi-x" aria-hidden="true"></span>
                <span class="visually-hidden"><?= __('Remove') ?></span>
            </button>
        </div>
    </div>
    <?php endforeach; ?>
    </div>

    <button type="button" class="btn btn-secondary mb-3" id="add-exec-btn">
        <span class="bi bi-plus" aria-hidden="true"></span>
        <?= __('Add Executive') ?>
    </button>
</fieldset>

<!-- ── Coaches ───────────────────────────────────────────────────────────────── -->
<fieldset>
    <legend><?= __('Coaches') ?></legend>
    <p class="form-text text-muted"><?= __('Add coaches for this season. The fee is the rate the coach is paid, per hour or per practice as chosen beside it.') ?></p>

    <?php if (empty($coachPackages)): ?>
    <div class="alert alert-secondary small">
        <?= __('No coach packages were defined in step 4. If you want to assign a swimmer membership to a coach, go back to step 4 and add a Coach Package first.') ?>
    </div>
    <?php endif; ?>

    <div id="coaches-container">
    <?php foreach ($savedCoaches as $cIdx => $coachData): ?>
    <?php
        $savedPkgId = $coachData['coach_package_id'] ?? '';
        $savedPgId  = $coachData['coach_practice_group_id'] ?? '';
        // Find practice groups for the saved package
        $savedPkgGroups = [];
        foreach ($coachPackages ?? [] as $cp) {
            if ((string)$cp['id'] === (string)$savedPkgId) {
                $savedPkgGroups = $cp['practice_groups'] ?? [];
                break;
            }
        }
    ?>
    <div class="card card-body bg-light mb-2 coach-row" data-coach-idx="<?= $cIdx ?>">
        <div class="row">
            <div class="col-md-4">
                <div class="mb-3">
                    <label class="form-label"><?= __('Coach (User)') ?></label>
                    <?= $renderUserAc("coaches[{$cIdx}][user_id]", (string)($coachData['user_id'] ?? '')) ?>
                </div>
            </div>
            <div class="col-md-3">
                <div class="mb-3">
                    <label class="form-label" for="coach-<?= $cIdx ?>-role"><?= __('Role') ?></label>
                    <div class="input-group">
                        <select id="coach-<?= $cIdx ?>-role"
                                name="coaches[<?= $cIdx ?>][coach_role_id]"
                                class="form-control coach-role-select">
                            <?php foreach ($coachRolesOptions as $rId => $rName): ?>
                            <option value="<?= h($rId) ?>"<?= ($coachData['coach_role_id'] ?? '') == $rId ? ' selected' : '' ?>><?= h($rName) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <span class="input-group-text">
                            <button type="button" class="btn btn-secondary btn-sm" onclick="showAddCoachRoleModal()">
                                <span class="bi bi-plus" aria-hidden="true"></span>
                                <span class="visually-hidden"><?= __('New Role') ?></span>
                            </button>
                        </span>
                    </div>
                </div>
            </div>
            <div class="col-md-2">
                <?= $this->Form->control('coaches.' . $cIdx . '.fee', [
                    'type' => 'number',
                    'label' => __('Fee ($)'),
                    'value' => $coachData['fee'] ?? 0,
                    'id' => 'coach-' . $cIdx . '-fee',
                    'min' => '0',
                    'step' => '0.01',
                ]) ?>
            </div>
            <div class="col-md-2">
                <div class="mb-3">
                    <label class="form-label" for="coach-<?= $cIdx ?>-fee-type"><?= __('Fee Type') ?></label>
                    <select id="coach-<?= $cIdx ?>-fee-type"
                            name="coaches[<?= $cIdx ?>][fee_type]"
                            class="form-control">
                        <option value="hourly"<?= ($coachData['fee_type'] ?? 'hourly') === 'hourly' ? ' selected' : '' ?>><?= __('Hourly') ?></option>
                        <option value="per_practice"<?= ($coachData['fee_type'] ?? '') === 'per_practice' ? ' selected' : '' ?>><?= __('Per Practice') ?></option>
                    </select>
                </div>
            </div>
            <div class="col-md-1 text-end" style="padding-top:25px">
                <button type="button" class="btn btn-sm btn-danger remove-coach-btn">
                    <span class="bi bi-x" aria-hidden="true"></span>
                    <span class="visually-hidden"><?= __('Remove') ?></span>
                </button>
            </div>
        </div>

        <?php
        // A coach gets a new row every season and the biography hangs off that
        // row, so a returning coach starts blank unless their words are carried
        // over. Anything already saved for this season wins; otherwise their most
        // recent biography is offered as a starting point, clearly labelled so
        // nobody mistakes it for text they wrote this year.
        $coachUserId  = (string)($coachData['user_id'] ?? '');
        $savedBio     = $coachData['biography'] ?? [];
        $carriedBio   = $previousCoachBios[$coachUserId] ?? [];
        $bioIsCarried = false;
        $bioValues    = [];
        foreach ($configuredLocales as $loc) {
            $own = trim((string)($savedBio[$loc] ?? ''));
            if ($own !== '') {
                $bioValues[$loc] = $own;
                continue;
            }
            $bioValues[$loc] = (string)($carriedBio[$loc] ?? '');
            if ($bioValues[$loc] !== '') {
                $bioIsCarried = true;
            }
        }
        $bioFilled = implode('', array_map('trim', $bioValues)) !== '';
        ?>
        <div class="mt-2">
            <button class="btn btn-sm btn-outline-secondary" type="button"
                    data-bs-toggle="collapse" data-bs-target="#coach-<?= $cIdx ?>-bio"
                    aria-expanded="false" aria-controls="coach-<?= $cIdx ?>-bio">
                <span class="bi bi-card-text me-1" aria-hidden="true"></span>
                <?= __('Biography') ?>
                <?php if ($bioIsCarried): ?>
                <span class="badge text-bg-info ms-1"><?= __('carried over') ?></span>
                <?php elseif ($bioFilled): ?>
                <span class="badge text-bg-success ms-1"><?= __('set') ?></span>
                <?php endif; ?>
            </button>
            <div class="collapse<?= $bioIsCarried ? ' show' : '' ?>" id="coach-<?= $cIdx ?>-bio">
                <?php if ($bioIsCarried): ?>
                <div class="alert alert-info py-2 small mt-2 mb-2">
                    <span class="bi bi-info-circle me-1" aria-hidden="true"></span>
                    <?= __('Carried over from this coach\'s most recent season. Edit or clear it before saving — it is saved with the season either way.') ?>
                </div>
                <?php endif; ?>
                <div class="row mt-2">
                    <?php foreach ($configuredLocales as $loc): ?>
                    <div class="col-md-6">
                        <div class="mb-2">
                            <label class="form-label" for="coach-<?= $cIdx ?>-bio-<?= h($loc) ?>">
                                <?= __('Biography') ?> <span class="badge bg-secondary"><?= h(strtoupper($loc)) ?></span>
                            </label>
                            <textarea id="coach-<?= $cIdx ?>-bio-<?= h($loc) ?>"
                                      name="coaches[<?= $cIdx ?>][biography][<?= h($loc) ?>]"
                                      class="form-control rtEditor" rows="4"><?= h($bioValues[$loc] ?? '') ?></textarea>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <!-- Checkboxes + swimmer membership -->
        <div class="row">
            <div class="col-md-6">
                <div class="form-check form-check-inline me-3">
                    <input class="form-check-input" type="checkbox" name="coaches[<?= $cIdx ?>][is_place_pass_provided]" value="1"
                           id="coach-<?= $cIdx ?>-place-pass" <?= !empty($coachData['is_place_pass_provided']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="coach-<?= $cIdx ?>-place-pass"><?= __('Place pass provided') ?></label>
                </div>
                <div class="form-check form-check-inline">
                    <input class="form-check-input" type="checkbox" name="coaches[<?= $cIdx ?>][is_club_membership_waived]" value="1"
                           id="coach-<?= $cIdx ?>-mem-waived" <?= !empty($coachData['is_club_membership_waived']) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="coach-<?= $cIdx ?>-mem-waived"><?= __('Club membership waived') ?></label>
                </div>
            </div>
            <?php if (!empty($coachPackages)): ?>
            <div class="col-md-6">
                <div class="row">
                    <div class="col-md-6">
                        <label class="form-label form-label-sm" for="coach-<?= $cIdx ?>-pkg"><?= __('Swimmer Membership') ?></label>
                        <select id="coach-<?= $cIdx ?>-pkg"
                                name="coaches[<?= $cIdx ?>][coach_package_id]"
                                class="form-control form-control-sm coach-pkg-select">
                            <?php foreach ($coachPkgOptions as $pId => $pName): ?>
                            <option value="<?= h($pId) ?>"<?= (string)($coachData['coach_package_id'] ?? '') === (string)$pId ? ' selected' : '' ?>><?= h($pName) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 coach-pg-col <?= (count($savedPkgGroups) <= 1) ? 'd-none' : '' ?>">
                        <label class="form-label form-label-sm" for="coach-<?= $cIdx ?>-pg"><?= __('Practice Group') ?></label>
                        <select id="coach-<?= $cIdx ?>-pg"
                                name="coaches[<?= $cIdx ?>][coach_practice_group_id]"
                                class="form-control form-control-sm coach-pg-select">
                            <option value=""><?= __('-- Select Group --') ?></option>
                            <?php foreach ($savedPkgGroups as $pg): ?>
                            <option value="<?= $pg['id'] ?>"<?= (string)($coachData['coach_practice_group_id'] ?? '') === (string)$pg['id'] ? ' selected' : '' ?>>
                                <?= h($pg['name']) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endforeach; ?>
    </div>

    <button type="button" class="btn btn-secondary mb-3" id="add-coach-btn">
        <span class="bi bi-plus" aria-hidden="true"></span>
        <?= __('Add Coach') ?>
    </button>
</fieldset>

<div class="mt-3">
    <?= $this->Form->hidden('_wizard_action', ['value' => 'next', 'id' => 'wizard-action']) ?>
    <button type="submit" class="btn btn-secondary me-2"
            formnovalidate onclick="document.getElementById('wizard-action').value='back'">
        <span class="bi bi-chevron-left" aria-hidden="true"></span>
        <?= __('Back') ?>
    </button>
    <button type="submit" class="btn btn-secondary me-2"
            onclick="document.getElementById('wizard-action').value='skip'">
        <span class="bi bi-skip-forward" aria-hidden="true"></span>
        <?= __('Skip') ?>
    </button>
    <button type="submit" class="btn btn-primary">
        <span class="bi bi-chevron-right" aria-hidden="true"></span>
        <?= __('Next: Store Products') ?>
    </button>
</div>
<?= $this->Form->end() ?>

<!-- ── Add Club Role Modal ────────────────────────────────────────────────── -->
<div class="modal fade" id="add-role-modal" tabindex="-1" role="dialog"
     aria-labelledby="add-role-modal-title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="add-role-modal-title"><?= __('Add New Club Role') ?></h5>
                <button type="button" class="btn-close" id="role-modal-close-x" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <div id="role-modal-error" class="alert alert-danger hidden" role="alert"></div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="role-name-en" class="form-label required"><?= __('Name (English)') ?></label>
                            <input type="text" id="role-name-en" class="form-control" maxlength="100" required aria-required="true">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="role-name-fr" class="form-label required"><?= __('Name (French)') ?></label>
                            <input type="text" id="role-name-fr" class="form-control" maxlength="100" required aria-required="true">
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" id="role-modal-cancel"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="save-role-btn">
                    <span class="bi bi-floppy" aria-hidden="true"></span>
                    <?= __('Add Role') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<!-- ── Add Coach Role Modal ───────────────────────────────────────────────── -->
<div class="modal fade" id="add-coach-role-modal" tabindex="-1" role="dialog"
     aria-labelledby="add-coach-role-modal-title">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="add-coach-role-modal-title"><?= __('Add New Coach Role') ?></h5>
                <button type="button" class="btn-close" id="coach-role-modal-close-x" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <div id="coach-role-modal-error" class="alert alert-danger hidden" role="alert"></div>
                <div class="row">
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="coach-role-name-en" class="form-label required"><?= __('Name (English)') ?></label>
                            <input type="text" id="coach-role-name-en" class="form-control" maxlength="100" required aria-required="true">
                        </div>
                    </div>
                    <div class="col-md-6">
                        <div class="mb-3">
                            <label for="coach-role-name-fr" class="form-label required"><?= __('Name (French)') ?></label>
                            <input type="text" id="coach-role-name-fr" class="form-control" maxlength="100" required aria-required="true">
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" id="coach-role-modal-cancel"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="save-coach-role-btn">
                    <span class="bi bi-floppy" aria-hidden="true"></span>
                    <?= __('Add Role') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<?php // The shared picker wiring, rather than a second copy of it: it exposes
      // window.attachUserAutocomplete for the rows built below, and dispatches a
      // change event when a coach is chosen, which the biography carry-over needs. ?>
<?= $this->element('user_autocomplete_script', ['users' => $usersAcMap]) ?>

<script>
(function () {
    'use strict';

    var execContainer  = document.getElementById('executives-container');
    var coachContainer = document.getElementById('coaches-container');
    var execIdx        = <?= json_encode(count($savedExecs)) ?>;
    var coachIdx       = <?= json_encode(count($savedCoaches)) ?>;

    var roleOptions      = <?= json_encode($clubRolesOptions) ?>;
    var coachRoleOptions = <?= json_encode($coachRolesOptions) ?>;
    var userOptions      = <?= json_encode($usersOptions) ?>;

    // Coach packages: [{id, name, fee, practice_groups:[{id,name,color}]}, ...]
    var coachPackages    = <?= json_encode(array_values($coachPackages ?? [])) ?>;
    var coachPkgOptions  = <?= json_encode($coachPkgOptions) ?>;

    var addRoleUrl      = <?= json_encode($this->Url->build(['prefix' => 'Admin/Club', 'controller' => 'ExecutiveRoles', 'action' => 'quickAdd'])) ?>;
    var addCoachRoleUrl = <?= json_encode($this->Url->build(['prefix' => 'Admin/Club', 'controller' => 'CoachRoles', 'action' => 'quickAdd'])) ?>;

    function buildOptions(map) {
        var html = '';
        Object.keys(map).forEach(function (k) {
            html += '<option value="' + escHtml(k) + '">' + escHtml(map[k]) + '</option>';
        });
        return html;
    }

    // ── User autocomplete (client-side filter over the full user list) ────────
    var userAcMap   = <?= json_encode($usersAcMap) ?>;

    function userAcHtml(fieldName, selId) {
        var selName = (selId && userAcMap[selId]) ? userAcMap[selId] : '';
        return '<div class="user-ac position-relative">' +
            '<input type="text" class="form-control user-ac-input" autocomplete="off" placeholder="' + <?= json_encode(h(__('Search name…'))) ?> + '" value="' + escHtml(selName) + '">' +
            '<input type="hidden" name="' + escHtml(fieldName) + '" class="user-ac-hidden" value="' + escHtml(selId || '') + '">' +
            '<div class="user-ac-list list-group position-absolute w-100 shadow-sm d-none" style="z-index:1050;max-height:240px;overflow-y:auto"></div>' +
            '</div>';
    }

    // attachUserAutocomplete comes from the shared user_autocomplete_script
    // element included above. This file used to carry its own near-identical
    // copy, which is why a selection here could not be observed: only the shared
    // one dispatches a change event.

    // ── Modal helpers (Bootstrap 5 native — the old Bootstrap 3/4 ".in"/backdrop
    //    approach left an invisible full-screen overlay that swallowed clicks) ──
    function showModal(modalId) {
        var el = document.getElementById(modalId);
        if (el && window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(el).show();
        }
    }
    function hideModal(modalId) {
        var el = document.getElementById(modalId);
        if (el && window.bootstrap && bootstrap.Modal) {
            var m = bootstrap.Modal.getInstance(el);
            if (m) { m.hide(); }
        }
    }

    window.showAddRoleModal = function () {
        document.getElementById('role-name-en').value = '';
        document.getElementById('role-name-fr').value = '';
        document.getElementById('role-modal-error').classList.add('hidden');
        showModal('add-role-modal', 'role-modal-backdrop');
    };
    window.showAddCoachRoleModal = function () {
        document.getElementById('coach-role-name-en').value = '';
        document.getElementById('coach-role-name-fr').value = '';
        document.getElementById('coach-role-modal-error').classList.add('hidden');
        showModal('add-coach-role-modal', 'coach-role-modal-backdrop');
    };

    document.getElementById('role-modal-close-x').addEventListener('click', function () { hideModal('add-role-modal', 'role-modal-backdrop'); });
    document.getElementById('role-modal-cancel').addEventListener('click', function () { hideModal('add-role-modal', 'role-modal-backdrop'); });
    document.getElementById('coach-role-modal-close-x').addEventListener('click', function () { hideModal('add-coach-role-modal', 'coach-role-modal-backdrop'); });
    document.getElementById('coach-role-modal-cancel').addEventListener('click', function () { hideModal('add-coach-role-modal', 'coach-role-modal-backdrop'); });

    // ── Save Club Role ────────────────────────────────────────────────────────
    document.getElementById('save-role-btn').addEventListener('click', function () {
        var nameEn = document.getElementById('role-name-en').value.trim();
        var nameFr = document.getElementById('role-name-fr').value.trim();
        var errEl  = document.getElementById('role-modal-error');
        if (!nameEn || !nameFr) {
            errEl.textContent = <?= json_encode(__('All fields are required.')) ?>;
            errEl.classList.remove('hidden');
            return;
        }
        var csrfToken = (document.querySelector('input[name="_csrfToken"]') || {}).value || '';
        fetch(addRoleUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify({ _translations: { en: { name: nameEn }, fr: { name: nameFr } } })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.success) {
                errEl.textContent = <?= json_encode(__('Could not save role. Please check the fields and try again.')) ?>;
                errEl.classList.remove('hidden');
                return;
            }
            roleOptions[String(data.id)] = data.name;
            document.querySelectorAll('.club-role-select').forEach(function (sel) {
                var opt = document.createElement('option');
                opt.value = String(data.id);
                opt.textContent = data.name;
                sel.appendChild(opt);
                sel.value = String(data.id);
            });
            hideModal('add-role-modal', 'role-modal-backdrop');
        })
        .catch(function () {
            errEl.textContent = <?= json_encode(__('An error occurred. Please try again.')) ?>;
            errEl.classList.remove('hidden');
        });
    });

    // ── Save Coach Role ───────────────────────────────────────────────────────
    document.getElementById('save-coach-role-btn').addEventListener('click', function () {
        var nameEn = document.getElementById('coach-role-name-en').value.trim();
        var nameFr = document.getElementById('coach-role-name-fr').value.trim();
        var errEl  = document.getElementById('coach-role-modal-error');
        if (!nameEn || !nameFr) {
            errEl.textContent = <?= json_encode(__('All fields are required.')) ?>;
            errEl.classList.remove('hidden');
            return;
        }
        var csrfToken = (document.querySelector('input[name="_csrfToken"]') || {}).value || '';
        fetch(addCoachRoleUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': csrfToken },
            body: JSON.stringify({ _translations: { en: { name: nameEn }, fr: { name: nameFr } } })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.success) {
                errEl.textContent = <?= json_encode(__('Could not save role. Please check the fields and try again.')) ?>;
                errEl.classList.remove('hidden');
                return;
            }
            coachRoleOptions[String(data.id)] = data.name;
            document.querySelectorAll('.coach-role-select').forEach(function (sel) {
                var opt = document.createElement('option');
                opt.value = String(data.id);
                opt.textContent = data.name;
                sel.appendChild(opt);
                sel.value = String(data.id);
            });
            hideModal('add-coach-role-modal', 'coach-role-modal-backdrop');
        })
        .catch(function () {
            errEl.textContent = <?= json_encode(__('An error occurred. Please try again.')) ?>;
            errEl.classList.remove('hidden');
        });
    });

    // ── Coach package → practice group dropdown wiring ────────────────────────
    // pkgId -> [{id, name, color}, ...]
    var pkgGroups = {};
    coachPackages.forEach(function (cp) {
        pkgGroups[String(cp.id)] = cp.practice_groups || [];
    });

    function updatePgDropdown(coachRow, pkgId) {
        var pgCol = coachRow.querySelector('.coach-pg-col');
        var pgSel = coachRow.querySelector('.coach-pg-select');
        if (!pgCol || !pgSel) return;
        var groups = pkgGroups[String(pkgId)] || [];
        if (groups.length <= 1) {
            pgCol.classList.add('d-none');
            pgSel.innerHTML = '<option value="">' + <?= json_encode(h(__('-- Select Group --'))) ?> + '</option>';
            return;
        }
        pgCol.classList.remove('d-none');
        pgSel.innerHTML = '<option value="">' + <?= json_encode(h(__('-- Select Group --'))) ?> + '</option>';
        groups.forEach(function (g) {
            var opt = document.createElement('option');
            opt.value = g.id;
            opt.textContent = g.name;
            pgSel.appendChild(opt);
        });
    }

    function bindCoachPkgSelect(coachRow) {
        var sel = coachRow.querySelector('.coach-pkg-select');
        if (!sel) return;
        sel.addEventListener('change', function () {
            updatePgDropdown(coachRow, sel.value);
        });
    }

    // Bind existing server-rendered coach rows
    coachContainer.querySelectorAll('.coach-row').forEach(function (row) {
        bindCoachPkgSelect(row);
    });

    // ── Executives ────────────────────────────────────────────────────────────
    function buildExecRow(i) {
        var div = document.createElement('div');
        div.className = 'row mb-2 executive-row';
        div.setAttribute('data-exec-idx', i);
        div.innerHTML =
            '<div class="col-md-5"><div class="mb-3">' +
              '<label class="visually-hidden" for="exec-' + i + '-role">' + <?= json_encode(h(__('Role'))) ?> + '</label>' +
              '<div class="input-group">' +
                '<select id="exec-' + i + '-role" name="executives[' + i + '][club_role_id]" class="form-control club-role-select">' +
                  buildOptions(roleOptions) +
                '</select>' +
                '<span class="input-group-text">' +
                  '<button type="button" class="btn btn-secondary btn-sm" onclick="showAddRoleModal()">' +
                    '<span class="bi bi-plus" aria-hidden="true"></span>' +
                    '<span class="visually-hidden">' + <?= json_encode(h(__('New Role'))) ?> + '</span>' +
                  '</button>' +
                '</span>' +
              '</div>' +
            '</div></div>' +
            '<div class="col-md-5"><div class="mb-3">' +
              '<label class="visually-hidden">' + <?= json_encode(h(__('User'))) ?> + '</label>' +
              userAcHtml('executives[' + i + '][user_id]', '') +
            '</div></div>' +
            '<div class="col-md-2">' +
              '<button type="button" class="btn btn-sm btn-danger remove-exec-btn">' +
                '<span class="bi bi-x" aria-hidden="true"></span>' +
                '<span class="visually-hidden">' + <?= json_encode(h(__('Remove'))) ?> + '</span>' +
              '</button>' +
            '</div>';
        div.querySelector('.remove-exec-btn').addEventListener('click', function () { div.remove(); });
        attachUserAutocomplete(div);
        return div;
    }

    execContainer.querySelectorAll('.remove-exec-btn').forEach(function (btn) {
        btn.addEventListener('click', function () { btn.closest('.executive-row').remove(); });
    });

    document.getElementById('add-exec-btn').addEventListener('click', function () {
        execContainer.appendChild(buildExecRow(execIdx));
        execIdx++;
    });

    // ── Coaches ───────────────────────────────────────────────────────────────
    function buildCoachPkgSection(i) {
        if (!coachPackages.length) return '';
        var pkgHtml = '';
        Object.keys(coachPkgOptions).forEach(function (k) {
            pkgHtml += '<option value="' + escHtml(k) + '">' + escHtml(coachPkgOptions[k]) + '</option>';
        });
        return '<div class="col-md-6"><div class="row">' +
            '<div class="col-md-6">' +
              '<label class="form-label form-label-sm" for="coach-' + i + '-pkg">' + <?= json_encode(h(__('Swimmer Membership'))) ?> + '</label>' +
              '<select id="coach-' + i + '-pkg" name="coaches[' + i + '][coach_package_id]"' +
              ' class="form-control form-control-sm coach-pkg-select">' + pkgHtml + '</select>' +
            '</div>' +
            '<div class="col-md-6 coach-pg-col d-none">' +
              '<label class="form-label form-label-sm" for="coach-' + i + '-pg">' + <?= json_encode(h(__('Practice Group'))) ?> + '</label>' +
              '<select id="coach-' + i + '-pg" name="coaches[' + i + '][coach_practice_group_id]"' +
              ' class="form-control form-control-sm coach-pg-select">' +
              '<option value="">' + <?= json_encode(h(__('-- Select Group --'))) ?> + '</option></select>' +
            '</div>' +
            '</div></div>';
    }

    function buildCoachRow(i) {
        var div = document.createElement('div');
        div.className = 'card card-body bg-light mb-2 coach-row';
        div.setAttribute('data-coach-idx', i);
        div.innerHTML =
            '<div class="row">' +
              '<div class="col-md-4"><div class="mb-3">' +
                '<label class="form-label">' + <?= json_encode(h(__('Coach (User)'))) ?> + '</label>' +
                userAcHtml('coaches[' + i + '][user_id]', '') +
              '</div></div>' +
              '<div class="col-md-3"><div class="mb-3">' +
                '<label class="form-label" for="coach-' + i + '-role">' + <?= json_encode(h(__('Role'))) ?> + '</label>' +
                '<div class="input-group">' +
                  '<select id="coach-' + i + '-role" name="coaches[' + i + '][coach_role_id]" class="form-control coach-role-select">' +
                    buildOptions(coachRoleOptions) +
                  '</select>' +
                  '<span class="input-group-text">' +
                    '<button type="button" class="btn btn-secondary btn-sm" onclick="showAddCoachRoleModal()">' +
                      '<span class="bi bi-plus" aria-hidden="true"></span>' +
                      '<span class="visually-hidden">' + <?= json_encode(h(__('New Role'))) ?> + '</span>' +
                    '</button>' +
                  '</span>' +
                '</div>' +
              '</div></div>' +
              '<div class="col-md-2"><div class="mb-3">' +
                '<label class="form-label" for="coach-' + i + '-fee">' + <?= json_encode(h(__('Fee ($)'))) ?> + '</label>' +
                '<input type="number" id="coach-' + i + '-fee" name="coaches[' + i + '][fee]" value="0" class="form-control" min="0" step="0.01">' +
              '</div></div>' +
              '<div class="col-md-2"><div class="mb-3">' +
                '<label class="form-label" for="coach-' + i + '-fee-type">' + <?= json_encode(h(__('Fee Type'))) ?> + '</label>' +
                '<select id="coach-' + i + '-fee-type" name="coaches[' + i + '][fee_type]" class="form-control">' +
                  '<option value="hourly" selected>' + <?= json_encode(h(__('Hourly'))) ?> + '</option>' +
                  '<option value="per_practice">' + <?= json_encode(h(__('Per Practice'))) ?> + '</option>' +
                '</select>' +
              '</div></div>' +
              '<div class="col-md-1 text-end" style="padding-top:25px">' +
                '<button type="button" class="btn btn-sm btn-danger remove-coach-btn">' +
                  '<span class="bi bi-x" aria-hidden="true"></span>' +
                  '<span class="visually-hidden">' + <?= json_encode(h(__('Remove'))) ?> + '</span>' +
                '</button>' +
              '</div>' +
            '</div>' +
            '<div class="row">' +
              '<div class="col-md-6">' +
                '<div class="form-check form-check-inline me-3">' +
                  '<input class="form-check-input" type="checkbox" name="coaches[' + i + '][is_place_pass_provided]" value="1" id="coach-' + i + '-place-pass">' +
                  '<label class="form-check-label" for="coach-' + i + '-place-pass">' + <?= json_encode(h(__('Place pass provided'))) ?> + '</label>' +
                '</div>' +
                '<div class="form-check form-check-inline">' +
                  '<input class="form-check-input" type="checkbox" name="coaches[' + i + '][is_club_membership_waived]" value="1" id="coach-' + i + '-mem-waived">' +
                  '<label class="form-check-label" for="coach-' + i + '-mem-waived">' + <?= json_encode(h(__('Club membership waived'))) ?> + '</label>' +
                '</div>' +
              '</div>' +
              buildCoachPkgSection(i) +
            '</div>' +
            buildCoachBioSection(i);
        div.querySelector('.remove-coach-btn').addEventListener('click', function () { div.remove(); });
        bindCoachPkgSelect(div);
        attachUserAutocomplete(div);
        bindCoachBioCarryOver(div, i);
        // Biography boxes are rich-text; a row built after page load has to be
        // initialised explicitly, the same way step 4 and step 5 do it.
        if (typeof window.initRteInContainer === 'function') {
            window.initRteInContainer(div);
        }
        return div;
    }

    // Biography box for a row added after page load, empty until a coach is
    // picked — at which point their last season's words are offered.
    function buildCoachBioSection(i) {
        var locales = <?= json_encode(array_values($configuredLocales)) ?>;
        var boxes = '';
        locales.forEach(function (loc) {
            boxes +=
                '<div class="col-md-6"><div class="mb-2">' +
                  '<label class="form-label" for="coach-' + i + '-bio-' + loc + '">' +
                    <?= json_encode(h(__('Biography'))) ?> + ' <span class="badge bg-secondary">' + loc.toUpperCase() + '</span>' +
                  '</label>' +
                  '<textarea id="coach-' + i + '-bio-' + loc + '"' +
                  ' name="coaches[' + i + '][biography][' + loc + ']"' +
                  ' class="form-control rtEditor" rows="4"></textarea>' +
                '</div></div>';
        });
        return '<div class="mt-2">' +
            '<button class="btn btn-sm btn-outline-secondary" type="button" data-bs-toggle="collapse"' +
            ' data-bs-target="#coach-' + i + '-bio" aria-expanded="false" aria-controls="coach-' + i + '-bio">' +
              '<span class="bi bi-card-text me-1" aria-hidden="true"></span>' + <?= json_encode(h(__('Biography'))) ?> +
              '<span class="badge text-bg-info ms-1 d-none coach-bio-carried">' + <?= json_encode(h(__('carried over'))) ?> + '</span>' +
            '</button>' +
            '<div class="collapse" id="coach-' + i + '-bio">' +
              '<div class="alert alert-info py-2 small mt-2 mb-2 d-none coach-bio-note">' +
                '<span class="bi bi-info-circle me-1" aria-hidden="true"></span>' +
                <?= json_encode(__('Carried over from this coach\'s most recent season. Edit or clear it before saving — it is saved with the season either way.')) ?> +
              '</div>' +
              '<div class="row mt-2">' + boxes + '</div>' +
            '</div>' +
          '</div>';
    }

    // Fill the boxes from the chosen coach's most recent season. Only ever fills
    // boxes the administrator has left empty, so it cannot overwrite typing.
    function bindCoachBioCarryOver(div, i) {
        var bios  = <?= json_encode($previousCoachBios ?? [], JSON_UNESCAPED_UNICODE) ?>;
        var input = div.querySelector('input[name="coaches[' + i + '][user_id]"]');
        if (!input) { return; }

        var apply = function () {
            var carried = bios[input.value] || null;
            var note    = div.querySelector('.coach-bio-note');
            var badge   = div.querySelector('.coach-bio-carried');
            var filled  = false;
            Object.keys(carried || {}).forEach(function (loc) {
                var box = div.querySelector('textarea[name="coaches[' + i + '][biography][' + loc + ']"]');
                if (box && box.value.trim() === '') { box.value = carried[loc]; filled = true; }
            });
            if (filled) {
                note && note.classList.remove('d-none');
                badge && badge.classList.remove('d-none');
                var panel = div.querySelector('#coach-' + i + '-bio');
                panel && panel.classList.add('show');
            }
        };

        // user_autocomplete_script dispatches a change event when a coach is
        // picked, so this is an ordinary listener rather than a poll.
        input.addEventListener('change', apply);
    }

    coachContainer.querySelectorAll('.remove-coach-btn').forEach(function (btn) {
        btn.addEventListener('click', function () { btn.closest('.coach-row').remove(); });
    });

    document.getElementById('add-coach-btn').addEventListener('click', function () {
        coachContainer.appendChild(buildCoachRow(coachIdx));
        coachIdx++;
    });

    // Wire autocomplete on the server-rendered rows.
    attachUserAutocomplete(document);

    if (typeof window.initRteInContainer === 'function') {
        window.initRteInContainer(coachContainer);
    }
}());
</script>

<?= $this->element('rich-text-editor') ?>
