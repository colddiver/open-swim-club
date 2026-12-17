/**
 * osc-pickers.js — Bootstrap 5 date / time / datetime pickers.
 *
 * Auto-initialises on:
 *   input[type="date"]            → DatePicker     (calendar)
 *   input[type="time"]            → TimePicker     (hours / minutes / AM-PM, or 24 hours in French)
 *   input[type="datetime-local"]  → DateTimePicker (calendar → time)
 *
 * Exposes: window.MhPickers.init(container)
 *   Call this after inserting dynamic HTML to initialise pickers inside it.
 *
 * CSS is injected inline so no separate stylesheet is needed.
 */
(function () {
    var s = document.createElement('style');
    s.textContent = [
        '.osc-picker-wrap{position:relative}',
        '.osc-picker-wrap .input-group>button.form-control{cursor:pointer;text-align:left;background-color:#fff;color:inherit}',
        '.osc-picker-wrap .input-group>button.form-control:focus{box-shadow:0 0 0 .25rem rgba(13,110,253,.25);border-color:#86b7fe}',
        '.osc-trigger{overflow:hidden;text-overflow:ellipsis;white-space:nowrap}',
        '.osc-drop{position:absolute;top:calc(100% + 2px);left:0;z-index:1055;min-width:280px}',
        '.osc-drop.drop-up{top:auto;bottom:calc(100% + 2px)}',
        '.osc-cal{border-collapse:collapse}',
        '.osc-cal th,.osc-cal td{padding:2px 1px;text-align:center;vertical-align:middle;line-height:1}',
        '.osc-cal thead th{font-size:.75rem}',
        '.osc-cal .cal-day{width:28px;height:28px;padding:0;font-size:.82rem;line-height:28px;border-radius:50%!important;border:none;background:transparent;color:inherit;transition:background .1s}',
        '.osc-cal .cal-day:hover:not(.btn-primary){background:var(--bs-secondary-bg)}',
        '.osc-cal .cal-day.btn-primary{background:var(--bs-primary);color:#fff}',
        '.osc-hour-grid{display:grid;grid-template-columns:repeat(4,1fr);gap:.25rem}',
        '.osc-dt-tabs .btn{font-size:.8rem}',
        '.osc-drop:not(.d-none){animation:mhDropIn .12s ease-out}',
        '@keyframes mhDropIn{from{opacity:0;transform:translateY(-4px)}to{opacity:1;transform:translateY(0)}}'
    ].join('');
    document.head.appendChild(s);
}());

