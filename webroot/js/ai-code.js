/**
 * The *Edit with AI* panel of a code editor (Docs/ai-assistance.md, section 8), rendered by
 * templates/element/ai_code_panel.php only when the writing aids are connected.
 *
 * It sends the request and the code in the editor, and shows what comes back beside it: a preview,
 * and the difference in the code. *Use this change* stores the new wording, if there is any, and
 * puts the code in the editor as one step, which Ctrl+Z undoes. The form's own Save stores it.
 */
(function () {
    'use strict';

    var SCREEN = 1100;

    document.querySelectorAll('.ai-code-panel').forEach(function (panel) {
        var config = JSON.parse(panel.querySelector('script[type="application/json"]').textContent);
        var t = config.strings;
        var find = function (name) { return panel.querySelector('.ai-code-' + name); };
        var request = find('request');
        var ask = find('ask');
        var use = find('use');
        var status = find('status');
        var proposal = find('proposal');
        var details = find('details');
        var frame = find('preview');
        var langs = find('langs');
        var lang = langs ? langs.querySelector('[data-lang]').dataset.lang : '';
        var current = null; // the proposal on screen: {before, answer}
        var diff = null;

        function say(text, kind) {
            status.textContent = text;
            status.className = 'ai-code-status small mt-2 text-' + (kind || 'body-secondary');
        }

        function post(url, body) {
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
                return r.json();
            }).catch(function () {
                return { ok: false, error: t.failed };
            });
        }

        // The editor's own text has the line endings of whoever saved it last.
        function codeOf(editor) {
            return editor.getValue().replace(/\r\n/g, '\n');
        }

        function dropDiff() {
            if (diff) {
                var models = diff.getModel();
                diff.dispose();
                models.original.dispose();
                models.modified.dispose();
                diff = null;
            }
        }

        function drop() {
            current = null;
            dropDiff();
            details.open = false;
            proposal.hidden = true;
        }

        function showDiff() {
            if (!details.open || diff || !current || !window.monaco) {
                return;
            }
            var language = config.preview === 'styles' ? 'css' : 'html';
            diff = window.monaco.editor.createDiffEditor(find('diff'), {
                readOnly: true, renderSideBySide: false, automaticLayout: true, wordWrap: 'on',
                minimap: { enabled: false }, scrollBeyondLastLine: false,
                hideUnchangedRegions: { enabled: true }
            });
            diff.setModel({
                original: window.monaco.editor.createModel(current.before, language),
                modified: window.monaco.editor.createModel(current.answer.code, language)
            });
        }

        function showPreview() {
            if (!current) {
                return;
            }
            if (config.preview === 'email') {
                frame.srcdoc = current.answer.code;
                return;
            }
            if (config.preview === 'styles') {
                frame.src = config.homeUrl;
                return;
            }
            var form = document.createElement('form');
            var fields = {
                _csrfToken: config.csrf, kind: config.preview, lang: lang, html: current.answer.code,
                wording: JSON.stringify(current.answer.wording)
            };
            form.method = 'post';
            form.action = config.previewUrl;
            form.target = frame.name;
            form.className = 'd-none';
            Object.keys(fields).forEach(function (name) {
                var input = document.createElement('input');
                input.type = 'hidden';
                input.name = name;
                input.value = fields[name];
                form.appendChild(input);
            });
            document.body.appendChild(form);
            form.submit();
            form.remove();
        }

        // As on a computer's screen, made smaller to fit: at the panel's own width it would be the phone's.
        function fit() {
            var page = frame.contentDocument;
            if (config.preview === 'email' || !current || !page || !page.body) {
                return;
            }
            var box = frame.parentNode;
            var scale = Math.min(1, box.clientWidth / SCREEN);
            frame.style.width = (box.clientWidth / scale) + 'px';
            frame.style.height = '0';
            var height = config.preview === 'styles' ? 900 : Math.min(page.body.scrollHeight + 8, 900);
            frame.style.height = height + 'px';
            frame.style.transform = 'scale(' + scale + ')';
            box.style.height = Math.ceil(height * scale) + 'px';
        }
        frame.addEventListener('load', fit);
        window.addEventListener('resize', fit);

        if (config.preview === 'styles') {
            // The site's own pages, with the new stylesheet in place of the one that is live.
            frame.addEventListener('load', function () {
                var page = frame.contentDocument;
                if (!current || !page || !page.head) {
                    return;
                }
                page.querySelectorAll('link[rel="stylesheet"][href*="/css/custom."]').forEach(function (link) {
                    link.remove();
                });
                var style = page.createElement('style');
                style.textContent = current.answer.styles;
                page.head.appendChild(style);
            });
        }

        if (langs) {
            langs.addEventListener('click', function (e) {
                var pressed = e.target.closest('[data-lang]');
                if (!pressed) {
                    return;
                }
                lang = pressed.dataset.lang;
                langs.querySelectorAll('[data-lang]').forEach(function (b) {
                    b.classList.toggle('active', b === pressed);
                });
                showPreview();
            });
        }
        details.addEventListener('toggle', showDiff);

        ask.addEventListener('click', function () {
            var editor = window[config.editor];
            if (!editor) {
                say(t.notReady, 'danger');
                return;
            }
            if (request.value.trim() === '') {
                say(t.nothing, 'danger');
                request.focus();
                return;
            }
            var before = codeOf(editor);
            drop();
            window.oscBusy.button(ask, true);
            say('');
            window.oscBusy.status(status, t.working);
            post(config.url, {
                surface: config.surface, record: config.record, request: request.value, code: before
            }).then(function (answer) {
                if (!answer || !answer.ok) {
                    say((answer && answer.error) || t.failed, 'danger');
                    return;
                }
                if (!answer.changed) {
                    say(answer.summary, 'body');
                    return;
                }
                current = { before: before, answer: answer };
                find('summary').textContent = answer.summary;
                find('cleaned').hidden = !answer.cleaned;
                proposal.hidden = false;
                say(t.proposed, 'success');
                showPreview();
            }).finally(function () {
                window.oscBusy.button(ask, false);
            });
        });

        use.addEventListener('click', function () {
            var editor = window[config.editor];
            var used = current;
            if (!used || !editor) {
                return;
            }
            if (codeOf(editor) !== used.before) {
                drop();
                say(t.stale, 'danger');
                return;
            }
            var wording = used.answer.wording;
            window.oscBusy.button(use, true);
            (wording.length ? post(config.wordingUrl, {
                surface: config.surface, record: config.record, wording: wording
            }) : Promise.resolve({ ok: true })).then(function (stored) {
                if (!stored || !stored.ok) {
                    say((stored && stored.error) || t.wordingFailed, 'danger');
                    return;
                }
                editor.pushUndoStop();
                editor.executeEdits('edit-with-ai', [{
                    range: editor.getModel().getFullModelRange(), text: used.answer.code
                }]);
                editor.pushUndoStop();
                wording.forEach(function (word) {
                    document.dispatchEvent(new CustomEvent('token-picker:created', {
                        detail: { key: word.key, kind: word.type }
                    }));
                });
                drop();
                request.value = '';
                say(t.used, 'success');
            }).finally(function () {
                window.oscBusy.button(use, false);
            });
        });

        find('drop').addEventListener('click', function () {
            drop();
            say('');
        });
    });
})();
