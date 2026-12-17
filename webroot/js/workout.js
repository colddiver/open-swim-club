/**
 * Workout builder — Bootstrap 5, CakePHP 5.
 * Serialises the entire workout DOM to JSON on form submit.
 * No positional index tracking; delete any row without bugs.
 */
(function () {
  'use strict';

  // The words come from the page (templates/element/workoutform.php), in its language. A workout keeps
  // the place of a stroke, a modifier or a pace in its list: the order is WorkoutFormat's.
  const said = window.oscText || {};
  const T = text => said[text] || text;
  const STROKES = [
    T('Free'), T('Back'), T('Breast'), T('Fly'), T('IM'), T('IM Order'), T('Reverse IM'),
    T('Reverse IM Order'), T('Choice'), T('Stroke'), T('Sculling'),
  ];
  const STROKE_MODS = [
    '—', T('Kick'), T('Drill'), T('Pull'), T('Easy'),
  ];
  const PACES = [
    '—', T('Easy'), T('Moderate'), T('Fast'), T('Sprint'), T('Easy → Fast'), T('Fast → Easy'),
  ];
  const SECTIONS    = ['warmup','mainset','cooldown'];

  // ── DOM helpers ───────────────────────────────────────────────────────────

  function mkEl(tag, attrs = {}) {
    const e = document.createElement(tag);
    Object.entries(attrs).forEach(([k, v]) => {
      if (k === 'class') e.className = v;
      else if (k === 'html')  e.innerHTML  = v;
      else if (k === 'text')  e.textContent = v;
      else e.setAttribute(k, v);
    });
    return e;
  }

  function mkSelect(options, selectedVal = 0) {
    const s = mkEl('select', { class: 'form-select form-select-sm' });
    options.forEach((label, i) => {
      const o = mkEl('option', { value: String(i), text: label });
      if (i === Number(selectedVal)) o.selected = true;
      s.appendChild(o);
    });
    return s;
  }

  function mkNum(placeholder, value, extraClass = '') {
    const i = mkEl('input', {
      type: 'number',
      class: `form-control form-control-sm${extraClass ? ' ' + extraClass : ''}`,
      placeholder,
      min: '0',
    });
    if (value !== '' && value != null) i.value = value;
    return i;
  }

  function mkTimeWrap(mmVal, ssVal, mmClass, ssClass) {
    const wrap = mkEl('div', { class: 'd-flex align-items-center gap-1' });
    const mm = mkNum('mm', mmVal, mmClass);
    const ss = mkNum('ss', ssVal, ssClass);
    mm.style.width = '52px'; ss.style.width = '52px';
    mm.max = '59'; ss.max = '59';
    wrap.appendChild(mm);
    wrap.appendChild(document.createTextNode(':'));
    wrap.appendChild(ss);
    return wrap;
  }

  // ── Item row ──────────────────────────────────────────────────────────────

  function makeItemRow(item = {}) {
    const tr = mkEl('tr', { class: 'wo-item-row align-middle' });

    // Delete
    const delBtn = mkEl('button', { type: 'button', class: 'btn btn-sm btn-outline-danger py-0 px-1', html: '<i class="bi bi-x-lg"></i>' });
    delBtn.addEventListener('click', () => { tr.remove(); updateDistances(); });
    const tdDel = mkEl('td'); tdDel.appendChild(delBtn); tr.appendChild(tdDel);

    // Repetitions of this item alone (the 4x25 inside a 2x series); absent before, so 1
    const repInput = mkNum('1', item.repetitions ?? 1, 'wo-item-rep');
    repInput.style.width = '55px'; repInput.min = '1';
    repInput.addEventListener('input', updateDistances);
    const tdRep = mkEl('td');
    const repWrap = mkEl('div', { class: 'd-flex align-items-center gap-1' });
    repWrap.appendChild(repInput);
    repWrap.appendChild(document.createTextNode('×'));
    tdRep.appendChild(repWrap);
    tr.appendChild(tdRep);

    // Distance
    const distInput = mkNum('m', item.distance ?? '', 'wo-dist');
    distInput.style.width = '65px';
    distInput.addEventListener('input', updateDistances);
    const tdDist = mkEl('td');
    const distWrap = mkEl('div', { class: 'd-flex align-items-center gap-1' });
    distWrap.appendChild(distInput);
    distWrap.appendChild(document.createTextNode('m'));
    tdDist.appendChild(distWrap);
    tr.appendChild(tdDist);

    // Stroke + Mod (stacked)
    const strokeSel = mkSelect(STROKES, item.stroke ?? 0);
    strokeSel.classList.add('wo-stroke', 'mb-1');
    const modSel = mkSelect(STROKE_MODS, item.strokeMod ?? 0);
    modSel.classList.add('wo-mod');
    const tdStroke = mkEl('td');
    tdStroke.appendChild(strokeSel);
    tdStroke.appendChild(modSel);
    tr.appendChild(tdStroke);

    // Pace
    const paceSel = mkSelect(PACES, item.pace ?? 0);
    paceSel.classList.add('wo-pace');
    const tdPace = mkEl('td'); tdPace.appendChild(paceSel); tr.appendChild(tdPace);

    // Time on
    const tdTime = mkEl('td');
    tdTime.appendChild(mkTimeWrap(item.timeMin ?? '', item.timeSec ?? '', 'wo-time-mm', 'wo-time-ss'));
    tr.appendChild(tdTime);

    // Rest
    const tdRest = mkEl('td');
    tdRest.appendChild(mkTimeWrap(item.restMin ?? '', item.restSec ?? '', 'wo-rest-mm', 'wo-rest-ss'));
    tr.appendChild(tdRest);

    // Instructions
    const instrInput = mkEl('input', { type: 'text', class: 'form-control form-control-sm wo-instr', placeholder: T('Instructions…') });
    instrInput.style.minWidth = '100px';
    if (item.instructions) instrInput.value = item.instructions;
    const tdInstr = mkEl('td'); tdInstr.appendChild(instrInput); tr.appendChild(tdInstr);

    return tr;
  }

  // ── Series card ───────────────────────────────────────────────────────────

  function makeSeriesCard(series = {}) {
    const card = mkEl('div', { class: 'card mb-2 wo-series' });

    // Header
    const header = mkEl('div', { class: 'card-header py-2 d-flex align-items-center gap-2 flex-wrap' });

    const repInput = mkNum('1', series.repetitions ?? 1, 'wo-rep');
    repInput.style.width = '55px'; repInput.min = '1';
    repInput.addEventListener('input', updateDistances);

    const xLabel = mkEl('span', { class: 'fw-semibold', text: '×' });
    const restLabel = mkEl('span', { class: 'ms-auto text-muted small text-nowrap', text: T('Series rest:') });
    const restWrap = mkTimeWrap(series.restMin ?? '', series.restSec ?? '', 'wo-series-rest-mm', 'wo-series-rest-ss');

    const delBtn = mkEl('button', { type: 'button', class: 'btn btn-sm btn-outline-danger py-0 px-2', html: '<i class="bi bi-trash3"></i>' });
    delBtn.addEventListener('click', () => { card.remove(); updateDistances(); });

    [repInput, xLabel, restLabel, restWrap, delBtn].forEach(n => header.appendChild(n));
    card.appendChild(header);

    // Body: items table
    const body = mkEl('div', { class: 'card-body p-2' });
    const tableWrap = mkEl('div', { class: 'table-responsive' });
    const table = mkEl('table', { class: 'table table-sm table-bordered mb-2 align-middle' });

    const thead = mkEl('thead', { class: 'table-light' });
    const hrow = mkEl('tr');
    [
      '', T('Reps'), T('Dist.'), T('Stroke / Mod'), T('Pace'), T('Time on'), T('Item rest'), T('Instructions'),
    ].forEach(h => {
      hrow.appendChild(mkEl('th', { text: h, class: 'fw-normal text-nowrap' }));
    });
    thead.appendChild(hrow); table.appendChild(thead);

    const tbody = mkEl('tbody', { class: 'wo-items-body' });
    (series.items ?? []).forEach(item => tbody.appendChild(makeItemRow(item)));
    table.appendChild(tbody); tableWrap.appendChild(table); body.appendChild(tableWrap);

    const addItemBtn = mkEl('button', { type: 'button', class: 'btn btn-sm btn-outline-primary', html: '<i class="bi bi-plus-lg me-1"></i>' });
    addItemBtn.append(T('Add Item'));
    addItemBtn.addEventListener('click', () => {
      tbody.appendChild(makeItemRow());
    });
    body.appendChild(addItemBtn);

    card.appendChild(body);
    return card;
  }

  // ── Distance totals ───────────────────────────────────────────────────────

  function updateDistances() {
    let grand = 0;

    SECTIONS.forEach(key => {
      const section = document.querySelector(`[data-section="${key}"]`);
      if (!section) return;

      let sectionTotal = 0;
      section.querySelectorAll('.wo-series').forEach(card => {
        const rep = Math.max(1, parseInt(card.querySelector('.wo-rep')?.value) || 1);
        let dist = 0;
        card.querySelectorAll('.wo-item-row').forEach(row => {
          const times = Math.max(1, parseInt(row.querySelector('.wo-item-rep')?.value) || 1);
          dist += times * (parseInt(row.querySelector('.wo-dist')?.value) || 0);
        });
        sectionTotal += dist * rep;
      });

      const badge = section.querySelector('.wo-section-distance');
      if (badge) badge.textContent = sectionTotal + ' m';

      const emptyMsg = section.querySelector('.wo-empty-msg');
      if (emptyMsg) emptyMsg.style.display = section.querySelectorAll('.wo-series').length ? 'none' : '';

      grand += sectionTotal;
    });

    const totalEl = document.getElementById('wo-total-distance');
    if (totalEl) totalEl.textContent = grand + ' m';

    const distField = document.getElementById('distance');
    if (distField) distField.value = grand;
  }

  // ── Serialise ─────────────────────────────────────────────────────────────

  function serializeWorkout() {
    const out = {};
    SECTIONS.forEach(key => {
      const section = document.querySelector(`[data-section="${key}"]`);
      out[key] = [];
      section?.querySelectorAll('.wo-series').forEach(card => {
        const s = {
          repetitions: parseInt(card.querySelector('.wo-rep')?.value) || 1,
          restMin: card.querySelector('.wo-series-rest-mm')?.value ?? '',
          restSec: card.querySelector('.wo-series-rest-ss')?.value ?? '',
          items: [],
        };
        card.querySelectorAll('.wo-item-row').forEach(row => {
          s.items.push({
            repetitions:  Math.max(1, parseInt(row.querySelector('.wo-item-rep')?.value) || 1),
            distance:     parseInt(row.querySelector('.wo-dist')?.value) || 0,
            stroke:       parseInt(row.querySelector('.wo-stroke')?.value) || 0,
            strokeMod:    parseInt(row.querySelector('.wo-mod')?.value) || 0,
            pace:         parseInt(row.querySelector('.wo-pace')?.value) || 0,
            timeMin:      row.querySelector('.wo-time-mm')?.value ?? '',
            timeSec:      row.querySelector('.wo-time-ss')?.value ?? '',
            restMin:      row.querySelector('.wo-rest-mm')?.value ?? '',
            restSec:      row.querySelector('.wo-rest-ss')?.value ?? '',
            instructions: row.querySelector('.wo-instr')?.value ?? '',
          });
        });
        out[key].push(s);
      });
    });
    return out;
  }

  // ── Loading a whole workout ───────────────────────────────────────────────
  // For webroot/js/ai-workout.js: a workout built from a coach's shorthand or a photograph of the
  // board replaces what the builder holds, in the same format serializeWorkout() writes.

  window.workoutBuilder = {
    isEmpty() {
      return !document.querySelector('.wo-series');
    },
    load(data) {
      SECTIONS.forEach(key => {
        const list = document.querySelector(`[data-section="${key}"] .wo-series-list`);
        if (!list) return;
        list.replaceChildren();
        (data[key] ?? []).forEach(s => list.appendChild(makeSeriesCard(s)));
      });
      updateDistances();
    },
  };

  // ── Init ──────────────────────────────────────────────────────────────────

  document.addEventListener('DOMContentLoaded', () => {
    const initData = window.workoutInitData ?? {};

    SECTIONS.forEach(key => {
      const list = document.querySelector(`[data-section="${key}"] .wo-series-list`);
      if (!list) return;

      const addBtn = document.querySelector(`[data-section="${key}"] .wo-add-series`);
      addBtn?.addEventListener('click', () => {
        list.appendChild(makeSeriesCard());
        updateDistances();
      });

      (initData[key] ?? []).forEach(s => list.appendChild(makeSeriesCard(s)));
    });

    updateDistances();

    document.querySelector('form.workout-form')?.addEventListener('submit', () => {
      const jsonInput = document.getElementById('workout-json-data');
      if (jsonInput) jsonInput.value = JSON.stringify(serializeWorkout());
    });
  });
})();