window.MhPickers = (function () {
    'use strict';

    // ── Constants ─────────────────────────────────────────────────────────────
    // In the language of the page. The words come from the page (templates/element/script_text.php);
    // the names of months and days, the order of a date and the clock are the browser's own.
    const LANG = document.documentElement.lang || 'en';
    const said = window.oscText || {};
    const T = function (text) { return said[text] || text; };
    const shows = function (options) { return new Intl.DateTimeFormat(LANG, options); };
    const MONTHS = Array.from({ length: 12 }, (_, m) => shows({ month: 'long' }).format(new Date(2023, m, 1)));
    // 1 January 2023 was a Sunday.
    const DAYS_ABBR = Array.from({ length: 7 }, (_, d) =>
        shows({ weekday: 'short' }).format(new Date(2023, 0, 1 + d)).slice(0, 2));
    const H24 = !shows({ hour: 'numeric' }).resolvedOptions().hour12;

    // Inline SVG icons — avoids reliance on Bootstrap Icons font loading
    const SVG_CAL = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M14 0H2a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V2a2 2 0 0 0-2-2zM1 3.857C1 3.384 1.448 3 2 3h12c.552 0 1 .384 1 .857v10.286c0 .473-.448.857-1 .857H2c-.552 0-1-.384-1-.857V3.857z"/><path d="M6.5 7a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm-9 3a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm-9 3a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2z"/></svg>';
    const SVG_CLK = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M8 3.5a.5.5 0 0 0-1 0V9a.5.5 0 0 0 .252.434l3.5 2a.5.5 0 0 0 .496-.868L8 8.71V3.5z"/><path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16zm7-8A7 7 0 1 1 1 8a7 7 0 0 1 14 0z"/></svg>';
    const SVG_DT  = '<svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" fill="currentColor" viewBox="0 0 16 16"><path d="M11 7.5a.5.5 0 0 1 .5-.5h1a.5.5 0 0 1 .5.5v1a.5.5 0 0 1-.5.5h-1a.5.5 0 0 1-.5-.5v-1z"/><path d="M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5zM2 2a1 1 0 0 0-1 1v11a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V3a1 1 0 0 0-1-1H2zm13 2H1v2h14V4z"/></svg>';
    // Smaller variants with right-margin for use inside button labels
    const SVG_CAL_SM = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" style="vertical-align:middle;margin-right:.25rem" viewBox="0 0 16 16"><path d="M14 0H2a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V2a2 2 0 0 0-2-2zM1 3.857C1 3.384 1.448 3 2 3h12c.552 0 1 .384 1 .857v10.286c0 .473-.448.857-1 .857H2c-.552 0-1-.384-1-.857V3.857z"/><path d="M6.5 7a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm-9 3a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm-9 3a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2zm3 0a1 1 0 1 0 0-2 1 1 0 0 0 0 2z"/></svg>';
    const SVG_CLK_SM = '<svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" fill="currentColor" style="vertical-align:middle;margin-right:.25rem" viewBox="0 0 16 16"><path d="M8 3.5a.5.5 0 0 0-1 0V9a.5.5 0 0 0 .252.434l3.5 2a.5.5 0 0 0 .496-.868L8 8.71V3.5z"/><path d="M8 16A8 8 0 1 0 8 0a8 8 0 0 0 0 16zm7-8A7 7 0 1 1 1 8a7 7 0 0 1 14 0z"/></svg>';

    // ── Tiny helpers ──────────────────────────────────────────────────────────
    function pad(n) { return String(n).padStart(2, '0'); }

    function fmtDateDisp(y, m, d) {
        return shows({ year: 'numeric', month: 'long', day: 'numeric' }).format(new Date(y, m, d));
    }
    function fmtTimeDisp(h24, min) {
        return shows({ hour: H24 ? '2-digit' : 'numeric', minute: '2-digit' }).format(new Date(2023, 0, 1, h24, min));
    }

    // ── Global close ──────────────────────────────────────────────────────────
    function closeAll() {
        document.querySelectorAll('.osc-drop:not(.d-none)')
            .forEach(d => d.classList.add('d-none'));
    }
    document.addEventListener('click', closeAll);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeAll();
    });

    // ── Detect form-control-sm on the original input ──────────────────────────
    function isSm(input) {
        return input.classList.contains('form-control-sm');
    }

    // ── Position a dropdown below (or above) its trigger ─────────────────────
    function positionDrop(trigger, drop) {
        const rect = trigger.getBoundingClientRect();
        const spaceBelow = window.innerHeight - rect.bottom;
        if (spaceBelow < 320 && rect.top > 320) {
            drop.classList.add('drop-up');
        } else {
            drop.classList.remove('drop-up');
        }
    }

    // ── Build wrapper + trigger + drop shell around an input ─────────────────
    function buildShell(input, icon, placeholder) {
        const sm      = isSm(input);
        const wrapper = document.createElement('div');
        wrapper.className = 'osc-picker-wrap';

        // Keep original input in DOM (hidden) so name/value submits correctly
        input.setAttribute('type', 'hidden');
        input.parentNode.insertBefore(wrapper, input);
        wrapper.appendChild(input);

        // Trigger: input-group with icon + button styled as form-control
        const group = document.createElement('div');
        group.className = 'input-group' + (sm ? ' input-group-sm' : '');
        group.innerHTML =
            '<span class="input-group-text">' + icon + '</span>' +
            '<button type="button" class="form-control osc-trigger">' +
            '<span class="osc-disp text-muted">' + placeholder + '</span>' +
            '</button>';
        wrapper.appendChild(group);

        // Dropdown shell
        const drop = document.createElement('div');
        drop.className = 'osc-drop card shadow d-none';
        wrapper.appendChild(drop);

        return { group, trigger: group.querySelector('.osc-trigger'), drop };
    }

    // ══════════════════════════════════════════════════════════════════════════
    // Calendar renderer (shared by DatePicker and DateTimePicker)
    // ══════════════════════════════════════════════════════════════════════════
    // Parse an input's min/max="YYYY-MM-DD" attributes into comparable bounds.
    function dateBounds(input) {
        function parse(v) {
            if (!v || !/^\d{4}-\d{2}-\d{2}/.test(v)) { return null; }
            const p = v.split('-').map(Number);
            return { y: p[0], m: p[1] - 1, d: p[2], num: p[0] * 10000 + p[1] * 100 + p[2] };
        }
        return { min: parse(input.getAttribute('min')), max: parse(input.getAttribute('max')) };
    }

    function renderCalHTML(vy, vm, sy, sm2, sd, bounds) {
        const minB = (bounds && bounds.min) || null;
        const maxB = (bounds && bounds.max) || null;
        const firstDay    = new Date(vy, vm, 1).getDay();
        const daysInMonth = new Date(vy, vm + 1, 0).getDate();
        const daysInPrev  = new Date(vy, vm, 0).getDate();

        let headers = '';
        DAYS_ABBR.forEach(d => { headers += '<th>' + d + '</th>'; });

        let rows = '<tr>';
        let col  = 0;
        for (let i = 0; i < firstDay; i++, col++) {
            rows += '<td class="text-muted opacity-25">' + (daysInPrev - firstDay + i + 1) + '</td>';
        }
        for (let d = 1; d <= daysInMonth; d++, col++) {
            if (col > 0 && col % 7 === 0) rows += '</tr><tr>';
            const dnum = vy * 10000 + (vm + 1) * 100 + d;
            const outOfRange = (minB && dnum < minB.num) || (maxB && dnum > maxB.num);
            const sel = sy === vy && sm2 === vm && sd === d;
            let cls = sel ? 'cal-day btn-primary' : 'cal-day';
            const extra = outOfRange ? ' disabled style="opacity:.3;cursor:not-allowed"' : '';
            rows += '<td><button type="button" class="' + cls + '" data-day="' + d + '"' + extra + '>' + d + '</button></td>';
        }
        let trail = 1;
        while (col % 7 !== 0) { rows += '<td class="text-muted opacity-25">' + trail++ + '</td>'; col++; }
        rows += '</tr>';

        // Month + year dropdowns let the user jump straight to any year/month
        // (e.g. a date of birth 40 years ago) instead of stepping month by month.
        // The year range honours the input's min/max, so a DOB field (max=today)
        // never offers future years.
        const nowY = new Date().getFullYear();
        let yHi = maxB ? maxB.y : nowY + 10;
        let yLo = minB ? minB.y : nowY - 100;
        if (vy > yHi) yHi = vy;   // always include the currently-viewed year
        if (vy < yLo) yLo = vy;
        let monthOpts = '';
        for (let mo = 0; mo < 12; mo++) {
            monthOpts += '<option value="' + mo + '"' + (mo === vm ? ' selected' : '') + '>' + MONTHS[mo] + '</option>';
        }
        let yearOpts = '';
        for (let yr = yHi; yr >= yLo; yr--) {
            yearOpts += '<option value="' + yr + '"' + (yr === vy ? ' selected' : '') + '>' + yr + '</option>';
        }

        return '<div class="d-flex justify-content-between align-items-center mb-2 px-1 gap-1">' +
               '<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 cal-prev">&lsaquo;</button>' +
               '<div class="d-flex gap-1 flex-grow-1 justify-content-center">' +
               '<select class="form-select form-select-sm cal-month" style="width:auto" aria-label="' + T('Month') + '">' + monthOpts + '</select>' +
               '<select class="form-select form-select-sm cal-year" style="width:auto" aria-label="' + T('Year') + '">' + yearOpts + '</select>' +
               '</div>' +
               '<button type="button" class="btn btn-sm btn-outline-secondary py-0 px-2 cal-next">&rsaquo;</button>' +
               '</div>' +
               '<table class="osc-cal w-100">' +
               '<thead><tr>' + headers + '</tr></thead>' +
               '<tbody>' + rows + '</tbody>' +
               '</table>';
    }

    // Bind the calendar header's month/year <select>s. apply(year, month) updates
    // the viewed year/month and re-renders. stopPropagation keeps the document
    // click-to-close handler from swallowing the interaction.
    function bindCalSelects(drop, apply) {
        const ms = drop.querySelector('.cal-month');
        const ys = drop.querySelector('.cal-year');
        if (!ms || !ys) { return; }
        [ms, ys].forEach(function (s) {
            s.addEventListener('click', function (e) { e.stopPropagation(); });
            s.addEventListener('change', function (e) {
                e.stopPropagation();
                apply(parseInt(ys.value, 10), parseInt(ms.value, 10));
            });
        });
    }

    // ══════════════════════════════════════════════════════════════════════════
    // Time panel renderer (shared by TimePicker and DateTimePicker)
    // ══════════════════════════════════════════════════════════════════════════
    function renderTimeHTML(selH, selM, selAmPm) {
        const PRESETS   = [0, 15, 30, 45];
        const isCustom  = selM !== null && !PRESETS.includes(selM);

        // Hour grid 1-12, 4 per row; 0-23, 6 per row, where the clock has 24 hours
        let hourBtns = '';
        const chosen = H24 && selH !== null ? (selH % 12) + (selAmPm === 'PM' ? 12 : 0) : selH;
        for (let h = H24 ? 0 : 1; h <= (H24 ? 23 : 12); h++) {
            const act = chosen === h ? 'btn-primary' : 'btn-outline-secondary';
            hourBtns += '<button type="button" class="btn btn-sm ' + act + ' time-h" data-h="' + h + '">' + h + '</button>';
        }

        // Minute presets + custom input
        let minBtns = '';
        PRESETS.forEach(function (m) {
            const act = (selM === m && !isCustom) ? 'btn-primary' : 'btn-outline-secondary';
            minBtns += '<button type="button" class="btn btn-sm ' + act + ' time-m" data-m="' + m + '">' + pad(m) + '</button>';
        });
        const customVal = isCustom ? selM : '';

        // AM/PM
        const amAct = selAmPm === 'AM' ? 'btn-primary' : 'btn-outline-secondary';
        const pmAct = selAmPm === 'PM' ? 'btn-primary' : 'btn-outline-secondary';

        // Preview line
        let preview = '<span class="text-muted">\u2014</span>';
        if (selH !== null && selM !== null) {
            const h24 = selAmPm === 'PM' ? (selH % 12) + 12 : (selH % 12);
            preview = '<span class="fw-semibold">' + fmtTimeDisp(h24, selM) + '</span>';
        }

        return '<div class="mb-2">' +
               '<div class="small text-muted fw-semibold mb-1">' + T('Hour') + '</div>' +
               '<div class="osc-hour-grid"' + (H24 ? ' style="grid-template-columns:repeat(6,1fr)"' : '') + '>' + hourBtns + '</div>' +
               '</div>' +
               '<div class="mb-2">' +
               '<div class="small text-muted fw-semibold mb-1">' + T('Minute') + '</div>' +
               '<div class="d-flex flex-wrap gap-1 align-items-center">' + minBtns +
               '<input type="number" class="form-control form-control-sm time-custom" min="0" max="59"' +
               ' style="width:4.2rem" placeholder="…" value="' + customVal + '">' +
               '</div></div>' +
               '<div class="gap-2 mb-2 ' + (H24 ? 'd-none' : 'd-flex') + '">' +
               '<button type="button" class="btn btn-sm ' + amAct + ' flex-grow-1 time-ap" data-ap="AM">AM</button>' +
               '<button type="button" class="btn btn-sm ' + pmAct + ' flex-grow-1 time-ap" data-ap="PM">PM</button>' +
               '</div>' +
               '<hr class="my-2">' +
               '<div class="d-flex justify-content-between align-items-center">' +
               '<div class="small">' + preview + '</div>' +
               '<div class="d-flex gap-2">' +
               '<button type="button" class="btn btn-sm btn-outline-secondary time-clear">' + T('Clear') + '</button>' +
               '<button type="button" class="btn btn-sm btn-primary time-ok">' + T('OK') + '</button>' +
               '</div></div>';
    }

    // ── Bind time-panel events; calls onChange(h24str "HH:MM") or onClear() ──
    function bindTimeEvents(drop, state, onChange, onClear) {
        // Stop clicks inside the panel from bubbling (closing the dropdown)
        drop.addEventListener('click', function (e) { e.stopPropagation(); });

        drop.querySelectorAll('.time-h').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const h = parseInt(btn.dataset.h, 10);
                state.h = h;
                if (H24) {
                    state.h = h % 12 || 12;
                    state.ampm = h >= 12 ? 'PM' : 'AM';
                }
                onChange(state);
            });
        });
        drop.querySelectorAll('.time-m').forEach(function (btn) {
            btn.addEventListener('click', function () {
                state.m = parseInt(btn.dataset.m);
                onChange(state);
            });
        });
        const customIn = drop.querySelector('.time-custom');
        customIn.addEventListener('click', function (e) { e.stopPropagation(); });
        var customTimer = null;
        customIn.addEventListener('input', function () {
            const v = parseInt(customIn.value);
            if (!isNaN(v) && v >= 0 && v <= 59) {
                state.m = v;
                clearTimeout(customTimer);
                customTimer = setTimeout(function () { onChange(state); }, 600);
            }
        });
        drop.querySelectorAll('.time-ap').forEach(function (btn) {
            btn.addEventListener('click', function () {
                state.ampm = btn.dataset.ap;
                onChange(state);
            });
        });
        drop.querySelector('.time-clear').addEventListener('click', function () {
            state.h = null; state.m = null; state.ampm = 'AM';
            onClear();
        });
        drop.querySelector('.time-ok').addEventListener('click', function () {
            if (state.h !== null && state.m !== null) {
                const h24 = state.ampm === 'PM' ? (state.h % 12) + 12 : (state.h % 12);
                onChange(state, true); // true = commit
            }
        });
    }

    // ══════════════════════════════════════════════════════════════════════════
    // DatePicker
    // ══════════════════════════════════════════════════════════════════════════
    function DatePicker(input) {
        const shell = buildShell(input, SVG_CAL, T('Select date…'));
        const { group, trigger, drop } = shell;

        let vy = new Date().getFullYear(), vm = new Date().getMonth();
        let sy = null, sm = null, sd = null;
        const bounds = dateBounds(input);

        function updateDisp() {
            const el = trigger.querySelector('.osc-disp');
            if (sy !== null) {
                el.textContent = fmtDateDisp(sy, sm, sd);
                el.classList.remove('text-muted');
            } else {
                el.textContent = T('Select date…');
                el.classList.add('text-muted');
            }
        }

        function render() {
            drop.innerHTML = '<div class="p-2">' + renderCalHTML(vy, vm, sy, sm, sd, bounds) + '</div>';
            drop.querySelector('.cal-prev').addEventListener('click', function (e) {
                e.stopPropagation();
                if (--vm < 0) { vm = 11; vy--; }
                render();
            });
            drop.querySelector('.cal-next').addEventListener('click', function (e) {
                e.stopPropagation();
                if (++vm > 11) { vm = 0; vy++; }
                render();
            });
            bindCalSelects(drop, function (y, m) { vy = y; vm = m; render(); });
            drop.querySelectorAll('.cal-day').forEach(function (btn) {
                btn.addEventListener('click', function (e) {
                    e.stopPropagation();
                    sd = parseInt(btn.dataset.day); sy = vy; sm = vm;
                    input.value = vy + '-' + pad(vm + 1) + '-' + pad(sd);
                    updateDisp();
                    drop.classList.add('d-none');
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                });
            });
        }

        // Parse existing value
        const v = input.value;
        if (v && /^\d{4}-\d{2}-\d{2}/.test(v)) {
            const parts = v.split('-').map(Number);
            sy = parts[0]; sm = parts[1] - 1; sd = parts[2];
            vy = sy; vm = sm;
            updateDisp();
        }
        render();

        // Allow external code to update the picker display after setting input.value
        input._mhSync = function () {
            const nv = input.value;
            if (nv && /^\d{4}-\d{2}-\d{2}/.test(nv)) {
                const parts = nv.split('-').map(Number);
                sy = parts[0]; sm = parts[1] - 1; sd = parts[2];
                vy = sy; vm = sm;
            } else {
                sy = null; sm = null; sd = null;
                vy = new Date().getFullYear(); vm = new Date().getMonth();
            }
            updateDisp(); render();
        };

        trigger.addEventListener('click', function (e) {
            e.stopPropagation();
            const isOpen = !drop.classList.contains('d-none');
            closeAll();
            if (!isOpen) { positionDrop(group, drop); drop.classList.remove('d-none'); }
        });
    }

    // ══════════════════════════════════════════════════════════════════════════
    // TimePicker
    // ══════════════════════════════════════════════════════════════════════════
    function TimePicker(input) {
        const shell = buildShell(input, SVG_CLK, T('Select time…'));
        const { group, trigger, drop } = shell;

        const state = { h: null, m: null, ampm: 'AM' };

        function updateDisp() {
            const el = trigger.querySelector('.osc-disp');
            if (state.h !== null && state.m !== null) {
                const h24 = state.ampm === 'PM' ? (state.h % 12) + 12 : (state.h % 12);
                el.textContent = fmtTimeDisp(h24, state.m);
                el.classList.remove('text-muted');
            } else {
                el.textContent = T('Select time…');
                el.classList.add('text-muted');
            }
        }

        function render() {
            drop.innerHTML = '<div class="p-3" style="min-width:240px">' +
                renderTimeHTML(state.h, state.m, state.ampm) + '</div>';
            bindTimeEvents(drop, state,
                function (s, commit) {
                    if (commit) {
                        const h24 = s.ampm === 'PM' ? (s.h % 12) + 12 : (s.h % 12);
                        input.value = pad(h24) + ':' + pad(s.m);
                        updateDisp();
                        drop.classList.add('d-none');
                        input.dispatchEvent(new Event('change', { bubbles: true }));
                    } else {
                        render();
                    }
                },
                function () { // clear
                    input.value = '';
                    updateDisp();
                    drop.classList.add('d-none');
                    input.dispatchEvent(new Event('change', { bubbles: true }));
                }
            );
        }

        // Parse existing value
        const v = input.value;
        if (v && /^\d{2}:\d{2}/.test(v)) {
            const parts = v.split(':').map(Number);
            const h = parts[0];
            state.h    = h % 12 || 12;
            state.m    = parts[1];
            state.ampm = h >= 12 ? 'PM' : 'AM';
            updateDisp();
        }
        render();

        // Allow external code to update the picker display after setting input.value
        input._mhSync = function () {
            const nv = input.value;
            if (nv && /^\d{2}:\d{2}/.test(nv)) {
                const parts = nv.split(':').map(Number);
                const h = parts[0];
                state.h    = h % 12 || 12;
                state.m    = parts[1];
                state.ampm = h >= 12 ? 'PM' : 'AM';
            } else {
                state.h = null; state.m = null; state.ampm = 'AM';
            }
            updateDisp();
            render();
        };

        trigger.addEventListener('click', function (e) {
            e.stopPropagation();
            const isOpen = !drop.classList.contains('d-none');
            closeAll();
            if (!isOpen) { positionDrop(group, drop); drop.classList.remove('d-none'); }
        });
    }

    // ══════════════════════════════════════════════════════════════════════════
    // DateTimePicker
    // ══════════════════════════════════════════════════════════════════════════
    function DateTimePicker(input) {
        const shell = buildShell(input, SVG_DT, T('Select date & time…'));
        const { group, trigger, drop } = shell;

        // Parsed state
        let dateVal = ''; // YYYY-MM-DD
        let vy = new Date().getFullYear(), vm = new Date().getMonth();
        let sy = null, sm = null, sd = null;
        const bounds = dateBounds(input);
        const timeState = { h: null, m: null, ampm: 'AM' };

        function h24fromState() {
            if (timeState.h === null) return null;
            return timeState.ampm === 'PM' ? (timeState.h % 12) + 12 : (timeState.h % 12);
        }

        function updateHiddenAndDisp() {
            const dispEl = trigger.querySelector('.osc-disp');
            if (sy !== null) {
                dateVal = sy + '-' + pad(sm + 1) + '-' + pad(sd);
                let txt = fmtDateDisp(sy, sm, sd);
                const h24 = h24fromState();
                if (h24 !== null && timeState.m !== null) {
                    txt += ', ' + fmtTimeDisp(h24, timeState.m);
                    input.value = dateVal + 'T' + pad(h24) + ':' + pad(timeState.m);
                } else {
                    input.value = dateVal + 'T00:00';
                }
                dispEl.textContent = txt;
                dispEl.classList.remove('text-muted');
            } else {
                input.value = '';
                dispEl.textContent = T('Select date & time…');
                dispEl.classList.add('text-muted');
            }
            input.dispatchEvent(new Event('change', { bubbles: true }));
        }

        // ── Date tab ─────────────────────────────────────────────────────────
        function renderDateTab() {
            const timeBtnCls = dateVal
                ? 'btn btn-sm btn-outline-secondary flex-grow-1 dt-tab-time'
                : 'btn btn-sm btn-outline-secondary flex-grow-1 dt-tab-time disabled';
            drop.innerHTML =
                '<div class="p-2">' +
                '<div class="d-flex gap-1 mb-3 osc-dt-tabs">' +
                '<button type="button" class="btn btn-sm btn-primary flex-grow-1 dt-tab-date">' +
                SVG_CAL_SM + T('Date') + '</button>' +
                '<button type="button" class="' + timeBtnCls + '">' +
                SVG_CLK_SM + T('Time') + '</button>' +
                '</div>' +
                renderCalHTML(vy, vm, sy, sm, sd, bounds) +
                '<div class="d-flex justify-content-end mt-2">' +
                '<button type="button" class="btn btn-sm btn-outline-secondary dt-clear">' + T('Clear') + '</button>' +
                '</div></div>';

            drop.addEventListener('click', function (e) { e.stopPropagation(); });

            drop.querySelector('.cal-prev').addEventListener('click', function () {
                if (--vm < 0) { vm = 11; vy--; }
                renderDateTab();
            });
            drop.querySelector('.cal-next').addEventListener('click', function () {
                if (++vm > 11) { vm = 0; vy++; }
                renderDateTab();
            });
            bindCalSelects(drop, function (y, m) { vy = y; vm = m; renderDateTab(); });
            drop.querySelectorAll('.cal-day').forEach(function (btn) {
                btn.addEventListener('click', function () {
                    sd = parseInt(btn.dataset.day); sy = vy; sm = vm;
                    dateVal = sy + '-' + pad(sm + 1) + '-' + pad(sd);
                    updateHiddenAndDisp();
                    // Auto-advance to time tab after short delay so user sees selection
                    setTimeout(renderTimeTab, 80);
                });
            });
            drop.querySelector('.dt-tab-time').addEventListener('click', function () {
                if (dateVal) renderTimeTab();
            });
            drop.querySelector('.dt-clear').addEventListener('click', function () {
                sy = null; sm = null; sd = null; dateVal = '';
                timeState.h = null; timeState.m = null; timeState.ampm = 'AM';
                updateHiddenAndDisp();
                drop.classList.add('d-none');
            });
        }

        // ── Time tab ─────────────────────────────────────────────────────────
        function renderTimeTab() {
            const dateLabel = sy !== null ? fmtDateDisp(sy, sm, sd) : T('Date');
            drop.innerHTML =
                '<div class="p-3" style="min-width:240px">' +
                '<div class="d-flex gap-1 mb-3 osc-dt-tabs">' +
                '<button type="button" class="btn btn-sm btn-outline-secondary flex-grow-1 dt-tab-date">' +
                SVG_CAL_SM + dateLabel + '</button>' +
                '<button type="button" class="btn btn-sm btn-primary flex-grow-1 dt-tab-time">' +
                SVG_CLK_SM + T('Time') + '</button>' +
                '</div>' +
                renderTimeHTML(timeState.h, timeState.m, timeState.ampm) +
                '</div>';

            drop.addEventListener('click', function (e) { e.stopPropagation(); });
            drop.querySelector('.dt-tab-date').addEventListener('click', renderDateTab);

            bindTimeEvents(drop, timeState,
                function (s, commit) {
                    if (commit) {
                        updateHiddenAndDisp();
                        drop.classList.add('d-none');
                    } else {
                        renderTimeTab();
                    }
                },
                function () { // clear time only
                    timeState.h = null; timeState.m = null; timeState.ampm = 'AM';
                    updateHiddenAndDisp();
                    drop.classList.add('d-none');
                }
            );
        }

        // Allow external code to resync display after directly setting input.value
        input._mhSync = function () {
            const nv = input.value;
            if (nv) {
                const norm2 = nv.replace(' ', 'T');
                const [dp2, tp2] = norm2.split('T');
                if (dp2 && /^\d{4}-\d{2}-\d{2}$/.test(dp2)) {
                    const p = dp2.split('-').map(Number);
                    sy = p[0]; sm = p[1] - 1; sd = p[2]; dateVal = dp2; vy = sy; vm = sm;
                }
                if (tp2) {
                    const tp2parts = tp2.substring(0, 5).split(':').map(Number);
                    const h = tp2parts[0];
                    timeState.h = h % 12 || 12; timeState.m = tp2parts[1]; timeState.ampm = h >= 12 ? 'PM' : 'AM';
                }
            } else {
                sy = null; sm = null; sd = null; dateVal = '';
                timeState.h = null; timeState.m = null; timeState.ampm = 'AM';
            }
            updateHiddenAndDisp(); renderDateTab();
        };

        // Parse existing value  e.g. "2026-04-05T09:30" or "2026-04-05 09:30:00"
        const v = input.value;
        if (v) {
            const norm = v.replace(' ', 'T');
            const [dp, tp] = norm.split('T');
            if (dp && /^\d{4}-\d{2}-\d{2}$/.test(dp)) {
                const parts = dp.split('-').map(Number);
                sy = parts[0]; sm = parts[1] - 1; sd = parts[2];
                dateVal = dp; vy = sy; vm = sm;
            }
            if (tp) {
                const tParts = tp.substring(0, 5).split(':').map(Number);
                const h = tParts[0];
                timeState.h    = h % 12 || 12;
                timeState.m    = tParts[1];
                timeState.ampm = h >= 12 ? 'PM' : 'AM';
            }
            updateHiddenAndDisp();
        }

        renderDateTab();

        trigger.addEventListener('click', function (e) {
            e.stopPropagation();
            const isOpen = !drop.classList.contains('d-none');
            closeAll();
            if (!isOpen) {
                positionDrop(group, drop);
                drop.classList.remove('d-none');
            }
        });
    }

    // ══════════════════════════════════════════════════════════════════════════
    // Public: init(container)
    // ══════════════════════════════════════════════════════════════════════════
    function init(container) {
        container = container || document;

        container.querySelectorAll('input[type="date"]:not(.osc-done)').forEach(function (el) {
            el.classList.add('osc-done');
            new DatePicker(el);
        });
        container.querySelectorAll('input[type="time"]:not(.osc-done)').forEach(function (el) {
            el.classList.add('osc-done');
            new TimePicker(el);
        });
        container.querySelectorAll('input[type="datetime-local"]:not(.osc-done)').forEach(function (el) {
            el.classList.add('osc-done');
            new DateTimePicker(el);
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', function () { init(document); });
    } else {
        init(document);
    }

    return { init: init };
}());
