<?php
/**
 * Shared "Quick Add Place" modal — included once per page on wizard steps that
 * need inline place creation. Emits window.PlaceQuickAdd and window.PlacePicker.
 *
 * Usage:
 *   $this->element('place_quick_add_modal', ['placeTypes' => $placeTypes, 'swimCourses' => $swimCourses])
 *
 * JS API:
 *   PlaceQuickAdd.open(config, callback)
 *     config = { typeId: int|null, forPractices: bool, forClubEvents: bool }
 *     callback(data) called on save with { id, name, place_type_id, ... }
 *
 *   PlacePicker.init(widget)
 *     Initializes a .place-picker-widget element (text search + hidden id + + button).
 *
 * @var \App\View\AppView $this
 * @var array $configuredLocales   set globally by AppController
 * @var array $placeTypes          id => name
 * @var array $swimCourses         id => name
 */
static $pqaRendered = false;
if ($pqaRendered) { return; }
$pqaRendered = true;

$placeTypes  = $placeTypes  ?? [];
$swimCourses = $swimCourses ?? [];

$quickAddUrl  = $this->Url->build(['controller' => 'Places', 'action' => 'quickAdd',     'prefix' => 'Admin']);
$adoptUrl     = $this->Url->build(['controller' => 'Places', 'action' => 'adoptForUsage', 'prefix' => 'Admin']);
$dupeUrl      = $this->Url->build(['controller' => 'Places', 'action' => 'possibleDuplicates', 'prefix' => 'Admin']);
$autocomplete = $this->Url->build(['controller' => 'Places', 'action' => 'autocomplete', 'prefix' => 'Admin']);
$csrfToken    = $this->request->getAttribute('csrfToken');
?>
<style>#place-qa-modal .here-suggestions { z-index: 1060 !important; }</style>
<div class="modal fade" id="place-qa-modal" tabindex="-1" aria-labelledby="place-qa-modal-title" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="place-qa-modal-title"><?= __('New Place') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= h(__('Close')) ?>"></button>
            </div>
            <div class="modal-body">
                <div id="pqa-error" class="alert alert-danger d-none" role="alert"></div>
                <?php // What the club already has that looks like this. Shown instead of saving,
                      // once, with the remedies in front of the way past. ?>
                <div id="pqa-dupes" class="alert alert-warning d-none" role="alert">
                    <p class="fw-semibold mb-1"><?= __('This may already be in the list') ?></p>
                    <p class="small mb-2"><?= __('Adding it twice splits one pool\'s history in two. Use the one that is already there if it is the same water.') ?></p>
                    <div id="pqa-dupes-list" class="list-group list-group-flush mb-2"></div>
                    <button type="button" class="btn btn-sm btn-outline-secondary" id="pqa-create-anyway">
                        <?= __('No, this is a different place — create it') ?>
                    </button>
                </div>
                <div class="row g-3">
                    <!-- Address / Geocoder (first — most prominent) -->
                    <div class="col-12 position-relative">
                        <?= $this->element('HereGeocoding.autocomplete', [
                            'fieldName'  => 'pqa_location_id',
                            'label'      => __('Address / Location'),
                            'type'       => 'address',
                            'locationId' => null,
                        ]) ?>
                        <div class="form-text text-muted"><?= __('Search for a city or venue — names below will be auto-filled for non-street results.') ?></div>
                    </div>
                    <!-- Names (one per configured locale) -->
                    <?php foreach ($configuredLocales as $locale): ?>
                    <div class="col-md-6">
                        <label class="form-label required" for="pqa-name-<?= h($locale) ?>">
                            <?= __('Name') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                        </label>
                        <input type="text" id="pqa-name-<?= h($locale) ?>" class="form-control pqa-name-input"
                               data-locale="<?= h($locale) ?>" maxlength="100">
                    </div>
                    <?php endforeach; ?>
                    <!-- Place Type -->
                    <div class="col-md-5">
                        <label class="form-label" for="pqa-type"><?= __('Place Type') ?></label>
                        <select id="pqa-type" class="form-select" onchange="pqaTogglePoolFields(this.value)">
                            <option value=""><?= __('-- Select --') ?></option>
                            <?php foreach ($placeTypes as $ftId => $ftName): ?>
                            <option value="<?= h($ftId) ?>"><?= h($ftName) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <!-- URLs (one per locale) -->
                    <?php foreach ($configuredLocales as $locale): ?>
                    <div class="col-md-6">
                        <label class="form-label" for="pqa-url-<?= h($locale) ?>">
                            <?= __('URL') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                        </label>
                        <input type="url" id="pqa-url-<?= h($locale) ?>" class="form-control pqa-url-input"
                               data-locale="<?= h($locale) ?>" maxlength="255" placeholder="https://">
                    </div>
                    <?php endforeach; ?>
                    <!-- Pool-only fields (shown when type = Pool / id 1) -->
                    <div id="pqa-pool-fields" class="col-12 row g-3 m-0 p-0 d-none">
                        <div class="col-md-3">
                            <label class="form-label" for="pqa-lanes"><?= __('Lanes') ?></label>
                            <input type="number" id="pqa-lanes" class="form-control" min="1">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label" for="pqa-pool-length"><?= __('Length') ?></label>
                            <input type="number" id="pqa-pool-length" class="form-control" min="1">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label" for="pqa-pool-unit"><?= __('Unit') ?></label>
                            <select id="pqa-pool-unit" class="form-select">
                                <option value="">--</option>
                                <option value="m">m</option>
                                <option value="yd">yd</option>
                            </select>
                        </div>
                        <?php if (!empty($swimCourses)): ?>
                        <div class="col-12">
                            <label class="form-label"><?= __('Courses') ?></label>
                            <div class="d-flex flex-wrap gap-3">
                            <?php foreach ($swimCourses as $scId => $scName): ?>
                            <div class="form-check">
                                <input class="form-check-input pqa-course-cb" type="checkbox"
                                       id="pqa-course-<?= h($scId) ?>" value="<?= h($scId) ?>">
                                <label class="form-check-label" for="pqa-course-<?= h($scId) ?>"><?= h($scName) ?></label>
                            </div>
                            <?php endforeach; ?>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                    <!-- Site usage flags -->
                    <div class="col-12">
                        <label class="form-label d-block"><?= __('Used for') ?></label>
                        <div class="d-flex gap-4">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="pqa-for-practices" value="1">
                                <label class="form-check-label" for="pqa-for-practices"><?= __('Season Practices') ?></label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="pqa-for-events" value="1">
                                <label class="form-check-label" for="pqa-for-events"><?= __('Club Events') ?></label>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="pqa-save-btn">
                    <i class="bi bi-floppy me-1"></i><?= __('Save Place') ?>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function pqaTogglePoolFields(typeId) {
    var isPool = String(typeId) === '1';
    document.getElementById('pqa-pool-fields').classList.toggle('d-none', !isPool);
}

