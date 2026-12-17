<?php
/**
 * Step 4: Registration Rules — define constraints on event registrations.
 *
 * Manages meet_rule_groups and meet_rule_items.
 * Rule types:
 *   max_events  — swimmer may enter at most N events [from a set]
 *   max_combos  — swimmer may enter at most N relay combinations
 *   min_events  — swimmer must enter at least N events [from a set]
 *   exclusive   — events in the set are mutually exclusive (pick one)
 *
 * Scope: 'meet' = applies to whole meet, 'session' = applies within a session
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \Cake\ORM\ResultSet $swimEvents
 * @var int $step
 * @var string $wizardBase
 */
$d        = $wizardData['step4'] ?? [];
$sessions = $wizardData['step2']['sessions'] ?? [];
$s3       = $wizardData['step3'] ?? [];

// Build numbered session labels: "1-Prelims", "2-Finals"
// Prefer the user's current locale; fall back to the first available translation.
$currentLocale = \Cake\I18n\I18n::getLocale();
$sessionLabels = [];
$sessionNum    = 1;
foreach ($sessions as $idx => $s) {
    $name = $s['_translations'][$currentLocale]['name'] ?? null;
    if (empty($name)) {
        foreach ($s['_translations'] ?? [] as $t) {
            if (!empty($t['name'])) { $name = $t['name']; break; }
        }
    }
    $sessionLabels[$idx] = $sessionNum . '-' . ($name ?: __('Session {0}', $sessionNum));
    $sessionNum++;
}

// Build event catalog indexed by swim_event id
$catalogById = [];
foreach ($swimEvents as $se) {
    $def        = $se->swim_event_definition;
    $strokeName = $def->swim_stroke->name ?? '';
    $genderName = $se->swim_gender->name ?? '';
    $dist       = (int)$def->distance;
    $relay      = !empty($def->is_relay);
    $label      = $dist . 'm ' . $strokeName . ($relay ? ' (' . __('Relay') . ')' : '') . ' — ' . $genderName;
    $catalogById[(int)$se->id] = ['id' => (int)$se->id, 'label' => $label];
}

// Group step3 assignments by session_index → array of {id, label} objects
$sessionEventsMap = [];
foreach ($s3['assignments'] ?? [] as $a) {
    $si  = $a['session_index'] ?? null;
    $sei = (int)($a['swim_event_id'] ?? 0);
    if ($si !== null && $sei && isset($catalogById[$sei])) {
        $sessionEventsMap[$si][] = $catalogById[$sei];
    }
}

$savedRules = array_values($d['rules'] ?? []);
$rulesLocked = !empty($wizardData['_locks']['sessions']);
?>

<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post']) ?>

<?php if ($rulesLocked): ?>
<div class="alert alert-warning d-flex gap-2 align-items-start py-2 mb-3">
    <i class="bi bi-lock-fill mt-1 flex-shrink-0"></i>
    <div>
        <strong><?= __('Registration rules are locked') ?></strong><br>
        <span class="small"><?= ($wizardData['_locks']['sessionsReason'] ?? null) === 'events_file'
            ? __('This meet’s events came from the host’s meet events file, in age groups these screens cannot show. Rules are saved with the sessions, so they cannot be changed here either until that is supported. Changes to this step will not be saved.')
            : __('Swimmer registrations exist for this meet. Registration rules cannot be changed. Changes to this step will not be saved.') ?></span>
    </div>
</div>
<?php endif; ?>

<p class="text-muted small">
    <?= __('Define registration constraints for swimmers. These rules are enforced when swimmers register for events. If no rules are added, there are no restrictions.') ?>
</p>

<!-- Saved rules list -->
<div id="rules-list" class="mb-3"></div>
<div id="no-rules-msg" class="text-muted small fst-italic mb-3 <?= empty($savedRules) ? '' : 'd-none' ?>">
    <?= __('No rules defined yet. You can skip this step if no restrictions are needed.') ?>
