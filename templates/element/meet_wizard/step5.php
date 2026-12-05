<?php
/**
 * Step 5: Volunteering & Technical Meeting — per-session tabs.
 *
 * Each tab contains:
 *   1. Technical Meeting section (place, datetime, additional_instructions).
 *   2. Volunteer role requirements (enable/override per role).
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \Cake\ORM\ResultSet $meetRoles
 * @var array  $places           id => name (all places)
 * @var int $step
 * @var string $wizardBase
 * @var array $configuredLocales
 */
$d        = $wizardData['step5'] ?? [];
$sessions = $wizardData['step2']['sessions'] ?? [];

// Build valid sessions list
$validSessions = [];
foreach ($sessions as $idx => $s) {
    $hasName = false;
    foreach ($s['_translations'] ?? [] as $t) {
        if (!empty($t['name'])) { $hasName = true; break; }
    }
    if ($hasName || !empty($s['date'])) {
        $validSessions[$idx] = $s;
    }
}

// Build numbered session labels
$currentLocale = \Cake\I18n\I18n::getLocale();
$sessionLabels = [];
$sessionNum    = 1;
foreach ($validSessions as $idx => $s) {
    $name = $s['_translations'][$currentLocale]['name'] ?? null;
    if (empty($name)) {
        foreach ($s['_translations'] ?? [] as $t) {
            if (!empty($t['name'])) { $name = $t['name']; break; }
        }
    }
    $sessionLabels[$idx] = $sessionNum . ' – ' . ($name ?: __('Session {0}', $sessionNum));
    $sessionNum++;
}

// Lane count per session (for default volunteer count calculation)
$laneCountBySession = [];
foreach ($validSessions as $idx => $s) {
    $decoded = json_decode($s['lanes'] ?? '[]', true);
    if (is_string($decoded)) {
        $decoded = json_decode($decoded, true) ?? [];
    }
    $laneCountBySession[$idx] = is_array($decoded) ? count($decoded) : 0;
}

// Separate core officials from non-core
$coreRoles    = [];
$nonCoreRoles = [];
foreach ($meetRoles as $role) {
    if ($role->is_core_official) {
        $coreRoles[] = $role;
    } else {
        $nonCoreRoles[] = $role;
    }
}

/**
 * Calculate the default required count for a role in a session.
 */
$calcDefault = function ($role, int $laneCount): int {
    if (!empty($role->per_pool_lane)) {
        return (int)$role->number_required * max(1, $laneCount);
    }
    return (int)($role->number_required ?? 1);
};
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post']) ?>

<p class="text-muted small">
    <?= __('Configure the technical meeting details and volunteer role requirements for each session.') ?>
</p>

<?php if (empty($validSessions)): ?>
<div class="alert alert-warning">
    <?= __('No sessions found. Please go back to Step 2 and add at least one session.') ?>
</div>
<?php else: ?>

<!-- ── Session tabs ─────────────────────────────────────────────────────── -->
<ul class="nav nav-tabs mb-3" id="sessionTabs5" role="tablist">
    <?php foreach ($validSessions as $idx => $s): ?>
    <li class="nav-item" role="presentation">
        <button class="nav-link<?= $idx === array_key_first($validSessions) ? ' active' : '' ?>"
                id="tab5-session-<?= $idx ?>" data-bs-toggle="tab"
                data-bs-target="#panel5-session-<?= $idx ?>" type="button" role="tab">
            <?= h($sessionLabels[$idx]) ?>
            <?php if (!empty($s['date'])): ?>
            <span class="text-muted small ms-1">(<?= h($s['date']) ?>)</span>
            <?php endif; ?>
        </button>
    </li>
    <?php endforeach; ?>
</ul>

<div class="tab-content" id="sessionTabContent5">
<?php foreach ($validSessions as $idx => $s):
    $techData   = $d['tech_meeting'][$idx] ?? [];
    $sessionDate = $s['date'] ?? '';
    $defaultPlace = $s['place_id'] ?? '';
