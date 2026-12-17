<?php
/**
 * Step 2: Sessions
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var array $places
 * @var \Cake\ORM\ResultSet $placesWithLanes
 * @var array $swimCourses
 * @var int $step
 * @var string $wizardBase
 * @var array $configuredLocales
 */
$d = $wizardData['step2'] ?? [];
$meetStartDate    = substr($wizardData['step1']['start_datetime'] ?? '', 0, 10);
$meetPlaceType = (int)($wizardData['step1']['place_type_id'] ?? 1); // 1=Pool, 2=Open Water

// Build all place maps in one pass — $placesWithLanes is an iterator
// and gets exhausted after the first foreach, so we cannot iterate it twice.
$filteredPlaces   = [];  // id => name  (for <select>)
$placeCourseDistMap = []; // id => first swim_course id (for course picker hint)
$placeLanesMap     = [];  // id => total lane count (for lane picker)
foreach ($placesWithLanes as $f) {
    if ((int)$f->place_type_id === $meetPlaceType) {
        $filteredPlaces[$f->id] = $places[$f->id] ?? ('Place #' . $f->id);
    }
    // First swim course associated with this place (if any)
    $firstCourse = !empty($f->swim_courses) ? $f->swim_courses[0] : null;
    $placeCourseDistMap[$f->id] = $firstCourse ? (int)$firstCourse->id : 0;
    $placeLanesMap[$f->id] = $f->lanes; // null if not set
}

// A new session is on the meet's course. A lake has none, and the session keeps whichever is first.
$meetCourse = ($wizardData['step1']['swim_course_id'] ?? '')
    ?: ($meetPlaceType === 2 ? array_key_first($swimCourses) : '');
$defaultSession = ['_translations' => [], 'swim_course_id' => $meetCourse, 'date' => $meetStartDate, 'start_time' => '', 'end_time' => '', 'warm_up_start_time' => '', 'warm_up_end_time' => '', 'place_id' => ''];
$sessions = $d['sessions'] ?? [$defaultSession];
$sessionsLocked = !empty($wizardData['_locks']['sessions']);
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post']) ?>

<?php if ($sessionsLocked): ?>
<div class="alert alert-warning d-flex gap-2 align-items-start py-2 mb-3">
    <i class="bi bi-lock-fill mt-1 flex-shrink-0"></i>
    <div>
        <strong><?= __('Session structure is locked') ?></strong><br>
        <span class="small"><?= ($wizardData['_locks']['sessionsReason'] ?? null) === 'events_file'
            ? __('This meet’s events came from the host’s meet events file, in age groups these screens cannot show, and saving them here would lose some. Change sessions and events by reading the file again on Entry Files. Changes to this step will not be saved.')
            : __('Swimmer registrations exist for this meet. You may update session dates and times, but you cannot add or remove sessions or change event assignments. Changes to this step will not be saved.') ?></span>
    </div>
</div>
<?php endif; ?>

<p class="text-muted small"><?= __('Add one or more sessions. Each session is a block of time within the meet.') ?></p>

