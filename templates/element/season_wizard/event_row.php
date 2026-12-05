<?php
/**
 * Renders one server-side recurring-event row (populated from session).
 *
 * @var \App\View\AppView $this
 * @var int   $idx
 * @var array $ev
 * @var array $eventTypesOptions
 * @var array $activePracticeDays
 * @var array $configuredLocales
 */
$recMode     = $ev['recurrence_mode'] ?? 'standard';
$stdFreq     = $ev['std_frequency'] ?? 'weekly';
$stdInterval = max(1, (int)($ev['std_interval'] ?? 1));
$stdDays     = array_map('strval', (array)($ev['std_days'] ?? []));
$pracOffset  = max(0, (int)($ev['prac_offset'] ?? 0));
$pracBA      = $ev['prac_before_after'] ?? 'after';
$pracOcc     = $ev['prac_occurrence'] ?? 'all';
$pracDay     = (string)($ev['prac_day'] ?? '0');
$pracPeriod  = $ev['prac_period'] ?? 'month';
$showStd     = ($recMode === 'standard');
$showPrac    = ($recMode === 'practice');
$showPracPrd = in_array($pracOcc, ['first', 'last'], true);

$freqLabels  = ['daily' => __('Daily'), 'weekly' => __('Weekly'), 'monthly' => __('Monthly'), 'yearly' => __('Yearly')];
$freqUnits   = ['daily' => __('day(s)'), 'weekly' => __('week(s)'), 'monthly' => __('month(s)'), 'yearly' => __('year(s)')];
$daysOfWeek  = [1 => __('Mon'), 2 => __('Tue'), 3 => __('Wed'), 4 => __('Thu'), 5 => __('Fri'), 6 => __('Sat'), 7 => __('Sun')];
$activePracticeDays = $activePracticeDays ?? [0 => __('Any practice day')];
?>
<div class="row">
    <?php foreach ($configuredLocales as $locale): ?>
    <div class="col-md-6">
        <div class="mb-3">
            <label class="form-label" for="ev-<?= $idx ?>-<?= h($locale) ?>-name">
                <?= __('Event Name') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
            </label>
            <input type="text" id="ev-<?= $idx ?>-<?= h($locale) ?>-name"
                   name="events[<?= $idx ?>][_translations][<?= h($locale) ?>][name]"
                   value="<?= h($ev['_translations'][$locale]['name'] ?? '') ?>"
                   class="form-control" maxlength="100">
        </div>
    </div>
    <?php endforeach; ?>
</div>

