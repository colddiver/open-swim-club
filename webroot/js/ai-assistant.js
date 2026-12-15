/**
 * The admin assistant's conversation (templates/element/ai_assistant/chat.php): ask, show the
 * answer, go on with the same conversation. Answers arrive as HTML the server has sanitised.
 */
(function () {
    'use strict';

    function init(root) {
        var config = JSON.parse(root.dataset.aiAssistant);
        var log = root.querySelector('[data-log]');
        var status = root.querySelector('[data-status]');
        var form = root.querySelector('form[data-ask]');
        var input = form.querySelector('textarea');
        var button = form.querySelector('button[type=submit], button:not([type])');
        var conversation = config.conversationId;
        var KEY = 'aiAssistantConversation';

        if (!conversation && config.remember) {
            var kept = window.sessionStorage.getItem(KEY);
            if (kept) load(kept);
        }

        function turn(role, html, isText) {
            var div = document.createElement('div');
            div.className = 'ai-turn ai-turn-' + role + ' mb-3';
            var who = document.createElement('div');
            who.className = 'small fw-semibold text-muted';
            who.textContent = role === 'user' ? config.text.you : config.text.assistant;
            var body = document.createElement('div');
            body.className = 'ai-turn-body';
            if (isText) { body.textContent = html; } else { body.innerHTML = html; }
            div.appendChild(who);
            div.appendChild(body);
            log.appendChild(div);
            log.scrollTop = log.scrollHeight;
            return body;
        }

        function note(text, kind) {
            var p = document.createElement('p');
            p.className = 'small mb-3 ' + (kind === 'error' ? 'text-danger' : 'text-muted');
            p.textContent = text;
            log.appendChild(p);
            log.scrollTop = log.scrollHeight;
        }

        function remember(id) {
            conversation = id;
            if (config.remember && id) window.sessionStorage.setItem(KEY, String(id));
        }

        function load(id) {
            fetch(config.historyUrl + '/' + encodeURIComponent(id), {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}})
                .then(function (r) { if (!r.ok) throw new Error('HTTP ' + r.status); return r.json(); })
                .then(function (data) {
                    remember(data.conversation_id);
                    log.textContent = '';
                    data.turns.forEach(function (t) { turn(t.role, t.html, false); });
                })
                .catch(function () { window.sessionStorage.removeItem(KEY); conversation = null; });
        }

        function busy(on) {
            window.oscBusy.button(button, on);
            input.disabled = on;
            status.classList.toggle('d-none', !on);
            if (on) {
                window.oscBusy.status(status, config.text.thinking);
            } else {
                status.textContent = '';
            }
        }

        form.addEventListener('submit', function (e) {
            e.preventDefault();
            var question = input.value.trim();
            if (!question) return;
            turn('user', question, true);
            input.value = '';
            busy(true);
            var body = new FormData();
            body.append('question', question);
            if (conversation) body.append('conversation_id', conversation);
            fetch(config.askUrl, {
                method: 'POST',
                headers: {'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': config.csrf, 'Accept': 'application/json'},
                body: body
            })
                .then(function (r) {
                    var type = r.headers.get('Content-Type') || '';
                    if (type.indexOf('application/json') < 0) throw new Error('HTTP ' + r.status);
                    return r.json();
                })
                .then(function (data) {
                    if (data.conversation_id) remember(data.conversation_id);
                    if (!data.ok) { note(data.error, 'error'); return; }
                    if (data.html) turn('assistant', data.html, false);
                    (data.notes || []).forEach(function (n) { note(n); });
                })
                .catch(function (err) {
                    note(config.text.failed.replace('{0}', err && err.message ? err.message : String(err)), 'error');
                })
                .then(function () { busy(false); input.focus(); });
        });

        input.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && !e.shiftKey) {
                e.preventDefault();
                form.requestSubmit();
            }
        });

        root.querySelector('[data-new]').addEventListener('click', function () {
            conversation = null;
            window.sessionStorage.removeItem(KEY);
            log.textContent = '';
            input.focus();
        });
    }

    document.querySelectorAll('[data-ai-assistant]').forEach(init);
})();