<div id="sessions-container">
<?php foreach ($sessions as $idx => $session): ?>
<div class="card mb-3 session-block" data-index="<?= $idx ?>">
    <?php // The session this is, so that saving changes it: volunteers are signed up to it. ?>
    <?= $this->Form->hidden("sessions.{$idx}._db_id", ['value' => $session['_db_id'] ?? '', 'id' => false]) ?>
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Session {0}', $idx + 1) ?></span>
        <?php if ($idx > 0 && !$sessionsLocked): ?>
        <button type="button" class="btn btn-sm btn-outline-danger remove-session ms-auto"><i class="bi bi-trash"></i></button>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <div class="row g-2">
            <?php foreach ($configuredLocales as $locale): ?>
            <div class="col-md-6">
                <label class="form-label" for="session-<?= $idx ?>-name-<?= h($locale) ?>">
                    <?= __('Name') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                </label>
                <input type="text" name="sessions[<?= $idx ?>][_translations][<?= h($locale) ?>][name]"
                       id="session-<?= $idx ?>-name-<?= h($locale) ?>"
                       class="form-control form-control-sm"
                       value="<?= h($session['_translations'][$locale]['name'] ?? '') ?>">
            </div>
            <?php endforeach; ?>
            <div class="col-md-3">
                <label class="form-label" for="session-<?= $idx ?>-date"><?= __('Date') ?></label>
                <input type="date" name="sessions[<?= $idx ?>][date]" id="session-<?= $idx ?>-date" class="form-control form-control-sm" value="<?= h($session['date'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="session-<?= $idx ?>-start"><?= __('Start') ?></label>
                <input type="time" step="900" name="sessions[<?= $idx ?>][start_time]" id="session-<?= $idx ?>-start" class="form-control form-control-sm" value="<?= h($session['start_time'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="session-<?= $idx ?>-end"><?= __('End') ?></label>
                <input type="time" step="900" name="sessions[<?= $idx ?>][end_time]" id="session-<?= $idx ?>-end" class="form-control form-control-sm" value="<?= h($session['end_time'] ?? '') ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label" for="session-<?= $idx ?>-wu-start"><?= __('W/U Start') ?></label>
                <input type="time" step="900" name="sessions[<?= $idx ?>][warm_up_start_time]" id="session-<?= $idx ?>-wu-start" class="form-control form-control-sm" value="<?= h($session['warm_up_start_time'] ?? '') ?>">
            </div>
            <div class="col-md-3">
                <label class="form-label" for="session-<?= $idx ?>-wu-end"><?= __('W/U End') ?></label>
                <input type="time" step="900" name="sessions[<?= $idx ?>][warm_up_end_time]" id="session-<?= $idx ?>-wu-end" class="form-control form-control-sm" value="<?= h($session['warm_up_end_time'] ?? '') ?>">
            </div>
            <div class="col-md-4">
                <label class="form-label" for="session-<?= $idx ?>-place"><?= __('Place') ?></label>
                <div class="d-flex gap-1">
                    <select name="sessions[<?= $idx ?>][place_id]" id="session-<?= $idx ?>-place"
                            class="form-select form-select-sm place-select" data-idx="<?= $idx ?>">
                        <option value=""><?= __('-- None --') ?></option>
                        <?php foreach ($filteredPlaces as $pid => $pname): ?>
                        <option value="<?= h($pid) ?>"<?= ($session['place_id'] ?? '') == $pid ? ' selected' : '' ?>><?= h($pname) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="button"
                            class="btn btn-outline-secondary btn-sm flex-shrink-0 session-add-place-btn"
                            title="<?= h(__('Add new place')) ?>">
                        <i class="bi bi-plus-lg"></i>
                    </button>
                </div>
            </div>
            <div class="col-md-3">
                <label class="form-label" for="session-<?= $idx ?>-course"><?= __('Course') ?></label>
                <select name="sessions[<?= $idx ?>][swim_course_id]" id="session-<?= $idx ?>-course"
                        class="form-select form-select-sm course-select" data-idx="<?= $idx ?>">
                    <option value=""><?= h(__('-- Select --')) ?></option>
                    <?php foreach ($swimCourses as $cid => $cname): ?>
                    <option value="<?= h($cid) ?>"<?= (($session['swim_course_id'] ?? '') ?: $meetCourse) == $cid ? ' selected' : '' ?>><?= h($cname) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-12">
                <div class="lane-picker" id="lane-picker-<?= $idx ?>" style="display:none;">
                    <label class="form-label"><?= __('Lanes Used') ?></label>
                    <div class="lane-checkboxes d-flex flex-wrap gap-2" id="lane-checkboxes-<?= $idx ?>">
                        <!-- populated by JS -->
                    </div>
                    <?php
                    // $session['lanes'] may be a JSON string (from a prior wizard save) or an array.
                    // Avoid double-encoding by passing the string through as-is.
                    $lanesJson = is_array($session['lanes'] ?? null)
                        ? json_encode($session['lanes'])
                        : (($session['lanes'] ?? '') ?: '[]');
                    ?>
                    <input type="hidden" name="sessions[<?= $idx ?>][lanes]" id="lanes-hidden-<?= $idx ?>" value="<?= h($lanesJson) ?>">
                </div>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>
