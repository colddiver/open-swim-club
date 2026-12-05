<?php
/**
 * Wiring + client-side data for the `user_autocomplete` picker element.
 * Include ONCE per page (after the pickers). Filters over the full user list
 * entirely client-side, so no server round-trips while typing.
 *
 * @var \App\View\AppView $this
 * @var array $users  [id => full name] — the same map passed to the pickers.
 */
$users = $users ?? [];
?>
<script>
(function () {
    // A list, not the map itself: JavaScript puts integer keys in numeric order, which would undo
    // the order the caller chose (the newest meet first, say).
    var userAcItems = <?= json_encode(
        array_map(fn($id, $name) => ['id' => (string)$id, 'name' => (string)$name], array_keys($users), $users),
        JSON_UNESCAPED_UNICODE,
    ) ?>;

    // Case aside, an underscore reads as a space: "new york" finds America/New_York.
    function norm(s) { return (s == null ? '' : String(s)).toLowerCase().replace(/_/g, ' '); }

    function escHtml(s) { var d = document.createElement('div'); d.textContent = s == null ? '' : s; return d.innerHTML; }

    // The picker writes the chosen id straight into a hidden input, and assigning
    // a value in script fires nothing. Anything wanting to react to a selection
    // was left polling the field. Dispatch a real change event instead — only
    // when the value actually moved, so listeners are not woken for nothing.
    function setSelection(hidden, value) {
        if (hidden.value === value) { return; }
        hidden.value = value;
        hidden.dispatchEvent(new Event('change', { bubbles: true }));
    }

    function attachUserAutocomplete(scope) {
        (scope || document).querySelectorAll('.user-ac').forEach(function (wrap) {
            if (wrap.dataset.acInit) return;
            wrap.dataset.acInit = '1';
            var input  = wrap.querySelector('.user-ac-input');
            var hidden = wrap.querySelector('.user-ac-hidden');
            var list   = wrap.querySelector('.user-ac-list');
            if (!input || !hidden || !list) return;

            function render(q) {
                q = norm(q).trim();
                list.innerHTML = '';
                var matches = userAcItems.filter(function (it) {
                    return norm(it.name).indexOf(q) !== -1;
                }).slice(0, 50);
                if (!matches.length) { list.classList.add('d-none'); return; }
                matches.forEach(function (it) {
                    var btn = document.createElement('button');
                    btn.type = 'button';
                    btn.className = 'list-group-item list-group-item-action py-1 small';
                    btn.textContent = it.name;
                    btn.addEventListener('mousedown', function (e) {
                        e.preventDefault();              // beat the input blur
                        setSelection(hidden, it.id);
                        input.value  = it.name;
                        input.classList.remove('is-invalid');
                        list.classList.add('d-none');
                    });
                    list.appendChild(btn);
                });
                list.classList.remove('d-none');
            }

            input.addEventListener('focus', function () { render(input.value); });
            input.addEventListener('input', function () {
                setSelection(hidden, '');                // invalid until a row is picked
                render(input.value);
            });
            input.addEventListener('blur', function () {
                setTimeout(function () {
                    list.classList.add('d-none');
                    if (!hidden.value) {
                        var typed = norm(input.value).trim();
                        var exact = userAcItems.filter(function (it) { return norm(it.name) === typed; })[0];
                        if (exact) { setSelection(hidden, exact.id); input.value = exact.name; }
                        else { input.value = ''; }       // clear free text that matched nothing
                    }
                }, 150);
            });
        });
    }

    document.addEventListener('DOMContentLoaded', function () {
        attachUserAutocomplete(document);

        // Required pickers carry data-required on the hidden field; block submit
        // and flag the box if nothing is selected (hidden inputs skip HTML5 validation).
        document.querySelectorAll('form').forEach(function (form) {
            form.addEventListener('submit', function (e) {
                var invalid = false;
                form.querySelectorAll('.user-ac-hidden[data-required]').forEach(function (h) {
                    if (!h.value) {
                        invalid = true;
                        var inp = h.closest('.user-ac').querySelector('.user-ac-input');
                        if (inp) { inp.classList.add('is-invalid'); }
                    }
                });
                if (invalid) { e.preventDefault(); }
            });
        });
    });

    window.attachUserAutocomplete = attachUserAutocomplete;   // for dynamically added rows
}());
</script>
