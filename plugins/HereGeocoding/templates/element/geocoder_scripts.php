<?php
/**
 * HereGeocoding — emit the window.hereGeo JS definition exactly once per page.
 *
 * Include this element directly on any page that builds geocoder widgets
 * dynamically (e.g. via a <template> tag + JS clone) so the global is always
 * available even when no server-rendered autocomplete widgets are present.
 *
 * autocomplete.php also delegates here, so the definition is never emitted twice.
 */
// Remembered on the view, not in a `static`: each element render is a fresh include, so a static
// never survived to the second call and the script went out once per widget.
if ($this->get('_hereGeoScriptsEmitted')) {
    return;
}
$this->set('_hereGeoScriptsEmitted', true);

// Built by the router rather than spelled, so a change of path or a base directory follows.
$hereGeoUrls = [];
foreach (['autocomplete' => 'autocomplete', 'save' => 'save', 'saveManual' => 'saveManual'] as $key => $action) {
    $hereGeoUrls[$key] = $this->Url->build([
        'prefix' => false, 'plugin' => 'HereGeocoding', 'controller' => 'Locations', 'action' => $action,
    ]);
}
?>
<script>
/* HereGeocoding — global helpers, emitted once */
window.hereGeo = {
    urls: <?= json_encode($hereGeoUrls, JSON_HEX_TAG | JSON_UNESCAPED_SLASHES) ?>,

    init: function (wrap) {
        var timer = null;

        var inp = wrap.querySelector('.here-search-input');
        if (!inp || inp._hereInit) { return; }
        inp._hereInit = true;

        // The address the hidden id stands for. Typing makes the text something else, so the id is
        // cleared at once: a form submitted then used to save the old address under the new words.
        // Leaving the box without picking puts the old one back; emptying it clears the address.
        var hidden = wrap.querySelector('input[type="hidden"]');
        wrap._hereConfirmed = { id: hidden.value, title: inp.value };

        inp.addEventListener('blur', function () {
            setTimeout(function () {
                var kept = wrap._hereConfirmed;
                if (wrap._hereSaving || hidden.value !== '' || inp.value.trim() === '' || kept.id === '') { return; }
                inp.value = kept.title;
                hidden.value = kept.id;
                window.hereGeo.hide(wrap);
            }, 250);
        });

        // ── Debounced input → fetch ──────────────────────────────────────────
        inp.addEventListener('input', function () {
            hidden.value = '';
            window.hereGeo.error(wrap, '');
            clearTimeout(timer);
            var q = inp.value.trim();
            if (q.length < 2) { window.hereGeo.hide(wrap); return; }
            timer = setTimeout(function () { window.hereGeo.fetch(wrap, q); }, 300);
        });

        // ── Escape closes dropdown ───────────────────────────────────────────
        inp.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') { window.hereGeo.hide(wrap); }
        });

        // ── Clear button ─────────────────────────────────────────────────────
        var clearBtn = wrap.querySelector('.here-clear-btn');
        if (clearBtn) {
            clearBtn.addEventListener('click', function (e) {
                inp.value = '';
                hidden.value = '';
                wrap._hereConfirmed = { id: '', title: '' };
                clearBtn.style.display = 'none';
                window.hereGeo.hide(wrap);
                e.preventDefault();
            });
        }

        // ── Suggestion click ─────────────────────────────────────────────────
        var ul = wrap.querySelector('.here-suggestions');
        if (ul) {
            ul.addEventListener('click', function (e) {
                var li = e.target.closest('li[data-index]');
                if (!li) { return; }
                var items = wrap._hereItems || [];
                var item  = items[parseInt(li.dataset.index, 10)];
                if (item) { window.hereGeo.select(wrap, item); }
            });
        }

        // ── Click outside closes dropdown ────────────────────────────────────
        document.addEventListener('click', function (e) {
            if (!wrap.contains(e.target)) { window.hereGeo.hide(wrap); }
        });

        // ── Manual-entry fallback (when HERE can't find the address) ─────────
        var manual = wrap.querySelector('.here-manual');
        var prompt = wrap.querySelector('.here-manual-prompt');
        var toggle = wrap.querySelector('.here-manual-toggle');
        var cancel = wrap.querySelector('.here-manual-cancel');
        var msave  = wrap.querySelector('.here-manual-save');
        if (toggle) {
            toggle.addEventListener('click', function (e) {
                e.preventDefault();
                window.hereGeo.hide(wrap);
                if (manual) { manual.style.display = ''; }
                if (prompt) { prompt.style.display = 'none'; }
                var s = wrap.querySelector('.here-manual-street');
                if (s && !s.value) { s.value = inp.value.trim(); } // seed with what they typed
                if (s) { s.focus(); }
            });
        }
        if (cancel) {
            cancel.addEventListener('click', function () {
                if (manual) { manual.style.display = 'none'; }
                if (prompt) { prompt.style.display = ''; }
            });
        }
        if (msave) {
            msave.addEventListener('click', function () { window.hereGeo.saveManual(wrap); });
        }
    },

    fetch: function (wrap, q) {
        var country = wrap.dataset.country || '';

        // No `lang`: the server searches in the session's language already, and a `?lang=` on any
        // request is how the application switches language, so every keystroke from a tab left
        // open in the other language switched the whole session back.
        var url = window.hereGeo.urls.autocomplete
                + '?q=' + encodeURIComponent(q)
                + (country ? '&country=' + encodeURIComponent(country) : '');

        fetch(url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
            .then(function (r) {
                if (!r.ok) {
                    return r.text().then(function (t) {
                        console.error('[HereGeocoding] autocomplete HTTP ' + r.status, t.slice(0, 400));
                        return { items: [] };
                    });
                }
                return r.json();
            })
            .then(function (data) {
                wrap._hereItems = data.items || [];
                window.hereGeo.render(wrap, wrap._hereItems);
            })
            .catch(function (err) {
                console.error('[HereGeocoding] fetch error:', err);
                window.hereGeo.hide(wrap);
            });
    },

    render: function (wrap, items) {
        var ul = wrap.querySelector('.here-suggestions');
        if (!ul) { return; }
        if (!items.length) {
            window.hereGeo.hide(wrap);
            // Draw attention to the manual-entry option when nothing matched.
            var toggle = wrap.querySelector('.here-manual-toggle');
            if (toggle && wrap.querySelector('input[type="hidden"]').value === '') {
                toggle.classList.add('fw-semibold', 'text-danger');
            }
            return;
        }

        ul.innerHTML = items.map(function (item, i) {
            var sub = (item.address && item.address.label)
                    ? '<small class="text-muted d-block">' + window.hereGeo.esc(item.address.label) + '</small>'
                    : '';
            return '<li class="list-group-item list-group-item-action py-2 px-3"'
                 + ' style="cursor:pointer" data-index="' + i + '">'
                 + '<span class="fw-semibold">' + window.hereGeo.esc(item.title || '') + '</span>'
                 + sub + '</li>';
        }).join('');

        ul.style.display = '';
    },

    error: function (wrap, message) {
        var box = wrap.querySelector('.here-error');
        if (!box) { return; }
        box.textContent = message;
        box.style.display = message ? '' : 'none';
    },

    select: function (wrap, item) {
        if (wrap._hereSaving) { return; }
        window.hereGeo.hide(wrap);
        var inp = wrap.querySelector('.here-search-input');
        var hidden = wrap.querySelector('input[type="hidden"]');
        inp.value = item.title || '';
        wrap._hereSaving = true;

        var csrf = document.querySelector('input[name="_csrfToken"]');
        // Not saved: the box goes back to the address the form holds, and says so.
        var fail = function (message) {
            var kept = wrap._hereConfirmed || { id: '', title: '' };
            inp.value = kept.title;
            hidden.value = kept.id;
            window.hereGeo.error(wrap, message || <?= json_encode(__('Could not save address.')) ?>);
        };

        fetch(window.hereGeo.urls.save, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrf ? csrf.value : ''
            },
            body: JSON.stringify({ here_id: item.id })
        })
        .then(function (r) { return r.json(); })
        .then(function (data) {
            wrap._hereSaving = false;
            if (!data || !data.id) { fail(data && data.error); return; }
            hidden.value = data.id;
            wrap._hereConfirmed = { id: String(data.id), title: inp.value };
            window.hereGeo.error(wrap, '');
            var cb = wrap.querySelector('.here-clear-btn');
            if (cb) { cb.style.display = ''; }
            wrap.dispatchEvent(new CustomEvent('here:selected', {
                bubbles: true,
                detail: { item: item, locationId: data.id }
            }));
        })
        .catch(function (err) {
            wrap._hereSaving = false;
            console.error('[HereGeocoding] save error:', err);
            fail(<?= json_encode(__('Could not reach the server.')) ?>);
        });
    },

    saveManual: function (wrap) {
        var val = function (sel) { var el = wrap.querySelector(sel); return el ? el.value.trim() : ''; };
        var street = val('.here-manual-street');
        var city   = val('.here-manual-city');
        var state  = val('.here-manual-state');
        var postal = val('.here-manual-postal');
        var errBox = wrap.querySelector('.here-manual-error');
        if (errBox) { errBox.style.display = 'none'; }

        if (!street && !city) {
            if (errBox) { errBox.textContent = <?= json_encode(__('Enter at least a street or city.')) ?>; errBox.style.display = ''; }
            return;
        }

        // One row per press: a double click used to save the same typed address twice.
        if (wrap._hereManualBusy) { return; }
        wrap._hereManualBusy = true;

        var csrf = document.querySelector('input[name="_csrfToken"]');
        var body = new URLSearchParams({
            street: street, city: city, state: state,
            postal_code: postal, country_code: wrap.dataset.country || ''
        });

        fetch(window.hereGeo.urls.saveManual, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrf ? csrf.value : ''
            },
            body: body.toString()
        })
        .then(function (r) { return r.json().then(function (d) { return { ok: r.ok, data: d }; }); })
        .then(function (res) {
            wrap._hereManualBusy = false;
            if (!res.ok || !res.data.id) {
                if (errBox) { errBox.textContent = (res.data && res.data.error) || <?= json_encode(__('Could not save address.')) ?>; errBox.style.display = ''; }
                return;
            }
            var inp = wrap.querySelector('.here-search-input');
            if (inp) { inp.value = res.data.title || street; }
            wrap.querySelector('input[type="hidden"]').value = res.data.id;
            wrap._hereConfirmed = { id: String(res.data.id), title: inp ? inp.value : street };

            var manual = wrap.querySelector('.here-manual');
            var prompt = wrap.querySelector('.here-manual-prompt');
            if (manual) { manual.style.display = 'none'; }
            if (prompt) { prompt.style.display = ''; }
            var cb = wrap.querySelector('.here-clear-btn');
            if (cb) { cb.style.display = ''; }

            wrap.dispatchEvent(new CustomEvent('here:selected', {
                bubbles: true, detail: { locationId: res.data.id, manual: true }
            }));
        })
        .catch(function (err) {
            wrap._hereManualBusy = false;
            console.error('[HereGeocoding] manual save error:', err);
            if (errBox) { errBox.textContent = <?= json_encode(__('Could not reach the server.')) ?>; errBox.style.display = ''; }
        });
    },

    hide: function (wrap) {
        var ul = wrap.querySelector('.here-suggestions');
        if (ul) { ul.style.display = 'none'; ul.innerHTML = ''; }
    },

    esc: function (s) {
        return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;')
                        .replace(/>/g, '&gt;').replace(/"/g, '&quot;');
    }
};
</script>