</div>

<!-- Hidden inputs for all rules (populated by JS) -->
<div id="rules-inputs"></div>

<!-- Rule builder card -->
<div class="card border-primary">
    <div class="card-header text-primary fw-semibold small">
        <i class="bi bi-plus-circle me-1"></i><?= __('Add a Rule') ?>
    </div>
    <div class="card-body">

        <!-- Rule type -->
        <div class="mb-3">
            <label class="form-label small fw-semibold"><?= __('Rule Type') ?></label>
            <div class="d-flex flex-wrap gap-2" id="rule-type-btns">
                <button type="button" class="btn btn-outline-secondary btn-sm rule-type-btn" data-type="max_events">
                    <?= __('Max Events') ?>
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm rule-type-btn" data-type="max_combos">
                    <?= __('Max Combos') ?>
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm rule-type-btn" data-type="min_events">
                    <?= __('Min Events') ?>
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm rule-type-btn" data-type="exclusive">
                    <?= __('Exclusive (pick one)') ?>
                </button>
            </div>
            <div class="text-muted mt-1 small d-none" id="rule-type-hint"></div>
        </div>

        <!-- Scope -->
        <div class="mb-3">
            <label class="form-label small fw-semibold"><?= __('Scope') ?></label>
            <div class="d-flex gap-3">
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="builder_scope" id="scope-meet" value="meet" checked>
                    <label class="form-check-label small" for="scope-meet"><?= __('Entire Meet') ?></label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="builder_scope" id="scope-session" value="session">
                    <label class="form-check-label small" for="scope-session"><?= __('Per Session') ?></label>
                </div>
            </div>
            <div id="session-select-row" class="mt-2 d-none">
                <label class="form-label small" for="builder-session-idx"><?= __('Apply to') ?></label>
                <select class="form-select form-select-sm" id="builder-session-idx" style="max-width:300px">
                    <?php foreach ($sessionLabels as $idx => $lbl): ?>
                    <option value="<?= (int)$idx ?>"><?= h($lbl) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <!-- Count (for max/min rules) -->
        <div class="mb-3 d-none" id="count-row">
            <label class="form-label small fw-semibold" id="count-label" for="builder-count"><?= __('Count') ?></label>
            <input type="number" class="form-control form-control-sm" id="builder-count"
                   min="1" max="999" value="5" style="max-width:100px">
        </div>

        <!-- Event category (for max_events, min_events only) -->
        <div class="mb-3 d-none" id="category-row">
            <label class="form-label small fw-semibold"><?= __('Applies To') ?></label>
            <div class="d-flex flex-wrap gap-3">
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="builder_category" id="cat-all" value="all" checked>
                    <label class="form-check-label small" for="cat-all"><?= __('All events') ?></label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="builder_category" id="cat-individual" value="individual">
                    <label class="form-check-label small" for="cat-individual">
                        <span class="badge text-bg-info me-1"><?= __('Individual') ?></span><?= __('Individual events only') ?>
                    </label>
                </div>
                <div class="form-check">
                    <input class="form-check-input" type="radio" name="builder_category" id="cat-relay" value="relay">
                    <label class="form-check-label small" for="cat-relay">
                        <span class="badge text-bg-warning me-1"><?= __('Relay') ?></span><?= __('Relay events only') ?>
                    </label>
                </div>
            </div>
        </div>

        <!-- Event picker (for max_events, min_events, exclusive) -->
        <div class="mb-3 d-none" id="event-picker-row">
            <label class="form-label small fw-semibold">
                <?= __('Events') ?>
                <span class="text-muted fw-normal small"><?= __('(leave all unchecked to apply to all events in scope)') ?></span>
            </label>
            <div id="event-picker-list" class="border rounded p-2"
                 style="max-height:200px;overflow-y:auto;font-size:.85rem"></div>
        </div>

        <!-- Description -->
        <div class="mb-3">
            <label class="form-label small fw-semibold" for="builder-desc">
                <?= __('Description') ?>
                <span class="text-muted fw-normal"><?= __('(optional — auto-generated if left blank)') ?></span>
            </label>
            <input type="text" class="form-control form-control-sm" id="builder-desc"
                   maxlength="255" placeholder="<?= h(__('e.g. Max 5 events per meet')) ?>">
        </div>

        <button type="button" class="btn btn-primary btn-sm" id="add-rule-btn"<?= $rulesLocked ? ' disabled' : '' ?>>
            <i class="bi bi-plus-circle me-1"></i><?= __('Add Rule') ?>
        </button>
        <button type="button" class="btn btn-outline-secondary btn-sm ms-1" id="reset-builder-btn"<?= $rulesLocked ? ' disabled' : '' ?>>
            <?= __('Reset') ?>
        </button>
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

