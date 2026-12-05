<?php
/**
 * Workout picker — a searchable/previewable replacement for a bare workout_id
 * dropdown. Filter by type or distance, preview the description + rendered
 * workout JSON, then select. Sets a hidden `club_workout_id` field.
 *
 * @var \App\View\AppView $this
 * @var array  $workoutRows   [['id','type_id','type','distance','description'], ...]
 * @var array  $workoutTypes  id => name (filter dropdown)
 * @var int|null $selected     currently-selected club_workout_id
 * @var string $fieldName      form field name (default 'club_workout_id')
 */
$fieldName = $fieldName ?? 'club_workout_id';
$selected  = $selected ?? null;
$previewBase = $this->Url->build(['prefix' => 'Admin/Club', 'controller' => 'Workouts', 'action' => 'preview']);
?>
<div class="mb-3">
    <label class="form-label"><?= __('Workout (optional)') ?></label>
    <input type="hidden" name="<?= h($fieldName) ?>" id="wp-input" value="<?= h((string)($selected ?? '')) ?>">
    <div class="d-flex align-items-center gap-2">
        <div id="wp-selected" class="form-control bg-light flex-grow-1 text-truncate"></div>
        <button type="button" class="btn btn-outline-primary text-nowrap" data-bs-toggle="modal" data-bs-target="#workoutPickerModal">
            <i class="bi bi-search"></i> <?= __('Choose') ?>
        </button>
        <button type="button" id="wp-clear" class="btn btn-outline-danger" title="<?= __('Clear') ?>"><i class="bi bi-x-lg"></i></button>
    </div>
</div>

<div class="modal fade" id="workoutPickerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><?= __('Find a Workout') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <div class="row g-2 mb-3">
                    <div class="col-md-5">
                        <label class="form-label small mb-1"><?= __('Type') ?></label>
                        <select id="wp-filter-type" class="form-select form-select-sm">
                            <option value=""><?= __('All types') ?></option>
                            <?php foreach ($workoutTypes as $tid => $tname): ?>
                            <option value="<?= (int)$tid ?>"><?= h($tname) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1"><?= __('Min distance (m)') ?></label>
                        <input type="number" min="0" step="50" id="wp-filter-dmin" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1"><?= __('Max distance (m)') ?></label>
                        <input type="number" min="0" step="50" id="wp-filter-dmax" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-1 d-flex align-items-end">
                        <button type="button" id="wp-filter-clear" class="btn btn-sm btn-outline-secondary w-100" title="<?= __('Reset filters') ?>"><i class="bi bi-arrow-counterclockwise"></i></button>
                    </div>
                </div>
                <div class="row g-3">
                    <div class="col-md-5">
                        <div id="wp-list" class="list-group" style="max-height:60vh;overflow:auto"></div>
                        <div id="wp-empty" class="text-muted small p-2 d-none"><?= __('No workouts match the current filters.') ?></div>
                    </div>
                    <div class="col-md-7">
                        <div id="wp-preview" class="border rounded p-3" style="max-height:60vh;overflow:auto">
                            <p class="text-muted mb-0"><?= __('Select a workout from the list to preview it here.') ?></p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" id="wp-use" class="btn btn-primary" disabled><i class="bi bi-check-lg"></i> <?= __('Use this workout') ?></button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var rows        = <?= json_encode(array_values($workoutRows)) ?>;
    var previewBase = <?= json_encode($previewBase) ?>;
    var noneLabel   = <?= json_encode(__('No workout selected')) ?>;
    var loadingTxt  = <?= json_encode(__('Loading…')) ?>;
    var errorTxt    = <?= json_encode(__('Could not load the workout preview.')) ?>;

    var byId = {};
    rows.forEach(function (r) { byId[String(r.id)] = r; });

    var input       = document.getElementById('wp-input');
    var selBox      = document.getElementById('wp-selected');
    var clearBtn    = document.getElementById('wp-clear');
    var modalEl     = document.getElementById('workoutPickerModal');
    var listEl      = document.getElementById('wp-list');
    var emptyEl     = document.getElementById('wp-empty');
    var prevEl      = document.getElementById('wp-preview');
    var useBtn      = document.getElementById('wp-use');
    var fType       = document.getElementById('wp-filter-type');
    var fMin        = document.getElementById('wp-filter-dmin');
    var fMax        = document.getElementById('wp-filter-dmax');
    var filterClear = document.getElementById('wp-filter-clear');
    var pendingId   = null; // highlighted in modal, not yet applied to the form

    function escapeHtml(s) {
        return (s || '').replace(/[&<>"]/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c];
        });
    }

    function selectedLabel(r) {
        if (!r) { return ''; }
        var d = r.description ? ' · ' + r.description.substring(0, 80) : '';
        return r.type + ' — ' + r.distance + ' m' + d;
    }

    function renderSelected() {
        var r = byId[String(input.value)];
        if (r) {
            selBox.textContent = selectedLabel(r);
            selBox.classList.remove('text-muted');
        } else {
            selBox.textContent = noneLabel;
            selBox.classList.add('text-muted');
        }
    }

    function renderList() {
        var t = fType.value;
        var dmin = parseInt(fMin.value, 10) || 0;
        var dmax = parseInt(fMax.value, 10) || 0;
        listEl.innerHTML = '';
        var count = 0;
        rows.forEach(function (r) {
            if (t && String(r.type_id) !== String(t)) { return; }
            if (dmin && r.distance < dmin) { return; }
            if (dmax && r.distance > dmax) { return; }
            count++;
            var btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'list-group-item list-group-item-action' +
                (String(r.id) === String(pendingId) ? ' active' : '');
            btn.dataset.id = r.id;
            btn.innerHTML =
                '<div class="d-flex justify-content-between align-items-center">' +
                    '<span class="fw-semibold">' + escapeHtml(r.type) + '</span>' +
                    '<span class="badge text-bg-secondary">' + r.distance + ' m</span>' +
                '</div>' +
                (r.description ? '<div class="small text-muted text-truncate">' + escapeHtml(r.description) + '</div>' : '');
            btn.addEventListener('click', function () { selectRow(r.id); });
            listEl.appendChild(btn);
        });
        emptyEl.classList.toggle('d-none', count > 0);
    }

    function selectRow(id) {
        pendingId = id;
        Array.prototype.forEach.call(listEl.children, function (el) {
            el.classList.toggle('active', el.dataset.id === String(id));
        });
        useBtn.disabled = false;
        prevEl.innerHTML = '<div class="text-muted small">' + escapeHtml(loadingTxt) + '</div>';
        fetch(previewBase + '/' + encodeURIComponent(id), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) { return r.text(); })
            .then(function (html) { prevEl.innerHTML = html; })
            .catch(function () { prevEl.innerHTML = '<div class="text-danger small">' + escapeHtml(errorTxt) + '</div>'; });
    }

    fType.addEventListener('change', renderList);
    fMin.addEventListener('input', renderList);
    fMax.addEventListener('input', renderList);
    filterClear.addEventListener('click', function () {
        fType.value = ''; fMin.value = ''; fMax.value = ''; renderList();
    });
    useBtn.addEventListener('click', function () {
        if (pendingId) { input.value = pendingId; renderSelected(); }
        var m = bootstrap.Modal.getInstance(modalEl);
        if (m) { m.hide(); }
    });
    clearBtn.addEventListener('click', function () { input.value = ''; renderSelected(); });
    modalEl.addEventListener('shown.bs.modal', function () {
        pendingId = input.value || null;
        useBtn.disabled = !pendingId;
        renderList();
        if (pendingId) { selectRow(pendingId); }
    });

    renderSelected();
})();
</script>
