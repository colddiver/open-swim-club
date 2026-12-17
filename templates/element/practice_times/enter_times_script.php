<?php
/**
 * The script behind practice_times/enter_times_modal. Emitted inside the practice page's own
 * script, so it shares apiGet(), apiPost(), escHtml(), swimmerSuggestion(), EVENT_GRID, LANES and
 * the loaders of the two panels it refreshes. No <script> tag of its own for that reason.
 *
 * @var \App\View\AppView $this
 * @var bool $needsCourseSelection
 */
?>
// ════════════════════════════════════════════════════════════════════════════
// ENTER TIMES BY HAND
// ════════════════════════════════════════════════════════════════════════════
(function () {
    const modal = document.getElementById('enterTimesModal');
    if (!modal) return;

    const ET = {
        saved:    <?= json_encode(__('{0} time(s) saved.')) ?>,
        marked:   <?= json_encode(__('{0} swimmer(s) marked present.')) ?>,
        none:     <?= json_encode(__('Nobody is marked present yet. Add the swimmers below, or take attendance first.')) ?>,
        pick:     <?= json_encode(__('Choose a stroke and a distance.')) ?>,
        empty:    <?= json_encode(__('Enter at least one time.')) ?>,
        notTime:  <?= json_encode(__('Not a time. Write it as 1:05.32 or 65.32.')) ?>,
        reads:    <?= json_encode(__('reads {0}')) ?>,
        noLane:   <?= json_encode(__('No lane')) ?>,
        lane:     <?= json_encode(__('Lane {0}')) ?>,
        notHere:  <?= json_encode(__('not marked present yet')) ?>,
        remove:   <?= json_encode(__('Remove')) ?>,
        notLong:  <?= json_encode(__('Not available in long course')) ?>,
        saving:   <?= json_encode(__('Saving…')) ?>,
    };

    const rowsEl   = document.getElementById('et-rows');
    const msgEl    = document.getElementById('et-msg');
    const topMsg   = document.getElementById('et-msg-top');
    const search   = document.getElementById('et-search');
    const results  = document.getElementById('et-search-results');
    const saveBtn  = document.getElementById('et-save');
    const distRow  = document.getElementById('et-distance-row');
    const distBox  = document.getElementById('et-distances');

    // Each row: {key, user_id, name, attending, lane}. Keys are what the server answers errors by.
    let rows = [];
    let nextKey = 0;

    /*
     * The same reading the server does (App\Lib\SwimTime::parse), so what the coach sees under the
     * box is what will be saved: "65.3" reads 1:05.30, "1:75" is refused, a decimal comma is a point.
     */
    function parseTime(text) {
        const s = String(text).trim().replace(',', '.');
        if (s === '') return null;
        let m = s.match(/^(?:(\d+):)?(\d+):(\d{1,2})(?:\.(\d+))?$/);
        if (m) {
            const h = m[1] ? parseInt(m[1], 10) : 0, min = parseInt(m[2], 10), sec = parseInt(m[3], 10);
            if (sec >= 60 || (h > 0 && min >= 60)) return false;
            return (h * 3600 + min * 60 + sec) * 100 + hundredths(m[4] || '');
        }
        m = s.match(/^(\d+)(?:\.(\d+))?$/);
        if (m) return parseInt(m[1], 10) * 100 + hundredths(m[2] || '');
        return false;
    }
    function hundredths(d) { return d === '' ? 0 : parseInt((d + '0').slice(0, 2), 10); }

    function courseLength() {
        <?php if ($needsCourseSelection): ?>
        const c = document.querySelector('input[name="et-course"]:checked');
        return c && c.value === '2' ? 50 : 25;
        <?php else: ?>
        return document.getElementById('et-course-fixed').value === '2' ? 50 : 25;
        <?php endif; ?>
    }
    function courseId() {
        <?php if ($needsCourseSelection): ?>
        const c = document.querySelector('input[name="et-course"]:checked');
        return c ? c.value : '';
        <?php else: ?>
        return document.getElementById('et-course-fixed').value;
        <?php endif; ?>
    }

    function stroke() {
        const s = document.querySelector('input[name="et-stroke"]:checked');
        return s ? s.value : '';
    }
    function distance() {
        const d = document.querySelector('input[name="et-distance"]:checked');
        return d ? d.value : '';
    }

    function renderDistances() {
        const code = stroke();
        if (!code) { distRow.style.display = 'none'; return; }
        const keep = distance();
        const isLC = courseLength() === 50;
        distBox.innerHTML = (EVENT_GRID[code] || []).map(d => {
            const off = d === 25 && isLC;
            return `<input type="radio" class="btn-check" name="et-distance" id="et-distance-${d}" value="${d}"
                           ${off ? 'disabled' : ''} ${String(d) === keep && !off ? 'checked' : ''}>
                    <label class="btn btn-outline-secondary btn-sm" for="et-distance-${d}"
                           ${off ? `title="${escHtml(ET.notLong)}"` : ''}>${d} m</label>`;
        }).join('');
        distRow.style.display = '';
    }
    document.querySelectorAll('input[name="et-stroke"]').forEach(r => r.addEventListener('change', renderDistances));
    document.querySelectorAll('input[name="et-course"]').forEach(r => r.addEventListener('change', renderDistances));

    function laneSelect(row) {
        const opts = [`<option value="">${escHtml(ET.noLane)}</option>`].concat(LANES.map(l =>
            `<option value="${l}"${String(row.lane) === String(l) ? ' selected' : ''}>${escHtml(ET.lane.replace('{0}', l))}</option>`));
        return `<select class="form-select form-select-sm et-lane" data-key="${row.key}" style="max-width:9rem"
                        aria-label="${escHtml(ET.lane.replace('{0}', ''))}">${opts.join('')}</select>`;
    }

    function renderRows() {
        if (!rows.length) {
            rowsEl.innerHTML = `<div class="list-group-item text-muted small">${escHtml(ET.none)}</div>`;
            return;
        }
        rowsEl.innerHTML = rows.map(r => `
            <div class="list-group-item py-2" data-key="${r.key}">
              <div class="d-flex flex-wrap align-items-center gap-2">
                <span class="flex-grow-1">${escHtml(r.name)}${r.attending ? ''
                    : ` <span class="badge text-bg-warning fw-normal">${escHtml(ET.notHere)}</span>`}</span>
                ${r.attending ? '' : laneSelect(r)}
                <input type="text" class="form-control form-control-sm font-monospace et-time" data-key="${r.key}"
                       style="max-width:7.5rem" inputmode="decimal" placeholder="0:00.00"
                       aria-label="${escHtml(r.name)}" value="${escHtml(r.time || '')}">
                ${r.attending ? '' : `<button type="button" class="btn btn-sm btn-outline-secondary et-remove"
                        data-key="${r.key}" title="${escHtml(ET.remove)}"><i class="bi bi-x"></i></button>`}
              </div>
              <div class="small et-row-msg" data-key="${r.key}"></div>
            </div>`).join('');

        rowsEl.querySelectorAll('.et-time').forEach(input => {
            input.addEventListener('input', function () {
                const row = rows.find(r => String(r.key) === this.dataset.key);
                if (row) row.time = this.value;
                const cs = parseTime(this.value);
                const out = rowsEl.querySelector(`.et-row-msg[data-key="${this.dataset.key}"]`);
                if (cs === null) { out.innerHTML = ''; return; }
                out.innerHTML = cs === false
                    ? `<span class="text-danger">${escHtml(ET.notTime)}</span>`
                    : `<span class="text-muted">${escHtml(ET.reads.replace('{0}', csToDisplay(cs)))}</span>`;
            });
        });
        rowsEl.querySelectorAll('.et-lane').forEach(sel => sel.addEventListener('change', function () {
            const row = rows.find(r => String(r.key) === this.dataset.key);
            if (row) row.lane = this.value;
        }));
        rowsEl.querySelectorAll('.et-remove').forEach(btn => btn.addEventListener('click', function () {
            rows = rows.filter(r => String(r.key) !== this.dataset.key);
            renderRows();
        }));
    }

    function loadPresent() {
        rowsEl.innerHTML = `<div class="list-group-item text-muted small"><?= h(__('Loading…')) ?></div>`;
        apiGet('/season-practices/present-swimmers/' + PRACTICE).then(data => {
            // Keep anybody added by hand who has not been saved yet.
            const added = rows.filter(r => !r.attending);
            const present = (data.swimmers || []).map(s => ({
                key: nextKey++, user_id: String(s.user_id),
                name: swimmerName(s.first_name, s.last_name), attending: true, lane: s.lane,
            }));
            const ids = new Set(present.map(r => r.user_id));
            rows = present.concat(added.filter(r => !ids.has(r.user_id)));
            renderRows();
        }).catch(err => {
            rowsEl.innerHTML = `<div class="list-group-item text-danger small">${escHtml(err.message)}</div>`;
        });
    }

    modal.addEventListener('show.bs.modal', () => {
        msgEl.innerHTML = '';
        topMsg.innerHTML = '';
        loadPresent();
    });

    let searchTimer = null;
    search.addEventListener('input', function () {
        clearTimeout(searchTimer);
        const q = this.value.trim();
        if (q.length < 2) { results.style.display = 'none'; return; }
        searchTimer = setTimeout(() => {
            apiGet('/season-practices/member-search/' + PRACTICE + '?q=' + encodeURIComponent(q)).then(found => {
                const listed = new Set(rows.map(r => r.user_id));
                const offer = found.filter(r => !listed.has(String(r.user_id)));
                if (!offer.length) { results.style.display = 'none'; return; }
                results.innerHTML = offer.map(r => swimmerSuggestion(r, `type="button" data-user-id="${escHtml(r.user_id)}"`)).join('');
                results.style.display = '';
                results.querySelectorAll('button').forEach(btn => btn.addEventListener('click', function () {
                    const r = offer.find(x => String(x.user_id) === this.dataset.userId);
                    if (!r) return;
                    rows.push({
                        key: nextKey++, user_id: String(r.user_id), name: swimmerName(r.first_name, r.last_name),
                        attending: !!r.attending,
                        // Their usual lane here, if they have one; a coach changes it if not.
                        lane: (r.usual_lanes || []).find(l => LANES.includes(l)) ?? '',
                    });
                    search.value = '';
                    results.style.display = 'none';
                    renderRows();
                    const input = rowsEl.querySelector(`.et-time[data-key="${nextKey - 1}"]`);
                    if (input) input.focus();
                }));
            }).catch(err => {
                results.innerHTML = `<div class="text-danger small p-2">${escHtml(err.message)}</div>`;
                results.style.display = '';
            });
        }, 300);
    });

    let saveKey = newSaveKey();
    saveBtn.addEventListener('click', function () {
        rowsEl.querySelectorAll('.et-row-msg').forEach(el => { el.innerHTML = ''; });
        topMsg.innerHTML = '';
        if (!stroke() || !distance()) {
            msgEl.innerHTML = `<span class="text-danger">${escHtml(ET.pick)}</span>`;
            return;
        }
        const payload = {
            stroke_code: stroke(), distance: distance(), swim_course_id: courseId(),
            variation: variationValue('et'), note: document.getElementById('et-note').value,
            save_key: saveKey,
        };
        let filled = 0;
        rows.forEach(r => {
            if (!String(r.time || '').trim()) return;
            filled++;
            payload['rows[' + r.key + '][user_id]'] = r.user_id;
            payload['rows[' + r.key + '][time]'] = r.time;
            if (!r.attending) payload['rows[' + r.key + '][lane]'] = r.lane ?? '';
        });
        if (!filled) {
            msgEl.innerHTML = `<span class="text-danger">${escHtml(ET.empty)}</span>`;
            return;
        }

        saveBtn.disabled = true;
        msgEl.innerHTML = `<span class="text-muted">${escHtml(ET.saving)}</span>`;
        apiPost('/season-practices/save-time-entries/' + PRACTICE, payload).then(d => {
            saveBtn.disabled = false;
            if (d.error) {
                msgEl.innerHTML = `<span class="text-danger">${escHtml(d.error)}</span>`;
                (d.errors || []).forEach(e => {
                    const out = e.row < 0 ? topMsg : rowsEl.querySelector(`.et-row-msg[data-key="${e.row}"]`);
                    if (out) out.innerHTML = `<span class="text-danger">${escHtml(e.message)}</span>`;
                });
                return;
            }
            let said = ET.saved.replace('{0}', d.saved);
            if (d.marked_present) said += ' ' + ET.marked.replace('{0}', d.marked_present);
            msgEl.innerHTML = `<span class="text-success">${escHtml(said)}</span>`;
            // Ready for the next event: the same swimmers, empty boxes.
            saveKey = newSaveKey();
            rows.forEach(r => { r.time = ''; });
            loadPracticeTimes();
            if (d.marked_present) { loadAttPanel(); loadPresent(); } else { renderRows(); }
        }).catch(err => {
            saveBtn.disabled = false;
            msgEl.innerHTML = `<span class="text-danger">${escHtml(err.message)}</span>`;
        });
    });
})();