</div>

<button type="button" id="add-session" class="btn btn-outline-secondary btn-sm mb-3"<?= $sessionsLocked ? ' disabled style="display:none"' : '' ?>>
    <i class="bi bi-plus-lg"></i> <?= __('Add Another Session') ?>
</button>

<!-- Session template for JS cloning -->
<template id="session-template">
    <div class="card mb-3 session-block" data-index="__IDX__">
        <div class="card-header d-flex align-items-center py-2">
            <span class="fw-semibold small"><?= __('Session') ?> <span class="session-num"></span></span>
            <button type="button" class="btn btn-sm btn-outline-danger remove-session ms-auto"><i class="bi bi-trash"></i></button>
        </div>
        <div class="card-body">
            <div class="row g-2">
                <?php foreach ($configuredLocales as $locale): ?>
                <div class="col-md-6">
                    <label class="form-label" for="sessions-__IDX__-translations-<?= h($locale) ?>-name">
                        <?= __('Name') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                    </label>
                    <input id="sessions-__IDX__-translations-<?= h($locale) ?>-name" type="text" name="sessions[__IDX__][_translations][<?= h($locale) ?>][name]" class="form-control form-control-sm">
                </div>
                <?php endforeach; ?>
                <div class="col-md-3">
                    <label class="form-label" for="sessions-__IDX__-date"><?= __('Date') ?></label>
                    <input id="sessions-__IDX__-date" type="date" name="sessions[__IDX__][date]" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="sessions-__IDX__-start_time"><?= __('Start') ?></label>
                    <input id="sessions-__IDX__-start_time" type="time" step="900" name="sessions[__IDX__][start_time]" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="sessions-__IDX__-end_time"><?= __('End') ?></label>
                    <input id="sessions-__IDX__-end_time" type="time" step="900" name="sessions[__IDX__][end_time]" class="form-control form-control-sm">
                </div>
                <div class="col-md-2">
                    <label class="form-label" for="sessions-__IDX__-warm_up_start_time"><?= __('W/U Start') ?></label>
                    <input id="sessions-__IDX__-warm_up_start_time" type="time" step="900" name="sessions[__IDX__][warm_up_start_time]" class="form-control form-control-sm">
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="sessions-__IDX__-warm_up_end_time"><?= __('W/U End') ?></label>
                    <input id="sessions-__IDX__-warm_up_end_time" type="time" step="900" name="sessions[__IDX__][warm_up_end_time]" class="form-control form-control-sm">
                </div>
                <div class="col-md-4">
                    <label class="form-label"><?= __('Place') ?></label>
                    <div class="d-flex gap-1">
                        <select name="sessions[__IDX__][place_id]" class="form-select form-select-sm place-select" data-idx="__IDX__">
                            <option value=""><?= __('-- None --') ?></option>
                            <?php foreach ($filteredPlaces as $pid => $pname): ?>
                            <option value="<?= h($pid) ?>"><?= h($pname) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button"
                                class="btn btn-outline-secondary btn-sm flex-shrink-0 session-add-place-btn"
                                title="<?= h(__('Add new place')) ?>">
                            <i class="bi bi-plus-lg"></i>
                        </button>
                    </div>
                </div>
                <div class="col-md-3">
                    <label class="form-label" for="sessions-__IDX__-swim_course_id"><?= __('Course') ?></label>
                    <select id="sessions-__IDX__-swim_course_id" name="sessions[__IDX__][swim_course_id]" class="form-select form-select-sm course-select" data-idx="__IDX__">
                        <option value=""><?= h(__('-- Select --')) ?></option>
                        <?php foreach ($swimCourses as $cid => $cname): ?>
                        <option value="<?= h($cid) ?>"<?= $cid == $meetCourse ? ' selected' : '' ?>><?= h($cname) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <div class="lane-picker" id="lane-picker-__IDX__" style="display:none;">
                        <label class="form-label"><?= __('Lanes Used') ?></label>
                        <div class="lane-checkboxes d-flex flex-wrap gap-2" id="lane-checkboxes-__IDX__">
                            <!-- populated by JS -->
                        </div>
                        <input type="hidden" name="sessions[__IDX__][lanes]" id="lanes-hidden-__IDX__" value="[]">
                    </div>
                </div>
            </div>
        </div>
    </div>
