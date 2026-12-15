/**
 * The *Draft with AI* panel (Docs/ai-assistance.md, section 8), rendered by
 * templates/element/ai_draft_panel.php only when the writing aids are connected.
 *
 * The panel sends the author's notes and the current text of its surface's fields, which it finds
 * in the same form by `data-ai-field` and `data-ai-locale`, and fills every language at once with
 * the answer. It writes nothing on the server: the form's own Save stores the fields, so
 * validation, the audit trail and the person's review all still apply. Each filled field is
 * marked until someone edits it, and the form says so above its Save.
 */
(function () {
    'use strict';

    document.querySelectorAll('.ai-draft-panel').forEach(function (panel) {
        var config = JSON.parse(panel.querySelector('script[type="application/json"]').textContent);
        var t = config.strings;
        var form = panel.closest('form') || document.querySelector(config.form || 'form');
        var notes = panel.querySelector('.ai-draft-notes');
        var button = panel.querySelector('.ai-draft-button');
        var status = panel.querySelector('.ai-draft-status');

        function inputs() {
            var found = {};
            (form || document).querySelectorAll('[data-ai-field][data-ai-locale]').forEach(function (el) {
                var field = el.dataset.aiField;
                if (config.fields.indexOf(field) === -1) {
                    return;
                }
                found[field] = found[field] || {};
                found[field][el.dataset.aiLocale] = el;
            });
            return found;
        }

        function valueOf(el) {
            return el.quill ? el.quill.root.innerHTML : (el.value || '');
        }

        function isEmpty(value) {
            return value.replace(/<[^>]*>/g, '').replace(/&nbsp;/g, ' ').trim() === '';
        }

        function setValue(el, text) {
            el.dataset.aiFilling = '1';
            try {
                if (el.quill) {
                    el.quill.setContents(el.quill.clipboard.convert({ html: text }), 'user');
                    el.value = text;
                } else {
                    el.value = text;
                    el.dispatchEvent(new Event('input', { bubbles: true }));
                    el.dispatchEvent(new Event('change', { bubbles: true }));
                }
            } finally {
                delete el.dataset.aiFilling;
            }
        }

        function notice() {
            var host = form || document.body;
            var n = host.querySelector('.ai-draft-notice');
            if (!n) {
                n = document.createElement('div');
                n.className = 'alert alert-warning py-2 ai-draft-notice';
                n.setAttribute('role', 'status');
                n.innerHTML = '<i class="bi bi-stars me-1" aria-hidden="true"></i>';
                n.appendChild(document.createTextNode(t.notice));
                var submit = host.querySelector('button[type="submit"], input[type="submit"]');
                var anchor = submit ? submit.parentNode : null;
                if (anchor && anchor !== host) {
                    anchor.parentNode.insertBefore(n, anchor);
                } else {
                    host.appendChild(n);
                }
            }
            n.hidden = !host.querySelector('.ai-draft-marker');
        }

        function holder(el) {
            return el.closest('[data-ai-holder]') || el.closest('[class*="col-"]') || el.parentNode;
        }

        function unmark(el) {
            var m = holder(el).querySelector('.ai-draft-marker');
            if (m) {
                m.remove();
            }
            notice();
        }

        function mark(el) {
            var box = holder(el);
            if (!box.querySelector('.ai-draft-marker')) {
                var m = document.createElement('div');
                m.className = 'form-text text-warning-emphasis ai-draft-marker';
                m.innerHTML = '<i class="bi bi-stars me-1" aria-hidden="true"></i>';
                m.appendChild(document.createTextNode(t.marker));
                box.appendChild(m);
            }
            // The first edit by a person is their review of it.
            if (!el.dataset.aiDraftWatched) {
                el.dataset.aiDraftWatched = '1';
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
            notice();
        }

        function say(text, kind) {
            status.textContent = text;
            status.className = 'ai-draft-status small mt-2 text-' + (kind || 'body-secondary');
        }

        button.addEventListener('click', function () {
            var found = inputs();
            var current = {};
            var filled = false;
            Object.keys(found).forEach(function (field) {
                current[field] = {};
                Object.keys(found[field]).forEach(function (locale) {
                    var value = valueOf(found[field][locale]);
                    current[field][locale] = value;
                    filled = filled || !isEmpty(value);
                });
            });
            // A picture to describe is enough to start from.
            if (!config.image && notes.value.trim() === '' && !filled) {
                say(t.nothing, 'danger');
                notes.focus();
                return;
            }
            if (filled && !window.confirm(t.confirmReplace)) {
                return;
            }

            window.oscBusy.button(button, true);
            window.oscBusy.status(status, t.working);
            status.className = 'ai-draft-status small mt-2 text-body-secondary';
            fetch(config.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': config.csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify({
                    surface: config.surface,
                    record: config.record,
                    notes: notes.value,
                    current: current
                })
            }).then(function (r) {
                return r.json().catch(function () { return { ok: false, error: t.failed }; });
            }, function () {
                return { ok: false, error: t.failed };
            }).then(function (d) {
                if (!d || !d.ok) {
                    say((d && d.error) || t.failed, 'danger');
                    return;
                }
                var count = 0;
                Object.keys(d.drafts).forEach(function (locale) {
                    Object.keys(d.drafts[locale]).forEach(function (field) {
                        var el = found[field] && found[field][locale];
                        if (el) {
                            setValue(el, d.drafts[locale][field]);
                            mark(el);
                            count++;
                        }
                    });
                });
                say(count === 1 ? t.doneOne : t.done.replace('{0}', String(count)), 'success');
            }).finally(function () {
                window.oscBusy.button(button, false);
            });
        });
    });
})();