window.PlaceQuickAdd = (function () {
    'use strict';

    var _cb    = null;
    var _modal = null;
    var _usage = null;   // 'practices' | 'events' | null — which list this modal was opened for
    var QA_URL = <?= json_encode($quickAddUrl) ?>;
    var ADOPT_URL = <?= json_encode($adoptUrl) ?>;
    var DUPE_URL  = <?= json_encode($dupeUrl) ?>;
    var CSRF   = <?= json_encode($csrfToken) ?>;

    // Whole sentences with a placeholder. Concatenating fragments puts French in English order.
    var SAME_SPOT   = <?= json_encode(__('At the same spot')) ?>;
    var METRES_AWAY = <?= json_encode(__('{0} m away')) ?>;
    var SAME_NAME   = <?= json_encode(__('Nearly the same name')) ?>;
    var LANE_ONE    = <?= json_encode(__('1 lane')) ?>;
    var LANE_MANY   = <?= json_encode(__('{0} lanes')) ?>;
    var USE_THIS    = <?= json_encode(__('Use this one')) ?>;
    var USE_AND_MARK = <?= json_encode(__('Use it and mark it')) ?>;
    var NOT_MARKED_PRACTICES = <?= json_encode(__('Not yet marked for season practices, which is why it did not come up.')) ?>;
    var NOT_MARKED_EVENTS = <?= json_encode(__('Not yet marked for club events, which is why it did not come up.')) ?>;

    function _reset() {
        document.querySelectorAll('#place-qa-modal .pqa-name-input, #place-qa-modal .pqa-url-input')
            .forEach(function (el) { el.value = ''; });
        document.getElementById('pqa-type').value = '';
        ['pqa-lanes', 'pqa-pool-length', 'pqa-pool-unit'].forEach(function (id) {
            var el = document.getElementById(id);
            if (el) el.value = '';
        });
        document.querySelectorAll('#place-qa-modal .pqa-course-cb').forEach(function (cb) { cb.checked = false; });
        document.getElementById('pqa-for-practices').checked = false;
        document.getElementById('pqa-for-events').checked    = false;
        var geoWrap = document.querySelector('#place-qa-modal .here-geocoder-wrapper');
        if (geoWrap) {
            var si = geoWrap.querySelector('.here-search-input');
            var hi = geoWrap.querySelector('input[type="hidden"]');
            var cb = geoWrap.querySelector('.here-clear-btn');
            if (si) si.value = '';
            if (hi) hi.value = '';
            if (cb) cb.style.display = 'none';
            window.hereGeo && window.hereGeo.hide(geoWrap);
        }
        pqaTogglePoolFields('');
        document.getElementById('pqa-error').classList.add('d-none');
        document.getElementById('pqa-dupes').classList.add('d-none');
        document.getElementById('pqa-dupes-list').innerHTML = '';
    }

    function open(config, cb) {
        _cb = cb || null;
        _reset();
        config = config || {};
        if (config.typeId) {
            document.getElementById('pqa-type').value = String(config.typeId);
            pqaTogglePoolFields(String(config.typeId));
        }
        document.getElementById('pqa-for-practices').checked = !!config.forPractices;
        document.getElementById('pqa-for-events').checked    = !!config.forClubEvents;
        // Which list the caller is filling, so a match missing only that tick can be offered with
        // the tick included rather than as a puzzle about why it never appeared.
        _usage = config.forPractices ? 'practices' : (config.forClubEvents ? 'events' : null);
        _modal.show();
    }

    function _save(confirmed) {
        var errEl      = document.getElementById('pqa-error');
        var nameInputs = document.querySelectorAll('#place-qa-modal .pqa-name-input');
        var allFilled  = Array.from(nameInputs).every(function (inp) { return inp.value.trim() !== ''; });
        if (!allFilled) {
            errEl.textContent = <?= json_encode(__('All language names are required.')) ?>;
            errEl.classList.remove('d-none');
            return;
        }
        var body = new FormData();
        body.append('_csrfToken', CSRF);
        nameInputs.forEach(function (inp) {
            body.append('_translations[' + inp.dataset.locale + '][name]', inp.value.trim());
        });
        document.querySelectorAll('#place-qa-modal .pqa-url-input').forEach(function (inp) {
            var url = inp.value.trim();
            if (url) body.append('_translations[' + inp.dataset.locale + '][url]', url);
        });
        var typeId = document.getElementById('pqa-type').value;
        var lanes  = document.getElementById('pqa-lanes')?.value  || '';
        var len    = document.getElementById('pqa-pool-length')?.value || '';
        var unit   = document.getElementById('pqa-pool-unit')?.value  || '';
        if (typeId) body.append('place_type_id', typeId);
        if (lanes)  body.append('lanes', lanes);
        if (len)    body.append('pool_length', len);
        if (unit)   body.append('pool_length_unit', unit);
        document.querySelectorAll('#place-qa-modal .pqa-course-cb:checked').forEach(function (cb) {
            body.append('swim_course_ids[]', cb.value);
        });
        var locHidden = document.querySelector('#place-qa-modal input[name="pqa_location_id"]');
        if (locHidden && locHidden.value) body.append('location_id', locHidden.value);
        if (document.getElementById('pqa-for-practices').checked) body.append('is_used_for_season_practices', '1');
        if (document.getElementById('pqa-for-events').checked)    body.append('is_used_for_club_events', '1');

        if (confirmed) { body.append('confirm', '1'); }

        fetch(QA_URL, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: body })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data.duplicates && data.duplicates.length) {
                _showDuplicates(data.duplicates);
                return;
            }
            if (!data.success) {
                errEl.textContent = <?= json_encode(__('Could not save place. Please check the fields and try again.')) ?>;
                errEl.classList.remove('d-none');
                return;
            }
            _modal.hide();
            if (_cb) _cb(data);
        })
        .catch(function (err) {
            // Named in the console rather than swallowed. "An error occurred" was the only thing
            // said when this stopped working, and it told nobody anything.
            if (window.console) { console.error('[PlaceQuickAdd] save failed:', err); }
            errEl.textContent = <?= json_encode(__('An error occurred. Please try again.')) ?>;
            errEl.classList.remove('d-none');
        });
    }

    /**
     * Put what already exists in front of the person about to duplicate it.
     *
     * Each one offers the move that is nearly always right: use it. Where the only thing wrong with
     * it is a missing tick -- the season wizard's picker hides pools not marked for practices, which
     * is what makes that screen the worst offender -- using it sets the tick on the way through, so
     * the reader never has to learn that the tick exists.
     */
    function _showDuplicates(list) {
        var panel = document.getElementById('pqa-dupes');
        var into  = document.getElementById('pqa-dupes-list');
        if (!panel || !into) { return; }
        into.innerHTML = '';

        list.forEach(function (d) {
            var row = document.createElement('div');
            row.className = 'list-group-item d-flex justify-content-between align-items-center gap-2 px-0 bg-transparent';

            var left = document.createElement('div');
            var name = document.createElement('span');
            name.className = 'd-block fw-semibold';
            name.textContent = d.name;
            left.appendChild(name);

            var bits = [];
            if (d.metres !== null && d.metres !== undefined) {
                bits.push(d.metres <= 1 ? SAME_SPOT : METRES_AWAY.replace('{0}', String(d.metres)));
            } else if (d.same_name) {
                bits.push(SAME_NAME);
            }
            if (d.pool_length) {
                bits.push(d.pool_length + (d.pool_length_unit ? ' ' + d.pool_length_unit : ''));
            }
            if (d.lanes) {
                bits.push(d.lanes === 1 ? LANE_ONE : LANE_MANY.replace('{0}', String(d.lanes)));
            }
            if (d.location_label) { bits.push(d.location_label); }

            var detail = document.createElement('span');
            detail.className = 'd-block small text-muted';
            detail.textContent = bits.join(' · ');
            left.appendChild(detail);

            // Only say this where it is both true and the reason the reader could not find it.
            var needsFlag = (_usage === 'practices' && !d.for_practices)
                         || (_usage === 'events' && !d.for_events);
            if (needsFlag) {
                var note = document.createElement('span');
                note.className = 'd-block small';
                note.textContent = _usage === 'practices' ? NOT_MARKED_PRACTICES : NOT_MARKED_EVENTS;
                left.appendChild(note);
            }

            var use = document.createElement('button');
            use.type = 'button';
            use.className = 'btn btn-sm btn-primary flex-shrink-0';
            use.textContent = needsFlag ? USE_AND_MARK : USE_THIS;
            use.addEventListener('click', function () { _adopt(d.id); });

            row.appendChild(left);
            row.appendChild(use);
            into.appendChild(row);
        });

        panel.classList.remove('d-none');
    }

    /**
     * Ask what already exists, and show it if anything does.
     *
     * Quietly does nothing when the answer is nothing, and when it cannot be reached: this is a
     * help, not a gate. The check on save still stands behind it.
     */
    function _checkForDuplicates(locationId) {
        var names = [];
        document.querySelectorAll('#place-qa-modal .pqa-name-input').forEach(function (inp) {
            if (inp.value.trim()) { names.push(inp.value.trim()); }
        });
        if (!locationId && !names.length) { return; }

        var url = DUPE_URL + '?location_id=' + encodeURIComponent(locationId || '');
        names.forEach(function (n) { url += '&name[]=' + encodeURIComponent(n); });

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (data && data.duplicates && data.duplicates.length) {
                _showDuplicates(data.duplicates);
            }
        })
        .catch(function () {});
    }

    /** Take an existing place, marking it for this kind of screen if that is what it was missing. */
    function _adopt(id) {
        var body = new FormData();
        body.append('_csrfToken', CSRF);
        body.append('id', String(id));
        if (_usage) { body.append('usage', _usage); }

        fetch(ADOPT_URL, { method: 'POST', headers: { 'X-Requested-With': 'XMLHttpRequest' }, body: body })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            if (!data.success) { return; }
            _modal.hide();
            if (_cb) _cb(data);
        })
        .catch(function () {});
    }

    document.addEventListener('DOMContentLoaded', function () {
        var el = document.getElementById('place-qa-modal');
        if (!el) return;
        _modal = new bootstrap.Modal(el);
        document.getElementById('pqa-save-btn').addEventListener('click', function () { _save(false); });
        document.getElementById('pqa-create-anyway').addEventListener('click', function () { _save(true); });
        // Auto-fill names on geocoder selection (non-street-level results)
        el.addEventListener('here:selected', function (e) {
            var item = e.detail && e.detail.item;
            if (item && item.title) {
                var streetLevel = (item.resultType === 'houseNumber' || item.resultType === 'street');
                if (!streetLevel) {
                    document.querySelectorAll('#place-qa-modal .pqa-name-input').forEach(function (inp) {
                        if (!inp.value.trim()) inp.value = item.title;
                    });
                }
            }
            // The address is what makes the question answerable, so ask it now rather than at save.
            // Somebody who has just been handed the pool they were about to re-enter has not yet
            // spent ten minutes finding its website and counting its lanes.
            _checkForDuplicates(e.detail && e.detail.locationId);
        });
    });

    return { open: open };
})();

