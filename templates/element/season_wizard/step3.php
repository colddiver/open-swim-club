<?php
/**
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \Cake\Collection\CollectionInterface $places
 * @var array $practiceGroups Array of ClubPracticeGroup entities
 * @var bool  $editMode
 * @var string|null $periodLabel What the dates at the top are, when not the season's.
 * @var bool  $readsSchedule Whether a model is connected to read a pool's schedule.
 * @var array|null $scheduleProposals What the last schedule read proposes (SeasonWizardSchedule).
 */
$editMode              = $editMode ?? false;
$totalPracticeCount    = $totalPracticeCount ?? 0;
$pastPracticeCount     = $pastPracticeCount ?? 0;
$protectedByAssocCount = $protectedByAssocCount ?? 0;
$saved     = $wizardData['step3'] ?? [];
$savedDays = $saved['days'] ?? [];
$step1     = $wizardData['step1'] ?? [];
$startDate = $step1['start_date'] ?? '';
$endDate   = $step1['end_date']   ?? '';

$dayNames = [
    1 => __('Monday'),    2 => __('Tuesday'),   3 => __('Wednesday'),
    4 => __('Thursday'),  5 => __('Friday'),    6 => __('Saturday'),  7 => __('Sunday'),
];

$placesOptions = ['' => __('-- Select Place --')]
    + (is_array($places) ? $places : $places->toArray());

$placesByType  = $placesByType ?? [];
// place_type_id → [id => name] for each type
// Labels and CSS variants for type pill buttons
$placeTypeConfig = [
    1 => ['label' => __('Pool'),       'icon' => 'bi-droplet-fill',    'color' => 'primary'],
    2 => ['label' => __('Open Water'), 'icon' => 'bi-water',           'color' => 'info'],
    3 => ['label' => __('Dry Land'),   'icon' => 'bi-person-walking',  'color' => 'success'],
];

// Initial per-day slot counters for JS
$slotCounts = [];
foreach ($dayNames as $dow => $label) {
    $slotCounts[$dow] = count(($savedDays[$dow]['slots'] ?? []));
}
?>
<?php if (!$editMode && ($readsSchedule ?? false)): ?>
<?= $this->element('season_wizard/schedule_reader', ['scheduleProposals' => $scheduleProposals ?? null]) ?>
<?php endif; ?>
<?= $this->Form->create(null, ['url' => ($wizardBase ?? '/seasons/wizard') . '/' . ($wizardStep ?? 3), 'id' => 'wizard-step3']) ?>

<div class="alert alert-info" role="note">
    <strong><?= $periodLabel ?? __('Season period:') ?></strong>
    <?= h($startDate) ?> – <?= h($endDate) ?>
</div>

<?php if ($editMode): ?>
<?php
    $savedFrom     = $saved['regenerate_from'] ?? 'today';
    $isCustom      = $savedFrom === 'custom';
    $pi            = $practiceImpact ?? [];          // computed by controller
    $regenChecked  = !empty($saved['regenerate_practices']);
