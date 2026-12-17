<?php
/**
 * Step 3: Events — new picker-based UI with drag-and-drop list.
 *
 * @var \App\View\AppView $this
 * @var array  $wizardData
 * @var \Cake\ORM\ResultSet $swimEvents     All available swim events
 * @var \Cake\ORM\ResultSet $swimStrokes    All strokes (for picker + quick-create)
 * @var \Cake\ORM\ResultSet $swimGenders    All genders (for picker + quick-create)
 * @var array  $configuredLocales
 * @var int    $step
 * @var string $wizardBase
 */
$d                = $wizardData['step3'] ?? [];
$sessions         = $wizardData['step2']['sessions'] ?? [];
$meetPlaceType = (int)($wizardData['step1']['place_type_id'] ?? 1);
$isOpenWater      = ($meetPlaceType === 2);

// ── Saved assignments: [sessionIdx][swimEventId] => {event_number, is_open} ──
$assignedMap = [];
foreach ($d['assignments'] ?? [] as $key => $a) {
    $si  = $a['session_index'] ?? null;
    $sei = $a['swim_event_id'] ?? null;
    if ($si !== null && $sei !== null) {
        $assignedMap[$si][$sei] = $a;
    }
}

// ── Full event catalog for JS ─────────────────────────────────────────────────
$catalogJs = [];
foreach ($swimEvents as $se) {
    $def            = $se->swim_event_definition;
    $strokeName     = $def->swim_stroke->name ?? '';
    $genderName     = $se->swim_gender->name ?? '';
    $dist           = (int)$def->distance;
    $relay          = !empty($def->is_relay);
    $typeId         = (int)($def->swim_event_type_id ?? 1);
    $label          = $se->wizard_label;
    $catalogJs[]  = [
        'id'          => (int)$se->id,
        'defId'       => (int)$def->id,
        'strokeId'    => (int)$def->swim_stroke_id,
        'stroke'      => $strokeName,
        'distance'    => $dist,
        'isRelay'     => $relay,
        'genderId'    => (int)$se->swim_gender_id,
        'gender'      => $genderName,
        'label'       => $label,
        'eventTypeId' => $typeId,
    ];
}

// ── Saved events per session, structured for JS init ─────────────────────────
$savedSessionEvents = [];
$catalogById = [];
foreach ($catalogJs as $e) {
    $catalogById[$e['id']] = $e;
}
foreach ($assignedMap as $si => $events) {
    $savedSessionEvents[$si] = [];
    $items = [];
    foreach ($events as $seId => $a) {
        $e = $catalogById[(int)$seId] ?? null;
        if (!$e) continue;
        $items[] = [
            'eventId'   => (int)$seId,
            'label'     => $e['label'],
            'isRelay'   => $e['isRelay'],
            'eventNum'  => (int)($a['event_number'] ?? 0),
            'isOpen'    => !empty($a['is_open']),
            'sortOrder' => (int)($a['sort_order'] ?? 0),
        ];
    }
    // Restore list order: sort_order first, event_number as fallback for older data
    usort($items, function ($x, $y) {
        if ($x['sortOrder'] !== $y['sortOrder']) return $x['sortOrder'] <=> $y['sortOrder'];
        return $x['eventNum'] <=> $y['eventNum'];
    });
    $savedSessionEvents[$si] = $items;
}

// ── Saved pauses per session, structured for JS init ─────────────────────────
$savedPauses = [];
foreach ($d['pauses'] ?? [] as $key => $p) {
    $si = $p['session_index'] ?? null;
    if ($si !== null) {
        $savedPauses[$si][] = [
            'key'             => $key,
            'sortOrder'       => (int)($p['sort_order'] ?? 0),
            'durationMinutes' => (int)($p['duration_minutes'] ?? 0),
        ];
    }
}
foreach ($savedPauses as $si => $items) {
    usort($items, fn($a, $b) => $a['sortOrder'] <=> $b['sortOrder']);
    $savedPauses[$si] = $items;
}
$totalPauseCount = count($d['pauses'] ?? []);

// ── Saved event notes per session/locale ─────────────────────────────────────
$savedEventNotes = $d['event_notes'] ?? [];

// ── Strokes & genders for JS picker and quick-create modal ───────────────────
$strokesJs = [];
$freestyleStrokeId = null;
foreach ($swimStrokes as $s) {
    $strokesJs[] = ['id' => (int)$s->id, 'name' => $s->name ?? ''];
    if ($freestyleStrokeId === null && $s->code === 'FR') {
        $freestyleStrokeId = $s->id;
    }
}
$gendersJs = [];
foreach ($swimGenders as $g) {
    $gendersJs[] = ['id' => (int)$g->id, 'name' => $g->name ?? ''];
}

// ── Combos ────────────────────────────────────────────────────────────────────
$existingCombos  = [];
foreach ($d['combos'] ?? [] as $ci => $c) {
    $si = $c['session_index'] ?? null;
    if ($si !== null) {
        $existingCombos[$si][] = ['idx' => $ci, 'data' => $c];
    }
}
$totalComboCount = count($d['combos'] ?? []);

// Event label map (for combo PHP rendering)
$eventLabelMap = [];
foreach ($catalogJs as $e) {
    $eventLabelMap[$e['id']] = $e['label'];
}

// ── Valid sessions ────────────────────────────────────────────────────────────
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

// ── Session tab labels: "1-Prelims", "2-Finals" ───────────────────────────────
// Prefer the user's current locale; fall back to the first available translation.
$currentLocale  = \Cake\I18n\I18n::getLocale();
$sessionLabels  = [];
$sessionNum     = 1;
foreach ($validSessions as $idx => $s) {
    $name = $s['_translations'][$currentLocale]['name'] ?? null;
    if (empty($name)) {
        foreach ($s['_translations'] ?? [] as $t) {
            if (!empty($t['name'])) { $name = $t['name']; break; }
        }
    }
    $sessionLabels[$idx] = $sessionNum . '-' . ($name ?: __('Session {0}', $sessionNum));
    $sessionNum++;
}
$eventsLocked = !empty($wizardData['_locks']['sessions']);
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post', 'id' => 'wizard-step3-form']) ?>

<?php if ($eventsLocked): ?>
<div class="alert alert-warning d-flex gap-2 align-items-start py-2 mb-3">
    <i class="bi bi-lock-fill mt-1 flex-shrink-0"></i>
    <div>
        <strong><?= __('Event assignments are locked') ?></strong><br>
        <span class="small"><?= ($wizardData['_locks']['sessionsReason'] ?? null) === 'events_file'
            ? __('This meet’s events came from the host’s meet events file, in age groups these screens cannot show, and saving them here would lose some. Change sessions and events by reading the file again on Entry Files. Changes to this step will not be saved.')
            : __('Swimmer registrations exist for this meet. Event assignments cannot be changed. Changes to this step will not be saved.') ?></span>
    </div>
</div>
<?php endif; ?>

<?php if (empty($validSessions)): ?>
<div class="alert alert-warning">
    <?= __('No sessions found. Please go back to Step 2 and add at least one session.') ?>
</div>
<?php else: ?>

<!-- ── Session tabs ─────────────────────────────────────────────────────── -->
<ul class="nav nav-tabs mb-3" id="sessionTabs" role="tablist">
    <?php foreach ($validSessions as $idx => $s): ?>
    <li class="nav-item" role="presentation">
        <button class="nav-link<?= $idx === array_key_first($validSessions) ? ' active' : '' ?>"
                id="tab-session-<?= $idx ?>" data-bs-toggle="tab"
                data-bs-target="#panel-session-<?= $idx ?>" type="button" role="tab">
            <?= h($sessionLabels[$idx]) ?>
            <?php if (!empty($s['date'])): ?>
            <span class="text-muted small ms-1">(<?= h($s['date']) ?>)</span>
            <?php endif; ?>
        </button>
    </li>
    <?php endforeach; ?>