<?php $this->start('script'); ?>
<script>
(function () {
    // ── Static data from PHP ──────────────────────────────────────────────────
    const SESSION_LABELS = <?= json_encode($sessionLabels, JSON_UNESCAPED_UNICODE) ?>;
    const SESSION_EVENTS = <?= json_encode($sessionEventsMap, JSON_UNESCAPED_UNICODE) ?>;
    const ALL_EVENTS     = <?= json_encode(array_values($catalogById), JSON_UNESCAPED_UNICODE) ?>;

    const RULE_HINTS = {
        max_events: <?= json_encode(__('Swimmer may enter at most N events (from the selected set, or all events if none selected).')) ?>,
        max_combos: <?= json_encode(__('Swimmer may enter at most N relay combos.')) ?>,
        min_events: <?= json_encode(__('Swimmer must enter at least N events (from the selected set, or all events if none selected).')) ?>,
        exclusive:  <?= json_encode(__('Swimmer may only enter one of the selected events (mutually exclusive).')) ?>,
    };

    const RULE_TYPE_LABELS = {
        max_events: <?= json_encode(__('Max Events')) ?>,
        max_combos: <?= json_encode(__('Max Combos')) ?>,
        min_events: <?= json_encode(__('Min Events')) ?>,
        exclusive:  <?= json_encode(__('Exclusive')) ?>,
    };

    const CATEGORY_LABELS = {
        all:        <?= json_encode(__('All events')) ?>,
        individual: <?= json_encode(__('Individual only')) ?>,
        relay:      <?= json_encode(__('Relay only')) ?>,
    };

    // ── State ─────────────────────────────────────────────────────────────────
    let rules = <?= json_encode($savedRules, JSON_UNESCAPED_UNICODE) ?>;
    let selectedType     = null;
    let selectedCategory = 'all';

    // ── DOM refs ──────────────────────────────────────────────────────────────
    const typebtns    = document.querySelectorAll('.rule-type-btn');
    const typeHint    = document.getElementById('rule-type-hint');
    const scopeMeet   = document.getElementById('scope-meet');
    const scopeSess   = document.getElementById('scope-session');
    const sessionRow  = document.getElementById('session-select-row');
    const sessionSel  = document.getElementById('builder-session-idx');
    const countRow    = document.getElementById('count-row');
    const countLbl    = document.getElementById('count-label');
    const countInput  = document.getElementById('builder-count');
    const categoryRow = document.getElementById('category-row');
    const catRadios   = document.querySelectorAll('input[name="builder_category"]');
    const eventRow    = document.getElementById('event-picker-row');
    const eventList   = document.getElementById('event-picker-list');
    const descInput   = document.getElementById('builder-desc');
    const addBtn      = document.getElementById('add-rule-btn');
    const resetBtn    = document.getElementById('reset-builder-btn');
    const rulesList   = document.getElementById('rules-list');
    const noRulesMsg  = document.getElementById('no-rules-msg');
    const inputsCont  = document.getElementById('rules-inputs');

    // ── Rule type selection ───────────────────────────────────────────────────
    typebtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            typebtns.forEach(function (b) {
                b.classList.remove('btn-primary');
                b.classList.add('btn-outline-secondary');
            });
            btn.classList.remove('btn-outline-secondary');
            btn.classList.add('btn-primary');
            selectedType = btn.dataset.type;
            onTypeChanged();
        });
    });

    function onTypeChanged() {
        // Hint
        typeHint.textContent = RULE_HINTS[selectedType] || '';
        typeHint.classList.toggle('d-none', !selectedType);

        // Count row
        if (selectedType === 'max_events' || selectedType === 'max_combos') {
            countRow.classList.remove('d-none');
            countLbl.textContent = <?= json_encode(__('Maximum')) ?>;
        } else if (selectedType === 'min_events') {
            countRow.classList.remove('d-none');
            countLbl.textContent = <?= json_encode(__('Minimum')) ?>;
        } else {
            countRow.classList.add('d-none');
        }

        // Category row (individual/relay distinction — only for max/min events)
        if (selectedType === 'max_events' || selectedType === 'min_events') {
            categoryRow.classList.remove('d-none');
        } else {
            categoryRow.classList.add('d-none');
            // Reset to all when switching away
            document.getElementById('cat-all').checked = true;
            selectedCategory = 'all';
        }

        // Event picker (not needed for max_combos — applies to all combos)
        if (selectedType === 'max_events' || selectedType === 'min_events' || selectedType === 'exclusive') {
            eventRow.classList.remove('d-none');
            populateEventList();
        } else {
            eventRow.classList.add('d-none');
        }

        autoDescription();
    }

    // ── Scope toggles ─────────────────────────────────────────────────────────
    [scopeMeet, scopeSess].forEach(function (r) {
        r.addEventListener('change', function () {
            sessionRow.classList.toggle('d-none', scopeMeet.checked);
            populateEventList();
            autoDescription();
        });
    });

    sessionSel.addEventListener('change', function () {
        populateEventList();
        autoDescription();
    });

    catRadios.forEach(function (r) {
        r.addEventListener('change', function () {
            selectedCategory = this.value;
            autoDescription();
        });
    });

    // ── Populate event picker ─────────────────────────────────────────────────
    function populateEventList() {
        eventList.innerHTML = '';
        if (selectedType === 'max_combos') return;
        const events = scopeSess.checked
            ? (SESSION_EVENTS[parseInt(sessionSel.value)] || [])
            : ALL_EVENTS;
        if (!events.length) {
            eventList.innerHTML = '<span class="text-muted small">' + <?= json_encode(h(__('No events found for this scope. Assign events in Step 3 first.'))) ?> + '</span>';
            return;
        }
        events.forEach(function (e) {
            const uid = 'evchk-' + e.id;
            const div = document.createElement('div');
            div.className = 'form-check';
            div.innerHTML = '<input class="form-check-input event-chk" type="checkbox" value="' + e.id + '" id="' + uid + '">'
                          + '<label class="form-check-label" for="' + uid + '">' + e.label + '</label>';
            eventList.appendChild(div);
        });
    }

    // ── Auto-description ──────────────────────────────────────────────────────
    function autoDescription() {
        if (descInput.dataset.manual) return;
        if (!selectedType) { descInput.value = ''; return; }
        const count      = parseInt(countInput.value) || 1;
        const scopeLabel = scopeSess.checked
            ? (SESSION_LABELS[parseInt(sessionSel.value)] || '?')
            : <?= json_encode(__('the meet')) ?>;
        const catLabel   = (selectedCategory && selectedCategory !== 'all')
            ? ' (' + CATEGORY_LABELS[selectedCategory] + ')'
            : '';
        let desc = '';
        if (selectedType === 'max_events') desc = 'Max ' + count + catLabel + ' event(s) in ' + scopeLabel;
        if (selectedType === 'max_combos') desc = 'Max ' + count + ' combo(s) in ' + scopeLabel;
        if (selectedType === 'min_events') desc = 'Min ' + count + catLabel + ' event(s) in ' + scopeLabel;
        if (selectedType === 'exclusive')  desc = 'Mutually exclusive events in ' + scopeLabel;
        descInput.value = desc;
    }

    countInput.addEventListener('input', autoDescription);
    descInput.addEventListener('input', function () {
        descInput.dataset.manual = this.value ? '1' : '';
    });

    // ── Add rule ──────────────────────────────────────────────────────────────
    addBtn.addEventListener('click', function () {
        if (!selectedType) {
            alert(<?= json_encode(__('Please select a rule type first.')) ?>);
            return;
        }
        const scope      = scopeMeet.checked ? 'meet' : 'session';
        const sessionIdx = scopeSess.checked ? parseInt(sessionSel.value) : null;
        const count      = parseInt(countInput.value) || 1;
        const category   = (selectedType === 'max_events' || selectedType === 'min_events')
            ? selectedCategory
            : null;

        const logicMap = { max_events: 'OR', max_combos: 'OR', min_events: 'OR', exclusive: 'XOR' };

        const items = [];
        if (selectedType === 'max_combos') {
            items.push({ item_type: 'combo', item_id: null });
        } else {
            document.querySelectorAll('#event-picker-list .event-chk:checked').forEach(function (chk) {
                items.push({ item_type: 'session_event', item_id: parseInt(chk.value) });
            });
        }

        let desc = descInput.value.trim();
        if (!desc) {
            const scopeLbl = scope === 'session'
                ? (SESSION_LABELS[sessionIdx] || ('Session ' + sessionIdx))
                : <?= json_encode(__('the meet')) ?>;
            const catLbl = (category && category !== 'all')
                ? ' (' + CATEGORY_LABELS[category] + ')'
                : '';
            if (selectedType === 'max_events') desc = 'Max ' + count + catLbl + ' event(s) in ' + scopeLbl;
            if (selectedType === 'max_combos') desc = 'Max ' + count + ' combo(s) in ' + scopeLbl;
            if (selectedType === 'min_events') desc = 'Min ' + count + catLbl + ' event(s) in ' + scopeLbl;
            if (selectedType === 'exclusive')  desc = 'Mutually exclusive events in ' + scopeLbl;
        }

        rules.push({
            rule_type:      selectedType,
            scope:          scope,
            session_idx:    sessionIdx,
            logic:          logicMap[selectedType],
            event_category: category,
            max_allowed:    (selectedType === 'max_events' || selectedType === 'max_combos') ? count : null,
            min_required:   selectedType === 'min_events' ? count : null,
            description:    desc,
            items:          items,
        });

        renderRules();
        resetBuilder();
    });

    // ── Reset builder ─────────────────────────────────────────────────────────
    resetBtn.addEventListener('click', resetBuilder);

    function resetBuilder() {
        selectedType     = null;
        selectedCategory = 'all';
        typebtns.forEach(function (b) {
            b.classList.remove('btn-primary');
            b.classList.add('btn-outline-secondary');
        });
        typeHint.textContent = '';
        typeHint.classList.add('d-none');
        scopeMeet.checked = true;
        sessionRow.classList.add('d-none');
        countRow.classList.add('d-none');
        categoryRow.classList.add('d-none');
        document.getElementById('cat-all').checked = true;
        eventRow.classList.add('d-none');
        eventList.innerHTML = '';
        countInput.value = '5';
        descInput.value = '';
        delete descInput.dataset.manual;
    }

    // ── Render saved rules list ───────────────────────────────────────────────
    function renderRules() {
        rulesList.innerHTML = '';
        noRulesMsg.classList.toggle('d-none', rules.length > 0);

        rules.forEach(function (rule, idx) {
            const card = document.createElement('div');
            card.className = 'alert alert-secondary d-flex justify-content-between align-items-start py-2 px-3 mb-2';

            const scopeLabel = rule.scope === 'session'
                ? (SESSION_LABELS[rule.session_idx] || (<?= json_encode(__('Session')) ?> + ' ' + rule.session_idx))
                : <?= json_encode(__('Entire Meet')) ?>;

            const catBadge = (rule.event_category && rule.event_category !== 'all')
                ? ' <span class="badge text-bg-' + (rule.event_category === 'relay' ? 'warning' : 'info') + ' ms-1">'
                  + (CATEGORY_LABELS[rule.event_category] || rule.event_category) + '</span>'
                : '';
            let detail = '<strong>' + (RULE_TYPE_LABELS[rule.rule_type] || rule.rule_type) + '</strong>'
                       + catBadge
                       + ' &mdash; ' + scopeLabel;
            if (rule.max_allowed  !== null) detail += ' &mdash; max: ' + rule.max_allowed;
            if (rule.min_required !== null) detail += ' &mdash; min: ' + rule.min_required;
            if (rule.description)           detail += '<br><small class="text-muted">' + rule.description + '</small>';

            if (rule.items && rule.items.length) {
                const evLabels = rule.items.map(function (it) {
                    if (it.item_type === 'combo') return <?= json_encode(__('(all combos)')) ?>;
                    const e = ALL_EVENTS.find(function (e) { return e.id === it.item_id; });
                    return e ? e.label : ('#' + it.item_id);
                });
                detail += '<br><small class="text-muted">' + evLabels.join(', ') + '</small>';
            }

            card.innerHTML = '<div class="flex-grow-1">' + detail + '</div>'
                           + '<button type="button" class="btn btn-sm btn-link text-danger p-0 ms-3" data-idx="' + idx + '">'
                           + '<i class="bi bi-trash"></i></button>';

            card.querySelector('button').addEventListener('click', function () {
                rules.splice(parseInt(this.dataset.idx), 1);
                renderRules();
            });

            rulesList.appendChild(card);
        });

        renderInputs();
    }

    // ── Render hidden inputs for form submission ──────────────────────────────
    function renderInputs() {
        inputsCont.innerHTML = '';
        rules.forEach(function (rule, ri) {
            function addHidden(name, value) {
                if (value === null || value === undefined) return;
                const inp = document.createElement('input');
                inp.type  = 'hidden';
                inp.name  = 'rules[' + ri + '][' + name + ']';
                inp.value = value;
                inputsCont.appendChild(inp);
            }
            addHidden('rule_type',    rule.rule_type);
            addHidden('scope',        rule.scope);
            if (rule.session_idx !== null && rule.session_idx !== undefined) {
                addHidden('session_idx', rule.session_idx);
            }
            addHidden('logic',       rule.logic);
            if (rule.event_category) addHidden('event_category', rule.event_category);
            if (rule.max_allowed  !== null) addHidden('max_allowed',  rule.max_allowed);
            if (rule.min_required !== null) addHidden('min_required', rule.min_required);
            addHidden('description', rule.description);

            (rule.items || []).forEach(function (item, ii) {
                if (!item.item_type) return;
                const i1  = document.createElement('input');
                i1.type   = 'hidden';
                i1.name   = 'rules[' + ri + '][items][' + ii + '][item_type]';
                i1.value  = item.item_type;
                inputsCont.appendChild(i1);
                if (item.item_id !== null && item.item_id !== undefined) {
                    const i2  = document.createElement('input');
                    i2.type   = 'hidden';
                    i2.name   = 'rules[' + ri + '][items][' + ii + '][item_id]';
                    i2.value  = item.item_id;
                    inputsCont.appendChild(i2);
                }
            });
        });
    }

    // ── Init ──────────────────────────────────────────────────────────────────
    renderRules();
}());
</script>
<?php $this->end(); ?>