</template>

<script>
(function () {
    const container = document.getElementById('sessions-container');
    const addBtn    = document.getElementById('add-session');
    const tmpl      = document.getElementById('session-template');

    const placeLanesData = <?= json_encode($placeLanesMap ?: new stdClass()) ?>;
    // swim_course_id per place: 1 = 25 m (short course), 2 = 50 m (long course)
    const placeCourseMap = <?= json_encode($placeCourseDistMap) ?>;

    function renderLanesForSession(idx, poolId, selectedLanes) {
        const picker   = document.getElementById('lane-picker-' + idx);
        const boxesEl  = document.getElementById('lane-checkboxes-' + idx);
        const hiddenEl = document.getElementById('lanes-hidden-' + idx);
        if (!picker || !boxesEl || !hiddenEl) return;
        const n = placeLanesData[poolId] || 0;
        boxesEl.innerHTML = '';
        if (n === 0) { picker.style.display = 'none'; return; }
        picker.style.display = '';
        for (let i = 1; i <= n; i++) {
            const checked = selectedLanes.includes(i);
            boxesEl.innerHTML += `<div class="form-check form-check-inline">
                <input class="form-check-input lane-cb" type="checkbox" value="${i}" id="lane-${idx}-${i}" ${checked ? 'checked' : ''}>
                <label class="form-check-label" for="lane-${idx}-${i}">${<?= json_encode(h(__('Lane'))) ?>} ${i}</label>
            </div>`;
        }
        boxesEl.innerHTML += `<div class="form-check form-check-inline ms-3">
            <input class="form-check-input lane-all" type="checkbox" id="lane-all-${idx}" ${selectedLanes.length === n ? 'checked' : ''}>
            <label class="form-check-label fw-semibold" for="lane-all-${idx}">${<?= json_encode(h(__('All Lanes'))) ?>}</label>
        </div>`;
        const allCb = document.getElementById('lane-all-' + idx);
        allCb.addEventListener('change', function() {
            boxesEl.querySelectorAll('.lane-cb').forEach(cb => cb.checked = this.checked);
            updateHiddenForSession(idx, poolId);
        });
        boxesEl.querySelectorAll('.lane-cb').forEach(cb => cb.addEventListener('change', function() {
            updateHiddenForSession(idx, poolId);
        }));
    }

    function updateHiddenForSession(idx, poolId) {
        const boxesEl  = document.getElementById('lane-checkboxes-' + idx);
        const hiddenEl = document.getElementById('lanes-hidden-' + idx);
        const allCb    = document.getElementById('lane-all-' + idx);
        if (!boxesEl || !hiddenEl) return;
        const checked = [...boxesEl.querySelectorAll('.lane-cb:checked')].map(cb => parseInt(cb.value));
        hiddenEl.value = JSON.stringify(checked);
        const n = placeLanesData[poolId] || 0;
        if (allCb) allCb.checked = checked.length === n;
    }

    function applyCourseForPlace(placeId, idx) {
        const courseSelect = document.querySelector('.course-select[data-idx="' + idx + '"]');
        if (!courseSelect) return;
        const swimCourseId = placeId ? placeCourseMap[placeId] : null;
        courseSelect.querySelectorAll('option').forEach(opt => {
            opt.disabled = false;
            opt.hidden   = false;
        });
        if (swimCourseId === 1) {
            // 25m pool — Short Course only
            courseSelect.value = '1';
            courseSelect.querySelectorAll('option[value="2"]').forEach(opt => {
                opt.disabled = true;
                opt.hidden   = true;
            });
        }
        // 50m pool or no place: both options available, no forced selection
    }

    function initPoolSelect(select) {
        select.addEventListener('change', function() {
            const idx = this.dataset.idx;
            renderLanesForSession(idx, this.value, []);
            // The other pool's lanes are no longer ticked, so they are no longer chosen.
            document.getElementById('lanes-hidden-' + idx).value = '[]';
            applyCourseForPlace(this.value, idx);
        });
        // Init on load if value pre-set
        if (select.value) {
            const idx = select.dataset.idx;
            const hiddenEl = document.getElementById('lanes-hidden-' + idx);
            let sel = [];
            try { sel = JSON.parse(hiddenEl ? hiddenEl.value : '[]') || []; } catch(e) {}
            renderLanesForSession(idx, select.value, sel);
            applyCourseForPlace(select.value, idx);
        }
    }

    // Init existing pool selects
    container.querySelectorAll('.place-select').forEach(initPoolSelect);

    function reNumber() {
        container.querySelectorAll('.session-block').forEach((block, i) => {
            const num = block.querySelector('.session-num');
            if (num) num.textContent = i + 1;
        });
    }

    addBtn.addEventListener('click', function () {
        // Past the highest in use, not the count: after a removal that could be a session still here.
        const idx  = 1 + Math.max(-1, ...[...container.querySelectorAll('.session-block')]
            .map(block => parseInt(block.dataset.index, 10)));
        const html = tmpl.innerHTML.replaceAll('__IDX__', idx);
        const div  = document.createElement('div');
        div.innerHTML = html;
        const newBlock = div.firstElementChild;
        container.appendChild(newBlock);
        // Init the new pool select
        const newSelect = newBlock.querySelector('.place-select');
        if (newSelect) initPoolSelect(newSelect);
        // Bind the new place button in this cloned session
        const newAddPlaceBtn = newBlock.querySelector('.session-add-place-btn');
        if (newAddPlaceBtn) initSessionAddPlaceBtn(newAddPlaceBtn);
        // Init date/time pickers for the new session block
        if (window.MhPickers) window.MhPickers.init(newBlock);
        reNumber();
    });

    container.addEventListener('click', function (e) {
        if (e.target.closest('.remove-session')) {
            e.target.closest('.session-block').remove();
            reNumber();
        }
    });

    // ── Add new place for a session ───────────────────────────────────────────
    function initSessionAddPlaceBtn(btn) {
        btn.addEventListener('click', function () {
            var block   = btn.closest('.session-block');
            var thisSel = block ? block.querySelector('.place-select') : null;
            window.PlaceQuickAdd.open({ typeId: <?= $meetPlaceType ?> }, function (data) {
                var optVal  = String(data.id);
                var optText = data.name;
                // Update lane / course maps so newly added place works immediately
                if (data.lanes)          placeLanesData[optVal] = data.lanes;
                if (data.swim_courses && data.swim_courses.length > 0) {
                    placeCourseMap[optVal] = data.swim_courses[0].id;
                }
                // Add option to all existing place selects
                document.querySelectorAll('.place-select').forEach(function (sel) {
                    var opt = document.createElement('option');
                    opt.value = optVal;
                    opt.textContent = optText;
                    sel.appendChild(opt);
                    if (sel === thisSel) {
                        sel.value = optVal;
                        renderLanesForSession(sel.dataset.idx, optVal, []);
                        applyCourseForPlace(optVal, sel.dataset.idx);
                    }
                });
                // Patch template so future cloned sessions include the new place
                var tpl = document.getElementById('session-template');
                if (tpl) {
                    var tmp = document.createElement('div');
                    tmp.innerHTML = tpl.innerHTML;
                    tmp.querySelectorAll('.place-select').forEach(function (sel) {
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

    // Bind existing session add-place buttons
    container.querySelectorAll('.session-add-place-btn').forEach(initSessionAddPlaceBtn);
})();
</script>

<div class="d-flex gap-2 mt-4">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
    </button>
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
        <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
    </button>
</div>
<?= $this->Form->end() ?>
<?php $this->start('script'); ?>
<script>
(function () {
    var c = document.getElementById('sessions-container');
    if (c && window.MhPickers) window.MhPickers.init(c);
}());
</script>
<?php $this->end(); ?>
<?= $this->element('place_quick_add_modal', ['placeTypes' => $placeTypes, 'swimCourses' => $swimCourses]) ?>