</ul>

<div class="tab-content" id="sessionTabContent">
<?php foreach ($validSessions as $idx => $s): ?>
<div class="tab-pane fade<?= $idx === array_key_first($validSessions) ? ' show active' : '' ?>"
     id="panel-session-<?= $idx ?>" role="tabpanel">

    <?php if (!$isOpenWater): ?>
    <!-- ── Pool: step-by-step event picker ─────────────────────────────── -->
    <div class="card border-primary mb-3">
        <div class="card-header bg-primary bg-opacity-10 border-primary d-flex align-items-center gap-2 py-2">
            <i class="bi bi-plus-circle text-primary"></i>
            <span class="fw-semibold small"><?= __('Add Events to This Session') ?></span>
        </div>
        <div class="card-body py-3" id="picker-<?= $idx ?>">
            <!-- Breadcrumb chips (JS-managed) -->
            <div id="picker-crumb-<?= $idx ?>" class="d-flex align-items-center flex-wrap gap-1 mb-2"></div>

            <!-- Step 1: Stroke -->
            <div id="picker-step-stroke-<?= $idx ?>">
                <span class="text-muted small d-block mb-1"><?= __('Select a stroke:') ?></span>
                <div class="d-flex flex-wrap gap-2" id="picker-stroke-btns-<?= $idx ?>">
                    <!-- populated by JS from strokesJs -->
                </div>
            </div>

            <!-- Step 2: Distance (hidden initially) -->
            <div id="picker-step-dist-<?= $idx ?>" class="d-none">
                <span class="text-muted small d-block mb-1"><?= __('Select a distance:') ?></span>
                <div class="d-flex flex-wrap gap-2" id="picker-dist-btns-<?= $idx ?>">
                    <!-- populated by JS -->
                </div>
                <!-- Custom distance always visible in this step -->
                <div class="mt-2 pt-2 border-top d-flex align-items-center gap-2 flex-wrap">
                    <span class="text-muted small"><?= __('Custom:') ?></span>
                    <input type="number" min="1" max="100000"
                           class="form-control form-control-sm" style="width:90px"
                           id="picker-custom-dist-input-<?= $idx ?>" placeholder="m">
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="radio" name="picker-custom-type-<?= $idx ?>"
                               id="picker-custom-ind-<?= $idx ?>" value="0" checked>
                        <label class="form-check-label small" for="picker-custom-ind-<?= $idx ?>"><?= __('Individual') ?></label>
                    </div>
                    <div class="form-check mb-0">
                        <input class="form-check-input" type="radio" name="picker-custom-type-<?= $idx ?>"
                               id="picker-custom-relay-<?= $idx ?>" value="1">
                        <label class="form-check-label small" for="picker-custom-relay-<?= $idx ?>"><?= __('Relay') ?> (4×)</label>
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm picker-add-custom-btn"
                            data-session="<?= $idx ?>">
                        <i class="bi bi-plus-circle me-1"></i><?= __('Add custom distance') ?>
                    </button>
                </div>
                <!-- Gender selection — revealed after clicking "Add custom distance" -->
                <div id="picker-custom-genders-<?= $idx ?>" class="d-none mt-2">
                    <span class="text-muted small d-block mb-1"><?= __('Select gender(s):') ?></span>
                    <div class="d-flex flex-wrap gap-2 align-items-center"
                         id="picker-custom-gender-btns-<?= $idx ?>"></div>
                </div>
            </div>

            <!-- Step 3: Gender (hidden initially) -->
            <div id="picker-step-gender-<?= $idx ?>" class="d-none">
                <span class="text-muted small d-block mb-1"><?= __('Select gender(s):') ?></span>
                <div class="d-flex flex-wrap gap-2 align-items-center" id="picker-gender-btns-<?= $idx ?>">
                    <!-- gender toggle buttons, then Add button — populated by JS -->
                </div>
                <div id="picker-missing-notice-<?= $idx ?>" class="mt-2 small text-muted d-none">
                    <!-- "X not in catalog" notice + create link -->
                </div>
            </div>
        </div>
    </div>

    <?php else: ?>
    <!-- ── Open Water: existing OW event buttons + custom distance ──────── -->
    <div class="card border-info mb-3">
        <div class="card-header bg-info bg-opacity-10 border-info d-flex align-items-center gap-2 py-2">
            <i class="bi bi-water text-info"></i>
            <span class="fw-semibold small"><?= __('Add Open Water Events to This Session') ?></span>
        </div>
        <div class="card-body py-3">

            <!-- Existing OW event buttons (populated by JS) -->
            <div id="ow-existing-<?= $idx ?>" class="d-flex flex-wrap gap-2 mb-3"></div>

            <!-- Custom distance -->
            <div class="border-top pt-3">
                <span class="text-muted small d-block mb-2"><?= __('Custom distance:') ?></span>
                <div class="d-flex align-items-center gap-2 flex-wrap">
                    <input type="number" min="0.001" step="any" max="1000"
                           class="form-control form-control-sm" style="width:90px"
                           id="ow-custom-dist-<?= $idx ?>" placeholder="<?= __('e.g. 2') ?>">
                    <select class="form-select form-select-sm" style="width:90px"
                            id="ow-custom-unit-<?= $idx ?>">
                        <option value="m"><?= __('m') ?></option>
                        <option value="km"><?= __('km') ?></option>
                        <option value="miles"><?= __('miles') ?></option>
                        <option value="yards"><?= __('yards') ?></option>
                    </select>
                    <button type="button" class="btn btn-outline-info btn-sm ow-add-custom-btn"
                            data-session="<?= $idx ?>">
                        <i class="bi bi-plus-circle me-1"></i><?= __('Add custom distance') ?>
                    </button>
                </div>
                <!-- Gender selector (revealed after clicking Add) -->
                <div id="ow-custom-genders-<?= $idx ?>" class="d-none mt-2">
                    <span class="text-muted small d-block mb-1"><?= __('Select gender(s):') ?></span>
                    <div class="d-flex flex-wrap gap-2 align-items-center"
                         id="ow-custom-gender-btns-<?= $idx ?>"></div>
                </div>
            </div>

        </div>
    </div>
    <?php endif; ?>

    <!-- ── Event list (unified — individual and relay interleaved) ──── -->
    <div class="event-list-wrapper mb-3">
        <div class="d-flex align-items-center justify-content-between mb-2">
            <h6 class="fw-semibold small mb-0"><?= __('Events in This Session') ?></h6>
            <div class="d-flex align-items-center gap-2">
                <button type="button" class="btn btn-outline-secondary btn-sm add-pause-btn" data-session="<?= $idx ?>">
                    <i class="bi bi-pause-circle me-1"></i><?= __('Add Pause') ?>
                </button>
                <span class="badge bg-secondary" id="event-count-<?= $idx ?>">0</span>
            </div>
        </div>
        <div id="event-list-<?= $idx ?>" class="sortable-list vstack gap-1" data-session="<?= $idx ?>">
            <!-- rows injected by JS -->
        </div>
        <div id="event-list-empty-<?= $idx ?>" class="text-muted small fst-italic ps-1 py-1">
            <?= __('No events added yet. Use the picker above to add events.') ?>
        </div>
    </div>

    <!-- ── Combos ───────────────────────────────────────────────────── -->
    <div class="mt-3 pt-3 border-top">
        <div class="d-flex justify-content-between align-items-center mb-2">
            <h6 class="small fw-semibold mb-0">
                <i class="bi bi-collection me-1"></i><?= __('Event Combos (optional)') ?>
            </h6>
            <button type="button" class="btn btn-outline-primary btn-sm add-combo-btn"
                    data-session="<?= $idx ?>">
                <i class="bi bi-plus-lg"></i> <?= __('Add Combo') ?>
            </button>
        </div>
        <p class="text-muted small mb-2">
            <?= __('Group events into a combo (e.g. pentathlon). Only events added above can be included.') ?>
        </p>
        <div id="combos-session-<?= $idx ?>" class="combo-container vstack gap-3">
            <?php foreach ($existingCombos[$idx] ?? [] as $entry):
                $ci = $entry['idx'];
                $c  = $entry['data'];
            ?>
            <div class="card border-secondary combo-row" data-session="<?= $idx ?>" data-combo-idx="<?= $ci ?>">
                <div class="card-body p-3">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <strong class="small"><?= __('Combo') ?></strong>
                        <button type="button" class="btn btn-sm btn-outline-danger remove-combo-btn">
                            <i class="bi bi-x-lg"></i>
                        </button>
                    </div>
                    <input type="hidden" name="combos[<?= $ci ?>][session_index]" value="<?= $idx ?>">
                    <div class="row g-2 mb-2">
                        <?php foreach ($configuredLocales as $loc): ?>
                        <div class="col-sm-6">
                            <label class="form-label small mb-1" for="combos-<?= $ci ?>-translations-<?= h($loc) ?>-name"><?= __('Name ({0})', strtoupper($loc)) ?></label>
                            <input id="combos-<?= $ci ?>-translations-<?= h($loc) ?>-name" type="text" class="form-control form-control-sm"
                                   name="combos[<?= $ci ?>][_translations][<?= h($loc) ?>][name]"
                                   value="<?= h($c['_translations'][$loc]['name'] ?? '') ?>"
                                   placeholder="<?= __('e.g. Pentathlon') ?>" maxlength="100">
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="d-flex gap-3 mb-2">
                        <div style="max-width:150px">
                            <label class="form-label small mb-1"><?= __('Fee (optional)') ?></label>
                            <div class="input-group input-group-sm">
                                <span class="input-group-text">$</span>
                                <input type="number" step="0.01" min="0" class="form-control"
                                       name="combos[<?= $ci ?>][fee]"
                                       value="<?= h($c['fee'] ?? '') ?>" placeholder="0.00">
                            </div>
                        </div>
                        <div style="max-width:130px">
                            <label class="form-label small mb-1" for="combos-<?= $ci ?>-event_number"><?= __('Event # (optional)') ?></label>
                            <input id="combos-<?= $ci ?>-event_number" type="number" min="1" max="999" class="form-control form-control-sm"
                                   name="combos[<?= $ci ?>][event_number]"
                                   value="<?= h($c['event_number'] ?? '') ?>" placeholder="e.g. 5">
                        </div>
                    </div>
                    <div class="small fw-semibold mb-1"><?= __('Events in this combo') ?></div>
                    <div class="vstack gap-1 combo-events">
                        <?php foreach ($savedSessionEvents[$idx] ?? [] as $ev):
                            $seId    = $ev['eventId'];
                            $seLabel = $ev['label'];
                            $isRel   = $ev['isRelay'];
                            $checked = in_array((string)$seId, array_map('strval', $c['swim_event_ids'] ?? []));
                        ?>
                        <div class="d-flex align-items-center gap-2 p-1 border rounded bg-white combo-event-row">
                            <input class="form-check-input combo-event-check flex-shrink-0" type="checkbox"
                                   name="combos[<?= $ci ?>][swim_event_ids][]"
                                   value="<?= $seId ?>" id="combo-<?= $ci ?>-ev-<?= $seId ?>"
                                   data-session="<?= $idx ?>" <?= $checked ? 'checked' : '' ?>>
                            <?= $isRel
                                ? '<span class="badge text-bg-warning flex-shrink-0">' . __('Relay') . '</span>'
                                : '<span class="badge text-bg-info flex-shrink-0">' . __('Ind.') . '</span>' ?>
                            <label class="form-check-label small flex-grow-1 mb-0" for="combo-<?= $ci ?>-ev-<?= $seId ?>">
                                <?= h($seLabel) ?>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ── Session Notes (per locale, rich text) ─────────────────────── -->
    <div class="mt-3 pt-3 border-top">
        <h6 class="small fw-semibold mb-2">
            <i class="bi bi-sticky me-1"></i><?= __('Session Notes (optional)') ?>
        </h6>
        <div class="row g-3">
            <?php foreach ($configuredLocales as $loc): ?>
            <div class="col-md-6">
                <label class="form-label small mb-1" for="event_notes-<?= $idx ?>-<?= h($loc) ?>"><?= __('Notes ({0})', strtoupper($loc)) ?></label>
                <textarea id="event_notes-<?= $idx ?>-<?= h($loc) ?>" class="form-control rtEditor"
                          name="event_notes[<?= $idx ?>][<?= h($loc) ?>]"
                          rows="4"><?= h($savedEventNotes[$idx][$loc] ?? '') ?></textarea>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

