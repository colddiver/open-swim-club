/**
 * The humane half of the idle timeout (audit finding F11).
 *
 * The server signs an idle session out on its own (config/app.php `Session.timeout`); this is what
 * a person sees before that happens — a warning with a countdown and a way to stay — so a session
 * does not vanish under them without a word. With JavaScript off, the server still enforces the
 * timeout; this only makes it kind.
 *
 * Config rides in on <body data-*>, and the script does nothing unless the timeout attribute is
 * there, which the layout only emits for a signed-in visitor.
 *
 *   data-session-timeout   minutes of inactivity before sign-out
 *   data-session-warn      minutes before that to start warning
 *   data-session-keepalive POST here to reset the server's idle clock
 *   data-session-logout    where to send an idle sign-out (carries ?reason=idle)
 *   data-session-signout   where the "Sign out now" button goes (a full, explicit sign-out)
 *   data-session-csrf      the CSRF token, so the keepalive POST is accepted
 *
 * Two open tabs agree through localStorage: activity in one is activity for both, and answering the
 * prompt in one dismisses it in the other. A tab that was hidden recomputes from the shared
 * timestamp when it comes back, rather than trusting a setInterval the browser may have throttled
 * to nothing while it was in the background.
 *
 * A page that is itself the work — the attendance roster, the stopwatch, open for a two-hour
 * practice with long gaps between touches — calls SessionTimeout.holdOpen() to keep the session
 * alive while it is open, so a coach is never signed out mid-practice.
 */
