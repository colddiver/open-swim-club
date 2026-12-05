<?php
/**
 * @var \App\View\AppView $this
 * @var \HereGeocoding\Model\Entity\Location $location
 * @var string[] $configuredLocales
 */
$this->assign('title', __('Edit Location') . ': ' . hd($location->title ?? ''));
$allTrans    = $location->get('_translations') ?? [];
$transFields = ['title', 'label', 'street', 'district', 'city', 'county', 'state', 'country_name'];
$transLabels = [
    'title'        => __('Title'),
    'label'        => __('Full Label'),
    'street'       => __('Street'),
    'district'     => __('District'),
    'city'         => __('City'),
    'county'       => __('County'),
    'state'        => __('State / Province'),
    'country_name' => __('Country Name'),
];
$hasHereId   = !empty($location->here_id);
$refetchUrl  = $this->Url->build(['action' => 'refetch', $location->id, 'prefix' => 'Admin']);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/places', ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>

<div class="alert alert-info d-flex gap-2 align-items-start mb-3 small">
    <i class="bi bi-info-circle-fill flex-shrink-0 mt-1"></i>
    <div>
        <strong><?= __('Manual correction') ?></strong> —
        <?= __('These fields are normally populated automatically from the HERE Geocoding API when an address is looked up. Use this form to correct inaccurate or missing values returned by the geocoder. Changes here do not affect the HERE API — they only update what is stored in your database.') ?>
    </div>
</div>