</div>
<?php endforeach; ?>
</div><!-- /tab-content -->

<?php endif; ?>

<!-- ── Quick-create modal ─────────────────────────────────────────────────── -->
<div class="modal fade" id="quickCreateModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= __('Create New Event') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="qc-session-target" value="">
                <input type="hidden" id="qc-event-type" value="1">

                <div class="mb-3">
                    <label class="form-label fw-semibold"><?= __('Stroke') ?></label>
                    <div class="d-flex flex-wrap gap-2" id="qc-stroke-btns"></div>
                    <input type="hidden" id="qc-stroke-id" value="">
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-sm-4">
                        <label class="form-label fw-semibold" for="qc-distance"><?= __('Distance (m)') ?></label>
                        <input type="number" id="qc-distance" class="form-control" min="1" max="100000" placeholder="e.g. 100">
                    </div>
                    <div class="col-sm-8">
                        <label class="form-label fw-semibold"><?= __('Type') ?></label>
                        <div class="d-flex gap-3 mt-1">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="qc-type" id="qc-type-ind" value="0" checked>
                                <label class="form-check-label" for="qc-type-ind"><?= __('Individual') ?></label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="qc-type" id="qc-type-relay" value="1">
                                <label class="form-check-label" for="qc-type-relay"><?= __('Relay') ?></label>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="mb-3" id="qc-relay-size-row" style="display:none">
                    <label class="form-label fw-semibold"><?= __('Relay Size') ?></label>
                    <div class="d-flex gap-2">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="qc-relay-size" id="qc-rs-4" value="1" checked>
                            <label class="form-check-label" for="qc-rs-4">4×</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="qc-relay-size" id="qc-rs-8" value="2">
                            <label class="form-check-label" for="qc-rs-8">8×</label>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label fw-semibold"><?= __('Gender(s)') ?></label>
                    <div class="d-flex flex-wrap gap-2" id="qc-gender-btns"></div>
                </div>

                <div id="qc-error" class="alert alert-danger d-none small"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="qc-submit">
                    <span id="qc-spinner" class="spinner-border spinner-border-sm d-none me-1"></span>
                    <?= __('Create & Add to Session') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<div class="d-flex gap-2 mt-4">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
    </button>
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
        <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
    </button>
</div>
<?= $this->Form->end() ?>

