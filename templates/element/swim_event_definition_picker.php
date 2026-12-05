<?php
/**
 * Cascading swim event definition picker.
 *
 * Variables:
 *   $swimEventDefinitionsData  array    All definitions as structured array from the controller.
 *   $currentDefinitionId       int|null Pre-selected definition id (edit form). Falls back to
 *                                       the form context value when omitted.
 */
$currentDefinitionId = $currentDefinitionId ?? null;
?>
<div class="mb-3">
    <label class="form-label fw-semibold"><?= __('Event Definition') ?></label>
    <div id="def-picker" class="border rounded p-3 bg-light">

        <div class="picker-step mb-3" id="picker-step-type">
            <div class="small fw-semibold text-muted mb-2"><?= __('1. Event Type') ?></div>
            <div class="d-flex flex-wrap gap-2" id="picker-types"></div>
        </div>

        <div class="picker-step mb-3 d-none" id="picker-step-relay">
            <div class="small fw-semibold text-muted mb-2"><?= __('2. Style') ?></div>
            <div class="d-flex flex-wrap gap-2" id="picker-relay"></div>
        </div>

        <div class="picker-step mb-3 d-none" id="picker-step-stroke">
            <div class="small fw-semibold text-muted mb-2"><?= __('3. Stroke') ?></div>
            <div class="d-flex flex-wrap gap-2" id="picker-strokes"></div>
        </div>

        <div class="picker-step d-none" id="picker-step-distance">
            <div class="small fw-semibold text-muted mb-2"><?= __('4. Distance') ?></div>
            <div class="d-flex flex-wrap gap-2" id="picker-distances"></div>
        </div>

    </div>
    <?= $this->Form->hidden('swim_event_definition_id', ['id' => 'swim_event_definition_id']) ?>
</div>

<script>
(function () {
    const defs  = <?= json_encode($swimEventDefinitionsData) ?>;
    const input = document.getElementById('swim_event_definition_id');

    let state = { typeId: null, isRelay: null, strokeId: null };

    // ── Helpers ───────────────────────────────────────────────────────────

    function uniqueBy(arr, key) {
        const seen = new Set();
        return arr.filter(item => {
            const v = item[key];
            if (seen.has(v)) return false;
            seen.add(v);
            return true;
        });
    }

    function show(id) { document.getElementById(id).classList.remove('d-none'); }
    function hide(id) { document.getElementById(id).classList.add('d-none'); }
    function clear(id) { document.getElementById(id).innerHTML = ''; }

    function btn(label, active, onClick) {
        const b = document.createElement('button');
        b.type = 'button';
        b.className = 'btn btn-sm ' + (active ? 'btn-primary' : 'btn-outline-primary');
        b.textContent = label;
        b.addEventListener('click', onClick);
        return b;
    }

    // ── Render steps ──────────────────────────────────────────────────────

    function renderTypes() {
        const el = document.getElementById('picker-types');
        clear('picker-types');
        uniqueBy(defs, 'type_id').forEach(d => {
            el.appendChild(btn(d.type_name, state.typeId === d.type_id, () => {
                state = { typeId: d.type_id, isRelay: null, strokeId: null };
                input.value = '';
                renderAll();
            }));
        });
    }

    function renderRelay() {
        const el = document.getElementById('picker-relay');
        clear('picker-relay');
        const scoped = defs.filter(d => d.type_id === state.typeId);
        if (scoped.some(d => !d.is_relay)) {
            el.appendChild(btn('<?= addslashes(__('Individual')) ?>', state.isRelay === false, () => {
                state = { typeId: state.typeId, isRelay: false, strokeId: null };
                input.value = '';
                renderAll();
            }));
        }
        if (scoped.some(d => d.is_relay)) {
            el.appendChild(btn('<?= addslashes(__('Relay')) ?>', state.isRelay === true, () => {
                state = { typeId: state.typeId, isRelay: true, strokeId: null };
                input.value = '';
                renderAll();
            }));
        }
        show('picker-step-relay');
    }

    function renderStrokes() {
        const el = document.getElementById('picker-strokes');
        clear('picker-strokes');
        const scoped = defs.filter(d => d.type_id === state.typeId && d.is_relay === state.isRelay);
        uniqueBy(scoped, 'stroke_id').forEach(d => {
            el.appendChild(btn(d.stroke_name, state.strokeId === d.stroke_id, () => {
                state.strokeId = d.stroke_id;
                input.value = '';
                renderAll();
            }));
        });
        show('picker-step-stroke');
    }

    function renderDistances() {
        const el = document.getElementById('picker-distances');
        clear('picker-distances');
        const currentId = parseInt(input.value) || null;
        defs
            .filter(d => d.type_id === state.typeId && d.is_relay === state.isRelay && d.stroke_id === state.strokeId)
            .sort((a, b) => a.distance - b.distance)
            .forEach(d => {
                el.appendChild(btn(d.distance + ' m', currentId === d.id, () => {
                    input.value = d.id;
                    renderAll();
                }));
            });
        show('picker-step-distance');
    }

    // ── Orchestrator ─────────────────────────────────────────────────────

    function renderAll() {
        renderTypes();

        if (state.typeId === null) {
            hide('picker-step-relay');
            hide('picker-step-stroke');
            hide('picker-step-distance');
            return;
        }
        renderRelay();

        if (state.isRelay === null) {
            hide('picker-step-stroke');
            hide('picker-step-distance');
            return;
        }
        renderStrokes();

        if (state.strokeId === null) {
            hide('picker-step-distance');
            return;
        }
        renderDistances();
    }

    // ── Init ─────────────────────────────────────────────────────────────

    const initId = parseInt(input.value) || <?= (int)($currentDefinitionId ?? 0) ?>;
    if (initId) {
        const def = defs.find(d => d.id === initId);
        if (def) {
            state = { typeId: def.type_id, isRelay: def.is_relay, strokeId: def.stroke_id };
            input.value = initId;
        }
    }

    renderAll();
})();
</script>
