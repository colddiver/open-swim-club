<?php
/**
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \Cake\Collection\CollectionInterface $eventTypes
 * @var array $configuredLocales
 */
$saved            = $wizardData['step5'] ?? [];
$savedEvents      = $saved['events'] ?? [];
$savedRedefs      = $saved['redefinitions'] ?? [];
$editMode         = $editMode ?? false;
$eventImpact      = $eventImpact ?? [];
$eventGroups      = $eventGroups ?? [];

$eventTypesOptions = ['' => __('-- Select Type --')] + (is_array($eventTypes) ? $eventTypes : $eventTypes->toArray());

// Active practice days from step 3
$step3Days = $wizardData['step3']['days'] ?? [];
$dayNamesAll = [1=>__('Monday'),2=>__('Tuesday'),3=>__('Wednesday'),4=>__('Thursday'),5=>__('Friday'),6=>__('Saturday'),7=>__('Sunday')];
$activePracticeDays = [0 => __('Any practice day')];
foreach ($dayNamesAll as $dow => $dayLabel) {
    if (!empty($step3Days[$dow]['enabled'])) {
        $activePracticeDays[$dow] = $dayLabel;
    }
}

// Build practice times map: dow => {start: earliest slot start, end: latest slot end}
// Used by JS to auto-populate start_time (after) / end_time (before) when practice day is selected.
$practiceTimes = [];
foreach ($step3Days as $dow => $dayData) {
    if (empty($dayData['enabled'])) continue;
    $slots      = array_values($dayData['slots'] ?? []);
    $startTimes = array_filter(array_column($slots, 'start_time'));
    $endTimes   = array_filter(array_column($slots, 'end_time'));
    if ($startTimes && $endTimes) {
        sort($startTimes);
        rsort($endTimes);
        $practiceTimes[(int)$dow] = ['start' => reset($startTimes), 'end' => reset($endTimes)];
    }
}
?>
<?= $this->Form->create(null, ['url' => ($wizardBase ?? '/seasons/wizard') . '/' . ($wizardStep ?? 5), 'id' => 'wizard-step5']) ?>

