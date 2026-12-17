<?php
$this->assign('title', __('Age Groups'));
$locales = $configuredLocales ?? ['en'];
?>

<?php if ($isEmpty): ?>

<div class="row justify-content-center mt-4">
    <div class="col-xl-10">
        <div class="text-center mb-4">
            <i class="bi bi-people fs-1 text-muted"></i>
            <h4 class="mt-2"><?= __('No age groups defined yet') ?></h4>
            <p class="text-muted"><?= __('Choose a starting point below, then adjust as needed.') ?></p>
        </div>

        <div class="row g-4">

            <!-- ── Youth / Custom ─────────────────────────────────────── -->
            <div class="col-lg-6">
                <div class="card h-100 border-primary">
                    <div class="card-header bg-primary text-white fw-semibold">
                        <i class="bi bi-person"></i> <?= __('Youth / Custom') ?>
                    </div>
                    <div class="card-body">
                        <p class="text-muted small mb-3">
                            <?= __('Define each age group manually. Add as many rows as you need — age groups vary by region and governing body.') ?>
                        </p>
                        <?= $this->Form->create(null, ['url' => '/admin/swim/age-groups/quick-setup', 'method' => 'post', 'id' => 'youthForm']) ?>
                        <?= $this->Form->hidden('style', ['value' => 'youth']) ?>

                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-1" id="youthTable">
                                <thead class="table-light">
                                    <tr>
                                        <th style="width:80px"><?= __('Min Age') ?></th>
                                        <th style="width:80px"><?= __('Max Age') ?></th>
                                        <?php foreach ($locales as $locale): ?>
                                        <th><?= __('Label') ?> <span class="badge bg-secondary fw-normal"><?= strtoupper(h($locale)) ?></span></th>
                                        <?php endforeach; ?>
                                        <th style="width:36px"></th>
                                    </tr>
                                </thead>
                                <tbody id="youthTbody">
                                    <?php for ($i = 0; $i < 5; $i++): ?>
                                    <tr>
                                        <td><input type="number" name="groups[<?= $i ?>][min_age]" class="form-control form-control-sm" min="0" max="149"></td>
                                        <td><input type="number" name="groups[<?= $i ?>][max_age]" class="form-control form-control-sm" min="0" max="149" placeholder="—"></td>
                                        <?php foreach ($locales as $locale): ?>
                                        <td><input type="text" name="groups[<?= $i ?>][labels][<?= h($locale) ?>]" class="form-control form-control-sm"></td>
                                        <?php endforeach; ?>
                                        <td><button type="button" class="btn btn-sm btn-outline-danger remove-youth-row" title="<?= __('Remove') ?>"><i class="bi bi-x"></i></button></td>
                                    </tr>
                                    <?php endfor; ?>
                                </tbody>
                            </table>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-secondary" id="addYouthRow">
                            <i class="bi bi-plus-lg"></i> <?= __('Add row') ?>
                        </button>
                        <p class="text-muted small mt-2 mb-0">
                            <i class="bi bi-info-circle"></i> <?= __('Leave Max Age blank for the open-ended (oldest) group.') ?>
                        </p>
                    </div>
                    <div class="card-footer">
                        <button type="submit" form="youthForm" class="btn btn-primary w-100">
                            <i class="bi bi-lightning-charge"></i> <?= __('Create These Groups') ?>
                        </button>
                        <?= $this->Form->end() ?>
                    </div>
                </div>
            </div>

            <!-- ── Masters / Incremental ──────────────────────────────── -->
            <div class="col-lg-6">
                <div class="card h-100 border-secondary">
                    <div class="card-header bg-secondary text-white fw-semibold">
                        <i class="bi bi-person-badge"></i> <?= __('Masters / Incremental') ?>
                    </div>
                    <div class="card-body">
                        <p class="text-muted small mb-3">
                            <?= __('Fixed-width age bands. The first group can have a different width (e.g. 18–24), then regular increments follow.') ?>
                        </p>
                        <?= $this->Form->create(null, ['url' => '/admin/swim/age-groups/quick-setup', 'method' => 'post', 'id' => 'mastersForm']) ?>
                        <?= $this->Form->hidden('style', ['value' => 'masters']) ?>

                        <div class="row g-2 mb-3">
                            <div class="col-6">
                                <label class="form-label small fw-semibold" for="start-age"><?= __('First group starts at') ?></label>
                                <input type="number" name="start_age" id="start-age" class="form-control form-control-sm"
                                       value="18" min="1" max="99" oninput="updateMastersPreview()">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold" for="first-end-age"><?= __('First group ends at') ?></label>
                                <input type="number" name="first_end_age" id="first-end-age" class="form-control form-control-sm"
                                       value="24" min="1" max="149" oninput="updateMastersPreview()">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold" for="group-size"><?= __('Group size (yrs)') ?></label>
                                <input type="number" name="group_size" id="group-size" class="form-control form-control-sm"
                                       value="5" min="1" max="20" oninput="updateMastersPreview()">
                            </div>
                            <div class="col-6">
                                <label class="form-label small fw-semibold" for="stop-at-age"><?= __('Last group starts at') ?></label>
                                <input type="number" name="stop_at_age" id="stop-at-age" class="form-control form-control-sm"
                                       value="100" min="2" max="149" oninput="updateMastersPreview()">
                            </div>
                        </div>

                        <div class="border rounded p-2 bg-light small" style="max-height:200px;overflow-y:auto">
                            <table class="table table-sm table-borderless mb-0">
                                <thead class="table-light"><tr><th><?= __('Min') ?></th><th><?= __('Max') ?></th><th><?= __('Label') ?></th></tr></thead>
                                <tbody id="mastersPreview"></tbody>
                            </table>
                        </div>
                    </div>
                    <div class="card-footer">
                        <button type="submit" form="mastersForm" class="btn btn-secondary w-100">
                            <i class="bi bi-lightning-charge"></i> <?= __('Generate These Groups') ?>
                        </button>
                        <?= $this->Form->end() ?>
                    </div>
                </div>
            </div>

        </div><!-- /.row -->

        <p class="text-center text-muted small mt-4">
            <i class="bi bi-info-circle"></i>
            <?= __('Prefer to add groups one by one?') ?>
            <?= $this->Html->link(__('Add manually'), '/admin/swim/age-groups/add') ?>
        </p>
    </div>