<script>
(function () {
'use strict';

// ── Data from PHP ─────────────────────────────────────────────────────────────
const catalog           = <?= json_encode(array_values($catalogJs)) ?>;
const strokes           = <?= json_encode(array_values($strokesJs)) ?>;
const genders           = <?= json_encode(array_values($gendersJs)) ?>;
const savedEvents       = <?= json_encode($savedSessionEvents) ?>;
const isOpenWater       = <?= $isOpenWater ? 'true' : 'false' ?>;
const freestyleStrokeId = <?= json_encode($freestyleStrokeId) ?>;
const csrfToken   = <?= json_encode($this->request->getAttribute('csrfToken') ?? '') ?>;
const quickCreateUrl = <?= json_encode($this->Url->build([
    'prefix'     => 'Admin/Meet',
    'controller' => 'Meets',
    'action'     => 'wizardEventCreate',
])) ?>;

// ── Combo & pause support ─────────────────────────────────────────────────────
let comboCounter = <?= $totalComboCount ?>;
let pauseCounter = <?= $totalPauseCount ?>;
const savedPauses = <?= json_encode($savedPauses) ?>;
const configuredLocales = <?= json_encode($configuredLocales) ?>;

// ── Picker state per session: {strokeId, strokeName, distance, isRelay} ──────
const pickerState = {};

// ── Helpers ───────────────────────────────────────────────────────────────────
function fmtKey(si, eventId) { return si + '_' + eventId; }

// ── Event row DOM builder ─────────────────────────────────────────────────────
function buildEventRow(si, eventId, label, isRelay, eventNum, isOpen, sortOrder) {
    const key = fmtKey(si, eventId);
    const row = document.createElement('div');
    row.className = 'event-row d-flex align-items-center gap-2 p-2 border rounded bg-white';
    row.draggable = true;
    row.dataset.key     = key;
    row.dataset.session = si;
    row.dataset.relay   = isRelay ? '1' : '0';
    row.dataset.eventId = eventId;
    const typeBadge = isRelay
        ? '<span class="badge text-bg-warning flex-shrink-0">' + <?= json_encode(h(__('Relay'))) ?> + '</span>'
        : '<span class="badge text-bg-info flex-shrink-0">' + <?= json_encode(h(__('Ind.'))) ?> + '</span>';
    row.innerHTML =
        '<span class="drag-handle text-muted user-select-none px-1" style="cursor:grab;font-size:1.2rem" title="Drag to reorder">⠿</span>' +
        typeBadge +
        '<span class="flex-grow-1 small fw-semibold">' + escHtml(label) + '</span>' +
        '<div class="form-check form-check-inline mb-0">' +
            '<input class="form-check-input open-cb" type="checkbox"' +
            '       name="assignments[' + key + '][is_open]" value="1"' +
            '       id="open-' + key + '"' + (isOpen ? ' checked' : '') + '>' +
            '<label class="form-check-label small" for="open-' + key + '">' + <?= json_encode(h(__('Open'))) ?> + '</label>' +
        '</div>' +
        '<input type="number" class="form-control form-control-sm event-num-input" style="width:65px"' +
        '       min="1" max="999" name="assignments[' + key + '][event_number]" value="' + eventNum + '">' +
        '<input type="hidden" class="sort-order-input" name="assignments[' + key + '][sort_order]" value="' + (sortOrder || 0) + '">' +
        '<input type="hidden" name="assignments[' + key + '][session_index]" value="' + si + '">' +
        '<input type="hidden" name="assignments[' + key + '][swim_event_id]" value="' + eventId + '">' +
        '<button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 remove-event-btn" data-key="' + key + '">' +
            '<i class="bi bi-x-lg"></i>' +
        '</button>';
    return row;
}

// ── Pause row DOM builder ─────────────────────────────────────────────────────
function buildPauseRow(si, key, durationMinutes, sortOrder) {
    const row = document.createElement('div');
    row.className = 'pause-row d-flex align-items-center gap-2 p-2 border rounded bg-light';
    row.draggable = true;
    row.dataset.key     = key;
    row.dataset.session = si;
    row.innerHTML =
        '<span class="drag-handle text-muted user-select-none px-1" style="cursor:grab;font-size:1.2rem" title="Drag to reorder">⠿</span>' +
        '<span class="badge text-bg-secondary flex-shrink-0">' + <?= json_encode(h(__('Pause'))) ?> + '</span>' +
        '<label class="small text-muted mb-0 flex-shrink-0">' + <?= json_encode(h(__('Duration (min):'))) ?> + '</label>' +
        '<input type="number" class="form-control form-control-sm pause-duration-input" style="width:75px"' +
        '       min="1" max="120" name="pauses[' + key + '][duration_minutes]" value="' + (durationMinutes || 5) + '">' +
        '<input type="hidden" class="sort-order-input" name="pauses[' + key + '][sort_order]" value="' + (sortOrder || 0) + '">' +
        '<input type="hidden" name="pauses[' + key + '][session_index]" value="' + si + '">' +
        '<button type="button" class="btn btn-outline-danger btn-sm py-0 px-1 remove-pause-btn ms-auto">' +
            '<i class="bi bi-x-lg"></i>' +
        '</button>';
    return row;
}

function attachPauseRowListeners(row, si) {
    row.querySelector('.remove-pause-btn').addEventListener('click', function () {
        row.remove();
        renumberList(si);
        updateCounts(si);
    });
    row.addEventListener('dragstart', onDragStart);
    row.addEventListener('dragend',   onDragEnd);
    row.addEventListener('dragover',  onDragOver);
    row.addEventListener('drop',      onDrop);
}

// ── Renumber the unified list: individual stream 1,2,3… relay stream 101,102,103…
// Also writes sort_order (1,2,3… for ALL rows including pauses).
function renumberList(si) {
    const listEl = document.getElementById('event-list-' + si);
    if (!listEl) return;
    let indNum = 1, relNum = 101, order = 1;
    listEl.querySelectorAll('.event-row, .pause-row').forEach(function (row) {
        const sortInput = row.querySelector('.sort-order-input');
        if (sortInput) sortInput.value = order++;
        if (row.classList.contains('event-row')) {
            const relay    = row.dataset.relay === '1';
            const numInput = row.querySelector('.event-num-input');
            if (numInput) numInput.value = relay ? relNum++ : indNum++;
        }
    });
}

// ── Update empty-state notice and badge count ─────────────────────────────────
function updateCounts(si) {
    const listEl   = document.getElementById('event-list-' + si);
    const emptyEl  = document.getElementById('event-list-empty-' + si);
    const badge    = document.getElementById('event-count-' + si);
    const events   = listEl ? listEl.querySelectorAll('.event-row').length : 0;
    const pauses   = listEl ? listEl.querySelectorAll('.pause-row').length : 0;
    const total    = events + pauses;
    if (emptyEl) emptyEl.classList.toggle('d-none', total > 0);
    if (badge)   badge.textContent = events + (pauses > 0 ? ' + ' + pauses + ' ⏸' : '');
    refreshComboEventList(si);
}

// ── Add an event to a session (appends, then renumbers) ───────────────────────
function addEventToSession(si, eventId, label, isRelay, eventNum, isOpen) {
    const listEl = document.getElementById('event-list-' + si);
    if (!listEl) return;

    // Avoid duplicates
    if (listEl.querySelector('[data-event-id="' + eventId + '"]')) return;

    // Append with a placeholder num (renumberList will correct it)
    const row = buildEventRow(si, eventId, label, isRelay, eventNum || 0, isOpen || false, 0);
    listEl.appendChild(row);
    attachRowListeners(row, si);
    renumberList(si);
    updateCounts(si);
}

// ── Attach listeners to a row ─────────────────────────────────────────────────
function attachRowListeners(row, si) {
    // Remove button
    row.querySelector('.remove-event-btn').addEventListener('click', function () {
        row.remove();
        renumberList(si);
        updateCounts(si);
    });

    // Drag-and-drop
    row.addEventListener('dragstart', onDragStart);
    row.addEventListener('dragend',   onDragEnd);
    row.addEventListener('dragover',  onDragOver);
    row.addEventListener('drop',      onDrop);
}

// ── Drag-and-drop ─────────────────────────────────────────────────────────────
let dragSrc = null;

function onDragStart(e) {
    dragSrc = this;
    this.classList.add('opacity-50');
    e.dataTransfer.effectAllowed = 'move';
}
function onDragEnd() {
    this.classList.remove('opacity-50');
    document.querySelectorAll('.event-row.drag-over').forEach(r => r.classList.remove('drag-over'));
}
function onDragOver(e) {
    e.preventDefault();
    e.dataTransfer.dropEffect = 'move';
    if (dragSrc && dragSrc !== this &&
        (this.classList.contains('event-row') || this.classList.contains('pause-row'))) {
        document.querySelectorAll('.event-row.drag-over, .pause-row.drag-over').forEach(r => r.classList.remove('drag-over'));
        this.classList.add('drag-over');
    }
}
function onDrop(e) {
    e.preventDefault();
    if (!dragSrc || dragSrc === this) return;
    const srcList = dragSrc.parentElement;
    const dstList = this.parentElement;
    if (srcList !== dstList) return; // must be same session list
    const rows   = [...dstList.querySelectorAll('.event-row, .pause-row')];
    const srcIdx = rows.indexOf(dragSrc);
    const dstIdx = rows.indexOf(this);
    if (srcIdx < dstIdx) {
        dstList.insertBefore(dragSrc, this.nextSibling);
    } else {
        dstList.insertBefore(dragSrc, this);
    }
    this.classList.remove('drag-over');
    const si = dstList.dataset.session;
    renumberList(si);
    updateCounts(si);
}

// ── Pool picker ───────────────────────────────────────────────────────────────
function initPicker(si) {
    pickerState[si] = {};

    // Render stroke buttons
    const strokeContainer = document.getElementById('picker-stroke-btns-' + si);
    if (!strokeContainer) return;
    strokes.forEach(function (s) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-outline-primary btn-sm';
        btn.textContent = s.name;
        btn.dataset.strokeId   = s.id;
        btn.dataset.strokeName = s.name;
        btn.addEventListener('click', function () {
            pickerState[si].strokeId   = s.id;
            pickerState[si].strokeName = s.name;
            showDistStep(si);
        });
        strokeContainer.appendChild(btn);
    });

    // Custom distance button
    const customBtn = document.querySelector('.picker-add-custom-btn[data-session="' + si + '"]');
    if (customBtn) {
        customBtn.addEventListener('click', function () { showCustomDistGenders(si); });
    }
}

function showStrokeStep(si) {
    pickerState[si] = {};
    document.getElementById('picker-step-stroke-' + si).classList.remove('d-none');
    document.getElementById('picker-step-dist-' + si).classList.add('d-none');
    document.getElementById('picker-step-gender-' + si).classList.add('d-none');
    updateCrumb(si);
}

function showDistStep(si) {
    const strokeId = pickerState[si].strokeId;
    // Filter distances from catalog for this stroke
    const dists = [];
    catalog.forEach(function (e) {
        if (e.strokeId === strokeId) {
            const key = e.distance + '_' + e.isRelay;
            if (!dists.find(d => d.key === key)) {
                dists.push({ key: key, distance: e.distance, isRelay: e.isRelay });
            }
        }
    });
    dists.sort((a, b) => a.isRelay - b.isRelay || a.distance - b.distance);

    const container = document.getElementById('picker-dist-btns-' + si);
    container.innerHTML = '';
    dists.forEach(function (d) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-outline-secondary btn-sm';
        btn.innerHTML = d.distance + 'm' + (d.isRelay ? ' <span class="badge text-bg-warning ms-1">' + <?= json_encode(h(__('Relay'))) ?> + '</span>' : '');
        btn.addEventListener('click', function () {
            pickerState[si].distance = d.distance;
            pickerState[si].isRelay  = d.isRelay;
            showGenderStep(si);
        });
        container.appendChild(btn);
    });

    resetCustomDist(si);

    document.getElementById('picker-step-stroke-' + si).classList.add('d-none');
    document.getElementById('picker-step-dist-' + si).classList.remove('d-none');
    document.getElementById('picker-step-gender-' + si).classList.add('d-none');
    updateCrumb(si);
}