<div class="row">
    <div class="col-md-4">
        <div class="mb-3">
            <label class="form-label" for="ev-<?= $idx ?>-event-type"><?= __('Event Type') ?></label>
            <select id="ev-<?= $idx ?>-event-type" name="events[<?= $idx ?>][event_type_id]" class="form-select">
                <?php foreach ($eventTypesOptions as $val => $lbl): ?>
                <option value="<?= h($val) ?>"<?= ($ev['event_type_id'] ?? '') == $val ? ' selected' : '' ?>><?= h($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>
</div>

<!-- ── Recurrence mode toggle ──────────────────────────────────────────────── -->
<div class="row mb-2">
    <div class="col-12">
        <label class="form-label fw-semibold"><?= __('Recurrence') ?></label>
        <?= $this->element('field_help', ['text' => __('Standard: repeat on a calendar rule, e.g. every week on Tuesday, or the first Monday monthly. Based on Practice Schedule: anchor the event to your practices, e.g. the last practice each month, or N days before/after a practice day.')]) ?>
        <div class="d-flex gap-4">
            <div class="form-check">
                <input class="form-check-input recurrence-mode-radio" type="radio"
                       name="events[<?= $idx ?>][recurrence_mode]"
                       id="rec-mode-std-<?= $idx ?>" value="standard"
                       <?= $showStd ? 'checked' : '' ?>>
                <label class="form-check-label" for="rec-mode-std-<?= $idx ?>"><?= __('Standard') ?></label>
            </div>
            <div class="form-check">
                <input class="form-check-input recurrence-mode-radio" type="radio"
                       name="events[<?= $idx ?>][recurrence_mode]"
                       id="rec-mode-prac-<?= $idx ?>" value="practice"
                       <?= $showPrac ? 'checked' : '' ?>>
                <label class="form-check-label" for="rec-mode-prac-<?= $idx ?>"><?= __('Based on Practice Schedule') ?></label>
            </div>
        </div>
    </div>
</div>

<!-- ── Standard recurrence ────────────────────────────────────────────────── -->
<div class="recurrence-standard-section<?= $showStd ? '' : ' d-none' ?>">
    <div class="row">
        <div class="col-md-3">
            <div class="mb-3">
                <label class="form-label" for="ev-<?= $idx ?>-std-freq"><?= __('Frequency') ?></label>
                <select id="ev-<?= $idx ?>-std-freq" name="events[<?= $idx ?>][std_frequency]"
                        class="form-select std-frequency-select">
                    <?php foreach ($freqLabels as $fv => $fl): ?>
                    <option value="<?= $fv ?>"<?= $stdFreq === $fv ? ' selected' : '' ?>><?= h($fl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        <div class="col-md-3">
            <div class="mb-3">
                <label class="form-label" for="ev-<?= $idx ?>-std-interval"><?= __('Every') ?></label>
                <div class="input-group">
                    <input type="number" id="ev-<?= $idx ?>-std-interval"
                           name="events[<?= $idx ?>][std_interval]"
                           class="form-control std-interval-input"
                           value="<?= $stdInterval ?>" min="1" max="99">
                    <span class="input-group-text std-interval-unit"><?= h($freqUnits[$stdFreq] ?? __('day(s)')) ?></span>
                </div>
            </div>
        </div>
    </div>
    <div class="row">
        <div class="col-12">
            <div class="mb-3">
                <label class="form-label"><?= __('Days of Week') ?></label>
                <div class="d-flex flex-wrap gap-3">
                    <?php foreach ($daysOfWeek as $d => $dLabel): ?>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox"
                               id="ev-<?= $idx ?>-day-<?= $d ?>"
                               name="events[<?= $idx ?>][std_days][]"
                               value="<?= $d ?>"
                               <?= in_array((string)$d, $stdDays) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="ev-<?= $idx ?>-day-<?= $d ?>"><?= h($dLabel) ?></label>
                    </div>
                    <?php endforeach; ?>
                </div>
                <div class="form-text"><?= __('Leave all unchecked to include every day within the period.') ?></div>
            </div>
        </div>
    </div>
</div>

<!-- ── Practice-based recurrence ──────────────────────────────────────────── -->
<div class="recurrence-practice-section<?= $showPrac ? '' : ' d-none' ?>">
    <div class="row align-items-end g-2 mb-1">
        <div class="col-auto">
            <label class="form-label" for="ev-<?= $idx ?>-prac-offset"><?= __('Offset') ?></label>
            <input type="number" id="ev-<?= $idx ?>-prac-offset"
                   name="events[<?= $idx ?>][prac_offset]"
                   class="form-control" style="width:80px"
                   value="<?= $pracOffset ?>" min="0" max="365">
        </div>
        <div class="col-auto">
            <label class="form-label" for="ev-<?= $idx ?>-prac-ba"><?= __('days') ?></label>
            <select id="ev-<?= $idx ?>-prac-ba" name="events[<?= $idx ?>][prac_before_after]" class="form-select prac-ba-select">
                <option value="after"<?= $pracBA === 'after' ? ' selected' : '' ?>><?= __('after') ?></option>
                <option value="before"<?= $pracBA === 'before' ? ' selected' : '' ?>><?= __('before') ?></option>
            </select>
        </div>
        <div class="col-auto">
            <label class="form-label" for="ev-<?= $idx ?>-prac-occ"><?= __('the') ?></label>
            <select id="ev-<?= $idx ?>-prac-occ" name="events[<?= $idx ?>][prac_occurrence]"
                    class="form-select prac-occurrence-select">
                <option value="all"<?= $pracOcc === 'all' ? ' selected' : '' ?>><?= __('every') ?></option>
                <option value="first"<?= $pracOcc === 'first' ? ' selected' : '' ?>><?= __('first') ?></option>
                <option value="last"<?= $pracOcc === 'last' ? ' selected' : '' ?>><?= __('last') ?></option>
            </select>
        </div>
        <div class="col-auto">
            <label class="form-label" for="ev-<?= $idx ?>-prac-day"><?= __('practice on') ?></label>
            <select id="ev-<?= $idx ?>-prac-day" name="events[<?= $idx ?>][prac_day]" class="form-select prac-day-select">
                <?php foreach ($activePracticeDays as $val => $lbl): ?>
                <option value="<?= h($val) ?>"<?= $pracDay === (string)$val ? ' selected' : '' ?>><?= h($lbl) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-auto prac-period-group<?= $showPracPrd ? '' : ' d-none' ?>">
            <label class="form-label" for="ev-<?= $idx ?>-prac-period"><?= __('of every') ?></label>
            <select id="ev-<?= $idx ?>-prac-period" name="events[<?= $idx ?>][prac_period]" class="form-select">
                <option value="week"<?= $pracPeriod === 'week' ? ' selected' : '' ?>><?= __('week') ?></option>
                <option value="month"<?= $pracPeriod === 'month' ? ' selected' : '' ?>><?= __('month') ?></option>
                <option value="year"<?= $pracPeriod === 'year' ? ' selected' : '' ?>><?= __('year') ?></option>
            </select>
        </div>
    </div>
    <div class="form-text text-muted mb-2"><?= __('e.g. "0 days after the last Sunday practice of every month"') ?></div>
</div>

<div class="row">
    <div class="col-md-3">
        <div class="mb-3">
            <label class="form-label" for="ev-<?= $idx ?>-start-time"><?= __('Start Time') ?></label>
            <input type="time" id="ev-<?= $idx ?>-start-time"
                   name="events[<?= $idx ?>][start_time]"
                   value="<?= h($ev['start_time'] ?? '18:00') ?>"
                   class="form-control event-start-time">
        </div>
    </div>
    <div class="col-md-3">
        <div class="mb-3">
            <label class="form-label" for="ev-<?= $idx ?>-end-time"><?= __('End Time') ?></label>
            <input type="time" id="ev-<?= $idx ?>-end-time"
                   name="events[<?= $idx ?>][end_time]"
                   value="<?= h($ev['end_time'] ?? '20:00') ?>"
                   class="form-control event-end-time">
        </div>
    </div>
    <div class="col-md-6">
        <?php $savedPlaceId = $ev['place_id'] ?? null; ?>
        <label class="form-label"><?= __('Place') ?></label>
        <div class="d-flex gap-1">
            <select name="events[<?= $idx ?>][place_id]" class="form-select event-place-select">
                <option value=""><?= h(__('— None —')) ?></option>
                <?php foreach (($clubEventPlaces ?? []) as $pid => $pname): ?>
                <option value="<?= h($pid) ?>"<?= (string)$savedPlaceId === (string)$pid ? ' selected' : '' ?>><?= h($pname) ?></option>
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
            <label class="form-label" for="ev-<?= $idx ?>-<?= h($locale) ?>-desc">
                <?= __('Description') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
            </label>
            <textarea id="ev-<?= $idx ?>-<?= h($locale) ?>-desc"
                      name="events[<?= $idx ?>][_translations][<?= h($locale) ?>][description]"
                      class="form-control rtEditor" rows="2"><?= h($ev['_translations'][$locale]['description'] ?? '') ?></textarea>
        </div>
    </div>
    <?php endforeach; ?>
</div>
