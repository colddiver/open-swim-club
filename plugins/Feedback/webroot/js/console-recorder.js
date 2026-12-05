/*
 * What the browser saw on this page, kept so a report can carry it.
 *
 * A page cannot read its console after the fact, so this records the same things as they happen:
 * uncaught errors, rejected promises, blocked content (CSP), console.error/warn, and requests that
 * failed, were slow, or are still waiting. Clicking a link marked `data-feedback-capture` stores a
 * snapshot in localStorage under a one-time key and adds `capture=<key>` to the link; the report
 * form, in its new tab, picks it up and shows the reader what will be attached.
 *
 * Loaded first in <head>, before anything that could fail or call fetch. It does nothing until
 * something goes wrong — the listeners are idle and the list is capped — and reads the browser's
 * own request timings only when the link is clicked.
 *
 * console-recorder.js.map lists this file as ignorable, so Chrome and Edge show a console message
 * as coming from its real caller rather than from the wrapper below.
 */
(function () {
    'use strict';

    if (window.feedbackRecorder) { return; }

    var MAX_ENTRIES = 50;
    var MAX_TEXT = 1000;
    var MAX_STACK = 2000;
    var SLOW_MS = 1000;
    var MAX_REQUESTS = 30;
    var STORE_PREFIX = 'feedback.capture.';
    var STORE_TTL_MS = 60 * 60 * 1000;

    var entries = [];
    var requests = [];
    var pending = {};
    var nextId = 1;

    function now() { return Math.round(window.performance && performance.now ? performance.now() : 0); }

    function clip(s, n) {
        s = s === undefined || s === null ? '' : String(s);
        return s.length > n ? s.slice(0, n) + '…' : s;
    }

    // Same-origin URLs lose their origin: the page is ours, and the path is what anybody greps.
    function shortUrl(u) {
        try {
            var a = new URL(String(u), location.href);
            return a.origin === location.origin ? a.pathname + a.search : a.href;
        } catch (e) {
            return clip(u, 300);
        }
    }

    function push(entry) {
        entry.t = now();
        entries.push(entry);
        if (entries.length > MAX_ENTRIES) { entries.shift(); }
    }

    function describe(value) {
        if (value instanceof Error) { return value.name + ': ' + value.message; }
        if (typeof value === 'string') { return value; }
        try { return JSON.stringify(value); } catch (e) { return String(value); }
    }

    // ── Errors, rejections, blocked content ───────────────────────────────────

    window.addEventListener('error', function (ev) {
        var el = ev.target;
        // A <script>, <img> or <link> that failed to load fires a non-bubbling error on the element,
        // seen here only because this listens in the capture phase.
        if (el && el !== window && el.tagName) {
            push({kind: 'resource', message: 'Failed to load <' + el.tagName.toLowerCase() + '> '
                + shortUrl(el.src || el.href || '')});
            return;
        }
        push({
            kind: 'error',
            message: clip(ev.message, MAX_TEXT),
            source: ev.filename ? shortUrl(ev.filename) + ':' + ev.lineno + ':' + ev.colno : '',
            stack: ev.error && ev.error.stack ? clip(ev.error.stack, MAX_STACK) : ''
        });
    }, true);

    window.addEventListener('unhandledrejection', function (ev) {
        var r = ev.reason;
        push({
            kind: 'rejection',
            message: clip(describe(r), MAX_TEXT),
            stack: r && r.stack ? clip(r.stack, MAX_STACK) : ''
        });
    });

    document.addEventListener('securitypolicyviolation', function (ev) {
        push({
            kind: 'csp',
            message: clip((ev.disposition === 'report' ? '[report only] ' : '') + ev.effectiveDirective
                + ' blocked ' + (ev.blockedURI || 'inline'), MAX_TEXT),
            source: ev.sourceFile ? shortUrl(ev.sourceFile) + ':' + ev.lineNumber : ''
        });
    });

    // ── console.error / console.warn ──────────────────────────────────────────

    ['error', 'warn'].forEach(function (level) {
        var original = window.console && console[level];
        if (typeof original !== 'function') { return; }
        console[level] = function () {
            try {
                var parts = [];
                var stack = '';
                for (var i = 0; i < arguments.length; i++) {
                    parts.push(describe(arguments[i]));
                    if (!stack && arguments[i] instanceof Error && arguments[i].stack) { stack = arguments[i].stack; }
                }
                push({kind: 'console.' + level, message: clip(parts.join(' '), MAX_TEXT), stack: clip(stack, MAX_STACK)});
            } catch (e) { /* recording must never break the caller */ }
            return original.apply(this, arguments);
        };
    });

    // ── Requests the page makes ───────────────────────────────────────────────
    //
    // Tracked here rather than read from the browser's timings because those only list a request
    // once it has finished, and the one still waiting is often the one that explains everything.

    function started(method, url) {
        var id = nextId++;
        pending[id] = {method: String(method || 'GET').toUpperCase(), url: shortUrl(url), start: now()};
        return id;
    }

    function finished(id, status, failed) {
        var r = pending[id];
        if (!r) { return; }
        delete pending[id];
        var duration = now() - r.start;
        if (!failed && status < 400 && duration < SLOW_MS) { return; }
        requests.push({method: r.method, url: r.url, status: status, state: failed ? 'failed' : 'done',
            start: r.start, duration: duration});
        if (requests.length > MAX_REQUESTS) { requests.shift(); }
    }

    if (window.XMLHttpRequest) {
        var open = XMLHttpRequest.prototype.open;
        var send = XMLHttpRequest.prototype.send;
        XMLHttpRequest.prototype.open = function (method, url) {
            this.__fbRequest = {method: method, url: url};
            return open.apply(this, arguments);
        };
        XMLHttpRequest.prototype.send = function () {
            var xhr = this;
            if (xhr.__fbRequest) {
                var id = started(xhr.__fbRequest.method, xhr.__fbRequest.url);
                xhr.addEventListener('loadend', function () {
                    finished(id, xhr.status, xhr.status === 0);
                });
            }
            return send.apply(this, arguments);
        };
    }

    if (typeof window.fetch === 'function') {
        var nativeFetch = window.fetch;
        window.fetch = function (input, init) {
            var method = (init && init.method) || (input && input.method) || 'GET';
            var url = input && input.url ? input.url : input;
            var id = started(method, url);
            return nativeFetch.apply(this, arguments).then(function (response) {
                finished(id, response.status, false);
                return response;
            }, function (err) {
                // A request the page cancelled on purpose (a typeahead superseded by the next
                // keystroke) is not a failure worth reporting.
                if (err && err.name === 'AbortError') { delete pending[id]; } else { finished(id, 0, true); }
                throw err;
            });
        };
    }

    // ── The snapshot ──────────────────────────────────────────────────────────

    function snapshot() {
        var t = now();
        var all = requests.slice();
        Object.keys(pending).forEach(function (id) {
            var r = pending[id];
            all.push({method: r.method, url: r.url, status: null, state: 'pending', start: r.start, duration: t - r.start});
        });

        // Scripts, styles and images: the browser's own timings, read once, now.
        try {
            performance.getEntriesByType('resource').forEach(function (e) {
                if (e.initiatorType === 'xmlhttprequest' || e.initiatorType === 'fetch') { return; }
                var status = e.responseStatus || null;
                if (e.duration < SLOW_MS && !(status && status >= 400)) { return; }
                all.push({method: 'GET', url: shortUrl(e.name), status: status, state: 'done',
                    start: Math.round(e.startTime), duration: Math.round(e.duration), type: e.initiatorType});
            });
        } catch (e) { /* timings unavailable */ }

        var nav = null;
        try {
            var n = performance.getEntriesByType('navigation')[0];
            if (n) {
                nav = {ttfb: Math.round(n.responseStart), domReady: Math.round(n.domContentLoadedEventEnd),
                    load: Math.round(n.loadEventEnd)};
            }
        } catch (e) { /* timings unavailable */ }

        all.sort(function (a, b) { return b.duration - a.duration; });

        return {
            v: 1,
            page: shortUrl(location.href),
            age: t,
            nav: nav,
            entries: entries.slice(),
            requests: all.slice(0, MAX_REQUESTS)
        };
    }

    function expired(stored) {
        return !stored || !stored.at || Date.now() - stored.at > STORE_TTL_MS;
    }

    /*
     * Drop snapshots past their hour. A snapshot holds the page's address, its console messages and
     * the addresses of its slow requests, query strings and all, so on a shared computer the next
     * person could read the last reporter's. This ran only when somebody clicked the report link
     * again, which on most browsers is never; it runs on every page the recorder loads on now.
     */
    function prune() {
        try {
            for (var i = localStorage.length - 1; i >= 0; i--) {
                var k = localStorage.key(i);
                if (k && k.indexOf(STORE_PREFIX) === 0) {
                    var old;
                    try { old = JSON.parse(localStorage.getItem(k) || 'null'); } catch (e) { old = null; }
                    if (expired(old)) { localStorage.removeItem(k); }
                }
            }
        } catch (e) { /* storage unavailable: nothing was kept */ }
    }

    function store(data) {
        var key = Math.random().toString(36).slice(2, 12);
        prune();
        try {
            localStorage.setItem(STORE_PREFIX + key, JSON.stringify({at: Date.now(), data: data}));
            return key;
        } catch (e) {
            return null;
        }
    }

    function onActivate(ev) {
        var link = ev.target && ev.target.closest ? ev.target.closest('a[data-feedback-capture]') : null;
        if (!link) { return; }
        var key = store(snapshot());
        if (!key) { return; }
        var url = new URL(link.href, location.href);
        url.searchParams.set('capture', key);
        link.href = url.href;
    }

    document.addEventListener('click', onActivate, true);
    document.addEventListener('auxclick', onActivate, true);
    prune();

    window.feedbackRecorder = {snapshot: snapshot};

    /*
     * The report form's side: take a stored snapshot by its key. Not removed on reading, because the
     * form reads it again when it comes back with a validation error; but nothing older than the
     * hour is handed over, whether or not anything has pruned it yet (prune() above runs first on
     * this page too).
     */
    window.feedbackRecorder.take = function (key) {
        if (!/^[a-z0-9]{1,20}$/.test(key || '')) { return null; }
        try {
            var stored = JSON.parse(localStorage.getItem(STORE_PREFIX + key) || 'null');
            return expired(stored) ? null : stored.data || null;
        } catch (e) {
            return null;
        }
    };
    window.feedbackRecorder.forget = function (key) {
        try { localStorage.removeItem(STORE_PREFIX + key); } catch (e) { /* nothing to forget */ }
    };
})();
//# sourceMappingURL=console-recorder.js.map