function showGenderStep(si) {
    const ps = pickerState[si];

    const container = document.getElementById('picker-gender-btns-' + si);
    container.innerHTML = '';

    // None selected initially — user explicitly picks
    const selectedGenderIds = new Set();

    // Show ALL genders; mark ones not yet in catalog with a "+" badge
    genders.forEach(function (g) {
        const inCatalog = catalog.find(function (e) {
            return e.strokeId === ps.strokeId && e.distance === ps.distance &&
                   e.isRelay === ps.isRelay && e.genderId === g.id;
        });
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-outline-primary gender-toggle-btn';
        btn.dataset.genderId = g.id;
        btn.innerHTML = escHtml(g.name) + (!inCatalog
            ? ' <span class="badge text-bg-warning ms-1" title="' + <?= json_encode(h(__('Will be created'))) ?> + '">+</span>'
            : '');
        btn.addEventListener('click', function () {
            if (selectedGenderIds.has(g.id)) {
                selectedGenderIds.delete(g.id);
                btn.classList.replace('btn-primary', 'btn-outline-primary');
            } else {
                selectedGenderIds.add(g.id);
                btn.classList.replace('btn-outline-primary', 'btn-primary');
            }
            addBtn.disabled = selectedGenderIds.size === 0;
        });
        container.appendChild(btn);
    });

    // Add button — disabled until at least one gender is toggled on
    const addBtn = document.createElement('button');
    addBtn.type = 'button';
    addBtn.className = 'btn btn-success btn-sm ms-2';
    addBtn.disabled = true;
    addBtn.innerHTML = '<i class="bi bi-plus-lg me-1"></i>' + <?= json_encode(h(__('Add'))) ?>;
    addBtn.addEventListener('click', function () {
        if (selectedGenderIds.size === 0) return;
        const toCreate = [];
        selectedGenderIds.forEach(function (gid) {
            const existing = catalog.find(function (e) {
                return e.strokeId === ps.strokeId && e.distance === ps.distance &&
                       e.isRelay === ps.isRelay && e.genderId === gid;
            });
            if (existing) {
                addEventToSession(si, existing.id, existing.label, existing.isRelay, 0, false);
            } else {
                toCreate.push(gid);
            }
        });
        if (toCreate.length > 0) {
            // Auto-create missing definitions/events via AJAX then add
            quickCreateAndAdd(si, ps.strokeId, ps.distance, ps.isRelay, toCreate, function () {
                showStrokeStep(si);
            });
        } else {
            showStrokeStep(si);
        }
    });
    container.appendChild(addBtn);

    const notice = document.getElementById('picker-missing-notice-' + si);
    if (notice) notice.classList.add('d-none');

    document.getElementById('picker-step-stroke-' + si).classList.add('d-none');
    document.getElementById('picker-step-dist-' + si).classList.add('d-none');
    document.getElementById('picker-step-gender-' + si).classList.remove('d-none');
    updateCrumb(si);
}

