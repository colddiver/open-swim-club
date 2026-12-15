/**
 * AI translation on forms with translation rows (Docs/ai-assistance.md, sections 4.1 and 4.2).
 *
 * Loaded by templates/element/translation-row.php only when AI translation is connected, with its
 * configuration in #ai-translate-config. It fills fields on the page and nothing else: the form's
 * own Save stores them, so validation, the audit trail and the person's review all still apply.
 *
 * Translation goes every way: a person who writes in French gets the English filled as readily as
 * the other way round. A field is translated from a language whose text is there, the language
 * the person works in first (config.preferred), then the reference language.
 *
 *   - "Translate empty fields", once per form above its first translation row: every empty field
 *     whose row has text in another language, one request per language pair. Text already there
 *     is never overwritten.
 *   - "Translate" beside each field: that field, after a confirmation if it has text.
 *   - Editing a field whose other languages are filled offers, in each of them, "Update English
 *     to match this change", which sends the old and new source and the current translation.
 *   - Every filled field is marked until someone edits it, and the form says so above its Save.
 */
(function () {
    'use strict';

    var configEl = document.getElementById('ai-translate-config');
    if (!configEl) {
        return;
    }
    var config = JSON.parse(configEl.textContent);
    var t = config.strings;
    var reference = config.reference;

    function format(text) {
        var args = Array.prototype.slice.call(arguments, 1);
        return text.replace(/\{(\d+)\}/g, function (m, i) {
            return args[i] !== undefined ? args[i] : m;
        });
    }

    function language(locale) {
        return config.languages[locale] || locale.toUpperCase();
    }

    // ── Reading and writing a field, plain or rich ───────────────────────────

    function isEmpty(value) {
        return value.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim() === '';
    }

    function valueOf(el) {
        return el.value || '';
    }

    function setValue(el, text) {
        el.dataset.aiFilling = '1';
        try {
            if (el.quill) {
                el.quill.setContents(el.quill.clipboard.convert({ html: text }), 'user');
            } else {
                el.value = text;
                el.dispatchEvent(new Event('input', { bubbles: true }));
                el.dispatchEvent(new Event('change', { bubbles: true }));
            }
        } finally {
            delete el.dataset.aiFilling;
        }
    }

    // ── The marker and the notice above Save ─────────────────────────────────

    // A field's own space: the marker and the offers go at its foot. data-ai-holder marks it on a
    // form that builds its own fields (the group email), as the draft panel reads it too.
    function column(el) {
        return el.closest('[data-ai-holder]') || el.closest('[class*="col-"]') || el.parentNode;
    }

    function noticeFor(form) {
        var notice = form.querySelector('.ai-translate-notice');
        if (notice) {
            return notice;
        }
        notice = document.createElement('div');
        notice.className = 'alert alert-warning py-2 ai-translate-notice';
        notice.setAttribute('role', 'status');
        notice.innerHTML = '<i class="bi bi-stars me-1" aria-hidden="true"></i>';
        notice.appendChild(document.createTextNode(t.notice));
        notice.hidden = true;
        var submit = form.querySelector('button[type="submit"], input[type="submit"]');
        var anchor = submit ? submit.parentNode : null;
        if (anchor && anchor !== form) {
            anchor.parentNode.insertBefore(notice, anchor);
        } else {
            form.appendChild(notice);
        }
        return notice;
    }

    function refreshNotice(form) {
        noticeFor(form).hidden = !form.querySelector('.ai-translate-marker');
    }

    function unmark(el) {
        var marker = column(el).querySelector('.ai-translate-marker');
        if (marker) {
            marker.remove();
        }
        refreshNotice(el.form);
    }

    function mark(el) {
        var col = column(el);
        if (!col.querySelector('.ai-translate-marker')) {
            var marker = document.createElement('div');
            marker.className = 'form-text text-warning-emphasis ai-translate-marker';
            marker.innerHTML = '<i class="bi bi-stars me-1" aria-hidden="true"></i>';
            marker.appendChild(document.createTextNode(t.marker));
            col.appendChild(marker);
        }
        // The first edit by a person is their review of it.
        if (!el.dataset.aiWatched) {
            el.dataset.aiWatched = '1';
            el.addEventListener('input', function () {
                if (!el.dataset.aiFilling) {
                    unmark(el);
                }
            });
            if (el.quill) {
                el.quill.on('text-change', function (delta, old, source) {
                    if (source === 'user' && !el.dataset.aiFilling) {
                        unmark(el);
                    }
                });
            }
        }
        refreshNotice(el.form);
    }

    // ── Talking to the server ────────────────────────────────────────────────

    function post(url, body) {
        body.source = window.location.pathname;
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-Token': config.csrf,
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: JSON.stringify(body)
        }).then(function (r) {
            return r.json().catch(function () {
                return { ok: false, error: t.failed };
            });
        }, function () {
            return { ok: false, error: t.failed };
        }).then(function (d) {
            if (!d || !d.ok) {
                throw new Error((d && d.error) || t.failed);
            }
            return d;
        });
    }

    function describe(el) {
        var max = parseInt(el.getAttribute('maxlength') || '', 10);
        return { type: el.dataset.aiType, maxlength: isNaN(max) ? null : max };
    }

    /**
     * Translate `pairs` ({field, source, target}) from one language into another; resolves to the
     * number filled.
     */
    function translate(pairs, from, to) {
        var fields = {};
        pairs.forEach(function (p) {
            var d = describe(p.target);
            fields[p.field] = { text: valueOf(p.source), type: d.type, maxlength: d.maxlength };
        });
        return post(config.fillUrl, { from: from, to: to, fields: fields }).then(function (d) {
            var filled = 0;
            pairs.forEach(function (p) {
                var text = d.translations[p.field];
                if (typeof text === 'string' && text !== '') {
                    setValue(p.target, text);
                    mark(p.target);
                    baseline.set(p.source, valueOf(p.source));
                    baseline.set(p.target, valueOf(p.target));
                    filled++;
                }
            });
            return filled;
        });
    }

    /**
     * The language a field of `locale` is translated from: one whose text is there, the language
     * the person works in first, then the reference language, then any other. Null when none has text.
     */
    function sourceFor(row, locale) {
        var order = [config.preferred, reference].concat(Object.keys(row));
        for (var i = 0; i < order.length; i++) {
            var l = order[i];
            if (l && l !== locale && row[l] && !isEmpty(valueOf(row[l]))) {
                return l;
            }
        }
        return null;
    }

    /** The language named on a field's button before anything is typed: the other one, or the preferred. */
    function likelySource(row, locale) {
        var found = sourceFor(row, locale);
        if (found) {
            return found;
        }
        var others = Object.keys(row).filter(function (l) { return l !== locale; });
        if (others.indexOf(config.preferred) !== -1) {
            return config.preferred;
        }
        return others.indexOf(reference) !== -1 ? reference : others[0];
    }

    // ── One form ─────────────────────────────────────────────────────────────

    // The text each field was last brought in line with, per field and language.
    var baseline = new Map();

    function setUp(form) {
        // field name → { locale: element }
        var rows = {};
        form.querySelectorAll('[data-ai-row] [data-ai-field]').forEach(function (el) {
            if (el.dataset.aiType === 'url') {
                return;
            }
            var name = el.dataset.aiField;
            rows[name] = rows[name] || {};
            rows[name][el.dataset.aiLocale] = el;
        });
        var names = Object.keys(rows).filter(function (n) { return Object.keys(rows[n]).length > 1; });
        if (!names.length) {
            return;
        }

        // The form's button, above its first translation row.
        var bar = document.createElement('div');
        bar.className = 'd-flex align-items-center flex-wrap gap-2 mb-3 ai-translate-bar';
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-outline-primary btn-sm';
        button.innerHTML = '<i class="bi bi-stars me-1" aria-hidden="true"></i>';
        button.appendChild(document.createTextNode(t.formButton));
        button.title = t.formButtonTitle;
        var status = document.createElement('span');
        status.className = 'small text-body-secondary';
        status.setAttribute('role', 'status');
        var help = document.createElement('a');
        help.href = config.helpUrl;
        help.className = 'small ms-auto';
        help.textContent = t.howItWorks;
        bar.appendChild(button);
        bar.appendChild(status);
        bar.appendChild(help);
        var first = form.querySelector('[data-ai-row]');
        first.parentNode.insertBefore(bar, first);

        button.addEventListener('click', function () {
            // "from>to" → pairs, so each language pair is one request.
            var groups = {};
            var anySource = false;
            names.forEach(function (n) {
                Object.keys(rows[n]).forEach(function (locale) {
                    var from = sourceFor(rows[n], locale);
                    if (!from) {
                        return;
                    }
                    anySource = true;
                    if (!isEmpty(valueOf(rows[n][locale]))) {
                        return;
                    }
                    var key = from + '>' + locale;
                    groups[key] = groups[key] || [];
                    groups[key].push({ field: n, source: rows[n][from], target: rows[n][locale] });
                });
            });
            var work = Object.keys(groups).map(function (key) {
                var pair = key.split('>');
                return function () { return translate(groups[key], pair[0], pair[1]); };
            });
            if (!work.length) {
                status.className = 'small text-body-secondary';
                status.textContent = anySource ? t.nothingEmpty : t.nothingToTranslate;
                return;
            }
            window.oscBusy.button(button, true);
            status.className = 'small text-body-secondary';
            window.oscBusy.status(status, t.working);
            var total = 0;
            // One language pair after another, so a failure stops before the next request.
            work.reduce(function (chain, step) {
                return chain.then(step).then(function (n) { total += n; });
            }, Promise.resolve()).then(function () {
                status.textContent = total === 1 ? t.filledOne : format(t.filledMany, total);
            }, function (e) {
                status.className = 'small text-danger';
                status.textContent = total
                    ? format(t.filledMany, total) + ' ' + e.message
                    : e.message;
            }).then(function () {
                window.oscBusy.button(button, false);
            });
        });

        // A form filled from elsewhere (an event created from a group email) asks for its missing
        // languages at once: the same button, pressed for the person, and its fields marked the same.
        if (form.hasAttribute('data-ai-fill-empty')) {
            window.setTimeout(function () { button.click(); }, 0);
        }

        names.forEach(function (n) {
            var row = rows[n];
            Object.keys(row).forEach(function (locale) {
                var target = row[locale];
                baseline.set(target, valueOf(target));

                var one = form.querySelector('[data-ai-translate-one="' + target.id + '"]');
                if (one) {
                    one.querySelector('span').textContent = t.fieldButton;
                    var name = function () {
                        one.title = format(t.fieldTitle, language(likelySource(row, locale)));
                    };
                    name();
                    one.addEventListener('mouseenter', name);
                    one.addEventListener('focus', name);
                    one.hidden = false;
                    one.addEventListener('click', function () {
                        var from = sourceFor(row, locale);
                        if (!from) {
                            window.alert(t.nothingToTranslateField);
                            return;
                        }
                        if (!isEmpty(valueOf(target))
                            && !window.confirm(format(t.confirmReplace, language(locale), language(from)))) {
                            return;
                        }
                        window.oscBusy.button(one, true);
                        translate([{ field: n, source: row[from], target: target }], from, locale).catch(function (e) {
                            window.alert(e.message);
                        }).then(function () {
                            window.oscBusy.button(one, false);
                        });
                    });
                }

                // The text a person starts editing from is what the other languages say, unless an
                // offer from this language is still waiting: then the earlier text stays, so the
                // offer carries both edits. A draft or a prefill that filled the field after the
                // page loaded is the starting point too, not the empty field the page began with.
                column(target).addEventListener('focusin', function () {
                    var waiting = Object.keys(row).some(function (l) {
                        var o = l !== locale && column(row[l]).querySelector('.ai-translate-update');
                        return o && o.dataset.from === locale;
                    });
                    if (!waiting) {
                        baseline.set(target, valueOf(target));
                    }
                });

                // Section 4.2: an edit in any language offers to carry it into the others.
                column(target).addEventListener('focusout', function () {
                    window.setTimeout(function () { offerUpdates(row, locale); }, 0);
                });
            });
        });
    }

    function offerUpdates(row, changed) {
        var source = row[changed];
        var before = baseline.get(source);
        var now = valueOf(source);
        Object.keys(row).forEach(function (locale) {
            if (locale === changed) {
                return;
            }
            var target = row[locale];
            var col = column(target);
            var offer = col.querySelector('.ai-translate-update');
            var stale = before !== now && !isEmpty(before) && !isEmpty(now) && !isEmpty(valueOf(target));
            if (!stale) {
                if (offer && offer.dataset.from === changed) {
                    offer.remove();
                }
                return;
            }
            if (offer && offer.dataset.from === changed) {
                return;
            }
            if (offer) {
                offer.remove();
            }
            offer = document.createElement('button');
            offer.type = 'button';
            offer.className = 'btn btn-outline-primary btn-sm mt-2 ai-translate-update';
            offer.dataset.from = changed;
            offer.innerHTML = '<i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>';
            offer.appendChild(document.createTextNode(format(t.update, language(locale))));
            col.appendChild(offer);
            offer.addEventListener('click', function () {
                var d = describe(target);
                window.oscBusy.button(offer, true);
                post(config.updateUrl, {
                    from: changed,
                    to: locale,
                    field: {
                        old: baseline.get(source),
                        new: valueOf(source),
                        current: valueOf(target),
                        type: d.type,
                        maxlength: d.maxlength
                    }
                }).then(function (r) {
                    setValue(target, r.translation);
                    mark(target);
                    baseline.set(target, valueOf(target));
                    offer.remove();
                    // This language's edit is carried everywhere only when no column still offers it.
                    var others = Object.keys(row).some(function (l) {
                        var o = column(row[l]).querySelector('.ai-translate-update');
                        return o && o.dataset.from === changed;
                    });
                    if (!others) {
                        baseline.set(source, valueOf(source));
                    }
                }, function (e) {
                    window.oscBusy.button(offer, false);
                    window.alert(e.message);
                });
            });
        });
    }

    function start() {
        var forms = [];
        document.querySelectorAll('[data-ai-row]').forEach(function (row) {
            var form = row.closest('form');
            if (form && forms.indexOf(form) === -1) {
                forms.push(form);
            }
        });
        forms.forEach(setUp);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