?>
<div class="card mb-3 border-warning">
    <div class="card-header fw-semibold bg-warning-subtle text-warning-emphasis d-flex align-items-center gap-2">
        <i class="bi bi-arrow-repeat"></i>
        <?= __('Practice Schedule Regeneration') ?>
    </div>
    <div class="card-body">

        <!-- Context: current state -->
        <?php if ($totalPracticeCount > 0): ?>
        <div class="small text-muted mb-2">
            <?= __('This season currently has <strong>{0}</strong> practice(s):', $totalPracticeCount) ?>
            <?php if ($pastPracticeCount > 0): ?>
                <?= __('{0} in the past,', $pastPracticeCount) ?>
            <?php endif; ?>
            <?= __('{0} upcoming.', $totalPracticeCount - $pastPracticeCount) ?>
            <?php if ($protectedByAssocCount > 0): ?>
            <span class="text-success ms-1"><i class="bi bi-shield-check"></i>
                <?= __('{0} are cancelled, moved, or have attendance, coaches, a workout, times or photos, and will <strong>never</strong> be deleted.', $protectedByAssocCount) ?>
            </span>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Enable checkbox -->
        <div class="form-check mb-2">
            <input class="form-check-input" type="checkbox" name="regenerate_practices" id="regenerate-practices"
                   value="1" <?= $regenChecked ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold" for="regenerate-practices">
                <?= __('Apply the schedule below to this season') ?>
            </label>
        </div>
        <p class="text-muted small mb-2">
            <?= __('When enabled, future unprotected practices in the chosen date range are deleted and replaced with the schedule defined below. Protected practices (cancelled or moved ones, and those with attendance, coaches, a workout, times or photos) are always kept.') ?>
        </p>

        <!-- From-date options — shown only when checkbox is checked -->
        <div id="regen-from-block" class="mt-2<?= $regenChecked ? '' : ' d-none' ?>">
            <label class="form-label fw-semibold mb-1"><?= __('Apply changes starting from:') ?></label>
            <div class="d-flex flex-column gap-1 mb-3">
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="regenerate_from"
                           id="regen-from-today" value="today"
                           <?= ($savedFrom === 'today' || $savedFrom === '') ? 'checked' : '' ?>>
                    <label class="form-check-label" for="regen-from-today">
                        <strong><?= __('From today') ?></strong>
                        <span class="text-muted ms-1 small"><?= __('— past practices are untouched; only future practices may change.') ?></span>
                        <span class="badge bg-success ms-1 small"><?= __('Recommended for mid-season schedule changes') ?></span>
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="regenerate_from"
                           id="regen-from-season" value="season_start"
                           <?= $savedFrom === 'season_start' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="regen-from-season">
                        <strong><?= __('From season start ({0})', h($startDate)) ?></strong>
                        <span class="text-muted ms-1 small"><?= __('— use this when practices were never set up and you need to populate the full season retroactively.') ?></span>
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="regenerate_from"
                           id="regen-from-custom-radio" value="custom"
                           <?= $isCustom ? 'checked' : '' ?>>
                    <label class="form-check-label d-flex align-items-center gap-2" for="regen-from-custom-radio">
                        <strong><?= __('From a specific date:') ?></strong>
                        <input type="date" name="regenerate_from_custom" id="regen-from-custom-date"
                               value="<?= h($isCustom ? ($saved['regenerate_from_custom'] ?? '') : '') ?>"
                               class="form-control form-control-sm" style="width:auto"
                               <?= $isCustom ? '' : 'disabled' ?>>
                    </label>
                </div>
            </div>

            <!-- Impact preview (server-computed at page load) -->
            <?php if (!empty($pi['regen_enabled'])): ?>
            <div class="card border-0 bg-light mb-2">
                <div class="card-body py-2 px-3">
                    <p class="fw-semibold small mb-1 text-secondary">
                        <i class="bi bi-eye me-1"></i><?= __('Impact Preview — based on settings saved when you last clicked Next') ?>
                    </p>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <div class="d-flex align-items-start gap-2">
                                <i class="bi bi-trash text-danger mt-1"></i>
                                <div class="small">
                                    <?php if ($pi['future_unprotected'] > 0): ?>
                                    <strong class="text-danger"><?= $pi['future_unprotected'] ?></strong>
                                    <?= __('future practice(s) will be <strong>deleted</strong> (from {0} onward).', h($pi['from_date'])) ?>
                                    <?php if ($pi['future_protected'] > 0): ?>
                                    <br><span class="text-success"><i class="bi bi-shield-check"></i>
                                        <?= __('{0} protected practice(s) will be kept.', $pi['future_protected']) ?>
                                    </span>
                                    <?php endif; ?>
                                    <?php else: ?>
                                    <span class="text-success"><i class="bi bi-check-circle"></i>
                                        <?= __('No existing practices will be deleted.') ?>
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="d-flex align-items-start gap-2">
                                <i class="bi bi-plus-circle text-primary mt-1"></i>
                                <div class="small">
                                    <?php if ($pi['new_total'] > 0): ?>
                                    <strong class="text-primary"><?= $pi['new_total'] ?></strong>
                                    <?= __('new practice(s) will be <strong>created</strong>.') ?>
                                    <?php else: ?>
                                    <span class="text-muted"><?= __('No practices would be created (no active days in schedule below).') ?></span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p class="small text-muted mb-0 mt-1">
                        <i class="bi bi-info-circle"></i>
                        <?= __('Exact numbers update after you click Next and return to this page. The Step 8 review will show final counts before you confirm.') ?>
                    </p>
                </div>
            </div>
            <?php else: ?>
            <div class="alert alert-secondary py-2 small mb-2">
                <i class="bi bi-info-circle me-1"></i>
                <?= __('Click Next, then navigate back to this step to see a detailed impact preview.') ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<script>
(function () {
    var cb          = document.getElementById('regenerate-practices');
    var block       = document.getElementById('regen-from-block');
    var customRadio = document.getElementById('regen-from-custom-radio');
    var customDate  = document.getElementById('regen-from-custom-date');

    cb.addEventListener('change', function () {
        block.classList.toggle('d-none', !this.checked);
    });
    document.querySelectorAll('input[name="regenerate_from"]').forEach(function (r) {
        r.addEventListener('change', function () {
            customDate.disabled = (this.value !== 'custom');
            if (this.value === 'custom') { customDate.disabled = false; customDate.focus(); }
        });
    });
    customDate.addEventListener('click', function () {
        customRadio.checked = true;
        this.disabled = false;
    });
}());
</script>
<?php endif; ?>