</div>

<script>
(function () {
    // ── Youth dynamic rows ────────────────────────────────────────────
    var locales    = <?= json_encode($locales) ?>;
    var rowCounter = 5;

    function buildYouthRow(idx) {
        var minTd = '<td><input type="number" name="groups[' + idx + '][min_age]" class="form-control form-control-sm" min="0" max="149"></td>';
        var maxTd = '<td><input type="number" name="groups[' + idx + '][max_age]" class="form-control form-control-sm" min="0" max="149" placeholder="—"></td>';
        var lblTds = locales.map(function (loc) {
            return '<td><input type="text" name="groups[' + idx + '][labels][' + loc + ']" class="form-control form-control-sm"></td>';
        }).join('');
        var delTd = '<td><button type="button" class="btn btn-sm btn-outline-danger remove-youth-row"><i class="bi bi-x"></i></button></td>';
        return minTd + maxTd + lblTds + delTd;
    }

    document.getElementById('addYouthRow').addEventListener('click', function () {
        var tr = document.createElement('tr');
        tr.innerHTML = buildYouthRow(rowCounter++);
        document.getElementById('youthTbody').appendChild(tr);
    });

    document.getElementById('youthTbody').addEventListener('click', function (e) {
        var btn = e.target.closest('.remove-youth-row');
        if (btn) {
            var rows = document.querySelectorAll('#youthTbody tr');
            if (rows.length > 1) {
                btn.closest('tr').remove();
            } else {
                // Clear inputs instead of removing the last row
                btn.closest('tr').querySelectorAll('input').forEach(function (i) { i.value = ''; });
            }
        }
    });

    // ── Masters preview ───────────────────────────────────────────────
    function updateMastersPreview() {
        var start     = parseInt(document.getElementById('start-age').value)     || 18;
        var firstEnd  = parseInt(document.getElementById('first-end-age').value) || 24;
        var size      = parseInt(document.getElementById('group-size').value)    || 5;
        var stopAt    = parseInt(document.getElementById('stop-at-age').value)   || 100;

        firstEnd = Math.max(start, firstEnd);
        stopAt   = Math.max(firstEnd + 1, stopAt);

        var tbody = document.getElementById('mastersPreview');
        tbody.innerHTML = '';

        function addRow(min, max, label) {
            var tr = document.createElement('tr');
            tr.innerHTML = '<td>' + min + '</td><td>' + (max !== null ? max : '—') + '</td><td class="text-muted">' + label + '</td>';
            tbody.appendChild(tr);
        }

        // First group
        addRow(start, firstEnd, start + '-' + firstEnd);

        // Incremental groups
        var min = firstEnd + 1;
        var safety = 0;
        while (min <= stopAt && safety++ < 50) {
            var isLast = (min >= stopAt);
            var max    = isLast ? null : min + size - 1;
            addRow(min, max, isLast ? min + '+' : min + '-' + max);
            if (isLast) break;
            min += size;
        }
    }

    window.updateMastersPreview = updateMastersPreview;
    updateMastersPreview();
}());
</script>

<?php else: ?>

<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Age Group'), '/admin/swim/age-groups/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('SwimAgeGroups', [
        'label'   => ['label' => __('Label'), 'hd' => true, 'link' => true],
        'min_age' => ['label' => __('Min Age')],
        'max_age' => ['label' => __('Max Age')],
    ], $swimAgeGroups, ['adminPrefix' => true]) ?>
</div></div>

<?php endif; ?>