?>
<div class="tab-pane fade<?= $idx === array_key_first($validSessions) ? ' show active' : '' ?>"
     id="panel5-session-<?= $idx ?>" role="tabpanel">

    <!-- ── Technical Meeting ──────────────────────────────────────────── -->
    <div class="card mb-4">
        <div class="card-header d-flex align-items-center gap-2 py-2">
            <i class="bi bi-camera-video text-secondary"></i>
            <span class="fw-semibold small"><?= __('Technical Meeting') ?></span>
        </div>
        <div class="card-body">

            <div class="row g-3 mb-3">
                <div class="col-md-5">
                    <label class="form-label" for="tm-place-<?= $idx ?>">
                        <?= __('Location (Place)') ?>
                    </label>
                    <div class="d-flex gap-1">
                        <select name="tech_meeting[<?= $idx ?>][place_id]"
                                id="tm-place-<?= $idx ?>"
                                class="form-select form-select-sm">
                            <option value=""><?= __('— Select a place —') ?></option>
                            <?php foreach ($places as $fid => $fname): ?>
                            <option value="<?= (int)$fid ?>"
                                <?= (string)($techData['place_id'] ?? $defaultPlace) === (string)$fid ? 'selected' : '' ?>>
                                <?= h($fname) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button"
                                class="btn btn-outline-secondary btn-sm flex-shrink-0 tm-add-place-btn"
                                data-session-idx="<?= $idx ?>"
                                title="<?= h(__('Add new place')) ?>">
                            <i class="bi bi-plus-lg"></i>
                        </button>
                    </div>
                    <?php if (!empty($defaultPlace)): ?>
                    <div class="form-text"><?= __('Defaults to the session place.') ?></div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label" for="tm-datetime-<?= $idx ?>">
                        <?= __('Date & Time') ?>
                    </label>
                    <input type="datetime-local"
                           name="tech_meeting[<?= $idx ?>][datetime]"
                           id="tm-datetime-<?= $idx ?>"
                           class="form-control form-control-sm"
                           value="<?= h(str_replace(' ', 'T', substr($techData['datetime'] ?? '', 0, 16))) ?>"
                           data-session-date="<?= h($sessionDate) ?>">
                    <?php if (!empty($sessionDate)): ?>
                    <div class="form-text"><?= __('Session date: {0}', h($sessionDate)) ?></div>
                    <?php endif; ?>
                </div>
            </div>

            <?php foreach ($configuredLocales as $locale):
                $savedInstructions = $d['tech_meeting'][$idx]['_translations'][$locale]['additional_instructions'] ?? '';
            ?>
            <div class="mb-3">
                <label class="form-label" for="tm-instructions-<?= $idx ?>-<?= h($locale) ?>">
                    <?= __('Additional Instructions') ?>
                    <span class="badge bg-secondary ms-1"><?= strtoupper(h($locale)) ?></span>
                </label>
                <textarea name="tech_meeting[<?= $idx ?>][_translations][<?= h($locale) ?>][additional_instructions]"
                          id="tm-instructions-<?= $idx ?>-<?= h($locale) ?>"
                          class="form-control rtEditor"
                          rows="4"><?= h($savedInstructions) ?></textarea>
            </div>
            <?php endforeach; ?>

        </div>
    </div>

    <!-- ── Volunteer Role Requirements ───────────────────────────────── -->
    <?php if (empty($meetRoles) || count($meetRoles) === 0): ?>
    <div class="alert alert-info small">
        <?= __('No volunteer roles are defined yet. You can add them in Admin › Meet Roles and come back to this step.') ?>
    </div>
    <?php else: ?>
    <div class="card mb-3">
        <div class="card-header d-flex align-items-center gap-2 py-2">
            <i class="bi bi-people text-secondary"></i>
            <span class="fw-semibold small"><?= __('Volunteer Requirements') ?></span>
            <?php if ($laneCountBySession[$idx] > 0): ?>
            <span class="badge bg-light text-secondary fw-normal ms-auto">
                <?= __('{0} lanes', $laneCountBySession[$idx]) ?>
            </span>
            <?php endif; ?>
        </div>
        <div class="card-body p-0">
            <table class="table table-sm table-bordered align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th style="min-width:180px"><?= __('Role') ?></th>
                        <th class="text-center" style="width:90px"><?= __('Enabled') ?></th>
                        <th class="text-center" style="width:110px"><?= __('Count') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php
                    $renderRoleRows = function (array $roles) use ($idx, $laneCountBySession, $d, $calcDefault): void {
                        foreach ($roles as $role):
                            $saved     = $d['requirements'][$idx][$role->id] ?? null;
                            $isEnabled = $saved !== null ? !empty($saved['enabled']) : true;
                            $default   = $calcDefault($role, $laneCountBySession[$idx]);
                            $count     = (int)($saved['count'] ?? $default);
                            $cellId    = 'req-' . $idx . '-' . $role->id;
                    ?>
                    <tr>
                        <td>
                            <div class="fw-semibold small"><?= h($role->name) ?></div>
                            <?php if (!empty($role->per_pool_lane)): ?>
                            <div class="text-muted" style="font-size:.72rem">
                                <i class="bi bi-layers me-1"></i><strong><?= (int)$role->number_required ?></strong> <?= __('per lane') ?>
                            </div>
                            <?php else: ?>
                            <div class="text-muted" style="font-size:.72rem">
                                <i class="bi bi-calendar-event me-1"></i><strong><?= (int)$role->number_required ?></strong> <?= __('per session') ?>
                            </div>
                            <?php endif; ?>
                        </td>
                        <td class="text-center">
                            <div class="form-check form-switch d-flex justify-content-center mb-0">
                                <input class="form-check-input role-toggle"
                                       type="checkbox"
                                       role="switch"
                                       id="toggle-<?= $cellId ?>"
                                       name="requirements[<?= $idx ?>][<?= $role->id ?>][enabled]"
                                       value="1"
                                       data-cell="<?= $cellId ?>"
                                       <?= $isEnabled ? 'checked' : '' ?>>
                            </div>
                        </td>
                        <td class="text-center">
                            <div class="d-flex justify-content-center align-items-center gap-1">
                                <input type="number" min="1" max="999"
                                       class="form-control form-control-sm text-center role-count"
                                       style="width:60px"
                                       id="count-<?= $cellId ?>"
                                       name="requirements[<?= $idx ?>][<?= $role->id ?>][count]"
                                       value="<?= $count ?>"
                                       data-default="<?= $default ?>"
                                       <?= $isEnabled ? '' : 'disabled' ?>>
                                <button type="button" class="btn btn-link btn-sm p-0 reset-default-btn text-muted"
                                        title="<?= h(__('Restore default ({0})', $default)) ?>"
                                        data-target="count-<?= $cellId ?>">
                                    <i class="bi bi-arrow-counterclockwise"></i>
                                </button>
                            </div>
                        </td>
                    </tr>
                    <?php endforeach;
                    };
                    ?>

                    <?php if (!empty($coreRoles)): ?>
                    <tr class="table-secondary">
                        <td colspan="3" class="small fw-semibold py-1">
                            <i class="bi bi-star-fill me-1 text-warning"></i><?= __('Core Officials') ?>
                        </td>
                    </tr>
                    <?php $renderRoleRows($coreRoles); ?>
                    <?php endif; ?>

                    <?php if (!empty($nonCoreRoles)): ?>
                    <tr class="table-secondary">
                        <td colspan="3" class="small fw-semibold py-1">
                            <i class="bi bi-people me-1"></i><?= __('Other Volunteers') ?>
                        </td>
                    </tr>
                    <?php $renderRoleRows($nonCoreRoles); ?>
                    <?php endif; ?>

                </tbody>
            </table>
        </div>
    </div>
    <?php endif; ?>