<?= $this->Form->create($location, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">

    <!-- Physical fields -->
    <div class="col-md-5">
        <div class="card">
            <div class="card-header fw-semibold d-flex align-items-center">
                <span><?= __('Physical Fields') ?></span>
                <?php if ($hasHereId): ?>
                <button type="button" class="btn btn-outline-secondary btn-sm ms-auto" id="btn-refetch"
                        title="<?= h(__('Re-fetch current values from HERE API')) ?>">
                    <i class="bi bi-arrow-clockwise me-1"></i><?= __('Re-fetch from HERE') ?>
                </button>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label" for="here-id"><?= __('HERE ID') ?></label>
                    <input type="text" name="here_id" id="here-id" class="form-control form-control-sm font-monospace"
                           value="<?= h($location->here_id ?? '') ?>">
                </div>
                <div class="mb-3">
                    <label class="form-label" for="result-type"><?= __('Result Type') ?></label>
                    <input type="text" name="result_type" id="result-type" class="form-control form-control-sm"
                           value="<?= h($location->result_type ?? '') ?>">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col">
                        <label class="form-label" for="house-number"><?= __('House #') ?></label>
                        <input type="text" name="house_number" id="house-number" class="form-control form-control-sm"
                               value="<?= h($location->house_number ?? '') ?>">
                    </div>
                    <div class="col">
                        <label class="form-label" for="postal-code"><?= __('Postal Code') ?></label>
                        <input type="text" name="postal_code" id="postal-code" class="form-control form-control-sm"
                               value="<?= h($location->postal_code ?? '') ?>">
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col">
                        <label class="form-label" for="country-code"><?= __('Country Code (ISO alpha-3)') ?></label>
                        <input type="text" name="country_code" id="country-code" class="form-control form-control-sm"
                               maxlength="3" placeholder="CAN" value="<?= h($location->country_code ?? '') ?>">
                    </div>
                    <div class="col">
                        <label class="form-label" for="state-code"><?= __('State / Province Code') ?></label>
                        <input type="text" name="state_code" id="state-code" class="form-control form-control-sm"
                               maxlength="10" placeholder="QC" value="<?= h($location->state_code ?? '') ?>">
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col">
                        <label class="form-label" for="lat"><?= __('Latitude') ?></label>
                        <input type="number" name="lat" id="lat" step="any" class="form-control form-control-sm"
                               value="<?= h($location->lat ?? '') ?>">
                    </div>
                    <div class="col">
                        <label class="form-label" for="lng"><?= __('Longitude') ?></label>
                        <input type="number" name="lng" id="lng" step="any" class="form-control form-control-sm"
                               value="<?= h($location->lng ?? '') ?>">
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Translatable fields -->
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Translated Fields') ?></div>
            <div class="card-body">
                <?php foreach ($configuredLocales as $locale): ?>
                <h6 class="fw-semibold text-uppercase text-muted small border-bottom pb-1 mt-3 mb-2">
                    <?= strtoupper(h($locale)) ?>
                </h6>
                <?php foreach ($transFields as $field): ?>
                <div class="mb-2">
                    <label class="form-label small mb-1" for="trans-<?= h($locale) ?>-<?= h($field) ?>">
                        <?= h($transLabels[$field]) ?>
                    </label>
                    <input type="text"
                           name="_translations[<?= h($locale) ?>][<?= h($field) ?>]"
                           id="trans-<?= h($locale) ?>-<?= h($field) ?>"
                           class="form-control form-control-sm"
                           value="<?= h($allTrans[$locale]->$field ?? '') ?>">
                </div>
                <?php endforeach; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary btn-sm">
            <i class="bi bi-check-lg"></i> <?= __('Save Location') ?>
        </button>
        <?= $this->Html->link(__('Cancel'), '/admin/locations/view/' . $location->id, ['class' => 'btn btn-outline-secondary btn-sm']) ?>
    </div>
</div>
<?= $this->Form->end() ?>

<?php if ($hasHereId): ?>
<!-- ── Re-fetch confirmation modal ───────────────────────────────────────────── -->
<div class="modal fade" id="refetch-modal" tabindex="-1" aria-labelledby="refetch-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-xl">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="refetch-modal-title">
                    <i class="bi bi-arrow-clockwise me-2"></i><?= __('Re-fetch from HERE API') ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= h(__('Close')) ?>"></button>
            </div>
            <div class="modal-body">
                <div id="refetch-loading" class="text-center py-4">
                    <div class="spinner-border text-primary" role="status"></div>
                    <p class="mt-2 text-muted small"><?= __('Contacting HERE API…') ?></p>
                </div>
                <div id="refetch-error" class="alert alert-danger d-none"></div>
                <div id="refetch-content" class="d-none">
                    <p class="small text-muted mb-3">
                        <i class="bi bi-info-circle me-1"></i>
                        <?= __('The table below shows the values currently stored versus what HERE API returns now. Cells highlighted in yellow will change. Click "Apply Fetched Data" to pre-fill the form — you can still review and adjust before saving.') ?>
                    </p>
                    <div class="table-responsive">
                        <table class="table table-sm table-bordered align-middle small" id="refetch-diff-table">
                            <thead class="table-light">
                                <tr>
                                    <th style="min-width:140px"><?= __('Field') ?></th>
                                    <th><?= __('Current (stored)') ?></th>
                                    <th><?= __('Fetched from HERE') ?></th>
                                </tr>
                            </thead>
                            <tbody></tbody>
                        </table>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-warning d-none" id="refetch-apply-btn">
                    <i class="bi bi-check-lg me-1"></i><?= __('Apply Fetched Data') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    'use strict';

    var REFETCH_URL = <?= json_encode($refetchUrl) ?>;

    // Map of form field IDs → labels for physical fields
    var physicalFields = [
        { key: 'result_type',  id: 'result-type',  label: <?= json_encode(__('Result Type')) ?> },
        { key: 'house_number', id: 'house-number',  label: <?= json_encode(__('House #')) ?> },
        { key: 'postal_code',  id: 'postal-code',   label: <?= json_encode(__('Postal Code')) ?> },
        { key: 'country_code', id: 'country-code',  label: <?= json_encode(__('Country Code')) ?> },
        { key: 'state_code',   id: 'state-code',    label: <?= json_encode(__('State / Province Code')) ?> },
        { key: 'lat',          id: 'lat',            label: <?= json_encode(__('Latitude')) ?> },
        { key: 'lng',          id: 'lng',            label: <?= json_encode(__('Longitude')) ?> },
    ];

    // Translatable field keys and labels
    var transFields = [
        { key: 'title',        label: <?= json_encode(__('Title')) ?> },
        { key: 'label',        label: <?= json_encode(__('Full Label')) ?> },
        { key: 'street',       label: <?= json_encode(__('Street')) ?> },
        { key: 'district',     label: <?= json_encode(__('District')) ?> },
        { key: 'city',         label: <?= json_encode(__('City')) ?> },
        { key: 'county',       label: <?= json_encode(__('County')) ?> },
        { key: 'state',        label: <?= json_encode(__('State / Province')) ?> },
        { key: 'country_name', label: <?= json_encode(__('Country Name')) ?> },
    ];

    var configuredLocales = <?= json_encode($configuredLocales) ?>;

    var _modal    = null;
    var _fetched  = null; // { physical: {}, translations: {} }

    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;')
            .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }

    function val(s) { return s == null ? '' : String(s); }

    function buildDiff(data) {
        var tbody = document.querySelector('#refetch-diff-table tbody');
        tbody.innerHTML = '';

        function addRow(label, current, fetched, prefix) {
            var changed = val(current) !== val(fetched);
            var tr = document.createElement('tr');
            if (changed) tr.classList.add('table-warning');
            tr.innerHTML =
                '<td class="text-muted">' + (prefix ? '<span class="badge bg-light text-dark me-1">' + esc(prefix) + '</span>' : '') + esc(label) + '</td>' +
                '<td class="font-monospace">' + esc(val(current) || '—') + '</td>' +
                '<td class="font-monospace fw-semibold">' + esc(val(fetched) || '—') + (changed ? ' <i class="bi bi-arrow-left-short text-warning"></i>' : '') + '</td>';
            tbody.appendChild(tr);
        }

        // Physical fields — read current values from form inputs
        physicalFields.forEach(function (f) {
            var inp = document.getElementById(f.id);
            var current = inp ? inp.value : '';
            addRow(f.label, current, data.physical[f.key] || '', null);
        });

        // Translatable fields per locale
        configuredLocales.forEach(function (locale) {
            transFields.forEach(function (f) {
                var inp = document.getElementById('trans-' + locale + '-' + f.key);
                var current = inp ? inp.value : '';
                var fetched = (data.translations[locale] || {})[f.key] || '';
                addRow(f.label, current, fetched, locale.toUpperCase());
            });
        });
    }

    function applyFetched() {
        if (!_fetched) return;

        // Physical fields
        physicalFields.forEach(function (f) {
            var inp = document.getElementById(f.id);
            if (inp && _fetched.physical[f.key] != null) {
                inp.value = val(_fetched.physical[f.key]);
            }
        });

        // Translatable fields
        configuredLocales.forEach(function (locale) {
            transFields.forEach(function (f) {
                var inp = document.getElementById('trans-' + locale + '-' + f.key);
                var fetchedVal = (_fetched.translations[locale] || {})[f.key];
                if (inp && fetchedVal != null) {
                    inp.value = val(fetchedVal);
                }
            });
        });

        _modal.hide();
    }

    function openRefetch() {
        var loadingEl = document.getElementById('refetch-loading');
        var errorEl   = document.getElementById('refetch-error');
        var contentEl = document.getElementById('refetch-content');
        var applyBtn  = document.getElementById('refetch-apply-btn');

        loadingEl.classList.remove('d-none');
        errorEl.classList.add('d-none');
        contentEl.classList.add('d-none');
        applyBtn.classList.add('d-none');
        _fetched = null;

        _modal.show();

        fetch(REFETCH_URL, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
        .then(function (res) {
            loadingEl.classList.add('d-none');
            if (!res.ok || res.data.error) {
                errorEl.textContent = res.data.error || <?= json_encode(__('An error occurred.')) ?>;
                errorEl.classList.remove('d-none');
                return;
            }
            _fetched = res.data;
            buildDiff(_fetched);
            contentEl.classList.remove('d-none');
            applyBtn.classList.remove('d-none');
        })
        .catch(function () {
            loadingEl.classList.add('d-none');
            errorEl.textContent = <?= json_encode(__('Could not reach the server. Please try again.')) ?>;
            errorEl.classList.remove('d-none');
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        var el = document.getElementById('refetch-modal');
        if (!el) return;
        _modal = new bootstrap.Modal(el);

        document.getElementById('btn-refetch').addEventListener('click', openRefetch);
        document.getElementById('refetch-apply-btn').addEventListener('click', applyFetched);
    });
}());
</script>
<?php endif; ?>