// ── PlacePicker — text-search widget for place_id fields ─────────────────────
// Usage: call PlacePicker.init(widget) on any .place-picker-widget element.
// Widget must contain: .pp-search (text input), .pp-suggestions (ul),
//   .pp-id (hidden input), optionally .pp-name (hidden input), .pp-new-btn (button).
window.PlacePicker = (function () {
    'use strict';

    var AC_URL = <?= json_encode($autocomplete) ?>;

    // Whole sentences with a placeholder, never words concatenated in English order.
    var LANE_ONE  = <?= json_encode(__('1 lane')) ?>;
    var LANE_MANY = <?= json_encode(__('{0} lanes')) ?>;
    var NOT_MARKED_P = <?= json_encode(__('not yet used for season practices')) ?>;
    var NOT_MARKED_E = <?= json_encode(__('not yet used for club events')) ?>;
    var ADOPT_URL = <?= json_encode($adoptUrl) ?>;
    var CSRF = <?= json_encode($csrfToken) ?>;

    function init(widget) {
        var search = widget.querySelector('.pp-search');
        var sugg   = widget.querySelector('.pp-suggestions');
        var idInp  = widget.querySelector('.pp-id');
        var nameInp = widget.querySelector('.pp-name');
        var newBtn = widget.querySelector('.pp-new-btn');
        if (!search || !sugg || !idInp) return;

        var timer = null;

        search.addEventListener('input', function () {
            clearTimeout(timer);
            var q = search.value.trim();
            if (!q) { idInp.value = ''; sugg.style.display = 'none'; return; }
            timer = setTimeout(function () {
                var usage = widget.dataset.usage || '';
                var url   = AC_URL + '?q=' + encodeURIComponent(q) + (usage ? '&usage=' + encodeURIComponent(usage) : '');
                fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { return r.json(); })
                .then(function (results) {
                    sugg.innerHTML = '';
                    if (!results.length) { sugg.style.display = 'none'; return; }
                    results.forEach(function (f) {
                        var a = document.createElement('a');
                        a.href = '#';
                        a.className = 'list-group-item list-group-item-action py-1';

                        // Name on its own line, then what tells two pools apart: how long it is,
                        // how many lanes, and where. A name alone is not enough to choose by --
                        // which is the whole reason the town is searchable now.
                        var title = document.createElement('span');
                        title.className = 'd-block fw-semibold';
                        title.textContent = f.name;
                        a.appendChild(title);

                        var bits = [];
                        if (f.pool_length) {
                            bits.push(f.pool_length + (f.pool_length_unit ? ' ' + f.pool_length_unit : ''));
                        }
                        if (f.lanes) {
                            bits.push(f.lanes === 1 ? LANE_ONE : LANE_MANY.replace('{0}', String(f.lanes)));
                        }
                        if (f.location_label) { bits.push(f.location_label); }

                        // A place the caller's list does not yet include is shown rather than
                        // hidden, saying what it is missing. Hiding it is what made people create a
                        // second copy of a pool the club already had.
                        var usage = widget.dataset.usage || '';
                        var needsFlag = (usage === 'practices' && f.for_practices === false)
                                     || (usage === 'events' && f.for_events === false);
                        if (needsFlag) { bits.push(usage === 'practices' ? NOT_MARKED_P : NOT_MARKED_E); }

                        if (bits.length) {
                            var detail = document.createElement('span');
                            detail.className = 'd-block small text-muted';
                            detail.textContent = bits.join(' · ');
                            a.appendChild(detail);
                        }

                        a.addEventListener('click', function (e) {
                            e.preventDefault();
                            search.value   = f.name;
                            idInp.value    = String(f.id);
                            if (nameInp) nameInp.value = f.name;
                            sugg.style.display = 'none';
                            // Taking one that was missing the tick sets it, so the reader never has
                            // to find out that the tick is why it was hard to find.
                            if (needsFlag) {
                                var body = new FormData();
                                body.append('_csrfToken', CSRF);
                                body.append('id', String(f.id));
                                body.append('usage', usage);
                                fetch(ADOPT_URL, {
                                    method: 'POST',
                                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                                    body: body,
                                }).catch(function () {});
                            }
                            // Also announced when a place is created from the modal below. Firing it
                            // here too means "a place was chosen" is one event however it happened,
                            // which is what a screen watching the widget actually cares about.
                            widget.dispatchEvent(new CustomEvent('place:selected', {
                                bubbles: true, detail: f
                            }));
                        });
                        sugg.appendChild(a);
                    });
                    sugg.style.display = '';
                })
                .catch(function () {});
            }, 220);
        });

        document.addEventListener('click', function (e) {
            if (!widget.contains(e.target)) sugg.style.display = 'none';
        });

        if (newBtn) {
            newBtn.addEventListener('click', function () {
                var forPractices = newBtn.dataset.forPractices === '1';
                var forClubEvents = newBtn.dataset.forClubEvents === '1';
                var typeId = newBtn.dataset.typeId || null;
                window.PlaceQuickAdd.open(
                    { typeId: typeId, forPractices: forPractices, forClubEvents: forClubEvents },
                    function (data) {
                        search.value  = data.name;
                        idInp.value   = String(data.id);
                        if (nameInp) nameInp.value = data.name;
                        sugg.style.display = 'none';
                        widget.dispatchEvent(new CustomEvent('place:selected', {
                            bubbles: true, detail: data
                        }));
                    }
                );
            });
        }
    }

    return { init: init };
})();
</script>