</div><!-- /tab-pane -->
<?php endforeach; ?>
</div><!-- /tab-content -->

<?php endif; ?>

<div class="d-flex gap-2 mt-4">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
    </button>
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
        <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
    </button>
</div>
<?= $this->Form->end() ?>

<?= $this->element('rich-text-editor') ?>

<script>
// Role toggle → enable/disable count input
document.querySelectorAll('.role-toggle').forEach(function (toggle) {
    toggle.addEventListener('change', function () {
        var countInput = document.getElementById('count-' + this.dataset.cell);
        if (this.checked) {
            countInput.removeAttribute('disabled');
        } else {
            countInput.setAttribute('disabled', '');
        }
    });
});

// Reset count to calculated default
document.querySelectorAll('.reset-default-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var input = document.getElementById(this.dataset.target);
        if (input && !input.disabled) {
            input.value = input.dataset.default;
        }
    });
});

// Pre-fill datetime-local inputs with session date when they are blank
document.querySelectorAll('input[data-session-date]').forEach(function (input) {
    if (!input.value && input.dataset.sessionDate) {
        // Set to session date at 00:00 so the user only needs to pick the time
        input.value = input.dataset.sessionDate + 'T00:00';
    }
});

// ── Tech meeting + New Place button ──────────────────────────────────────────
document.querySelectorAll('.tm-add-place-btn').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var idx    = this.dataset.sessionIdx;
        var select = document.getElementById('tm-place-' + idx);
        window.PlaceQuickAdd.open({}, function (data) {
            var opt = document.createElement('option');
            opt.value = String(data.id);
            opt.textContent = data.name;
            select.appendChild(opt);
            select.value = String(data.id);
        });
    });
});
</script>
<?= $this->element('place_quick_add_modal', ['placeTypes' => $placeTypes, 'swimCourses' => $swimCourses]) ?>