<?php if ($editMode && !empty($eventGroups)): ?>
<!-- ── Existing event groups — mid-season redefinition ────────────────── -->
<div class="card mb-4 border-secondary">
    <div class="card-header fw-semibold bg-light d-flex align-items-center gap-2">
        <i class="bi bi-calendar-event"></i>
        <?= __('Existing Recurring Events — Mid-Season Changes') ?>
        <span class="badge bg-secondary ms-auto"><?= count($eventGroups) ?></span>
    </div>
    <div class="p-2 border-bottom bg-white">
        <p class="small text-muted mb-0">
            <i class="bi bi-info-circle me-1"></i>
            <?= __('Click "Redefine Schedule" next to an event group to replace its future occurrences with a new recurring pattern. Past events and protected events (with participants) are never deleted.') ?>
        </p>
    </div>
    <div class="table-responsive">
    <table class="table table-sm mb-0">
        <thead class="table-light">
            <tr>
                <th><?= __('Event Name') ?></th>
                <th class="text-center"><?= __('Past') ?></th>
                <th class="text-center"><?= __('Future') ?></th>
                <th class="text-center"><?= __('Protected') ?></th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($eventGroups as $group): ?>
        <?php $gKey = h($group['key']); ?>
        <?php $gRedef = $savedRedefs[$group['key']] ?? []; ?>
        <?php $gEnabled = !empty($gRedef['enabled']); ?>
        <tr class="<?= $gEnabled ? 'table-warning' : '' ?>">
            <td class="fw-semibold"><?= h($group['name']) ?></td>
            <td class="text-center text-muted small"><?= $group['past_count'] ?></td>
            <td class="text-center"><?= $group['future_count'] ?></td>
            <td class="text-center">
                <?php if ($group['protected_count'] > 0): ?>
                <span class="badge bg-success"><?= $group['protected_count'] ?></span>
                <?php else: ?>
                <span class="text-muted">—</span>
                <?php endif; ?>
            </td>
            <td class="text-end">
                <button type="button" class="btn btn-sm <?= $gEnabled ? 'btn-warning' : 'btn-outline-warning' ?> redefine-toggle-btn"
                        data-group-key="<?= $gKey ?>">
                    <i class="bi bi-pencil me-1"></i>
                    <?= $gEnabled ? __('Editing…') : __('Redefine Schedule') ?>
                </button>
            </td>
        </tr>
        <tr class="redefine-form-row <?= $gEnabled ? '' : 'd-none' ?>" data-group-key="<?= $gKey ?>">
            <td colspan="5" class="pt-0">
                <div class="p-3 border border-warning rounded bg-warning-subtle mt-1">
                    <input type="hidden" name="redefinitions[<?= $gKey ?>][enabled]" value="1">

                    <!-- From date -->
                    <div class="mb-3">
                        <label class="form-label fw-semibold small"><?= __('Delete future "{0}" events starting from:', h($group['name'])) ?></label>
                        <div class="d-flex flex-wrap align-items-center gap-3">
                            <div class="form-check mb-0">
                                <input class="form-check-input redef-from-radio" type="radio"
                                       name="redefinitions[<?= $gKey ?>][from_label]"
                                       value="today" id="redef-<?= $gKey ?>-today"
                                       <?= ($gRedef['from_label'] ?? 'today') !== 'season_start' && ($gRedef['from_label'] ?? '') !== 'custom' ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="redef-<?= $gKey ?>-today">
                                    <?= __('Today ({0})', date('Y-m-d')) ?>
                                </label>
                            </div>
                            <div class="form-check mb-0">
                                <input class="form-check-input redef-from-radio" type="radio"
                                       name="redefinitions[<?= $gKey ?>][from_label]"
                                       value="season_start" id="redef-<?= $gKey ?>-season"
                                       <?= ($gRedef['from_label'] ?? '') === 'season_start' ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="redef-<?= $gKey ?>-season">
                                    <?= __('Season start') ?>
                                </label>
                            </div>
                            <div class="form-check mb-0 d-flex align-items-center gap-2">
                                <input class="form-check-input redef-from-radio" type="radio"
                                       name="redefinitions[<?= $gKey ?>][from_label]"
                                       value="custom" id="redef-<?= $gKey ?>-custom"
                                       <?= ($gRedef['from_label'] ?? '') === 'custom' ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="redef-<?= $gKey ?>-custom"><?= __('Custom:') ?></label>
                                <input type="date" class="form-control form-control-sm redef-custom-date"
                                       name="redefinitions[<?= $gKey ?>][from_date_custom]"
                                       value="<?= h($gRedef['from_date_custom'] ?? '') ?>"
                                       style="max-width:160px;display:<?= ($gRedef['from_label'] ?? '') === 'custom' ? 'inline-block' : 'none' ?>">
                            </div>
                        </div>
                    </div>

                    <!-- Recurrence mode -->
                    <div class="mb-2">
                        <label class="form-label fw-semibold small"><?= __('New Recurrence Pattern') ?></label>
                        <div class="d-flex gap-4">
                            <div class="form-check">
                                <input class="form-check-input redef-mode-radio" type="radio"
                                       name="redefinitions[<?= $gKey ?>][recurrence_mode]"
                                       value="standard" id="redef-<?= $gKey ?>-std"
                                       <?= ($gRedef['recurrence_mode'] ?? 'standard') !== 'practice' ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="redef-<?= $gKey ?>-std"><?= __('Standard') ?></label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input redef-mode-radio" type="radio"
                                       name="redefinitions[<?= $gKey ?>][recurrence_mode]"
                                       value="practice" id="redef-<?= $gKey ?>-prac"
                                       <?= ($gRedef['recurrence_mode'] ?? '') === 'practice' ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="redef-<?= $gKey ?>-prac"><?= __('Based on Practice Schedule') ?></label>
                            </div>
                        </div>
                    </div>

                    <!-- Standard recurrence section -->
                    <div class="redef-std-section mb-2 <?= ($gRedef['recurrence_mode'] ?? 'standard') === 'practice' ? 'd-none' : '' ?>">
                        <div class="d-flex flex-wrap align-items-end gap-2 mb-2">
                            <div>
                                <label class="form-label small" for="redefinitions-<?= $gKey ?>-std_interval"><?= __('Every') ?></label>
                                <input id="redefinitions-<?= $gKey ?>-std_interval" type="number" class="form-control form-control-sm" style="width:70px"
                                       name="redefinitions[<?= $gKey ?>][std_interval]"
                                       value="<?= (int)($gRedef['std_interval'] ?? 1) ?>" min="1" max="99">
                            </div>
                            <div>
                                <label class="form-label small" for="redefinitions-<?= $gKey ?>-std_frequency">&nbsp;</label>
                                <select id="redefinitions-<?= $gKey ?>-std_frequency" class="form-select form-select-sm" name="redefinitions[<?= $gKey ?>][std_frequency]">
                                    <?php foreach (['daily' => __('day(s)'), 'weekly' => __('week(s)'), 'monthly' => __('month(s)'), 'yearly' => __('year(s)')] as $fv => $fl): ?>
                                    <option value="<?= h($fv) ?>" <?= ($gRedef['std_frequency'] ?? 'weekly') === $fv ? 'selected' : '' ?>><?= h($fl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>
                        <label class="form-label small"><?= __('Days of Week') ?></label>
                        <div class="d-flex flex-wrap gap-3">
                            <?php foreach ([1=>__('Mon'),2=>__('Tue'),3=>__('Wed'),4=>__('Thu'),5=>__('Fri'),6=>__('Sat'),7=>__('Sun')] as $d => $dL): ?>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox"
                                       name="redefinitions[<?= $gKey ?>][std_days][]"
                                       value="<?= $d ?>" id="redef-<?= $gKey ?>-day-<?= $d ?>"
                                       <?= in_array($d, array_map('intval', (array)($gRedef['std_days'] ?? []))) ? 'checked' : '' ?>>
                                <label class="form-check-label small" for="redef-<?= $gKey ?>-day-<?= $d ?>"><?= h($dL) ?></label>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>

                    <!-- Practice-based recurrence section -->
                    <div class="redef-prac-section mb-2 <?= ($gRedef['recurrence_mode'] ?? 'standard') !== 'practice' ? 'd-none' : '' ?>">
                        <div class="d-flex flex-wrap align-items-end gap-2">
                            <div>
                                <label class="form-label small" for="redefinitions-<?= $gKey ?>-prac_offset"><?= __('Offset (days)') ?></label>
                                <input id="redefinitions-<?= $gKey ?>-prac_offset" type="number" class="form-control form-control-sm" style="width:70px"
                                       name="redefinitions[<?= $gKey ?>][prac_offset]"
                                       value="<?= (int)($gRedef['prac_offset'] ?? 0) ?>" min="0">
                            </div>
                            <div>
                                <label class="form-label small" for="redefinitions-<?= $gKey ?>-prac_before_after"><?= __('Before/After') ?></label>
                                <select id="redefinitions-<?= $gKey ?>-prac_before_after" class="form-select form-select-sm" name="redefinitions[<?= $gKey ?>][prac_before_after]">
                                    <option value="after" <?= ($gRedef['prac_before_after'] ?? 'after') === 'after' ? 'selected' : '' ?>><?= __('after') ?></option>
                                    <option value="before" <?= ($gRedef['prac_before_after'] ?? '') === 'before' ? 'selected' : '' ?>><?= __('before') ?></option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small" for="redefinitions-<?= $gKey ?>-prac_occurrence"><?= __('Occurrence') ?></label>
                                <select id="redefinitions-<?= $gKey ?>-prac_occurrence" class="form-select form-select-sm redef-prac-occ" name="redefinitions[<?= $gKey ?>][prac_occurrence]">
                                    <option value="all"   <?= ($gRedef['prac_occurrence'] ?? 'all') === 'all'   ? 'selected' : '' ?>><?= __('every') ?></option>
                                    <option value="first" <?= ($gRedef['prac_occurrence'] ?? '') === 'first' ? 'selected' : '' ?>><?= __('first') ?></option>
                                    <option value="last"  <?= ($gRedef['prac_occurrence'] ?? '') === 'last'  ? 'selected' : '' ?>><?= __('last') ?></option>
                                </select>
                            </div>
                            <div>
                                <label class="form-label small" for="redefinitions-<?= $gKey ?>-prac_day"><?= __('Practice day') ?></label>
                                <select id="redefinitions-<?= $gKey ?>-prac_day" class="form-select form-select-sm" name="redefinitions[<?= $gKey ?>][prac_day]">
                                    <?php foreach ($activePracticeDays as $val => $lbl): ?>
                                    <option value="<?= h($val) ?>" <?= (string)($gRedef['prac_day'] ?? '0') === (string)$val ? 'selected' : '' ?>><?= h($lbl) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="redef-prac-period-grp <?= in_array($gRedef['prac_occurrence'] ?? 'all', ['first', 'last']) ? '' : 'd-none' ?>">
                                <label class="form-label small" for="redefinitions-<?= $gKey ?>-prac_period"><?= __('of every') ?></label>
                                <select id="redefinitions-<?= $gKey ?>-prac_period" class="form-select form-select-sm" name="redefinitions[<?= $gKey ?>][prac_period]">
                                    <option value="week"  <?= ($gRedef['prac_period'] ?? '') === 'week'  ? 'selected' : '' ?>><?= __('week') ?></option>
                                    <option value="month" <?= ($gRedef['prac_period'] ?? 'month') === 'month' ? 'selected' : '' ?>><?= __('month') ?></option>
                                    <option value="year"  <?= ($gRedef['prac_period'] ?? '') === 'year'  ? 'selected' : '' ?>><?= __('year') ?></option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Time + Location -->
                    <div class="row g-2 mb-3 align-items-end">
                        <div class="col-auto">
                            <label class="form-label small" for="redefinitions-<?= $gKey ?>-start_time"><?= __('Start Time') ?></label>
                            <input id="redefinitions-<?= $gKey ?>-start_time" type="time" class="form-control form-control-sm"
                                   name="redefinitions[<?= $gKey ?>][start_time]"
                                   value="<?= h($gRedef['start_time'] ?? '18:00') ?>">
                        </div>
                        <div class="col-auto">
                            <label class="form-label small" for="redefinitions-<?= $gKey ?>-end_time"><?= __('End Time') ?></label>
                            <input id="redefinitions-<?= $gKey ?>-end_time" type="time" class="form-control form-control-sm"
                                   name="redefinitions[<?= $gKey ?>][end_time]"
                                   value="<?= h($gRedef['end_time'] ?? '20:00') ?>">
                        </div>
                        <div class="col position-relative">
                            <?= $this->element('HereGeocoding.autocomplete', [
                                'fieldName'    => 'redefinitions[' . $group['key'] . '][place_id]',
                                'label'        => __('New Location (optional)'),
                                'type'         => 'address',
                                'required'     => false,
                                'locationId'   => $gRedef['place_id'] ?? null,
                                'locationTitle'=> $gRedef['place_title'] ?? null,
                            ]) ?>
                        </div>
                    </div>

                    <!-- Impact preview if available -->
                    <?php $gi = ($eventImpact['groups'] ?? [])[$group['key']] ?? null; ?>
                    <?php if ($gi && !empty($gi['regen_enabled'])): ?>
                    <div class="alert alert-secondary py-2 small mb-3">
                        <i class="bi bi-eye me-1"></i>
                        <strong><?= __('Estimated impact:') ?></strong>
                        <?= __('Delete {0} event(s), create {1} new event(s) from {2}.', $gi['future_unprotected'], $gi['new_total'], h($gi['from_date'])) ?>
                        <?php if ($gi['future_protected'] > 0): ?>
                        <?= __('({0} protected, kept.)', $gi['future_protected']) ?>
                        <?php endif; ?>
                        <?= __('See Step 8 for full breakdown.') ?>
                    </div>
                    <?php endif; ?>

                    <button type="button" class="btn btn-sm btn-outline-secondary cancel-redefine-btn"
                            data-group-key="<?= $gKey ?>">
                        <i class="bi bi-x me-1"></i><?= __('Cancel — keep existing schedule') ?>
                    </button>
                </div>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
</div>

<?php endif; ?>

<p><?= __('Add recurring events to be automatically created throughout the season. Leave empty to skip.') ?></p>

<div id="events-container">
<?php foreach ($savedEvents as $idx => $ev): ?>
<fieldset class="event-entry card card-body bg-light mb-3" data-idx="<?= $idx ?>">
    <legend><?= __('Recurring Event') ?>
        <button type="button" class="btn btn-sm btn-danger float-end remove-event" aria-label="<?= __('Remove this event') ?>">
            <?= __('Remove') ?>
        </button>
    </legend>
    <?= $this->element('season_wizard/event_row', [
        'idx'               => $idx,
        'ev'                => $ev,
        'eventTypesOptions' => $eventTypesOptions,
        'activePracticeDays'=> $activePracticeDays,
        'clubEventPlaces'   => $clubEventPlaces ?? [],
    ]) ?>
</fieldset>
<?php endforeach; ?>
</div>

<button type="button" class="btn btn-secondary mb-3" id="add-event-btn">
    <span class="bi bi-plus" aria-hidden="true"></span>
    <?= __('Add Recurring Event') ?>
</button>

<div id="step5-validation-error" class="alert alert-danger d-none mt-3" role="alert">
    <span class="bi bi-exclamation-triangle-fill me-1"></span>
    <?= __('Please fix the highlighted fields before continuing. Each recurring event must have a name in every language, a valid start time, and an end time after the start time.') ?>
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
        <?= $nextStepLabel ?? __('Next: Club Executives & Coaches') ?>
    </button>
</div>
<?= $this->Form->end() ?>

<?= $this->element('place_quick_add_modal', ['placeTypes' => $placeTypes, 'swimCourses' => $swimCourses]) ?>

<!-- ── Template for a new event row ──────────────────────────────────────── -->
<!-- All id/name attributes use __IDX__ as a placeholder replaced by JS.     -->
<template id="event-template">
<fieldset class="event-entry card card-body bg-light mb-3">
    <legend><?= __('Recurring Event') ?>
        <button type="button" class="btn btn-sm btn-danger float-end remove-event" aria-label="<?= __('Remove this event') ?>">
            <?= __('Remove') ?>
        </button>
    </legend>

    <div class="row">
        <?php foreach ($configuredLocales as $locale): ?>
        <div class="col-md-6">
            <div class="mb-3">
                <label class="form-label" for="ev-__IDX__-<?= h($locale) ?>-name">
                    <?= __('Event Name') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                </label>
                <input type="text" id="ev-__IDX__-<?= h($locale) ?>-name"
                       name="events[__IDX__][_translations][<?= h($locale) ?>][name]"
                       class="form-control" maxlength="100">
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="row">
        <div class="col-md-4">
            <div class="mb-3">
                <label class="form-label" for="ev-__IDX__-event-type"><?= __('Event Type') ?></label>
                <select id="ev-__IDX__-event-type" name="events[__IDX__][event_type_id]" class="form-select">
                    <?php foreach ($eventTypesOptions as $val => $lbl): ?>
                    <option value="<?= h($val) ?>"><?= h($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>

    <div class="row mb-2">
        <div class="col-12">
            <label class="form-label fw-semibold"><?= __('Recurrence') ?></label>
            <div class="d-flex gap-4">
                <div class="form-check">
                    <input class="form-check-input recurrence-mode-radio" type="radio"
                           name="events[__IDX__][recurrence_mode]"
                           id="rec-mode-std-__IDX__" value="standard" checked>
                    <label class="form-check-label" for="rec-mode-std-__IDX__"><?= __('Standard') ?></label>
                </div>
                <div class="form-check">
                    <input class="form-check-input recurrence-mode-radio" type="radio"
                           name="events[__IDX__][recurrence_mode]"
                           id="rec-mode-prac-__IDX__" value="practice">
                    <label class="form-check-label" for="rec-mode-prac-__IDX__"><?= __('Based on Practice Schedule') ?></label>
                </div>
            </div>
        </div>
    </div>

    <!-- Standard section -->
    <div class="recurrence-standard-section">
        <div class="row">
            <div class="col-md-3">
                <div class="mb-3">
                    <label class="form-label" for="ev-__IDX__-std-freq"><?= __('Frequency') ?></label>
                    <select id="ev-__IDX__-std-freq" name="events[__IDX__][std_frequency]"
                            class="form-select std-frequency-select">
                        <option value="daily"><?= __('Daily') ?></option>
                        <option value="weekly" selected><?= __('Weekly') ?></option>
                        <option value="monthly"><?= __('Monthly') ?></option>
                        <option value="yearly"><?= __('Yearly') ?></option>
                    </select>
                </div>
            </div>
            <div class="col-md-3">
                <div class="mb-3">
                    <label class="form-label" for="ev-__IDX__-std-interval"><?= __('Every') ?></label>
                    <div class="input-group">
                        <input type="number" id="ev-__IDX__-std-interval"
                               name="events[__IDX__][std_interval]"
                               class="form-control std-interval-input"
                               value="1" min="1" max="99">
                        <span class="input-group-text std-interval-unit"><?= __('week(s)') ?></span>
                    </div>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-12">
                <div class="mb-3">
                    <label class="form-label"><?= __('Days of Week') ?></label>
                    <div class="d-flex flex-wrap gap-3">
                        <?php foreach ([1=>__('Mon'),2=>__('Tue'),3=>__('Wed'),4=>__('Thu'),5=>__('Fri'),6=>__('Sat'),7=>__('Sun')] as $d => $dLabel): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox"
                                   id="ev-__IDX__-day-<?= $d ?>"
                                   name="events[__IDX__][std_days][]"
                                   value="<?= $d ?>">
                            <label class="form-check-label" for="ev-__IDX__-day-<?= $d ?>"><?= h($dLabel) ?></label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-text"><?= __('Leave all unchecked to include every day within the period.') ?></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Practice section (hidden by default) -->
    <div class="recurrence-practice-section d-none">
        <div class="row align-items-end g-2 mb-1">
            <div class="col-auto">
                <label class="form-label" for="ev-__IDX__-prac-offset"><?= __('Offset') ?></label>
                <input type="number" id="ev-__IDX__-prac-offset"
                       name="events[__IDX__][prac_offset]"
                       class="form-control" style="width:80px" value="0" min="0" max="365">
            </div>
            <div class="col-auto">
                <label class="form-label" for="ev-__IDX__-prac-ba"><?= __('days') ?></label>
                <select id="ev-__IDX__-prac-ba" name="events[__IDX__][prac_before_after]" class="form-select prac-ba-select">
                    <option value="after"><?= __('after') ?></option>
                    <option value="before"><?= __('before') ?></option>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label" for="ev-__IDX__-prac-occ"><?= __('the') ?></label>
                <select id="ev-__IDX__-prac-occ" name="events[__IDX__][prac_occurrence]"
                        class="form-select prac-occurrence-select">
                    <option value="all"><?= __('every') ?></option>
                    <option value="first"><?= __('first') ?></option>
                    <option value="last"><?= __('last') ?></option>
                </select>
            </div>
            <div class="col-auto">
                <label class="form-label" for="ev-__IDX__-prac-day"><?= __('practice on') ?></label>
                <select id="ev-__IDX__-prac-day" name="events[__IDX__][prac_day]" class="form-select prac-day-select">
                    <?php foreach ($activePracticeDays as $val => $lbl): ?>
                    <option value="<?= h($val) ?>"><?= h($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-auto prac-period-group d-none">
                <label class="form-label" for="ev-__IDX__-prac-period"><?= __('of every') ?></label>
                <select id="ev-__IDX__-prac-period" name="events[__IDX__][prac_period]" class="form-select">
                    <option value="week"><?= __('week') ?></option>
                    <option value="month" selected><?= __('month') ?></option>
                    <option value="year"><?= __('year') ?></option>
                </select>
            </div>
        </div>
        <div class="form-text text-muted mb-2"><?= __('e.g. "0 days after the last Sunday practice of every month"') ?></div>
    </div>

    <div class="row">
        <div class="col-md-3">
            <div class="mb-3">
                <label class="form-label" for="ev-__IDX__-start-time"><?= __('Start Time') ?></label>
                <input type="time" id="ev-__IDX__-start-time" name="events[__IDX__][start_time]"
                       value="18:00" class="form-control event-start-time">
            </div>
        </div>
        <div class="col-md-3">
            <div class="mb-3">
                <label class="form-label" for="ev-__IDX__-end-time"><?= __('End Time') ?></label>
                <input type="time" id="ev-__IDX__-end-time" name="events[__IDX__][end_time]"
                       value="20:00" class="form-control event-end-time">
            </div>
        </div>
        <div class="col-md-6">
            <label class="form-label"><?= __('Place') ?></label>
            <div class="d-flex gap-1">
                <select name="events[__IDX__][place_id]" class="form-select event-place-select">
                    <option value=""><?= h(__('— None —')) ?></option>
                    <?php foreach ($clubEventPlaces as $pid => $pname): ?>
                    <option value="<?= h($pid) ?>"><?= h($pname) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="button"
                        class="btn btn-outline-secondary btn-sm flex-shrink-0 ev-add-place-btn"
                        title="<?= h(__('Add new place')) ?>">
                    <i class="bi bi-plus-lg"></i>
                </button>
            </div>
        </div>
    </div>

    <div class="row mt-1">
        <?php foreach ($configuredLocales as $locale): ?>
        <div class="col-md-6">
            <div class="mb-3">
                <label class="form-label" for="ev-__IDX__-<?= h($locale) ?>-desc">
                    <?= __('Description') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                </label>
                <textarea id="ev-__IDX__-<?= h($locale) ?>-desc"
                          name="events[__IDX__][_translations][<?= h($locale) ?>][description]"
                          class="form-control rtEditor" rows="2"></textarea>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</fieldset>
</template>

<script>
(function () {
    'use strict';
    var container = document.getElementById('events-container');
    var template  = document.getElementById('event-template');
    var addBtn    = document.getElementById('add-event-btn');
    var idx       = <?= json_encode(count($savedEvents)) ?>;

    var freqUnits = {
        'daily':   <?= json_encode(__('day(s)')) ?>,
        'weekly':  <?= json_encode(__('week(s)')) ?>,
        'monthly': <?= json_encode(__('month(s)')) ?>,
        'yearly':  <?= json_encode(__('year(s)')) ?>
    };

    // dow (int) => { start: 'HH:MM', end: 'HH:MM' } from step 3 practice schedule
    var practiceTimes = <?= json_encode($practiceTimes) ?>;

    function bindEvAddPlaceBtn(btn) {
        btn.addEventListener('click', function () {
            var entry   = btn.closest('.event-entry');
            var thisSel = entry ? entry.querySelector('.event-place-select') : null;
            window.PlaceQuickAdd.open({ forClubEvents: true }, function (data) {
                var optVal  = String(data.id);
                var optText = data.name;
                // Add new option to all existing place selects
                document.querySelectorAll('.event-place-select').forEach(function (sel) {
                    var opt = document.createElement('option');
                    opt.value = optVal;
                    opt.textContent = optText;
                    sel.appendChild(opt);
                    if (sel === thisSel) sel.value = optVal;
                });
                // Patch template so future cloned rows include the new option
                var tpl = document.getElementById('event-template');
                if (tpl) {
                    var tmp = document.createElement('div');
                    tmp.innerHTML = tpl.innerHTML;
                    tmp.querySelectorAll('.event-place-select').forEach(function (sel) {
                        var opt = document.createElement('option');
                        opt.value = optVal;
                        opt.textContent = optText;
                        sel.appendChild(opt);
                    });
                    tpl.innerHTML = tmp.innerHTML;
                }
            });
        });
    }

    function bindEvAddPlaceBtns(entry) {
        entry.querySelectorAll('.ev-add-place-btn').forEach(bindEvAddPlaceBtn);
    }

    function bindRemove(entry) {
        entry.querySelector('.remove-event').addEventListener('click', function () {
            entry.remove();
        });
    }

    function bindRecurrenceToggle(entry) {
        var modeRadios  = entry.querySelectorAll('.recurrence-mode-radio');
        var stdSection  = entry.querySelector('.recurrence-standard-section');
        var pracSection = entry.querySelector('.recurrence-practice-section');
        var freqSelect  = entry.querySelector('.std-frequency-select');
        var unitLabel   = entry.querySelector('.std-interval-unit');
        var pracOccSel  = entry.querySelector('.prac-occurrence-select');
        var pracPeriod  = entry.querySelector('.prac-period-group');
        var pracBaSel   = entry.querySelector('.prac-ba-select');
        var pracDaySel  = entry.querySelector('.prac-day-select');
        var startInput  = entry.querySelector('.event-start-time');
        var endInput    = entry.querySelector('.event-end-time');

        function toggleMode() {
            var checked = entry.querySelector('.recurrence-mode-radio:checked');
            var mode = checked ? checked.value : 'standard';
            if (stdSection)  { stdSection.classList.toggle('d-none',  mode !== 'standard'); }
            if (pracSection) { pracSection.classList.toggle('d-none', mode !== 'practice'); }
        }

        function toggleFreqUnit() {
            if (freqSelect && unitLabel) {
                unitLabel.textContent = freqUnits[freqSelect.value] || freqUnits['weekly'];
            }
        }

        function togglePracPeriod() {
            if (!pracOccSel || !pracPeriod) return;
            var show = (pracOccSel.value === 'first' || pracOccSel.value === 'last');
            pracPeriod.classList.toggle('d-none', !show);
        }

        // Auto-populate start_time (after) or end_time (before) from the practice schedule
        function autofillTime() {
            if (!pracBaSel || !pracDaySel || !startInput || !endInput) return;
            var checked = entry.querySelector('.recurrence-mode-radio:checked');
            if (!checked || checked.value !== 'practice') return;
            var dow   = parseInt(pracDaySel.value, 10);
            var ba    = pracBaSel.value;
            var times = practiceTimes[dow];
            if (!times) return; // 0 = any day, or day has no slot data
            if (ba === 'after'  && times.end)   { startInput.value = times.end;   if (startInput._mhSync) startInput._mhSync(); }
            if (ba === 'before' && times.start)  { endInput.value   = times.start; if (endInput._mhSync)   endInput._mhSync(); }
        }

        modeRadios.forEach(function (r) {
            r.addEventListener('change', function () { toggleMode(); autofillTime(); });
        });
        if (freqSelect) freqSelect.addEventListener('change', toggleFreqUnit);
        if (pracOccSel) pracOccSel.addEventListener('change', togglePracPeriod);
        if (pracBaSel)  pracBaSel.addEventListener('change',  autofillTime);
        if (pracDaySel) pracDaySel.addEventListener('change', autofillTime);

        toggleMode();
        toggleFreqUnit();
        togglePracPeriod();
    }

    // Bind server-rendered entries loaded from session
    container.querySelectorAll('.event-entry').forEach(function (entry) {
        bindRemove(entry);
        bindRecurrenceToggle(entry);
    });

    addBtn.addEventListener('click', function () {
        var html  = template.innerHTML.replace(/__IDX__/g, String(idx));
        var tmp   = document.createElement('div');
        tmp.innerHTML = html;
        var entry = tmp.querySelector('.event-entry');
        bindRemove(entry);
        bindRecurrenceToggle(entry);
        container.appendChild(entry);
        if (typeof window.initRteInContainer === 'function') {
            window.initRteInContainer(entry);
        }
        if (window.MhPickers) {
            window.MhPickers.init(entry);
        }
        if (typeof window.initFieldHelpPopovers === 'function') {
            window.initFieldHelpPopovers(entry);
        }
        bindEvAddPlaceBtns(entry);
        idx++;
    });

    // ── Redefine schedule toggle ──────────────────────────────────────────────
    function setRedefineState(key, enabled) {
        var formRow   = document.querySelector('.redefine-form-row[data-group-key="' + key + '"]');
        var toggleBtn = document.querySelector('.redefine-toggle-btn[data-group-key="' + key + '"]');
        if (!formRow) return;
        formRow.classList.toggle('d-none', !enabled);
        formRow.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = !enabled; });
        if (toggleBtn) {
            toggleBtn.classList.toggle('btn-warning', enabled);
            toggleBtn.classList.toggle('btn-outline-warning', !enabled);
            toggleBtn.innerHTML = '<i class="bi bi-pencil me-1"></i>' +
                (enabled ? <?= json_encode(__('Editing…')) ?> : <?= json_encode(__('Redefine Schedule')) ?>);
        }
        // Row highlight
        var dataRow = document.querySelector('tr.redefine-form-row[data-group-key="' + key + '"]');
        var headRow = dataRow ? dataRow.previousElementSibling : null;
        if (headRow) headRow.classList.toggle('table-warning', enabled);
    }

    // On page load: disable inputs in hidden rows so they don't submit
    document.querySelectorAll('.redefine-form-row.d-none').forEach(function (row) {
        row.querySelectorAll('input, select, textarea').forEach(function (el) { el.disabled = true; });
    });

    document.querySelectorAll('.redefine-toggle-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var key = this.dataset.groupKey;
            var row = document.querySelector('.redefine-form-row[data-group-key="' + key + '"]');
            setRedefineState(key, row ? row.classList.contains('d-none') : true);
        });
    });

    document.querySelectorAll('.cancel-redefine-btn').forEach(function (btn) {
        btn.addEventListener('click', function () { setRedefineState(this.dataset.groupKey, false); });
    });

    // From-date radios — show/hide custom date input
    document.addEventListener('change', function (e) {
        if (e.target.classList.contains('redef-from-radio')) {
            var row = e.target.closest('.redefine-form-row');
            if (!row) return;
            var customInput = row.querySelector('.redef-custom-date');
            if (customInput) customInput.style.display = e.target.value === 'custom' ? 'inline-block' : 'none';
        }
        // Recurrence mode toggle
        if (e.target.classList.contains('redef-mode-radio')) {
            var row = e.target.closest('.redefine-form-row');
            if (!row) return;
            var std  = row.querySelector('.redef-std-section');
            var prac = row.querySelector('.redef-prac-section');
            if (std)  std.classList.toggle('d-none',  e.target.value !== 'standard');
            if (prac) prac.classList.toggle('d-none', e.target.value !== 'practice');
        }
        // Practice occurrence → period group
        if (e.target.classList.contains('redef-prac-occ')) {
            var row = e.target.closest('.redefine-form-row');
            if (!row) return;
            var periodGrp = row.querySelector('.redef-prac-period-grp');
            if (periodGrp) periodGrp.classList.toggle('d-none', !['first', 'last'].includes(e.target.value));
        }
    });

    // ── Step 5 validation ─────────────────────────────────────────────────────
    function validateStep5() {
        var valid     = true;
        var firstBad  = null;
        var errBanner = document.getElementById('step5-validation-error');

        // Clear previous errors
        container.querySelectorAll('.is-invalid').forEach(function (el) { el.classList.remove('is-invalid'); });

        container.querySelectorAll('.event-entry').forEach(function (entry) {
            // All locale name inputs must be filled
            entry.querySelectorAll('input[name*="[_translations]"][name*="[name]"]').forEach(function (inp) {
                if (!inp.value.trim()) {
                    inp.classList.add('is-invalid');
                    valid = false;
                    if (!firstBad) firstBad = inp;
                }
            });

            var startEl = entry.querySelector('.event-start-time');
            var endEl   = entry.querySelector('.event-end-time');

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

        if (!valid) {
            errBanner.classList.remove('d-none');
            if (firstBad) { firstBad.scrollIntoView({ behavior: 'smooth', block: 'center' }); }
        } else {
            errBanner.classList.add('d-none');
        }
        return valid;
    }

    document.getElementById('wizard-step5').addEventListener('submit', function (e) {
        var action = document.getElementById('wizard-action').value;
        if (action === 'back') return;
        if (!validateStep5()) { e.preventDefault(); }
    });

    // Clear field-level error as the user corrects it
    container.addEventListener('input', function (e) {
        var el = e.target;
        if (el.classList.contains('is-invalid') && el.value.trim()) { el.classList.remove('is-invalid'); }
    });
    container.addEventListener('change', function (e) {
        var el = e.target;
        if (el.classList.contains('is-invalid') && el.value) { el.classList.remove('is-invalid'); }
    });
    // Bind + New place buttons in server-rendered event entries (back navigation)
    container.querySelectorAll('.ev-add-place-btn').forEach(bindEvAddPlaceBtn);
}());
</script>
<?= $this->element('rich-text-editor') ?>
