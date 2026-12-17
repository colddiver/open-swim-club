<?php
/**
 * Lazy-loads every `.profile-section-body[data-section-url]` on the page.
 *
 * Shared by /users/profile and /admin/users/view: both render the same section
 * fragments, only from different endpoints, and the fetching is identical.
 * Exposes reloadProfileSection(url) so a page can refresh one section after
 * changing something -- the member's profile does this when swim times are
 * imported.
 *
 * @var \App\View\AppView $this
 */
?>
<script>
document.addEventListener('DOMContentLoaded', function () {
    function loadSection(el) {
        fetch(el.dataset.sectionUrl, {headers: {'X-Requested-With': 'XMLHttpRequest'}})
            .then(function (r) { return r.text(); })
            .then(function (html) {
                el.innerHTML = html;
                el.querySelectorAll('script').forEach(function (oldScript) {
                    var s = document.createElement('script');
                    s.textContent = oldScript.textContent;
                    document.head.appendChild(s);
                    document.head.removeChild(s);
                });
            })
            .catch(function () { el.innerHTML = '<p class="text-danger small p-2 mb-0">' + <?= json_encode(h(__('Could not load section.'))) ?> + '</p>'; });
    }

    window.reloadProfileSection = function (url) {
        var el = document.querySelector('.profile-section-body[data-section-url="' + url + '"]');
        if (el) { loadSection(el); }
    };

    document.querySelectorAll('.profile-section-body[data-section-url]').forEach(loadSection);
});
</script>