<fieldset>
    <legend><?= __('Practice Schedule') ?></legend>
    <p class="form-text text-muted"><?= __('Enable days with regular practices. Add multiple slots per day for morning/evening sessions. Pool rental and coaching fees are used to estimate membership costs.') ?></p>

    <div class="table-responsive">
    <table class="table table-bordered" id="practices-table">
        <caption class="visually-hidden"><?= __('Practice schedule by day of week') ?></caption>
        <thead>
            <tr>
                <th scope="col"><?= __('Day') ?></th>
                <th scope="col"><?= __('Active') ?></th>
                <th scope="col"><?= __('Slot Details') ?></th>
                <th scope="col"><?= __('Fees') ?></th>
                <th scope="col"><?= __('# Practices') ?></th>
                <th scope="col"><?= __('Est. Cost') ?></th>
                <th scope="col"><span class="visually-hidden"><?= __('Actions') ?></span></th>
            </tr>
        </thead>

        <?php foreach ($dayNames as $dow => $label):
            $d         = $savedDays[$dow] ?? [];
            $isEnabled = !empty($d['enabled']);
            $slots     = $d['slots'] ?? [];
        ?>
        <tbody id="day-group-<?= $dow ?>" class="day-group" data-dow="<?= $dow ?>">
            <tr class="day-header-row">
                <th scope="row"><?= h($label) ?></th>
                <td class="text-center">
                    <label class="visually-hidden" for="day-<?= $dow ?>-enabled"><?= __('Enable {0} practices', $label) ?></label>
                    <input type="checkbox" name="days[<?= $dow ?>][enabled]" value="1"
                           id="day-<?= $dow ?>-enabled" class="day-enabled-cb"
                           <?= $isEnabled ? 'checked' : '' ?>>
                </td>
                <td colspan="5" class="day-info-cell">
                    <span class="slot-summary text-muted"><?= $isEnabled ? '' : __('No practices scheduled') ?></span>
                    <button type="button"
                            class="btn btn-sm btn-success add-slot-btn<?= $isEnabled ? '' : ' hidden' ?>"
                            data-dow="<?= $dow ?>"
                            aria-label="<?= __('Add practice slot for {0}', $label) ?>">
                        <span class="bi bi-plus" aria-hidden="true"></span>
                        <?= __('Add slot') ?>
                    </button>
                </td>
            </tr>
            <?php foreach ($slots as $slotIdx => $slot): ?>
            <tr class="slot-row<?= $isEnabled ? '' : ' hidden' ?>"
                data-dow="<?= $dow ?>" data-slot="<?= $slotIdx ?>">
                <td class="visually-hidden"><?= __('Slot {0}', $slotIdx + 1) ?></td>
                <td></td>
                <td>
                    <?php $slotTypeId = (int)($slot['place_type_id'] ?? 1); ?>
                    <div class="btn-group btn-group-sm mb-1 place-type-group" role="group" aria-label="<?= __('Practice type') ?>">
                        <?php foreach ($placeTypeConfig as $ftId => $ftCfg): ?>
                        <input type="radio"
                               class="btn-check place-type-radio"
                               name="days[<?= $dow ?>][slots][<?= $slotIdx ?>][place_type_id]"
                               id="days-<?= $dow ?>-s<?= $slotIdx ?>-ft-<?= $ftId ?>"
                               value="<?= $ftId ?>"
                               autocomplete="off"
                               <?= $slotTypeId === $ftId ? 'checked' : '' ?>>
                        <label class="btn btn-outline-<?= $ftCfg['color'] ?> py-0"
                               for="days-<?= $dow ?>-s<?= $slotIdx ?>-ft-<?= $ftId ?>">
                            <i class="bi <?= $ftCfg['icon'] ?>" aria-hidden="true"></i>
                            <?= h($ftCfg['label']) ?>
                        </label>
                        <?php endforeach; ?>
                    </div>
                    <label class="visually-hidden" for="days-<?= $dow ?>-s<?= $slotIdx ?>-place"><?= __('Place') ?></label>
                    <div class="d-flex gap-1">
                    <select name="days[<?= $dow ?>][slots][<?= $slotIdx ?>][place_id]"
                            id="days-<?= $dow ?>-s<?= $slotIdx ?>-place"
                            class="form-control form-control-sm place-select">
                        <option value=""><?= h(__('-- Select Place --')) ?></option>
                        <?php foreach ($placesOptions as $pid => $pname): ?>
                        <?php if ($pid === '') continue; ?>
                        <?php $fType = 0; foreach ($placesByType as $ftId => $ftPlaces) { if (isset($ftPlaces[$pid])) { $fType = $ftId; break; } } ?>
                        <option value="<?= h($pid) ?>"
                                data-type="<?= $fType ?>"
                                <?= ($slot['place_id'] ?? '') == $pid ? 'selected' : '' ?>
                                <?= $fType !== $slotTypeId ? 'class="d-none" disabled' : '' ?>><?= h($pname) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button"
                            class="btn btn-outline-secondary btn-sm flex-shrink-0 slot-add-place-btn"
                            data-type-id="<?= $slotTypeId ?>"
                            title="<?= h(__('Add new place')) ?>">
                        <i class="bi bi-plus-lg"></i>
                    </button>
                    </div>
                    <div class="row mt-1">
                        <div class="col-6">
                            <label class="visually-hidden" for="days-<?= $dow ?>-s<?= $slotIdx ?>-st"><?= __('Start time') ?></label>
                            <input type="time" name="days[<?= $dow ?>][slots][<?= $slotIdx ?>][start_time]"
                                   id="days-<?= $dow ?>-s<?= $slotIdx ?>-st"
                                   value="<?= h($slot['start_time'] ?? '06:00') ?>"
                                   class="form-control form-control-sm slot-start">
                        </div>
                        <div class="col-6">
                            <label class="visually-hidden" for="days-<?= $dow ?>-s<?= $slotIdx ?>-et"><?= __('End time') ?></label>
                            <input type="time" name="days[<?= $dow ?>][slots][<?= $slotIdx ?>][end_time]"
                                   id="days-<?= $dow ?>-s<?= $slotIdx ?>-et"
                                   value="<?= h($slot['end_time'] ?? '08:00') ?>"
                                   class="form-control form-control-sm slot-end">
                        </div>
                    </div>
                    <?php if (!empty($practiceGroups)): ?>
                    <div class="mt-1">
                        <small class="text-muted d-block mb-1"><?= __('Practice Groups') ?></small>
                        <div class="d-flex flex-wrap gap-2">
                        <?php
                            $savedGroupIds = array_map('intval', $slot['practice_group_ids'] ?? []);
                        ?>
                        <?php foreach ($practiceGroups as $pg): ?>
                        <div class="form-check form-check-inline mb-0">
                            <input class="form-check-input" type="checkbox"
                                   name="days[<?= $dow ?>][slots][<?= $slotIdx ?>][practice_group_ids][]"
                                   value="<?= $pg->id ?>"
                                   id="days-<?= $dow ?>-s<?= $slotIdx ?>-pg-<?= $pg->id ?>"
                                   <?= (in_array((int)$pg->id, $savedGroupIds) || count($practiceGroups) === 1) ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="days-<?= $dow ?>-s<?= $slotIdx ?>-pg-<?= $pg->id ?>">
                                <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?= h($pg->color ?? '#aaa') ?>;vertical-align:middle;margin-right:3px"></span>
                                <?= h($pg->name) ?>
                            </label>
                        </div>
                        <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                    <div class="mt-1 slot-lane-picker" style="display:none">
                        <small class="text-muted d-block mb-1"><?= __('Lanes Used') ?></small>
                        <div class="d-flex flex-wrap gap-2 slot-lane-boxes"></div>
                        <input type="hidden" name="days[<?= $dow ?>][slots][<?= $slotIdx ?>][lanes]"
                               class="slot-lanes-hidden" value="<?= h($slot['lanes'] ?? '') ?>">
                        <div class="d-flex align-items-center gap-2 mt-1">
                            <label class="small text-muted text-nowrap mb-0" for="days-<?= $dow ?>-s<?= $slotIdx ?>-lanecap"><?= __('Swimmers per lane') ?></label>
                            <?= $this->Form->number("days.{$dow}.slots.{$slotIdx}.lane_capacity", [
                                'id'    => "days-{$dow}-s{$slotIdx}-lanecap",
                                'value' => $slot['lane_capacity'] ?? '',
                                'min'   => 1,
                                'step'  => 1,
                                'data-role' => 'slot-lane-capacity',
                                'style' => 'width:5rem',
                                'title' => __('A lane with more swimmers than this is flagged on the attendance screen. Leave blank to use the pool\'s usual number.'),
                            ]) ?>
                        </div>
                    </div>
                </td>
                <td>
                    <div class="d-flex align-items-center gap-1 mb-1">
                        <small class="text-muted text-nowrap"><?= __('Rate:') ?></small>
                        <select name="days[<?= $dow ?>][slots][<?= $slotIdx ?>][cost_type]"
                                id="days-<?= $dow ?>-s<?= $slotIdx ?>-ctype"
                                class="form-control form-control-sm slot-cost-type" style="width:auto">
                            <option value="per_hour"<?= ($slot['cost_type'] ?? 'per_hour') === 'per_hour' ? ' selected' : '' ?>><?= __('$/hr') ?></option>
                            <option value="unit"<?= ($slot['cost_type'] ?? '') === 'unit' ? ' selected' : '' ?>><?= __('$/practice') ?></option>
                        </select>
                    </div>
                    <div class="d-flex align-items-center gap-1 mb-1">
                        <label class="small text-muted text-nowrap mb-0" style="min-width:3.5rem" for="days-<?= $dow ?>-s<?= $slotIdx ?>-pool"><?= __('Pool:') ?></label>
                        <input type="number" name="days[<?= $dow ?>][slots][<?= $slotIdx ?>][pool_rental_fee_per_hour]"
                               id="days-<?= $dow ?>-s<?= $slotIdx ?>-pool"
                               value="<?= h($slot['pool_rental_fee_per_hour'] ?? 0) ?>"
                               class="form-control form-control-sm slot-pool" min="0" step="0.01" style="width:5.5rem">
                    </div>
                    <div class="d-flex align-items-center gap-1">
                        <label class="small text-muted text-nowrap mb-0" style="min-width:3.5rem" for="days-<?= $dow ?>-s<?= $slotIdx ?>-coa"><?= __('Coach:') ?></label>
                        <input type="number" name="days[<?= $dow ?>][slots][<?= $slotIdx ?>][coaching_fee_per_hour]"
                               id="days-<?= $dow ?>-s<?= $slotIdx ?>-coa"
                               value="<?= h($slot['coaching_fee_per_hour'] ?? 0) ?>"
                               class="form-control form-control-sm slot-coaching" min="0" step="0.01" style="width:5.5rem">
                    </div>
                </td>
                <td class="text-end slot-count">—</td>
                <td class="text-end slot-cost">—</td>
                <td>
                    <button type="button" class="btn btn-sm btn-danger remove-slot-btn"
                            aria-label="<?= __('Remove slot {0} for {1}', $slotIdx + 1, $label) ?>">
                        <span class="bi bi-x" aria-hidden="true"></span>
                        <span class="visually-hidden"><?= __('Remove') ?></span>
                    </button>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <?php endforeach; ?>

        <tfoot>
            <tr class="info">
                <th scope="row" colspan="4"><?= __('Estimated Season Total') ?></th>
                <td class="text-end" id="total-count"><strong>0</strong></td>
                <td class="text-end" id="total-cost"><strong>$0.00</strong></td>
                <td></td>
            </tr>
            <tr>
                <td colspan="4"><?= __('Pool Rental Total') ?></td>
                <td colspan="2" class="text-end" id="total-pool">$0.00</td>
                <td></td>
            </tr>
            <tr>
                <td colspan="4"><?= __('Coaching Total') ?></td>
                <td colspan="2" class="text-end" id="total-coaching">$0.00</td>
                <td></td>
            </tr>
        </tfoot>
    </table>
    </div>