// ── Custom-distance gender picker ─────────────────────────────────────────────
function showCustomDistGenders(si) {
    const distInput = document.getElementById('picker-custom-dist-input-' + si);
    const dist = parseInt(distInput ? distInput.value : '');
    if (!dist || dist < 1) {
        if (distInput) distInput.focus();
        return;
    }
    const isRelay = document.querySelector('input[name="picker-custom-type-' + si + '"]:checked')?.value === '1';
    const ps = pickerState[si];
    const genderWrap      = document.getElementById('picker-custom-genders-' + si);
    const genderContainer = document.getElementById('picker-custom-gender-btns-' + si);
    if (!genderWrap || !genderContainer) return;

    genderContainer.innerHTML = '';
    const selectedGenderIds = new Set();

    genders.forEach(function (g) {
        const inCatalog = catalog.find(function (e) {
            return e.strokeId === ps.strokeId && e.distance === dist &&
                   e.isRelay === isRelay && e.genderId === g.id;
        });
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-outline-primary gender-toggle-btn';
        btn.dataset.genderId = g.id;
        btn.innerHTML = escHtml(g.name) + (!inCatalog
            ? ' <span class="badge text-bg-warning ms-1" title="' + <?= json_encode(h(__('Will be created'))) ?> + '">+</span>'
            : '');
        btn.addEventListener('click', function () {
            if (selectedGenderIds.has(g.id)) {
                selectedGenderIds.delete(g.id);
                btn.classList.replace('btn-primary', 'btn-outline-primary');
            } else {
                selectedGenderIds.add(g.id);
                btn.classList.replace('btn-outline-primary', 'btn-primary');
            }
            createAddBtn.disabled = selectedGenderIds.size === 0;
        });
        genderContainer.appendChild(btn);
    });

    const createAddBtn = document.createElement('button');
    createAddBtn.type = 'button';
    createAddBtn.className = 'btn btn-success btn-sm ms-2';
    createAddBtn.disabled = true;
    createAddBtn.innerHTML = '<i class="bi bi-plus-lg me-1"></i>' + <?= json_encode(h(__('Create event and add'))) ?>;
    createAddBtn.addEventListener('click', function () {
        if (selectedGenderIds.size === 0) return;
        const toCreate = [];
        selectedGenderIds.forEach(function (gid) {
            const existing = catalog.find(function (e) {
                return e.strokeId === ps.strokeId && e.distance === dist &&
                       e.isRelay === isRelay && e.genderId === gid;
            });
            if (existing) {
                addEventToSession(si, existing.id, existing.label, existing.isRelay, 0, false);
            } else {
                toCreate.push(gid);
            }
        });
        if (toCreate.length > 0) {
            quickCreateAndAdd(si, ps.strokeId, dist, isRelay, toCreate, function () {
                resetCustomDist(si);
                showStrokeStep(si);
            });
        } else {
            resetCustomDist(si);
            showStrokeStep(si);
        }
    });
    genderContainer.appendChild(createAddBtn);
    genderWrap.classList.remove('d-none');
}

function resetCustomDist(si) {
    const input = document.getElementById('picker-custom-dist-input-' + si);
    if (input) input.value = '';
    const indRadio = document.querySelector('input[name="picker-custom-type-' + si + '"][value="0"]');
    if (indRadio) indRadio.checked = true;
    const genderWrap = document.getElementById('picker-custom-genders-' + si);
    if (genderWrap) genderWrap.classList.add('d-none');
}

// Silent AJAX create (no modal) — used when Add is clicked for a gender not in catalog
function quickCreateAndAdd(si, strokeId, distance, isRelay, genderIds, onDone) {
    const body = new FormData();
    body.append('stroke_id',    strokeId);
    body.append('distance',     distance);
    body.append('is_relay',     isRelay ? '1' : '0');
    if (isRelay) { body.append('relay_size_id', '1'); } // of four, as the choice says
    body.append('event_type_id', isOpenWater ? '2' : '1');
    genderIds.forEach(function (gid) { body.append('gender_ids[]', gid); });
    fetch(quickCreateUrl, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrfToken },
        body: body,
    })
    .then(function (r) { return r.json(); })
    .then(function (data) {
        if (data.error) { alert(data.error); }
        (data.events || []).forEach(function (e) {
            if (!catalog.find(function (c) { return c.id === e.id; })) catalog.push(e);
            addEventToSession(si, e.id, e.label, e.isRelay, 0, false);
        });
        if (onDone) onDone();
    })
    .catch(function () { console.error('Event quick-create failed'); if (onDone) onDone(); });
}

function updateCrumb(si) {
    const ps   = pickerState[si] || {};
    const crumb = document.getElementById('picker-crumb-' + si);
    if (!crumb) return;
    crumb.innerHTML = '';
    if (!ps.strokeName) { crumb.classList.add('d-none'); return; }
    crumb.classList.remove('d-none');

    function chip(label, resetFn) {
        const span = document.createElement('span');
        span.className = 'badge bg-primary d-flex align-items-center gap-1';
        span.innerHTML = escHtml(label) +
            '<button type="button" class="btn-close btn-close-white" style="font-size:.6rem" aria-label="reset"></button>';
        span.querySelector('.btn-close').addEventListener('click', resetFn);
        return span;
    }

    if (ps.strokeName) crumb.appendChild(chip(ps.strokeName, () => showStrokeStep(si)));
    if (ps.distance !== undefined) {
        crumb.appendChild(chip(ps.distance + 'm' + (ps.isRelay ? ' (Relay)' : ''), () => showDistStep(si)));
    }
}

// ── Open Water picker ─────────────────────────────────────────────────────────
function initOWPicker(si) {
    renderOWExistingButtons(si);

    const addBtn = document.querySelector('.ow-add-custom-btn[data-session="' + si + '"]');
    if (addBtn) {
        addBtn.addEventListener('click', function () { showOWCustomGenders(si); });
    }
}

// Render the "existing OW events" buttons for one session from the live catalog.
function renderOWExistingButtons(si) {
    const container = document.getElementById('ow-existing-' + si);
    if (!container) return;
    container.innerHTML = '';
    const owEvents = catalog.filter(e => e.eventTypeId === 2 && !e.isRelay);
    if (owEvents.length === 0) {
        container.innerHTML = '<span class="text-muted small fst-italic">' + <?= json_encode(h(__('No open water events defined yet — use the custom distance form below.'))) ?> + '</span>';
        return;
    }
    owEvents.forEach(function (e) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-outline-info btn-sm';
        btn.textContent = e.label;
        btn.addEventListener('click', function () {
            addEventToSession(si, e.id, e.label, false, 0, false);
        });
        container.appendChild(btn);
    });
}

// Show gender checkboxes below the custom-distance form for one session.
function showOWCustomGenders(si) {
    const distInput  = document.getElementById('ow-custom-dist-' + si);
    const unitSelect = document.getElementById('ow-custom-unit-' + si);
    const distVal    = parseFloat(distInput ? distInput.value : '');
    if (!distVal || distVal <= 0) {
        if (distInput) distInput.focus();
        return;
    }
    const unit         = unitSelect ? unitSelect.value : 'm';
    const distInMetres = owConvertToMetres(distVal, unit);

    const genderWrap      = document.getElementById('ow-custom-genders-' + si);
    const genderContainer = document.getElementById('ow-custom-gender-btns-' + si);
    if (!genderWrap || !genderContainer) return;

    genderContainer.innerHTML = '';
    const selectedGenderIds = new Set();

    genders.forEach(function (g) {
        const inCatalog = catalog.find(function (e) {
            return e.eventTypeId === 2 && Math.abs(e.distance - distInMetres) < 0.01 && e.genderId === g.id;
        });
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-outline-primary gender-toggle-btn';
        btn.dataset.genderId = g.id;
        btn.innerHTML = escHtml(g.name) + (!inCatalog
            ? ' <span class="badge text-bg-warning ms-1" title="' + <?= json_encode(h(__('Will be created'))) ?> + '">+</span>'
            : '');
        btn.addEventListener('click', function () {
            if (selectedGenderIds.has(g.id)) {
                selectedGenderIds.delete(g.id);
                btn.classList.replace('btn-primary', 'btn-outline-primary');
            } else {
                selectedGenderIds.add(g.id);
                btn.classList.replace('btn-outline-primary', 'btn-primary');
            }
            createAddBtn.disabled = selectedGenderIds.size === 0;
        });
        genderContainer.appendChild(btn);
    });

    const createAddBtn = document.createElement('button');
    createAddBtn.type = 'button';
    createAddBtn.className = 'btn btn-success btn-sm ms-2';
    createAddBtn.disabled = true;
    createAddBtn.innerHTML = '<i class="bi bi-plus-lg me-1"></i>' + <?= json_encode(h(__('Create event and add'))) ?>;
    createAddBtn.addEventListener('click', function () {
        if (selectedGenderIds.size === 0) return;
        const toCreate = [];
        selectedGenderIds.forEach(function (gid) {
            const existing = catalog.find(function (e) {
                return e.eventTypeId === 2 && Math.abs(e.distance - distInMetres) < 0.01 && e.genderId === gid;
            });
            if (existing) {
                addEventToSession(si, existing.id, existing.label, false, 0, false);
            } else {
                toCreate.push(gid);
            }
        });
        if (toCreate.length > 0) {
            quickCreateOWAndAdd(si, distVal, unit, distInMetres, toCreate, function () {
                resetOWCustomDist(si);
            });
        } else {
            resetOWCustomDist(si);
        }
    });
    genderContainer.appendChild(createAddBtn);
    genderWrap.classList.remove('d-none');
}