(function () {
    'use strict';

    var body = document.body;
    var timeoutMin = parseInt(body.getAttribute('data-session-timeout') || '', 10);
    if (!timeoutMin || timeoutMin <= 0) {
        return; // Signed out, or the layout did not ask for the prompt.
    }

    var warnMin = parseInt(body.getAttribute('data-session-warn') || '2', 10);
    var keepaliveUrl = body.getAttribute('data-session-keepalive') || '/users/keepalive';
    var logoutUrl = body.getAttribute('data-session-logout') || '/logout?reason=idle';
    var signoutUrl = body.getAttribute('data-session-signout') || '/logout';
    var csrf = body.getAttribute('data-session-csrf') || '';

    var TIMEOUT_MS = timeoutMin * 60 * 1000;
    var WARN_MS = warnMin * 60 * 1000;
    var STORAGE_KEY = 'osc.session.lastActivity';
    var ACTIVITY_THROTTLE_MS = 30 * 1000; // Do not write to storage on every mouse move.
    var HOLD_PING_MS = 5 * 60 * 1000;     // How often a held-open page pings the server.

    var lastStoredWrite = 0;
    var holding = false;
    var modal = null;
    var countdownEl = null;
    var tickHandle = null;

    // ── Activity, shared across tabs ────────────────────────────────────────────

    function now() {
        return Date.now();
    }

    function readLastActivity() {
        try {
            var v = parseInt(window.localStorage.getItem(STORAGE_KEY) || '', 10);
            return v > 0 ? v : now();
        } catch (e) {
            return now(); // Private mode, storage disabled: fall back to this tab alone.
        }
    }

    function markActivity(force) {
        var t = now();
        if (!force && t - lastStoredWrite < ACTIVITY_THROTTLE_MS) {
            return;
        }
        lastStoredWrite = t;
        try {
            window.localStorage.setItem(STORAGE_KEY, String(t));
        } catch (e) {
            /* storage unavailable — this tab still tracks via lastStoredWrite */
        }
        hideModal();
    }

    // ── The prompt ──────────────────────────────────────────────────────────────

    function buildModal() {
        if (modal) {
            return;
        }
        var overlay = document.createElement('div');
        overlay.setAttribute('role', 'dialog');
        overlay.setAttribute('aria-modal', 'true');
        overlay.setAttribute('aria-labelledby', 'osc-session-title');
        overlay.style.cssText = 'position:fixed;inset:0;z-index:2000;display:none;' +
            'align-items:center;justify-content:center;background:rgba(0,0,0,.5);';

        var card = document.createElement('div');
        card.style.cssText = 'background:var(--bs-body-bg,#fff);color:var(--bs-body-color,#212529);' +
            'max-width:24rem;width:calc(100% - 2rem);border-radius:.5rem;padding:1.5rem;' +
            'box-shadow:0 1rem 3rem rgba(0,0,0,.35);text-align:center;';

        var title = document.createElement('h5');
        title.id = 'osc-session-title';
        title.style.marginTop = '0';
        title.textContent = body.getAttribute('data-session-title') || 'Still there?';

        var msg = document.createElement('p');
        msg.className = 'mb-3';
        var lead = body.getAttribute('data-session-message') ||
            "You'll be signed out in {0} for inactivity.";
        countdownEl = document.createElement('strong');
        countdownEl.textContent = '0:00';
        // Split the sentence around {0} so the countdown is a live node, not a re-rendered string.
        var parts = lead.split('{0}');
        msg.appendChild(document.createTextNode(parts[0] || ''));
        msg.appendChild(countdownEl);
        msg.appendChild(document.createTextNode(parts[1] || ''));

        var stay = document.createElement('button');
        stay.type = 'button';
        stay.className = 'btn btn-primary w-100 mb-2';
        stay.textContent = body.getAttribute('data-session-stay') || 'Stay signed in';
        stay.addEventListener('click', staySignedIn);

        var out = document.createElement('button');
        out.type = 'button';
        out.className = 'btn btn-outline-secondary w-100';
        out.textContent = body.getAttribute('data-session-signout-label') || 'Sign out now';
        out.addEventListener('click', function () {
            window.location.href = signoutUrl;
        });

        card.appendChild(title);
        card.appendChild(msg);
        card.appendChild(stay);
        card.appendChild(out);
        overlay.appendChild(card);
        document.body.appendChild(overlay);
        modal = overlay;
    }

    function showModal() {
        buildModal();
        if (modal.style.display !== 'flex') {
            modal.style.display = 'flex';
        }
    }

    function hideModal() {
        if (modal && modal.style.display !== 'none') {
            modal.style.display = 'none';
        }
    }

    function formatCountdown(ms) {
        var total = Math.max(0, Math.ceil(ms / 1000));
        var m = Math.floor(total / 60);
        var s = total % 60;
        return m + ':' + (s < 10 ? '0' : '') + s;
    }

    // ── Keeping the session alive ───────────────────────────────────────────────

    function keepalive() {
        return fetch(keepaliveUrl, {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrf, 'X-Requested-With': 'XMLHttpRequest' },
            credentials: 'same-origin',
        });
    }

    function staySignedIn() {
        keepalive().then(function (res) {
            if (res.status === 401) {
                // The server let go before we asked; go where an idle sign-out goes.
                window.location.href = logoutUrl;
                return;
            }
            markActivity(true);
        }).catch(function () {
            markActivity(true); // A network blip is not a reason to sign somebody out.
        });
    }

    // ── The loop ────────────────────────────────────────────────────────────────

    function tick() {
        if (holding) {
            return; // A held-open page never prompts; see holdOpen().
        }
        var idle = now() - readLastActivity();
        var remaining = TIMEOUT_MS - idle;

        if (remaining <= 0) {
            window.location.href = logoutUrl;
            return;
        }
        if (idle >= TIMEOUT_MS - WARN_MS) {
            showModal();
            if (countdownEl) {
                countdownEl.textContent = formatCountdown(remaining);
            }
        } else {
            hideModal();
        }
    }

    // ── Held-open pages (attendance, stopwatch) ─────────────────────────────────

    var holdHandle = null;
    function holdOpen() {
        if (holding) {
            return;
        }
        holding = true;
        hideModal();
        markActivity(true);
        keepalive();
        holdHandle = window.setInterval(function () {
            if (document.visibilityState === 'hidden') {
                return; // Do not prop a tab open in the background; only a page actually shown.
            }
            markActivity(true);
            keepalive();
        }, HOLD_PING_MS);
    }

    function releaseOpen() {
        holding = false;
        if (holdHandle) {
            window.clearInterval(holdHandle);
            holdHandle = null;
        }
    }

    // ── Wiring ──────────────────────────────────────────────────────────────────

    // Activity first asks whether the time already ran out. A tab whose timers were suspended --
    // the computer asleep, a window behind another -- can see a mouse move before its next tick,
    // and counting that move as activity would restart a clock that had expired hours ago.
    function onActivity() {
        if (!holding && now() - readLastActivity() >= TIMEOUT_MS) {
            window.location.href = logoutUrl;
            return;
        }
        markActivity(false);
    }

    ['click', 'keydown', 'scroll', 'touchstart', 'mousemove'].forEach(function (evt) {
        window.addEventListener(evt, onActivity, { passive: true });
    });

    window.addEventListener('storage', function (e) {
        if (e.key === STORAGE_KEY) {
            hideModal(); // Another tab saw activity or answered the prompt.
        }
    });

    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible') {
            tick(); // Recompute from the shared clock rather than a throttled timer.
        }
    });

    markActivity(true);
    tickHandle = window.setInterval(tick, 1000);

    window.SessionTimeout = { holdOpen: holdOpen, releaseOpen: releaseOpen, keepalive: keepalive };
}());
