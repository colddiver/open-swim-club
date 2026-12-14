/**
 * The offer to delete a board photograph once the workout read from it is saved
 * (templates/element/flash/board_photo.php). Delete posts to ContentPhotos::delete; Keep it closes.
 */
(function () {
    'use strict';

    document.querySelectorAll('.board-photo-cleanup').forEach(function (box) {
        var config = JSON.parse(box.querySelector('script[type="application/json"]').textContent);
        var remove = box.querySelector('.board-photo-delete');

        box.querySelector('.board-photo-keep').addEventListener('click', function () {
            box.remove();
        });

        remove.addEventListener('click', function () {
            remove.disabled = true;
            fetch(config.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-CSRF-Token': config.csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                }
            }).then(function (r) {
                return r.json().catch(function () { return { success: false }; });
            }, function () {
                return { success: false };
            }).then(function (d) {
                if (!d || !d.success) {
                    box.classList.replace('alert-info', 'alert-danger');
                    box.querySelector('.flex-grow-1').textContent = (d && d.error) || config.strings.failed;
                    remove.disabled = false;
                    return;
                }
                box.classList.replace('alert-info', 'alert-success');
                box.textContent = config.strings.deleted;
                // The practice page's own gallery still shows it: reload that page to drop it.
                if (document.querySelector('img[src*="/image/content/' + config.photoId + '"]')) {
                    window.setTimeout(function () { window.location.reload(); }, 1200);
                }
            });
        });
    });
})();