function owConvertToMetres(dist, unit) {
    switch (unit) {
        case 'km':    return dist * 1000;
        case 'miles': return Math.round(dist * 1609.344 * 100) / 100;
        case 'yards': return Math.round(dist * 0.9144 * 100) / 100;
        default:      return dist; // 'm'
    }
}

function resetOWCustomDist(si) {
    const distInput = document.getElementById('ow-custom-dist-' + si);
    if (distInput) distInput.value = '';
    const genderWrap = document.getElementById('ow-custom-genders-' + si);
    if (genderWrap) genderWrap.classList.add('d-none');
}

// AJAX create OW events (always freestyle, event_type_id=2) then add to session.
function quickCreateOWAndAdd(si, distOriginal, unit, distInMetres, genderIds, onDone) {
    if (!freestyleStrokeId) {
        console.error('Freestyle stroke ID not found — cannot create OW event.');
        if (onDone) onDone();
        return;
    }
    const body = new FormData();
    body.append('stroke_id',                freestyleStrokeId);
    body.append('distance',                 distInMetres);
    body.append('is_relay',                 '0');
    body.append('event_type_id',            '2');
    body.append('custom_distance_original', distOriginal);
    body.append('custom_distance_unit',     unit);
    genderIds.forEach(function (gid) { body.append('gender_ids[]', gid); });

    fetch(quickCreateUrl, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrfToken },
        body: body,
    })
    .then(r => r.json())
    .then(function (data) {
        if (data.error) { alert(data.error); }
        const sessionIds = <?= json_encode(array_keys($validSessions)) ?>;
        (data.events || []).forEach(function (e) {
            if (!catalog.find(c => c.id === e.id)) catalog.push(e);
            addEventToSession(si, e.id, e.label, false, 0, false);
            // Refresh existing-OW buttons for every session tab
            sessionIds.forEach(function (sj) { renderOWExistingButtons(sj); });
        });
        if (onDone) onDone();
    })
    .catch(function () {
        console.error('OW event create failed');
        if (onDone) onDone();
    });
}

// ── Quick-create modal ────────────────────────────────────────────────────────
function openQuickCreate(si) {
    document.getElementById('qc-session-target').value = si;
    document.getElementById('qc-event-type').value = isOpenWater ? '2' : '1';
    document.getElementById('qc-distance').value = '';
    document.getElementById('qc-stroke-id').value = '';
    document.getElementById('qc-error').classList.add('d-none');

    // Stroke buttons
    const sbContainer = document.getElementById('qc-stroke-btns');
    sbContainer.innerHTML = '';
    strokes.forEach(function (s) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-outline-primary btn-sm';
        btn.textContent = s.name;
        btn.dataset.strokeId = s.id;
        btn.addEventListener('click', function () {
            sbContainer.querySelectorAll('.btn').forEach(b => b.classList.replace('btn-primary', 'btn-outline-primary'));
            btn.classList.replace('btn-outline-primary', 'btn-primary');
            document.getElementById('qc-stroke-id').value = s.id;
        });
        sbContainer.appendChild(btn);
    });

    // Gender buttons
    const gbContainer = document.getElementById('qc-gender-btns');
    gbContainer.innerHTML = '';
    const selectedQcGenders = new Set(genders.map(g => g.id));
    genders.forEach(function (g) {
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'btn btn-sm btn-secondary';
        btn.textContent = g.name;
        btn.dataset.genderId = g.id;
        btn.addEventListener('click', function () {
            if (selectedQcGenders.has(g.id)) {
                selectedQcGenders.delete(g.id);
                btn.classList.replace('btn-secondary', 'btn-outline-secondary');
            } else {
                selectedQcGenders.add(g.id);
                btn.classList.replace('btn-outline-secondary', 'btn-secondary');
            }
        });
        gbContainer.appendChild(btn);
    });

    // Relay radio toggle
    document.querySelectorAll('input[name="qc-type"]').forEach(r => {
        r.addEventListener('change', function () {
            document.getElementById('qc-relay-size-row').style.display = this.value === '1' ? '' : 'none';
        });
    });
    document.getElementById('qc-type-ind').checked = true;
    document.getElementById('qc-relay-size-row').style.display = 'none';

    const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('quickCreateModal'));
    modal.show();

    // Submit handler (re-attach to avoid duplicate listeners)
    const submitBtn = document.getElementById('qc-submit');
    const newSubmit = submitBtn.cloneNode(true);
    submitBtn.parentNode.replaceChild(newSubmit, submitBtn);
    newSubmit.addEventListener('click', function () {
        doQuickCreate(si, selectedQcGenders);
    });
}

function doQuickCreate(si, selectedQcGenders) {
    const strokeId    = document.getElementById('qc-stroke-id').value;
    const distance    = document.getElementById('qc-distance').value;
    const isRelay     = document.querySelector('input[name="qc-type"]:checked').value;
    const relaySizeId = document.querySelector('input[name="qc-relay-size"]:checked')?.value || '1';
    const eventTypeId = document.getElementById('qc-event-type').value;
    const errorEl     = document.getElementById('qc-error');
    const spinner     = document.getElementById('qc-spinner');

    if (!strokeId || !distance || selectedQcGenders.size === 0) {
        errorEl.textContent = <?= json_encode(__('Please select a stroke, distance, and at least one gender.')) ?>;
        errorEl.classList.remove('d-none');
        return;
    }

    errorEl.classList.add('d-none');
    spinner.classList.remove('d-none');

    const body = new FormData();
    body.append('stroke_id',    strokeId);
    body.append('distance',     distance);
    body.append('is_relay',     isRelay);
    body.append('relay_size_id', relaySizeId);
    body.append('event_type_id', eventTypeId);
    selectedQcGenders.forEach(gid => body.append('gender_ids[]', gid));

    fetch(quickCreateUrl, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrfToken },
        body: body,
    })
    .then(r => r.json())
    .then(function (data) {
        spinner.classList.add('d-none');
        if (data.error) {
            errorEl.textContent = data.error;
            errorEl.classList.remove('d-none');
            return;
        }
        // Add returned events to catalog and to the session list
        (data.events || []).forEach(function (e) {
            if (!catalog.find(c => c.id === e.id)) {
                catalog.push(e);
            }
            addEventToSession(si, e.id, e.label, e.isRelay, 0, false);
        });
        bootstrap.Modal.getInstance(document.getElementById('quickCreateModal')).hide();
    })
    .catch(function () {
        spinner.classList.add('d-none');
        errorEl.textContent = <?= json_encode(__('Server error. Please try again.')) ?>;
        errorEl.classList.remove('d-none');
    });
}