</fieldset>

<div id="step3-validation-error" class="alert alert-danger d-none mt-3" role="alert">
    <span class="bi bi-exclamation-triangle-fill me-1"></span>
    <?= __('Please fix the highlighted fields before continuing. Each active practice slot must have a place, a valid start time, and an end time after the start time.') ?>
</div>

<div class="mt-3">
    <?= $this->Form->hidden('_wizard_action', ['value' => 'next', 'id' => 'wizard-action']) ?>
    <button type="submit" class="btn btn-secondary me-2"
            formnovalidate onclick="document.getElementById('wizard-action').value='back'">
        <span class="bi bi-chevron-left" aria-hidden="true"></span>
        <?= __('Back') ?>
    </button>
    <button type="submit" class="btn btn-primary">
        <span class="bi bi-chevron-right" aria-hidden="true"></span>
        <?= $nextStepLabel ?? __('Next: Membership Fees') ?>
    </button>
</div>
<?= $this->Form->end() ?>

<?= $this->element('place_quick_add_modal', ['placeTypes' => $placeTypes, 'swimCourses' => $swimCourses]) ?>

<!-- ── Slot row template ──────────────────────────────────────────────────── -->
<template id="slot-row-tpl">
<tr class="slot-row" data-dow="__DOW__" data-slot="__IDX__">
    <td class="visually-hidden"><?= __('Slot') ?> __SLOTNUM__</td>
    <td></td>
    <td>
        <div class="btn-group btn-group-sm mb-1 place-type-group" role="group" aria-label="<?= __('Practice type') ?>">
            <?php foreach ($placeTypeConfig as $ftId => $ftCfg): ?>
            <input type="radio"
                   class="btn-check place-type-radio"
                   name="days[__DOW__][slots][__IDX__][place_type_id]"
                   id="days-__DOW__-s__IDX__-ft-<?= $ftId ?>"
                   value="<?= $ftId ?>"
                   autocomplete="off"
                   <?= $ftId === 1 ? 'checked' : '' ?>>
            <label class="btn btn-outline-<?= $ftCfg['color'] ?> py-0"
                   for="days-__DOW__-s__IDX__-ft-<?= $ftId ?>">
                <i class="bi <?= $ftCfg['icon'] ?>" aria-hidden="true"></i>
                <?= h($ftCfg['label']) ?>
            </label>
            <?php endforeach; ?>
        </div>
        <label class="visually-hidden" for="days-__DOW__-s__IDX__-place"><?= __('Place') ?></label>
        <div class="d-flex gap-1">
        <select name="days[__DOW__][slots][__IDX__][place_id]"
                id="days-__DOW__-s__IDX__-place"
                class="form-control form-control-sm place-select">
            <option value=""><?= h(__('-- Select Place --')) ?></option>
            <?php foreach ($placesOptions as $pid => $pname): ?>
            <?php if ($pid === '') continue; ?>
            <?php $fType = 0; foreach ($placesByType as $ftId => $ftPlaces) { if (isset($ftPlaces[$pid])) { $fType = $ftId; break; } } ?>
            <option value="<?= h($pid) ?>"
                    data-type="<?= $fType ?>"
                    <?= $fType !== 1 ? 'class="d-none" disabled' : '' ?>><?= h($pname) ?></option>
            <?php endforeach; ?>
        </select>
        <button type="button"
                class="btn btn-outline-secondary btn-sm flex-shrink-0 slot-add-place-btn"
                data-type-id="1"
                title="<?= h(__('Add new place')) ?>">
            <i class="bi bi-plus-lg"></i>
        </button>
        </div>
        <div class="row mt-1">
            <div class="col-6">
                <label class="visually-hidden" for="days-__DOW__-s__IDX__-st"><?= __('Start time') ?></label>
                <input type="time" name="days[__DOW__][slots][__IDX__][start_time]"
                       id="days-__DOW__-s__IDX__-st" value="06:00"
                       class="form-control form-control-sm slot-start">
            </div>
            <div class="col-6">
                <label class="visually-hidden" for="days-__DOW__-s__IDX__-et"><?= __('End time') ?></label>
                <input type="time" name="days[__DOW__][slots][__IDX__][end_time]"
                       id="days-__DOW__-s__IDX__-et" value="08:00"
                       class="form-control form-control-sm slot-end">
            </div>
        </div>
        <?php if (!empty($practiceGroups)): ?>
        <div class="mt-1">
            <small class="text-muted d-block mb-1"><?= __('Practice Groups') ?></small>
            <div class="d-flex flex-wrap gap-2">
            <?php foreach ($practiceGroups as $pg): ?>
            <div class="form-check form-check-inline mb-0">
                <input class="form-check-input" type="checkbox"
                       name="days[__DOW__][slots][__IDX__][practice_group_ids][]"
                       value="<?= $pg->id ?>"
                       id="days-__DOW__-s__IDX__-pg-<?= $pg->id ?>"
                       <?= count($practiceGroups) === 1 ? 'checked' : '' ?>>
                <label class="form-check-label small" for="days-__DOW__-s__IDX__-pg-<?= $pg->id ?>">
                    <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?= h($pg->color ?? '#aaa') ?>;vertical-align:middle;margin-right:3px"></span>
                    <?= h($pg->name) ?>
                </label>
            </div>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>
        <div class="mt-1 slot-lane-picker" style="display:none">
            <small class="text-muted d-block mb-1"><?= __('Lanes Used') ?></small>
            <div class="d-flex flex-wrap gap-2 slot-lane-boxes"></div>
            <input type="hidden" name="days[__DOW__][slots][__IDX__][lanes]" class="slot-lanes-hidden" value="">
            <div class="d-flex align-items-center gap-2 mt-1">
                <label class="small text-muted text-nowrap mb-0" for="days-__DOW__-s__IDX__-lanecap"><?= __('Swimmers per lane') ?></label>
                <?= $this->Form->number('days.__DOW__.slots.__IDX__.lane_capacity', [
                    'id'    => 'days-__DOW__-s__IDX__-lanecap',
                    'value' => '',
                    'min'   => 1,
                    'step'  => 1,
                    'data-role' => 'slot-lane-capacity',
                    'style' => 'width:5rem',
                    'title' => __('A lane with more swimmers than this is flagged on the attendance screen. Leave blank to use the pool\'s usual number.'),
                ]) ?>
            </div>
        </div>
    </td>
    <td>
        <div class="d-flex align-items-center gap-1 mb-1">
            <small class="text-muted text-nowrap"><?= __('Rate:') ?></small>
            <select name="days[__DOW__][slots][__IDX__][cost_type]"
                    id="days-__DOW__-s__IDX__-ctype"
                    class="form-control form-control-sm slot-cost-type" style="width:auto">
                <option value="per_hour" selected><?= __('$/hr') ?></option>
                <option value="unit"><?= __('$/practice') ?></option>
            </select>
        </div>
        <div class="d-flex align-items-center gap-1 mb-1">
            <label class="small text-muted text-nowrap mb-0" style="min-width:3.5rem" for="days-__DOW__-s__IDX__-pool"><?= __('Pool:') ?></label>
            <input type="number" name="days[__DOW__][slots][__IDX__][pool_rental_fee_per_hour]"
                   id="days-__DOW__-s__IDX__-pool" value="0"
                   class="form-control form-control-sm slot-pool" min="0" step="0.01" style="width:5.5rem">
        </div>
        <div class="d-flex align-items-center gap-1">
            <label class="small text-muted text-nowrap mb-0" style="min-width:3.5rem" for="days-__DOW__-s__IDX__-coa"><?= __('Coach:') ?></label>
            <input type="number" name="days[__DOW__][slots][__IDX__][coaching_fee_per_hour]"
                   id="days-__DOW__-s__IDX__-coa" value="0"
                   class="form-control form-control-sm slot-coaching" min="0" step="0.01" style="width:5.5rem">
        </div>
    </td>
    <td class="text-end slot-count">—</td>
    <td class="text-end slot-cost">—</td>
    <td>
        <button type="button" class="btn btn-sm btn-danger remove-slot-btn"
                aria-label="<?= __('Remove slot') ?>">
            <span class="bi bi-x" aria-hidden="true"></span>
            <span class="visually-hidden"><?= __('Remove') ?></span>
        </button>
    </td>
