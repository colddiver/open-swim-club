/**
 * AI translation on forms with translation rows (Docs/ai-assistance.md, sections 4.1 and 4.2).
 *
 * Loaded by templates/element/translation-row.php only when AI translation is connected, with its
 * configuration in #ai-translate-config. It fills fields on the page and nothing else: the form's
 * own Save stores them, so validation, the audit trail and the person's review all still apply.
 *
 *   - "Translate empty fields from English", once per form above its first translation row:
 *     every field whose reference text is filled and whose translation is empty, one request per
 *     target language. Text already there is never overwritten.
 *   - "Translate" beside each translated field: that field, after a confirmation if it has text.
 *   - Editing a reference field whose translation is filled offers "Update French to match this
 *     change", which sends the old and new source and the current translation.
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

    function column(el) {
        return el.closest('[class*="col-"]') || el.parentNode;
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
     * Translate `pairs` ({field, source, target}) into one language; resolves to the number filled.
     */
    function translate(pairs, locale) {
        var fields = {};
        pairs.forEach(function (p) {
            var d = describe(p.target);
            fields[p.field] = { text: valueOf(p.source), type: d.type, maxlength: d.maxlength };
        });
        return post(config.fillUrl, { from: reference, to: locale, fields: fields }).then(function (d) {
            var filled = 0;
            pairs.forEach(function (p) {
                var text = d.translations[p.field];
                if (typeof text === 'string' && text !== '') {
                    setValue(p.target, text);
                    mark(p.target);
                    baseline.set(p.source, valueOf(p.source));
                    filled++;
                }
            });
            return filled;
        });
    }

    // ── One form ─────────────────────────────────────────────────────────────

    // The reference text each translation was last brought in line with, per reference field.
    var baseline = new Map();

    function setUp(form) {
        // field name → { source: element, targets: { locale: element } }
        var rows = {};
        form.querySelectorAll('[data-ai-row] [data-ai-field]').forEach(function (el) {
            if (el.dataset.aiType === 'url') {
                return;
            }
            var name = el.dataset.aiField;
            rows[name] = rows[name] || { source: null, targets: {} };
            if (el.dataset.aiLocale === reference) {
                rows[name].source = el;
            } else {
                rows[name].targets[el.dataset.aiLocale] = el;
            }
        });
        var names = Object.keys(rows).filter(function (n) { return rows[n].source; });
        if (!names.length) {
            return;
        }
        var locales = [];
        names.forEach(function (n) {
            Object.keys(rows[n].targets).forEach(function (l) {
                if (locales.indexOf(l) === -1) {
                    locales.push(l);
                }
            });
        });

        // The form's button, above its first translation row.
        var bar = document.createElement('div');
        bar.className = 'd-flex align-items-center flex-wrap gap-2 mb-3 ai-translate-bar';
        var button = document.createElement('button');
        button.type = 'button';
        button.className = 'btn btn-outline-primary btn-sm';
        button.innerHTML = '<i class="bi bi-stars me-1" aria-hidden="true"></i>';
        button.appendChild(document.createTextNode(format(t.formButton, language(reference))));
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
            var work = [];
            var anySource = false;
            locales.forEach(function (locale) {
                var pairs = [];
                names.forEach(function (n) {
                    var target = rows[n].targets[locale];
                    if (!target) {
                        return;
                    }
                    if (!isEmpty(valueOf(rows[n].source))) {
                        anySource = true;
                        if (isEmpty(valueOf(target))) {
                            pairs.push({ field: n, source: rows[n].source, target: target });
                        }
                    }
                });
                if (pairs.length) {
                    work.push(function () { return translate(pairs, locale); });
                }
            });
            if (!work.length) {
                status.className = 'small text-body-secondary';
                status.textContent = anySource ? t.nothingEmpty : t.nothingToTranslate;
                return;
            }
            button.disabled = true;
            status.className = 'small text-body-secondary';
            status.textContent = t.working;
            var total = 0;
            // One language after another, so a failure stops before the next request.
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
                button.disabled = false;
            });
        });

        // A form filled from elsewhere (an event created from a group email) asks for its missing
        // languages at once: the same button, pressed for the person, and its fields marked the same.
        if (form.hasAttribute('data-ai-fill-empty')) {
            window.setTimeout(function () { button.click(); }, 0);
        }

        names.forEach(function (n) {
            var row = rows[n];
            baseline.set(row.source, valueOf(row.source));

            Object.keys(row.targets).forEach(function (locale) {
                var target = row.targets[locale];
                var one = form.querySelector('[data-ai-translate-one="' + target.id + '"]');
                if (!one) {
                    return;
                }
                one.querySelector('span').textContent = t.fieldButton;
                one.title = format(t.fieldTitle, language(reference));
                one.hidden = false;
                one.addEventListener('click', function () {
                    if (isEmpty(valueOf(row.source))) {
                        window.alert(t.nothingToTranslate);
                        return;
                    }
                    if (!isEmpty(valueOf(target))
                        && !window.confirm(format(t.confirmReplace, language(locale), language(reference)))) {
                        return;
                    }
                    one.disabled = true;
                    translate([{ field: n, source: row.source, target: target }], locale).catch(function (e) {
                        window.alert(e.message);
                    }).then(function () {
                        one.disabled = false;
                    });
                });
            });

            // Section 4.2: an edit of the reference text offers to carry it into each translation.
            column(row.source).addEventListener('focusout', function () {
                window.setTimeout(function () { offerUpdates(row); }, 0);
            });
        });
    }

    function offerUpdates(row) {
        var before = baseline.get(row.source);
        var now = valueOf(row.source);
        Object.keys(row.targets).forEach(function (locale) {
            var target = row.targets[locale];
            var col = column(target);
            var offer = col.querySelector('.ai-translate-update');
            var stale = before !== now && !isEmpty(before) && !isEmpty(now) && !isEmpty(valueOf(target));
            if (!stale) {
                if (offer) {
                    offer.remove();
                }
                return;
            }
            if (offer) {
                return;
            }
            offer = document.createElement('button');
            offer.type = 'button';
            offer.className = 'btn btn-outline-primary btn-sm mt-2 ai-translate-update';
            offer.innerHTML = '<i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>';
            offer.appendChild(document.createTextNode(format(t.update, language(locale))));
            col.appendChild(offer);
            offer.addEventListener('click', function () {
                var d = describe(target);
                offer.disabled = true;
                post(config.updateUrl, {
                    from: reference,
                    to: locale,
                    field: {
                        old: baseline.get(row.source),
                        new: valueOf(row.source),
                        current: valueOf(target),
                        type: d.type,
                        maxlength: d.maxlength
                    }
                }).then(function (r) {
                    setValue(target, r.translation);
                    mark(target);
                    offer.remove();
                    // Every translation of this field is in step only when none still offers.
                    var others = Object.keys(row.targets).some(function (l) {
                        return column(row.targets[l]).querySelector('.ai-translate-update');
                    });
                    if (!others) {
                        baseline.set(row.source, valueOf(row.source));
                    }
                }, function (e) {
                    offer.disabled = false;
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
