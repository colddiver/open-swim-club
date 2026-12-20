<?php
/**
 * Opens and closes the rows of events_row. Once per page, after its tables; `.js-events-all` is a button
 * that does it for everybody.
 *
 * @var \App\View\AppView $this
 */
?>
<script>
(function () {
    const toggles = Array.from(document.querySelectorAll('.js-events-toggle'));
    const all = document.querySelector('.js-events-all');
    const words = <?= json_encode(['show' => __('Show everyone’s events'), 'hide' => __('Hide the events')]) ?>;
    function isOpen(toggle) { return toggle.getAttribute('aria-expanded') === 'true'; }
    function set(toggle, open) {
        const row = document.getElementById(toggle.getAttribute('aria-controls'));
        if (!row) { return; }
        row.hidden = !open;
        toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
        toggle.querySelector('i').className = 'bi ms-1 ' + (open ? 'bi-chevron-up' : 'bi-chevron-down');
    }
    function label() {
        if (all) { all.textContent = toggles.every(isOpen) ? words.hide : words.show; }
    }
    toggles.forEach(function (toggle) {
        toggle.addEventListener('click', function () { set(toggle, !isOpen(toggle)); label(); });
    });
    if (!all) { return; }
    all.hidden = toggles.length === 0;
    all.addEventListener('click', function () {
        const open = !toggles.every(isOpen);
        toggles.forEach(function (toggle) { set(toggle, open); });
        label();
    });
    label();
})();
</script>