// ── Combo support ─────────────────────────────────────────────────────────────
function refreshComboEventList(si) {
    // Rebuild event rows in each combo for this session, in DOM order (= sort order)
    document.querySelectorAll('.combo-row[data-session="' + si + '"]').forEach(function (comboEl) {
        const ci = comboEl.dataset.comboIdx;
        const container = comboEl.querySelector('.combo-events');
        if (!container) return;
        const currentChecked = new Set(
            [...container.querySelectorAll('input:checked')].map(i => i.value)
        );
        container.innerHTML = '';
        const listEl = document.getElementById('event-list-' + si);
        if (!listEl) return;
        listEl.querySelectorAll('.event-row').forEach(function (row) {
            const eid      = row.dataset.eventId;
            const isRelay  = row.dataset.relay === '1';
            const label    = row.querySelector('.flex-grow-1')?.textContent?.trim() || ('Event #' + eid);
            const typeBadge = isRelay
                ? '<span class="badge text-bg-warning flex-shrink-0">' + <?= json_encode(h(__('Relay'))) ?> + '</span>'
                : '<span class="badge text-bg-info flex-shrink-0">' + <?= json_encode(h(__('Ind.'))) ?> + '</span>';
            const div = document.createElement('div');
            div.className = 'd-flex align-items-center gap-2 p-1 border rounded bg-white combo-event-row';
            div.innerHTML =
                '<input class="form-check-input combo-event-check flex-shrink-0" type="checkbox"' +
                '       name="combos[' + ci + '][swim_event_ids][]" value="' + eid + '"' +
                '       id="combo-' + ci + '-ev-' + eid + '" data-session="' + si + '"' +
                (currentChecked.has(String(eid)) ? ' checked' : '') + '>' +
                typeBadge +
                '<label class="form-check-label small flex-grow-1 mb-0" for="combo-' + ci + '-ev-' + eid + '">' +
                escHtml(label) + '</label>';
            container.appendChild(div);
        });
    });
}

// ── Combo add/remove ──────────────────────────────────────────────────────────
document.addEventListener('click', function (e) {
    if (e.target.closest('.add-combo-btn')) {
        const si = e.target.closest('.add-combo-btn').dataset.session;
        const ci = comboCounter++;
        const eventList = document.getElementById('event-list-' + si);
        const totalEvents = eventList ? eventList.querySelectorAll('.event-row').length : 0;
        if (totalEvents === 0) {
            alert(<?= json_encode(__('Please add at least one event to this session before creating a combo.')) ?>);
            return;
        }
        let nameFields = '<div class="row g-2 mb-2">';
        configuredLocales.forEach(function (loc) {
            nameFields += '<div class="col-sm-6">' +
                '<label class="form-label small mb-1">Name (' + loc.toUpperCase() + ')</label>' +
                '<input type="text" class="form-control form-control-sm"' +
                '       name="combos[' + ci + '][_translations][' + loc + '][name]"' +
                '       placeholder="' + <?= json_encode(h(__('e.g. Pentathlon'))) ?> + '" maxlength="100"></div>';
        });
        nameFields += '</div>';
        const card = document.createElement('div');
        card.className = 'card border-secondary combo-row';
        card.dataset.session  = si;
        card.dataset.comboIdx = ci;
        card.innerHTML =
            '<div class="card-body p-3">' +
            '<div class="d-flex justify-content-between align-items-start mb-2">' +
            '<strong class="small">' + <?= json_encode(h(__('Combo'))) ?> + '</strong>' +
            '<button type="button" class="btn btn-sm btn-outline-danger remove-combo-btn"><i class="bi bi-x-lg"></i></button>' +
            '</div>' +
            '<input type="hidden" name="combos[' + ci + '][session_index]" value="' + si + '">' +
            nameFields +
            '<div class="d-flex gap-3 mb-2">' +
            '<div style="max-width:150px"><label class="form-label small mb-1">' + <?= json_encode(h(__('Fee (optional)'))) ?> + '</label>' +
            '<div class="input-group input-group-sm"><span class="input-group-text">$</span>' +
            '<input type="number" step="0.01" min="0" class="form-control" name="combos[' + ci + '][fee]" placeholder="0.00"></div></div>' +
            '<div style="max-width:130px"><label class="form-label small mb-1">' + <?= json_encode(h(__('Event # (optional)'))) ?> + '</label>' +
            '<input type="number" min="1" max="999" class="form-control form-control-sm" name="combos[' + ci + '][event_number]" placeholder="e.g. 5"></div>' +
            '</div>' +
            '<div class="small fw-semibold mb-1">' + <?= json_encode(h(__('Events in this combo'))) ?> + '</div>' +
            '<div class="vstack gap-1 combo-events"></div>' +
            '</div>';
        document.getElementById('combos-session-' + si).appendChild(card);
        refreshComboEventList(si);
    }
    if (e.target.closest('.add-pause-btn')) {
        const si  = e.target.closest('.add-pause-btn').dataset.session;
        const key = si + '_p' + pauseCounter++;
        const listEl = document.getElementById('event-list-' + si);
        if (!listEl) return;
        const row = buildPauseRow(si, key, 5, 0);
        listEl.appendChild(row);
        attachPauseRowListeners(row, si);
        renumberList(si);
        updateCounts(si);
    }
    if (e.target.closest('.remove-combo-btn')) {
        e.target.closest('.combo-row').remove();
    }
});

// ── Bootstrap drag-over style ─────────────────────────────────────────────────
document.addEventListener('dragover', function (e) {
    const row = e.target.closest('.event-row, .pause-row');
    if (row && dragSrc && dragSrc !== row) {
        document.querySelectorAll('.event-row.drag-over, .pause-row.drag-over').forEach(r => r.classList.remove('drag-over'));
        row.classList.add('drag-over');
    }
});

// ── Page init ─────────────────────────────────────────────────────────────────
document.addEventListener('DOMContentLoaded', function () {
    const sessionIds = <?= json_encode(array_keys($validSessions)) ?>;

    sessionIds.forEach(function (si) {
        if (isOpenWater) {
            initOWPicker(si);
        } else {
            initPicker(si);
            showStrokeStep(si);
        }

        // Populate from saved wizard data — merge events + pauses, sort by sortOrder
        const savedEvs = (savedEvents[si] || []).map(function (ev) {
            return { type: 'event', sortOrder: ev.sortOrder || 0, data: ev };
        });
        const savedPsForSi = (savedPauses[si] || []).map(function (p) {
            return { type: 'pause', sortOrder: p.sortOrder || 0, data: p };
        });
        const merged = savedEvs.concat(savedPsForSi);
        merged.sort(function (a, b) { return a.sortOrder - b.sortOrder; });

        const listEl = document.getElementById('event-list-' + si);
        merged.forEach(function (item) {
            if (!listEl) return;
            if (item.type === 'event') {
                const ev = item.data;
                if (listEl.querySelector('[data-event-id="' + ev.eventId + '"]')) return;
                const row = buildEventRow(si, ev.eventId, ev.label, ev.isRelay, ev.eventNum, ev.isOpen, ev.sortOrder);
                listEl.appendChild(row);
                attachRowListeners(row, si);
            } else {
                const p = item.data;
                const row = buildPauseRow(si, p.key, p.durationMinutes, p.sortOrder);
                listEl.appendChild(row);
                attachPauseRowListeners(row, si);
            }
        });

        // Assign sequential sort_order values based on current visual order so the
        // form always submits valid (non-zero) positions even on first load.
        renumberList(si);
        updateCounts(si);
    });
});

}());
</script>
<style>
.event-row.drag-over, .pause-row.drag-over { border-color: var(--bs-primary) !important; background: var(--bs-primary-bg-subtle) !important; }
.sortable-list { min-height: 2rem; }
.combo-event-row { cursor: pointer; }
.combo-event-row:hover { background: var(--bs-light) !important; }
</style>
<?= $this->element('rich-text-editor') ?>
