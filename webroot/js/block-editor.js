/*
 * The visual editor for widgets, theme blocks and menus.
 *
 * Reads its data from <script id="be-data"> (see templates/Admin/BlockEditor/edit.php and
 * templates/Admin/Cms/Menus/view.php) and works on one object, `state`:
 *
 *   { meta: {}, settings: { field: value }, items: [ { uid, type, fields: {}, items: [] } ] }
 *
 * A translated field's value is { values: { en: '', fr: '' }, key?, linked? }. The editor never
 * shows a key except for shared wording: the server names and writes the tokens on save.
 *
 * Everything is rebuilt from `state` after a change (the lists are short), so there is no second
 * copy of the truth in the DOM to fall out of step. On submit the whole state goes back as JSON in
 * the hidden `state` field.
 */
(function () {
    'use strict';

    var dataEl = document.getElementById('be-data');
    if (!dataEl) { return; }

    var DATA    = JSON.parse(dataEl.textContent);
    var schema  = DATA.schema;
    var state   = DATA.state;
    var LOCALES = DATA.locales;
    var S       = DATA.strings;
    var media   = DATA.media || [];
    var shared  = DATA.shared || [];

    var form      = document.getElementById('block-editor-form');
    var stateIn   = document.getElementById('block-editor-state');
    var listEl    = document.getElementById('be-items');
    var addEl     = document.getElementById('be-add');
    var settingsEl = document.getElementById('be-settings');
    var frame     = document.getElementById('be-preview');
    var dirty     = false;
    var previewLang = LOCALES[0];

    // ── Small helpers ────────────────────────────────────────────────────────

    function fmt(str) {
        var args = Array.prototype.slice.call(arguments, 1);
        return String(str).replace(/\{(\d+)\}/g, function (m, i) {
            return args[i] !== undefined ? args[i] : m;
        });
    }

    function el(tag, attrs, children) {
        var node = document.createElement(tag);
        Object.keys(attrs || {}).forEach(function (k) {
            if (k === 'class') { node.className = attrs[k]; }
            else if (k === 'text') { node.textContent = attrs[k]; }
            else if (k.indexOf('on') === 0) { node.addEventListener(k.slice(2), attrs[k]); }
            else if (attrs[k] !== null && attrs[k] !== undefined && attrs[k] !== false) { node.setAttribute(k, attrs[k] === true ? '' : attrs[k]); }
        });
        (children || []).forEach(function (c) {
            if (c === null || c === undefined) { return; }
            node.appendChild(typeof c === 'string' ? document.createTextNode(c) : c);
        });
        return node;
    }

    function icon(cls) {
        return el('i', { 'class': 'bi ' + cls, 'aria-hidden': 'true' });
    }

    function uid() {
        var out = '';
        var chars = 'abcdefghijklmnopqrstuvwxyz0123456789';
        for (var i = 0; i < 6; i++) { out += chars.charAt(Math.floor(Math.random() * chars.length)); }
        return out;
    }

    function clone(obj) {
        return JSON.parse(JSON.stringify(obj));
    }

    var fieldSeq = 0;
    function nextId(prefix) {
        fieldSeq++;
        return 'be-' + prefix + '-' + fieldSeq;
    }

    function blankValues() {
        var v = {};
        LOCALES.forEach(function (l) { v[l] = ''; });
        return v;
    }

    function sharedEntry(key) {
        for (var i = 0; i < shared.length; i++) {
            if (shared[i].key === key) { return shared[i]; }
        }
        return null;
    }

    function mediaByName(name) {
        for (var i = 0; i < media.length; i++) {
            if (media[i].name === name) { return media[i]; }
        }
        return null;
    }

    /** The first wording a translated field has, for a card's title. */
    function wordingOf(value) {
        if (!value || typeof value !== 'object') { return ''; }
        var values = value.values || {};
        for (var i = 0; i < LOCALES.length; i++) {
            if (values[LOCALES[i]]) { return String(values[LOCALES[i]]).replace(/<[^>]*>/g, ''); }
        }
        if (value.key) {
            var entry = sharedEntry(value.key);
            return entry && entry.value ? entry.value : '{{' + value.key + '}}';
        }
        return '';
    }

    function markDirty() {
        dirty = true;
        schedulePreview();
    }

    // ── Walking the state ────────────────────────────────────────────────────

    function listAt(path) {
        var list = state.items;
        for (var i = 0; i < path.length; i++) {
            list = list[path[i]].items;
        }
        return list;
    }

    function itemAt(path) {
        return listAt(path.slice(0, -1))[path[path.length - 1]];
    }

    function pathOf(str) {
        return str === '' ? [] : String(str).split('.').map(Number);
    }

    function elementDef(type) {
        return (schema.elements || {})[type] || null;
    }

    /** A new element, every field at its default. */
    function newItem(type) {
        var def = elementDef(type);
        var fields = {};
        (def.fields || []).forEach(function (f) {
            if (f.translated) { fields[f.name] = { values: blankValues() }; }
            else { fields[f.name] = f['default'] !== undefined ? f['default'] : ''; }
        });
        return { uid: uid(), type: type, fields: fields, items: [] };
    }

    /** A copy with new ids, and with its own wording detached from the original's tokens. */
    function duplicate(item) {
        var copy = clone(item);
        (function fresh(it) {
            it.uid = uid();
            delete it.id;
            var def = elementDef(it.type) || { fields: [] };
            def.fields.forEach(function (f) {
                var v = it.fields[f.name];
                if (f.translated && v && !v.linked) { delete v.key; }
            });
            (it.items || []).forEach(fresh);
        }(copy));
        return copy;
    }

    // ── The list of elements ─────────────────────────────────────────────────

    function summaryOf(item, index) {
        var def = elementDef(item.type);
        var text = def.summary ? wordingOf(item.fields[def.summary]) : '';
        return text || fmt(S.untitled, def.label, index + 1);
    }

    function renderList() {
        if (!listEl) { return; }
        listEl.innerHTML = '';
        renderInto(listEl, state.items, [], schema.root || []);
        if (!state.items.length) {
            listEl.appendChild(el('li', { 'class': 'list-group-item text-muted small be-empty', text: S.empty }));
        }
    }

    function renderInto(ul, items, parentPath, allowed) {
        ul.dataset.parent = parentPath.join('.');
        ul.dataset.allowed = allowed.join(',');
        items.forEach(function (item, i) {
            ul.appendChild(card(item, parentPath.concat([i]), items.length));
        });
    }

    function card(item, path, siblings) {
        var def = elementDef(item.type);
        var index = path[path.length - 1];
        var thumbName = def.thumb ? item.fields[def.thumb] : '';
        var thumb = thumbName ? mediaByName(thumbName) : null;

        var visual = thumb && thumb.image
            ? el('img', { src: thumb.src, alt: '', 'class': 'rounded flex-shrink-0', style: 'width:56px;height:38px;object-fit:cover' })
            : el('span', { 'class': 'd-inline-flex align-items-center justify-content-center rounded bg-body-secondary flex-shrink-0', style: 'width:38px;height:38px' }, [icon(def.icon || 'bi-square')]);

        var hidden = item.fields.is_visible === false;
        var title = el('div', { 'class': 'fw-semibold text-truncate' + (hidden ? ' text-muted text-decoration-line-through' : ''), text: summaryOf(item, index) });
        var sub = el('div', { 'class': 'small text-muted text-truncate', text: def.label });

        function btn(cls, label, handler, disabled) {
            return el('button', {
                type: 'button', 'class': 'btn btn-outline-secondary py-0 px-1', title: label, 'aria-label': label,
                disabled: disabled ? true : null,
                onclick: function (e) { e.stopPropagation(); handler(); }
            }, [icon(cls)]);
        }

        var tools = el('div', { 'class': 'btn-group btn-group-sm flex-shrink-0' }, [
            btn('bi-arrow-up', S.moveUp, function () { move(path, -1); }, index === 0),
            btn('bi-arrow-down', S.moveDown, function () { move(path, 1); }, index === siblings - 1),
            btn('bi-pencil', S.edit, function () { openItem(path); }),
            btn('bi-copy', S.duplicate, function () {
                var list = listAt(path.slice(0, -1));
                list.splice(index + 1, 0, duplicate(item));
                renderList();
                markDirty();
            }),
            btn('bi-trash', S.remove, function () {
                if (!window.confirm(fmt(S.confirmRemove, summaryOf(item, index)))) { return; }
                listAt(path.slice(0, -1)).splice(index, 1);
                renderList();
                markDirty();
            })
        ]);
        tools.lastChild.classList.replace('btn-outline-secondary', 'btn-outline-danger');

        var row = el('div', { 'class': 'd-flex align-items-center gap-2', style: 'cursor:pointer' }, [
            el('i', { 'class': 'bi bi-grip-vertical text-muted be-grip', style: 'cursor:grab', 'aria-hidden': 'true' }),
            visual,
            el('div', { 'class': 'flex-grow-1 overflow-hidden' }, [title, sub]),
            tools
        ]);
        row.addEventListener('click', function () { openItem(path); });

        var li = el('li', { 'class': 'list-group-item px-2 py-1 be-item', draggable: 'true' }, [row]);
        li.dataset.path = path.join('.');

        var children = path.length < (schema.maxDepth || 99) ? (def.children || []) : [];
        if (children.length) {
            var childList = el('ul', { 'class': 'list-group mt-1 ms-4 be-list be-children' });
            renderInto(childList, item.items || [], path, children);
            li.appendChild(childList);
            li.appendChild(addButtons(children, path, 'ms-4 mt-1 mb-1'));
        }
        return li;
    }

    function addButtons(types, parentPath, extra) {
        var wrap = el('div', { 'class': 'd-flex flex-wrap gap-2 ' + (extra || '') });
        types.forEach(function (type) {
            var def = elementDef(type);
            wrap.appendChild(el('button', {
                type: 'button', 'class': 'btn btn-sm btn-outline-primary',
                onclick: function () {
                    var list = listAt(parentPath);
                    var item = newItem(type);
                    list.push(item);
                    renderList();
                    markDirty();
                    openItem(parentPath.concat([list.length - 1]));
                }
            }, [icon('bi-plus-lg me-1'), def.add || fmt('{0} {1}', S.add, def.label)]));
        });
        if (schema.addMany && parentPath.length === 0) {
            wrap.appendChild(el('button', {
                type: 'button', 'class': 'btn btn-sm btn-outline-secondary',
                onclick: function () {
                    pickMedia(true, function (names) {
                        names.forEach(function (name) {
                            var item = newItem(schema.addMany.type);
                            item.fields[schema.addMany.field] = name;
                            state.items.push(item);
                        });
                        renderList();
                        markDirty();
                    });
                }
            }, [icon('bi-images me-1'), schema.addMany.label]));
        }
        return wrap;
    }

    function move(path, delta) {
        var list = listAt(path.slice(0, -1));
        var i = path[path.length - 1];
        var j = i + delta;
        if (j < 0 || j >= list.length) { return; }
        var tmp = list[i]; list[i] = list[j]; list[j] = tmp;
        renderList();
        markDirty();
    }

    // ── Drag and drop (between lists too, where the element type is allowed) ─

    var dragPath = null;

    if (listEl) {
        var container = listEl.parentNode;
        container.addEventListener('dragstart', function (e) {
            var li = e.target.closest('.be-item');
            if (!li) { return; }
            dragPath = pathOf(li.dataset.path);
            li.classList.add('opacity-50');
            e.dataTransfer.effectAllowed = 'move';
            try { e.dataTransfer.setData('text/plain', li.dataset.path); } catch (err) { /* IE */ }
            e.stopPropagation();
        });
        container.addEventListener('dragend', function () {
            dragPath = null;
            container.querySelectorAll('.be-item').forEach(function (li) {
                li.classList.remove('opacity-50', 'border-top', 'border-bottom', 'border-primary');
            });
        });
        container.addEventListener('dragover', function (e) {
            if (!dragPath) { return; }
            var target = dropTarget(e);
            container.querySelectorAll('.be-item').forEach(function (li) {
                li.classList.remove('border-top', 'border-bottom', 'border-primary');
            });
            if (!target) { return; }
            e.preventDefault();
            if (target.li) {
                target.li.classList.add('border-primary', target.after ? 'border-bottom' : 'border-top');
            }
        });
        container.addEventListener('drop', function (e) {
            if (!dragPath) { return; }
            var target = dropTarget(e);
            if (!target) { return; }
            e.preventDefault();
            var from = listAt(dragPath.slice(0, -1));
            var fromIndex = dragPath[dragPath.length - 1];
            var moving = from[fromIndex];
            var to = listAt(target.parent);
            var toIndex = target.index;
            // Removing first shifts the indexes after it in the same list.
            if (from === to && fromIndex < toIndex) { toIndex--; }
            from.splice(fromIndex, 1);
            to.splice(toIndex, 0, moving);
            dragPath = null;
            renderList();
            markDirty();
        });
    }

    /** Where a drop would land: the list (by parent path) and the index in it, or null. */
    function dropTarget(e) {
        var draggedType = itemAt(dragPath).type;
        var li = e.target.closest('.be-item');
        var ul = e.target.closest('.be-list');
        if (!ul) { return null; }
        if (li && ul.contains(li) && li.parentNode !== ul) {
            ul = li.parentNode;
        }
        var allowed = (ul.dataset.allowed || '').split(',');
        if (allowed.indexOf(draggedType) === -1) { return null; }
        var parent = pathOf(ul.dataset.parent || '');
        // No deeper than the schema allows, counting the levels the dragged element brings with it.
        if (parent.length + heightOf(itemAt(dragPath)) > (schema.maxDepth || 99)) { return null; }
        // Never into itself or one of its own children.
        var dp = dragPath.join('.');
        if (parent.join('.') === dp || parent.join('.').indexOf(dp + '.') === 0) { return null; }
        if (li && li.parentNode === ul) {
            var rect = li.querySelector('div').getBoundingClientRect();
            var after = e.clientY > rect.top + rect.height / 2;
            var index = pathOf(li.dataset.path).pop() + (after ? 1 : 0);
            return { parent: parent, index: index, li: li, after: after };
        }
        return { parent: parent, index: listAt(parent).length, li: null, after: false };
    }

    function heightOf(item) {
        var h = 0;
        (item.items || []).forEach(function (child) { h = Math.max(h, heightOf(child)); });
        return h + 1;
    }

    // ── Fields ───────────────────────────────────────────────────────────────

    /**
     * One field's control, writing straight into holder[def.name].
     * `after` runs after each change (a card's title may depend on the field).
     */
    function fieldControl(def, holder, after) {
        var changed = function () { markDirty(); if (after) { after(); } };
        var id = nextId(def.name);
        var wrap = el('div', { 'class': 'mb-3' });

        if (def.kind === 'bool') {
            var cb = el('input', { type: 'checkbox', 'class': 'form-check-input', id: id, role: 'switch' });
            cb.checked = !!holder[def.name];
            cb.addEventListener('change', function () { holder[def.name] = cb.checked; changed(); });
            wrap.appendChild(el('div', { 'class': 'form-check form-switch' }, [cb, el('label', { 'class': 'form-check-label', 'for': id, text: def.label })]));
            if (def.help) { wrap.appendChild(el('div', { 'class': 'form-text', text: def.help })); }
            return wrap;
        }

        wrap.appendChild(el('label', { 'class': 'form-label', 'for': id + (def.translated ? '-' + LOCALES[0] : '') }, [
            def.label, def.required ? el('span', { 'class': 'text-danger ms-1', title: S.required, text: '*' }) : null
        ]));

        if (def.translated) {
            translatedControl(def, holder, id, wrap, changed);
        } else if (def.kind === 'media') {
            mediaControl(def, holder, wrap, changed);
        } else if (def.kind === 'select') {
            var sel = el('select', { 'class': 'form-select', id: id });
            Object.keys(def.options).forEach(function (value) {
                var opt = el('option', { value: value, text: def.options[value] });
                if (String(holder[def.name]) === value) { opt.selected = true; }
                sel.appendChild(opt);
            });
            sel.addEventListener('change', function () { holder[def.name] = sel.value; changed(); });
            wrap.appendChild(sel);
        } else if (def.kind === 'number') {
            var num = el('input', { type: 'number', 'class': 'form-control', id: id, min: def.min, max: def.max, value: holder[def.name] });
            num.addEventListener('input', function () { holder[def.name] = num.value === '' ? def['default'] : Number(num.value); changed(); });
            wrap.appendChild(num);
        } else {
            var input = el('input', { type: 'text', 'class': 'form-control', id: id, value: holder[def.name] || '', placeholder: def.placeholder });
            input.addEventListener('input', function () { holder[def.name] = input.value; changed(); });
            wrap.appendChild(input);
        }

        if (def.help) { wrap.appendChild(el('div', { 'class': 'form-text', text: def.help })); }
        return wrap;
    }

    /** Wording in each language, or a link to shared wording. */
    function translatedControl(def, holder, id, wrap, changed) {
        var value = holder[def.name];
        if (!value || typeof value !== 'object') {
            value = holder[def.name] = { values: blankValues() };
        }
        value.values = value.values || blankValues();
        var body = el('div');
        wrap.appendChild(body);

        function draw() {
            body.innerHTML = '';
            if (value.linked && value.key) {
                var entry = sharedEntry(value.key);
                var shown = entry ? entry.value : wordingOf(value);
                body.appendChild(el('div', { 'class': 'border rounded p-2 bg-body-tertiary small d-flex align-items-start gap-2' }, [
                    icon('bi-link-45deg mt-1'),
                    el('div', { 'class': 'flex-grow-1 overflow-hidden' }, [
                        el('div', { 'class': 'fw-semibold', text: entry && entry.type === 'computed' ? S.computed : S.sharedWording }),
                        el('div', { 'class': 'text-truncate', text: shown || '' }),
                        el('code', { 'class': 'small', text: '{{' + value.key + '}}' })
                    ]),
                    el('button', {
                        type: 'button', 'class': 'btn btn-sm btn-outline-secondary flex-shrink-0',
                        onclick: function () {
                            delete value.linked;
                            delete value.key;
                            if (!value.values[LOCALES[0]] && shown && !(entry && entry.type === 'computed')) {
                                value.values[LOCALES[0]] = shown;
                            }
                            draw();
                            changed();
                        }
                    }, [S.typeOwn])
                ]));
                return;
            }

            var isUrl = def.kind === 'url';
            var others = LOCALES.slice(1);
            var same = isUrl && others.every(function (l) { return !value.values[l]; });
            var rows = [];

            LOCALES.forEach(function (loc, i) {
                var inputId = id + '-' + loc;
                var input = def.kind === 'textarea'
                    ? el('textarea', { 'class': 'form-control', id: inputId, rows: 3, placeholder: i > 0 ? (value.values[LOCALES[0]] || '') : (def.placeholder || '') })
                    : el('input', { type: isUrl ? 'text' : 'text', inputmode: isUrl ? 'url' : null, 'class': 'form-control', id: inputId, placeholder: i > 0 ? (value.values[LOCALES[0]] || '') : (def.placeholder || '') });
                input.value = value.values[loc] || '';
                input.addEventListener('input', function () {
                    value.values[loc] = input.value;
                    // The other languages show this as the wording they fall back to.
                    if (i === 0) {
                        rows.forEach(function (r, j) { if (j > 0) { r.input.placeholder = input.value; } });
                    }
                    changed();
                });
                var row = el('div', { 'class': 'input-group' + (i < LOCALES.length - 1 ? ' mb-1' : '') }, [
                    el('span', { 'class': 'input-group-text', style: 'width:3rem', text: loc.toUpperCase() }),
                    input
                ]);
                rows.push({ row: row, input: input });
                body.appendChild(row);
            });

            if (isUrl && others.length) {
                var sameId = id + '-same';
                var sameBox = el('input', { type: 'checkbox', 'class': 'form-check-input', id: sameId });
                sameBox.checked = same;
                var toggle = function () {
                    rows.forEach(function (r, j) {
                        if (j > 0) { r.row.classList.toggle('d-none', sameBox.checked); }
                    });
                    rows[0].row.querySelector('.input-group-text').classList.toggle('d-none', sameBox.checked);
                };
                sameBox.addEventListener('change', function () {
                    if (sameBox.checked) {
                        others.forEach(function (l) { value.values[l] = ''; });
                        rows.forEach(function (r, j) { if (j > 0) { r.input.value = ''; } });
                        changed();
                    }
                    toggle();
                });
                body.appendChild(el('div', { 'class': 'form-check mt-1' }, [sameBox, el('label', { 'class': 'form-check-label small', 'for': sameId, text: S.sameAddress })]));
                toggle();
            } else if (others.length) {
                body.appendChild(el('div', { 'class': 'form-text', text: S.fallbackHint }));
            }

            if (!def.share && document.getElementById('be-shared-modal')) {
                body.appendChild(el('button', {
                    type: 'button', 'class': 'btn btn-link btn-sm px-0',
                    onclick: function () {
                        pickShared(isUrl ? 'url' : 'text', function (key) {
                            value.key = key;
                            value.linked = true;
                            draw();
                            changed();
                        });
                    }
                }, [S.useShared]));
            }
        }
        draw();
    }

    function mediaControl(def, holder, wrap, changed) {
        var box = el('div', { 'class': 'd-flex align-items-center gap-2' });
        wrap.appendChild(box);
        function draw() {
            box.innerHTML = '';
            var item = holder[def.name] ? mediaByName(holder[def.name]) : null;
            if (holder[def.name]) {
                box.appendChild(item && item.image
                    ? el('img', { src: item.src, alt: '', 'class': 'rounded border', style: 'width:96px;height:64px;object-fit:cover' })
                    : el('code', { text: holder[def.name] }));
            } else {
                box.appendChild(el('span', { 'class': 'text-muted small', text: S.none }));
            }
            box.appendChild(el('button', {
                type: 'button', 'class': 'btn btn-sm btn-outline-primary',
                onclick: function () {
                    pickMedia(false, function (names) {
                        holder[def.name] = names[0];
                        draw();
                        changed();
                    });
                }
            }, [holder[def.name] ? S.replace : S.choose]));
            if (holder[def.name] && !def.required) {
                box.appendChild(el('button', {
                    type: 'button', 'class': 'btn btn-sm btn-outline-secondary', title: S.remove, 'aria-label': S.remove,
                    onclick: function () { holder[def.name] = ''; draw(); changed(); }
                }, [icon('bi-x-lg')]));
            }
        }
        draw();
    }

    function renderSettings() {
        if (!settingsEl) { return; }
        settingsEl.innerHTML = '';
        (schema.settings || []).forEach(function (def) {
            settingsEl.appendChild(fieldControl(def, state.settings, null));
        });
    }

    // ── One element's form, in the side panel ────────────────────────────────

    var offcanvasEl = document.getElementById('be-offcanvas');
    var offcanvas = offcanvasEl && window.bootstrap ? bootstrap.Offcanvas.getOrCreateInstance(offcanvasEl) : null;

    function openItem(path) {
        if (!offcanvas) { return; }
        var item = itemAt(path);
        var def = elementDef(item.type);
        var body = document.getElementById('be-offcanvas-body');
        document.getElementById('be-offcanvas-title').textContent = def.label;
        body.innerHTML = '';
        def.fields.forEach(function (f) {
            body.appendChild(fieldControl(f, item.fields, renderList));
        });
        offcanvas.show();
    }

    // ── Media picker ─────────────────────────────────────────────────────────

    var mediaModalEl = document.getElementById('be-media-modal');
    var mediaModal = mediaModalEl && window.bootstrap ? bootstrap.Modal.getOrCreateInstance(mediaModalEl) : null;
    var mediaGrid = document.getElementById('be-media-grid');
    var mediaSearch = document.getElementById('be-media-search');
    var mediaUse = document.getElementById('be-media-use');
    var mediaFooter = document.getElementById('be-media-footer');
    var mediaStatus = document.getElementById('be-media-status');
    var mediaPick = null;

    function pickMedia(multiple, done) {
        if (!mediaModal) { return; }
        mediaPick = { multiple: multiple, done: done, chosen: [] };
        mediaSearch.value = '';
        mediaFooter.classList.toggle('d-none', !multiple);
        drawMedia();
        mediaModal.show();
    }

    function drawMedia() {
        var q = mediaSearch.value.trim().toLowerCase();
        mediaGrid.innerHTML = '';
        var shown = media.filter(function (m) { return m.image && (!q || m.name.toLowerCase().indexOf(q) !== -1); });
        if (!shown.length) {
            mediaGrid.appendChild(el('p', { 'class': 'text-muted small', text: S.noMatches }));
        }
        shown.forEach(function (m) {
            var on = mediaPick.chosen.indexOf(m.name) !== -1;
            var tile = el('button', {
                type: 'button', 'class': 'card w-100 p-0 text-start border-2' + (on ? ' border-primary' : ''),
                'aria-pressed': on ? 'true' : 'false',
                onclick: function () {
                    if (!mediaPick.multiple) {
                        mediaModal.hide();
                        mediaPick.done([m.name]);
                        return;
                    }
                    var i = mediaPick.chosen.indexOf(m.name);
                    if (i === -1) { mediaPick.chosen.push(m.name); } else { mediaPick.chosen.splice(i, 1); }
                    drawMedia();
                }
            }, [
                el('img', { src: m.src, alt: '', 'class': 'card-img-top', style: 'height:80px;object-fit:cover' }),
                el('small', { 'class': 'd-block text-truncate px-1', text: m.name })
            ]);
            mediaGrid.appendChild(el('div', { 'class': 'col-6 col-sm-4 col-md-3' }, [tile]));
        });
        mediaUse.textContent = fmt(S.useSelected, mediaPick.chosen.length);
        mediaUse.disabled = mediaPick.chosen.length === 0;
    }

    if (mediaModalEl) {
        mediaSearch.addEventListener('input', drawMedia);
        mediaUse.addEventListener('click', function () {
            mediaModal.hide();
            mediaPick.done(mediaPick.chosen.slice());
        });
        document.getElementById('be-media-files').addEventListener('change', function () {
            var files = Array.prototype.slice.call(this.files || []);
            this.value = '';
            uploadAll(files);
        });
    }

    function slugify(fileName) {
        var base = String(fileName).replace(/\.[^.]+$/, '').toLowerCase();
        base = base.replace(/[^a-z0-9._-]+/g, '-').replace(/^[-.]+|[-.]+$/g, '');
        return base || 'image';
    }

    function status(text, bad) {
        mediaStatus.textContent = text;
        mediaStatus.className = 'small mb-2' + (bad ? ' text-danger' : ' text-muted') + (text ? '' : ' d-none');
    }

    // One at a time, so the server can make each name unique against the last.
    function uploadAll(files) {
        var allowed = ['jpg', 'jpeg', 'png', 'gif', 'svg', 'webp', 'avif'];
        var n = 0;
        var errors = [];
        files.reduce(function (chain, file) {
            return chain.then(function () {
                n++;
                status(fmt(S.uploading, n, files.length));
                var ext = (file.name.split('.').pop() || '').toLowerCase();
                if (allowed.indexOf(ext) === -1) {
                    errors.push(fmt(S.notAllowed, file.name));
                    return null;
                }
                var body = new FormData();
                body.append('name', slugify(file.name));
                body.append('auto_unique', '1');
                body.append('media_file', file);
                return fetch(DATA.urls.upload, {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': DATA.csrf },
                    body: body
                }).then(function (r) { return r.json(); }).then(function (json) {
                    if (!json.success) {
                        errors.push(fmt(S.uploadFailed, (json.error || '') + ' (' + file.name + ')'));
                        return;
                    }
                    var isImage = (json.item.mime_type || '').indexOf('image/') === 0;
                    media.unshift({ name: json.item.name, src: json.item.file_path, image: isImage });
                    if (mediaPick && mediaPick.multiple) { mediaPick.chosen.push(json.item.name); }
                }).catch(function () {
                    errors.push(fmt(S.uploadFailed, file.name));
                });
            });
        }, Promise.resolve()).then(function () {
            status(errors.join(' '), errors.length > 0);
            drawMedia();
        });
    }

    // ── Shared wording picker ────────────────────────────────────────────────

    var sharedModalEl = document.getElementById('be-shared-modal');
    var sharedModal = sharedModalEl && window.bootstrap ? bootstrap.Modal.getOrCreateInstance(sharedModalEl) : null;
    var sharedSearch = document.getElementById('be-shared-search');
    var sharedList = document.getElementById('be-shared-list');
    var sharedPick = null;

    function pickShared(type, done) {
        if (!sharedModal) { return; }
        sharedPick = { type: type, done: done };
        sharedSearch.value = '';
        drawShared();
        sharedModal.show();
    }

    function drawShared() {
        var q = sharedSearch.value.trim().toLowerCase();
        sharedList.innerHTML = '';
        var shown = shared.filter(function (t) {
            if (t.type !== sharedPick.type && t.type !== 'computed') { return false; }
            return !q || t.key.toLowerCase().indexOf(q) !== -1 || String(t.value).toLowerCase().indexOf(q) !== -1;
        }).slice(0, 100);
        if (!shown.length) {
            sharedList.appendChild(el('p', { 'class': 'text-muted small mb-0', text: S.noMatches }));
        }
        shown.forEach(function (t) {
            sharedList.appendChild(el('button', {
                type: 'button', 'class': 'list-group-item list-group-item-action',
                onclick: function () { sharedModal.hide(); sharedPick.done(t.key); }
            }, [
                el('div', { 'class': 'text-truncate', text: t.value || '—' }),
                el('code', { 'class': 'small', text: '{{' + t.key + '}}' })
            ]));
        });
    }

    if (sharedSearch) { sharedSearch.addEventListener('input', drawShared); }

    // ── Preview ──────────────────────────────────────────────────────────────

    var previewTimer = null;
    var previewForm = null;

    function schedulePreview() {
        if (!frame) { return; }
        clearTimeout(previewTimer);
        previewTimer = setTimeout(postPreview, 500);
    }

    // A form posted into the frame, rather than fetch() + srcdoc, so the preview is a real page
    // with its own base URL and the public scripts run in it (a carousel slides).
    function postPreview() {
        if (!previewForm) {
            previewForm = el('form', { method: 'post', action: DATA.urls.preview, target: 'be-preview-frame', 'class': 'd-none' });
            ['_csrfToken', 'kind', 'id', 'lang', 'state'].forEach(function (name) {
                previewForm.appendChild(el('input', { type: 'hidden', name: name }));
            });
            document.body.appendChild(previewForm);
        }
        previewForm.elements._csrfToken.value = DATA.csrf;
        previewForm.elements.kind.value = DATA.kind;
        previewForm.elements.id.value = DATA.id;
        previewForm.elements.lang.value = previewLang;
        previewForm.elements.state.value = JSON.stringify(state);
        previewForm.submit();
    }

    if (frame) {
        frame.addEventListener('load', function () {
            try {
                var doc = frame.contentDocument;
                if (doc && doc.body) {
                    frame.style.height = Math.max(160, Math.min(900, doc.documentElement.scrollHeight + 4)) + 'px';
                }
            } catch (err) { /* cross-origin: leave the height alone */ }
        });
    }

    var langs = document.getElementById('be-langs');
    if (langs) {
        langs.addEventListener('click', function (e) {
            var b = e.target.closest('[data-lang]');
            if (!b) { return; }
            previewLang = b.dataset.lang;
            langs.querySelectorAll('[data-lang]').forEach(function (x) { x.classList.toggle('active', x === b); });
            postPreview();
        });
    }

    // ── Saving ───────────────────────────────────────────────────────────────

    if (form) {
        form.addEventListener('submit', function () {
            stateIn.value = JSON.stringify(state);
            dirty = false;
        });
        form.addEventListener('input', function (e) {
            if (e.target.name === 'name' || e.target.name === 'position') { dirty = true; }
        });
    }

    window.addEventListener('beforeunload', function (e) {
        if (!dirty) { return; }
        e.preventDefault();
        e.returnValue = S.unsaved;
        return S.unsaved;
    });

    // ── Start ────────────────────────────────────────────────────────────────

    state.items = state.items || [];
    state.settings = state.settings || {};
    renderSettings();
    renderList();
    if (addEl) { addEl.appendChild(addButtons(schema.root || [], [], '')); }
    postPreview();
}());
