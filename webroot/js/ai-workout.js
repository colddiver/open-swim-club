/**
 * The coach's *Build with AI* on the workout page (Docs/ai-assistance.md, section 8), rendered by
 * templates/element/ai_workout_panel.php.
 *
 * Sends the shorthand, or the id of a photograph of the board, and fills the workout builder
 * (through window.workoutBuilder, webroot/js/workout.js) and the description in every language.
 * It writes nothing on the server: the form's Save does. After a photograph, what was read on the
 * board goes into the shorthand box, so a misread number can be corrected and built again.
 */
(function () {
    'use strict';

    document.querySelectorAll('.ai-workout-panel').forEach(function (panel) {
        var config = JSON.parse(panel.querySelector('script[type="application/json"]').textContent);
        var t = config.strings;
        var form = panel.closest('form') || document.querySelector('form.workout-form');
        var shorthand = panel.querySelector('.ai-workout-shorthand');
        var button = panel.querySelector('.ai-workout-button');
        var status = panel.querySelector('.ai-workout-status');
        var clear = panel.querySelector('.ai-workout-clear');
        var compare = panel.querySelector('.ai-workout-compare');
        var textColumn = panel.querySelector('.ai-workout-text');
        var spinner = button.querySelector('.spinner-border');

        // The chosen photograph, large, beside the shorthand: what was read is checked against it.
        // It stays after a build, when the radio is cleared, because that is when it is needed.
        function showPhoto(radio) {
            var thumb = radio && radio.closest('label').querySelector('img');
            if (!compare || !thumb) {
                return;
            }
            var src = thumb.getAttribute('src');
            compare.querySelector('.ai-workout-compare-image').src = src;
            compare.querySelector('.ai-workout-compare-open').href = src;
            compare.classList.remove('d-none');
            textColumn.classList.add('col-lg-6');
            fitText();
        }

        // The shorthand box grows to show every line, so nothing read is hidden behind a scrollbar.
        function fitText() {
            shorthand.style.height = 'auto';
            shorthand.style.height = Math.max(shorthand.scrollHeight + 2, 120) + 'px';
        }

        shorthand.addEventListener('input', fitText);
        panel.querySelectorAll('.ai-workout-photo').forEach(function (r) {
            r.addEventListener('change', function () { showPhoto(r); });
        });
        showPhoto(panel.querySelector('.ai-workout-photo:checked'));
        var icon = button.querySelector('.bi');

        function photo() {
            var checked = panel.querySelector('.ai-workout-photo:checked');
            return checked ? checked.value : null;
        }

        // Arrived from "Build from the board photo": the photograph is chosen, the button is next.
        if (photo()) {
            panel.scrollIntoView({ block: 'center' });
            button.focus({ preventScroll: true });
        }

        function say(text, kind) {
            status.textContent = text;
            status.className = 'ai-workout-status small mt-2 text-' + (kind || 'body-secondary');
        }

        function descriptionFields() {
            var found = {};
            (form || document).querySelectorAll('[data-ai-field="description"][data-ai-locale]').forEach(function (el) {
                found[el.dataset.aiLocale] = el;
            });
            return found;
        }

        function hasDescription() {
            var fields = descriptionFields();
            return Object.keys(fields).some(function (locale) {
                var el = fields[locale];
                var value = el.quill ? el.quill.getText() : (el.value || '');
                return value.trim() !== '';
            });
        }

        function setValue(el, html) {
            if (el.quill) {
                el.quill.setContents(el.quill.clipboard.convert({ html: html }), 'user');
                el.value = html;
            } else {
                el.value = html;
                el.dispatchEvent(new Event('input', { bubbles: true }));
            }
        }

        if (clear) {
            clear.addEventListener('click', function () {
                panel.querySelectorAll('.ai-workout-photo').forEach(function (r) { r.checked = false; });
                shorthand.focus();
            });
        }

        button.addEventListener('click', function () {
            var photoId = photo();
            if (!photoId && shorthand.value.trim() === '') {
                say(t.nothing, 'danger');
                shorthand.focus();
                return;
            }
            var builder = window.workoutBuilder;
            if ((builder && !builder.isEmpty()) || hasDescription()) {
                if (!window.confirm(t.confirmReplace)) {
                    return;
                }
            }

            button.disabled = true;
            button.setAttribute('aria-busy', 'true');
            spinner.classList.remove('d-none');
            icon.classList.add('d-none');
            say(photoId ? t.workingPhoto : t.working);
            fetch(config.url, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-Token': config.csrf,
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: JSON.stringify(photoId ? { photo: photoId } : { shorthand: shorthand.value })
            }).then(function (r) {
                return r.json().catch(function () { return { ok: false, error: t.failed }; });
            }, function () {
                return { ok: false, error: t.failed };
            }).then(function (d) {
                if (!d || !d.ok) {
                    if (d && d.shorthand) {
                        // The board was read but the workout did not add up: the reading is kept,
                        // to correct and build from the shorthand.
                        shorthand.value = d.shorthand;
                        fitText();
                        panel.querySelectorAll('.ai-workout-photo').forEach(function (r) { r.checked = false; });
                    }
                    say((d && d.error) || t.failed, 'danger');
                    return;
                }
                if (builder) {
                    builder.load(d.workout);
                }
                var fields = descriptionFields();
                Object.keys(d.descriptions).forEach(function (locale) {
                    if (fields[locale]) {
                        setValue(fields[locale], d.descriptions[locale]);
                    }
                });
                var done = t.done.replace('{0}', String(d.totals.distance));
                if (photoId) {
                    // Saving then offers to delete the photograph it was read from.
                    var marker = form && form.querySelector('input[name="built_from_photo"]');
                    if (form && !marker) {
                        marker = document.createElement('input');
                        marker.type = 'hidden';
                        marker.name = 'built_from_photo';
                        form.appendChild(marker);
                    }
                    if (marker) {
                        marker.value = photoId;
                    }
                    shorthand.value = d.shorthand;
                    fitText();
                    panel.querySelectorAll('.ai-workout-photo').forEach(function (r) { r.checked = false; });
                    done += ' ' + t.read;
                }
                say(done, 'success');
            }).finally(function () {
                button.disabled = false;
                button.removeAttribute('aria-busy');
                spinner.classList.add('d-none');
                icon.classList.remove('d-none');
            });
        });
    });
})();
