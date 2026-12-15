/**
 * A spinner while the page waits on something slow, a model above all: the same turning sign
 * everywhere, so a press that takes a minute never looks like a press that did nothing.
 *
 *   oscBusy.button(button, true)   disables it, puts a spinner in place of its icon
 *   oscBusy.button(button, false)  gives it back as it was
 *   oscBusy.status(element, text)  fills a status line with a spinner and the text
 *
 * A link or button that leaves the page (a postLink, a form's submit) needs no script of its
 * own: give it `data-osc-busy` and it turns when pressed. Loaded in <head> by every layout, so
 * any page script can call it.
 */
(function () {
    'use strict';

    function spinner() {
        var s = document.createElement('span');
        s.className = 'spinner-border spinner-border-sm me-1 osc-busy-spinner';
        s.setAttribute('aria-hidden', 'true');
        return s;
    }

    function button(btn, on) {
        if (!btn) {
            return;
        }
        var turning = btn.querySelector(':scope > .osc-busy-spinner');
        var icon = btn.querySelector(':scope > .bi');
        if (on) {
            if (!turning) {
                btn.insertBefore(spinner(), btn.firstChild);
            }
            if (icon) {
                icon.classList.add('d-none');
            }
            btn.setAttribute('aria-busy', 'true');
            if (btn.tagName === 'A') {
                btn.classList.add('disabled');
            } else {
                btn.disabled = true;
            }
            return;
        }
        if (turning) {
            turning.remove();
        }
        if (icon) {
            icon.classList.remove('d-none');
        }
        btn.removeAttribute('aria-busy');
        btn.classList.remove('disabled');
        btn.disabled = false;
    }

    function status(el, text) {
        if (!el) {
            return;
        }
        el.textContent = '';
        el.appendChild(spinner());
        el.appendChild(document.createTextNode(text));
    }

    // Declarative: something that leaves the page. Disabling a submit button inside its own
    // submit event would drop its name from what is posted, so the button turns a moment later.
    document.addEventListener('click', function (e) {
        var link = e.target.closest && e.target.closest('a[data-osc-busy]');
        if (link) {
            button(link, true);
        }
    });
    document.addEventListener('submit', function (e) {
        var btn = e.submitter;
        if (btn && btn.hasAttribute('data-osc-busy') && !e.defaultPrevented) {
            window.setTimeout(function () { button(btn, true); }, 0);
        }
    });
    // Back to a page the browser kept: nothing is waiting any more.
    window.addEventListener('pageshow', function (e) {
        if (e.persisted) {
            document.querySelectorAll('[aria-busy="true"]').forEach(function (b) { button(b, false); });
        }
    });

    window.oscBusy = { button: button, status: status };
})();