</tr>
</template>

<script>
(function () {
    'use strict';
    var seasonStart  = <?= json_encode($startDate) ?>;
    var seasonEnd    = <?= json_encode($endDate) ?>;
    var slotCounters = <?= json_encode($slotCounts) ?>;
    var noSlotMsg    = <?= json_encode(__('No practices scheduled')) ?>;

    // Keep a mutable copy of the template HTML so we can patch it when a
    // place is added (new options get included in future slot rows).
    var slotTplHtml = document.getElementById('slot-row-tpl').innerHTML;

    // place_id → number of lanes (0 = not a lane pool).
    var placeLanes   = <?= json_encode($placeLanes ?? []) ?>;
    // place_id → the pool's usual swimmers per lane (null = none set), pre-filling a slot.
    var placeLaneCapacity = <?= json_encode($placeLaneCapacity ?? (object)[]) ?>;

    // A slot with no number of its own takes its pool's usual one, so the season records it.
    function fillLaneCapacity(row, force) {
        var sel = row.querySelector('.place-select');
        var cap = row.querySelector('[data-role="slot-lane-capacity"]');
        if (!sel || !cap) return;
        var usual = placeLaneCapacity[sel.value];
        if (force || cap.value === '') cap.value = usual ? String(usual) : '';
    }
    var laneLabel    = <?= json_encode(__('Lane')) ?>;
    var allLanesLabel = <?= json_encode(__('All Lanes')) ?>;

    // ── Render the lane checkboxes for a slot based on its selected place ──────
    function renderLanes(row) {
        var sel    = row.querySelector('.place-select');
        var picker = row.querySelector('.slot-lane-picker');
        var boxes  = row.querySelector('.slot-lane-boxes');
        var hidden = row.querySelector('.slot-lanes-hidden');
        if (!sel || !picker || !boxes || !hidden) return;

        var n = parseInt(placeLanes[sel.value], 10) || 0;
        if (!n) { picker.style.display = 'none'; boxes.innerHTML = ''; return; }
        picker.style.display = '';

        var saved = [];
        try { saved = JSON.parse(hidden.value || '[]'); } catch (e) { saved = []; }
        if (!Array.isArray(saved)) saved = [];
        var defaultAll = saved.length === 0; // new pick → all lanes by default

        var html = '';
        for (var i = 1; i <= n; i++) {
            var checked = defaultAll || saved.indexOf(i) !== -1;
            html += '<div class="form-check form-check-inline mb-0">' +
                '<input class="form-check-input slot-lane-cb" type="checkbox" value="' + i + '"' + (checked ? ' checked' : '') + '>' +
                '<label class="form-check-label small">' + laneLabel + ' ' + i + '</label></div>';
        }
        html += '<div class="form-check form-check-inline mb-0 ms-2">' +
            '<input class="form-check-input slot-lane-all" type="checkbox">' +
            '<label class="form-check-label small fw-semibold">' + allLanesLabel + '</label></div>';
        boxes.innerHTML = html;

        var allCb = boxes.querySelector('.slot-lane-all');
        function updateHidden() {
            var vals = [].slice.call(boxes.querySelectorAll('.slot-lane-cb:checked'))
                         .map(function (cb) { return parseInt(cb.value, 10); });
            hidden.value = JSON.stringify(vals);
            allCb.checked = vals.length === n;
        }
        allCb.addEventListener('change', function () {
            boxes.querySelectorAll('.slot-lane-cb').forEach(function (cb) { cb.checked = allCb.checked; });
            updateHidden();
        });
        boxes.querySelectorAll('.slot-lane-cb').forEach(function (cb) { cb.addEventListener('change', updateHidden); });
        updateHidden();
    }

    // ── Weekday counter ──────────────────────────────────────────────────────
    function countWeekday(startStr, endStr, dow) {
        if (!startStr || !endStr) return 0;
        var jsDow = (dow === 7) ? 0 : dow; // PHP N → JS getDay
        var cur   = new Date(startStr + 'T00:00:00');
        var end   = new Date(endStr   + 'T23:59:59');
        var n     = 0;
        while (cur <= end) { if (cur.getDay() === jsDow) n++; cur.setDate(cur.getDate() + 1); }
        return n;
    }

    function timeToHours(t) {
        if (!t) return 0;
        var p = t.split(':');
        return parseInt(p[0] || 0) + parseInt(p[1] || 0) / 60;
    }

    function fmt(n) { return '$' + n.toFixed(2); }

    // ── Recalculate all costs ─────────────────────────────────────────────────
    function recalculate() {
        var totCount = 0, totPool = 0, totCoach = 0;
        document.querySelectorAll('.day-group').forEach(function (tbody) {
            var dow = parseInt(tbody.getAttribute('data-dow'));
            var cb  = tbody.querySelector('.day-enabled-cb');
            if (!cb || !cb.checked) return;
            var n = countWeekday(seasonStart, seasonEnd, dow);
            tbody.querySelectorAll('.slot-row').forEach(function (row) {
                if (row.classList.contains('hidden')) return;
                var costTypeEl = row.querySelector('.slot-cost-type');
                var costType   = costTypeEl ? costTypeEl.value : 'per_hour';
                var pool   = parseFloat(row.querySelector('.slot-pool').value)    || 0;
                var coach  = parseFloat(row.querySelector('.slot-coaching').value) || 0;
                var slotPool, slotCoach;
                if (costType === 'unit') {
                    slotPool  = n * pool;
                    slotCoach = n * coach;
                } else {
                    var startH = timeToHours(row.querySelector('.slot-start').value);
                    var endH   = timeToHours(row.querySelector('.slot-end').value);
                    var dur    = (endH > startH) ? (endH - startH) : 0;
                    slotPool  = n * dur * pool;
                    slotCoach = n * dur * coach;
                }
                row.querySelector('.slot-count').textContent = n;
                row.querySelector('.slot-cost').textContent  = fmt(slotPool + slotCoach);
                totCount += n;
                totPool  += slotPool;
                totCoach += slotCoach;
            });
        });
        document.getElementById('total-count').innerHTML     = '<strong>' + totCount + '</strong>';
        document.getElementById('total-cost').innerHTML      = '<strong>' + fmt(totPool + totCoach) + '</strong>';
        document.getElementById('total-pool').textContent    = fmt(totPool);
        document.getElementById('total-coaching').textContent = fmt(totCoach);
    }

    // ── Filter place dropdown to match selected practice type ─────────────
    function applyPlaceTypeFilter(row, typeId) {
        var sel = row.querySelector('.place-select');
        if (!sel) return;
        var typeNum = parseInt(typeId, 10);
        sel.querySelectorAll('option[data-type]').forEach(function (opt) {
            var optType = parseInt(opt.getAttribute('data-type'), 10);
            if (optType === typeNum) {
                opt.classList.remove('d-none');
                opt.disabled = false;
            } else {
                opt.classList.add('d-none');
                opt.disabled = true;
                if (opt.selected) { opt.selected = false; sel.value = ''; }
            }
        });
    }

    // ── Bind a slot row's events ──────────────────────────────────────────────
    function bindSlotRow(row) {
        row.querySelector('.remove-slot-btn').addEventListener('click', function () {
            var tbody = row.closest('.day-group');
            row.remove();
            if (!tbody.querySelector('.slot-row:not(.hidden)')) {
                tbody.querySelector('.day-enabled-cb').checked = false;
                tbody.querySelector('.add-slot-btn').classList.add('hidden');
                tbody.querySelector('.slot-summary').textContent = noSlotMsg;
            }
            recalculate();
        });
        row.querySelectorAll('.slot-start,.slot-end,.slot-pool,.slot-coaching,.slot-cost-type').forEach(function (el) {
            el.addEventListener('input',  recalculate);
            el.addEventListener('change', recalculate);
        });
        row.querySelectorAll('.place-type-radio').forEach(function (radio) {
            radio.addEventListener('change', function () {
                applyPlaceTypeFilter(row, this.value);
                // Update + button type hint so new place gets the right type pre-selected
                var addBtn = row.querySelector('.slot-add-place-btn');
                if (addBtn) addBtn.dataset.typeId = this.value;
                renderLanes(row); // place may have been cleared by the filter
            });
        });
        // When the place changes, reset the lane selection and re-render.
        var placeSel = row.querySelector('.place-select');
        if (placeSel) {
            placeSel.addEventListener('change', function () {
                var hidden = row.querySelector('.slot-lanes-hidden');
                if (hidden) hidden.value = ''; // new place → default to all lanes
                fillLaneCapacity(row, true);   // and to that pool's usual swimmers per lane
                renderLanes(row);
            });
        }
        // Apply filter for the currently selected type on init
        var checkedType = row.querySelector('.place-type-radio:checked');
        if (checkedType) applyPlaceTypeFilter(row, checkedType.value);
        // Bind + place button
        var addPlaceBtn = row.querySelector('.slot-add-place-btn');
        if (addPlaceBtn) bindSlotAddPlaceBtn(addPlaceBtn);
        // Render lanes for the slot's current place (saved selection in edit mode).
        fillLaneCapacity(row, false);
        renderLanes(row);
    }

    // ── Add a new slot row to a day ───────────────────────────────────────────
    function addSlot(dow) {
        var idx  = slotCounters[dow] || 0;
        var html = slotTplHtml
            .replace(/__DOW__/g,     String(dow))
            .replace(/__IDX__/g,     String(idx))
            .replace(/__SLOTNUM__/g, String(idx + 1));
        var tmp  = document.createElement('table');
        tmp.innerHTML = '<tbody>' + html + '</tbody>';
        var row  = tmp.querySelector('tr');
        document.getElementById('day-group-' + dow).appendChild(row);
        slotCounters[dow] = idx + 1;
        bindSlotRow(row);
        if (window.MhPickers) window.MhPickers.init(row);
        recalculate();
    }

    // ── Toggle day on/off ─────────────────────────────────────────────────────
    function toggleDay(cb) {
        var tbody   = cb.closest('.day-group');
        var dow     = parseInt(tbody.getAttribute('data-dow'));
        var addBtn  = tbody.querySelector('.add-slot-btn');
        var summary = tbody.querySelector('.slot-summary');
        var rows    = tbody.querySelectorAll('.slot-row');
        if (cb.checked) {
            addBtn.classList.remove('hidden');
            summary.textContent = '';
            if (rows.length === 0) { addSlot(dow); } else { rows.forEach(function (r) { r.classList.remove('hidden'); }); }
        } else {
            addBtn.classList.add('hidden');
            summary.textContent = noSlotMsg;
            rows.forEach(function (r) { r.classList.add('hidden'); });
        }
        recalculate();
    }

    // ── Wire initial controls ─────────────────────────────────────────────────
    document.querySelectorAll('.day-enabled-cb').forEach(function (cb) {
        cb.addEventListener('change', function () { toggleDay(cb); });
    });
    document.querySelectorAll('.add-slot-btn').forEach(function (btn) {
        btn.addEventListener('click', function () { addSlot(parseInt(btn.getAttribute('data-dow'))); });
    });
    document.querySelectorAll('.slot-row').forEach(function (row) { bindSlotRow(row); });

    // ── Per-slot + New Place button ───────────────────────────────────────────
    function bindSlotAddPlaceBtn(btn) {
        btn.addEventListener('click', function () {
            var row    = btn.closest('.slot-row');
            var sel    = row ? row.querySelector('.place-select') : null;
            var typeId = btn.dataset.typeId || null;
            window.PlaceQuickAdd.open(
                { typeId: typeId, forPractices: true },
                function (data) {
                    // Add option to all place selects (current + future slots) and select it in the triggering slot
                    var newTypeId = String(data.place_type_id || '0');
                    placeLanes[String(data.id)] = parseInt(data.lanes, 10) || 0;
                    document.querySelectorAll('.place-select').forEach(function (s) {
                        var opt = document.createElement('option');
                        opt.value = String(data.id);
                        opt.textContent = data.name;
                        opt.setAttribute('data-type', newTypeId);
                        s.appendChild(opt);
                        if (s === sel) s.value = String(data.id);
                    });
                    // Patch slot template so future cloned rows include the new place
                    var newOpt = '<option value="' + data.id + '" data-type="' + newTypeId + '">' + data.name + '</option>';
                    slotTplHtml = slotTplHtml.replace('</select>', newOpt + '</select>');
                    if (row) { var h = row.querySelector('.slot-lanes-hidden'); if (h) h.value = ''; renderLanes(row); }
                }
            );
        });
    }

    recalculate();

    // ── Step 3 validation ─────────────────────────────────────────────────────
    function clearSlotErrors(row) {
        row.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });
    }

    function validateStep3() {
        var valid       = true;
        var firstBad    = null;
        var errBanner   = document.getElementById('step3-validation-error');

        document.querySelectorAll('.day-group').forEach(function (tbody) {
            var cb = tbody.querySelector('.day-enabled-cb');
            if (!cb || !cb.checked) return;

            tbody.querySelectorAll('.slot-row:not(.hidden)').forEach(function (row) {
                clearSlotErrors(row);

                var facSel   = row.querySelector('.place-select');
                var startEl  = row.querySelector('.slot-start');
                var endEl    = row.querySelector('.slot-end');

                if (facSel && !facSel.value) {
                    facSel.classList.add('is-invalid');
                    valid = false;
                    if (!firstBad) firstBad = facSel;
                }
                if (startEl && !startEl.value) {
                    startEl.classList.add('is-invalid');
                    valid = false;
                    if (!firstBad) firstBad = startEl;
                }
                if (endEl && !endEl.value) {
                    endEl.classList.add('is-invalid');
                    valid = false;
                    if (!firstBad) firstBad = endEl;
                }
                // end must be after start
                if (startEl && endEl && startEl.value && endEl.value && endEl.value <= startEl.value) {
                    endEl.classList.add('is-invalid');
                    valid = false;
                    if (!firstBad) firstBad = endEl;
                }
            });
        });

        if (!valid) {
            errBanner.classList.remove('d-none');
            if (firstBad) { firstBad.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
        } else {
            errBanner.classList.add('d-none');
        }
        return valid;
    }

    document.getElementById('wizard-step3').addEventListener('submit', function (e) {
        var action = document.getElementById('wizard-action').value;
        // Skip validation when going back, and for the pool schedule's buttons, which stay on the step.
        if (action === 'back' || action.indexOf('ai_') === 0) return;
        if (!validateStep3()) { e.preventDefault(); }
    });

    // Clear field-level error as the user corrects it
    document.getElementById('practices-table').addEventListener('change', function (e) {
        var el = e.target;
        if (el.classList.contains('is-invalid')) { el.classList.remove('is-invalid'); }
    });
    document.getElementById('practices-table').addEventListener('input', function (e) {
        var el = e.target;
        if (el.classList.contains('is-invalid') && el.value) { el.classList.remove('is-invalid'); }
    });
}());
</script>
