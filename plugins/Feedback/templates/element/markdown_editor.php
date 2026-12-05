<?php
/**
 * A Markdown editor over the report's textareas.
 *
 * ## Why an editor at all, and why this one
 *
 * People describe a problem in steps and lists, and a bare textarea gives them no way to say so —
 * so reports arrive as one long paragraph and the structure has to be reconstructed by whoever
 * reads them. A rich text editor would have solved that by storing HTML, which is the wrong
 * currency here: {@see \Feedback\Service\AgentBrief} emits Markdown, so HTML would have to be
 * converted back out, and markup would leak into the brief.
 *
 * EasyMDE is bundled in this plugin's own webroot rather than loaded from a CDN. The applications
 * this is written for run on an internal network with no route to the public internet, so a CDN
 * reference is a script that silently never arrives.
 *
 * ## It is an enhancement, never a requirement
 *
 * The underlying `<textarea>` stays in the form and stays the thing that is submitted. If the
 * script fails to load, or somebody is using a browser it does not support, or JavaScript is off,
 * the form is exactly what it was before — which also keeps a plain, properly-labelled textarea
 * available to a screen reader rather than a widget pretending to be one.
 *
 * @var \App\View\AppView $this
 * @var list<string> $fields Form field names to attach the editor to
 */
$fields = $fields ?? [];
if (!$fields) {
    return;
}
?>
<?php /*
 * `'block' => true` puts these in the `css` and `script` blocks, which both of this application's
 * layouts fetch — `css` in the head, `script` at the foot after Bootstrap's bundle. A host whose
 * layout fetches neither would load the editor never and silently, so check before moving these.
 */ ?>
<?= $this->Html->css('Feedback.easymde.min', ['block' => true]) ?>
<?= $this->Html->script('Feedback.easymde.min', ['block' => true]) ?>

<?php $this->Html->scriptStart(['block' => true]); ?>
(function () {
    'use strict';

    var FIELDS = <?= json_encode($fields) ?>;
    var T = {
        guide: <?= json_encode(__d('feedback', 'Formatting help')) ?>
    };

    function start() {
        if (typeof EasyMDE === 'undefined') { return; }   // asset missing — leave the textareas be

        FIELDS.forEach(function (name) {
            var area = document.querySelector('textarea[name="' + name + '"]');
            if (!area || area.dataset.mdeBound) { return; }
            area.dataset.mdeBound = '1';

            /*
             * Drop `required` before the editor hides the textarea.
             *
             * EasyMDE leaves the original <textarea> in the form and hides it, and it writes the
             * value back only on submit — so while somebody types, the hidden field a browser is
             * validating is still empty. A required field that cannot be focused cannot be
             * reported on, so the browser refuses to submit and says nothing at all: the button
             * appears dead. That is what it did to every report anybody tried to file by hand,
             * which is why every report on this system arrived from the automatic capture.
             *
             * Nothing is lost by removing it. FeedbackReportsTable requires both title and summary
             * server-side, so an empty one comes back with the message beside the field. And if
             * this script never runs, `required` stays on a textarea that is still visible, where
             * the browser can do its job properly.
             */
            area.removeAttribute('required');

            var mde = new EasyMDE({
                element: area,
                autoDownloadFontAwesome: false,
                spellChecker: false,
                status: false,
                /*
                 * Deliberately short — a bug report needs emphasis, lists, code and a heading, not
                 * tables — and every button names its own icon.
                 *
                 * EasyMDE's stock toolbar is Font Awesome, which this application does not ship;
                 * with `autoDownloadFontAwesome` off the buttons render as empty boxes, and with it
                 * on they reach for a CDN. Both of this application's layouts already load Bootstrap
                 * Icons, so the buttons use those and match the rest of the interface into the
                 * bargain.
                 */
                toolbar: [
                    { name: 'bold', action: EasyMDE.toggleBold,
                      className: 'bi bi-type-bold', title: <?= json_encode(__d('feedback', 'Bold')) ?> },
                    { name: 'italic', action: EasyMDE.toggleItalic,
                      className: 'bi bi-type-italic', title: <?= json_encode(__d('feedback', 'Italic')) ?> },
                    { name: 'heading', action: EasyMDE.toggleHeadingSmaller,
                      className: 'bi bi-type-h2', title: <?= json_encode(__d('feedback', 'Heading')) ?> },
                    '|',
                    { name: 'unordered-list', action: EasyMDE.toggleUnorderedList,
                      className: 'bi bi-list-ul', title: <?= json_encode(__d('feedback', 'Bulleted list')) ?> },
                    { name: 'ordered-list', action: EasyMDE.toggleOrderedList,
                      className: 'bi bi-list-ol', title: <?= json_encode(__d('feedback', 'Numbered list')) ?> },
                    '|',
                    { name: 'code', action: EasyMDE.toggleCodeBlock,
                      className: 'bi bi-code-slash', title: <?= json_encode(__d('feedback', 'Code')) ?> },
                    { name: 'link', action: EasyMDE.drawLink,
                      className: 'bi bi-link-45deg', title: <?= json_encode(__d('feedback', 'Link')) ?> },
                    '|',
                    { name: 'preview', action: EasyMDE.togglePreview,
                      className: 'bi bi-eye no-disable', title: <?= json_encode(__d('feedback', 'Preview')) ?> },
                ],
                minHeight: '120px',
                placeholder: area.getAttribute('placeholder') || '',
                // The screenshot handler listens for paste on the document. CodeMirror does not
                // stop the event, so pasting an image while the cursor is in the editor still
                // attaches it — which is exactly where somebody's cursor will be.
                previewClass: ['editor-preview', 'fb-mde-preview'],
            });

            /*
             * EasyMDE writes back to the textarea on submit, but only for the form it can see at
             * construction time. Syncing on submit ourselves is one line and removes the question.
             */
            var form = area.closest('form');
            if (form && !form.dataset.mdeSync) {
                form.dataset.mdeSync = '1';
                form.addEventListener('submit', function () {
                    FIELDS.forEach(function (n) {
                        var el = document.querySelector('textarea[name="' + n + '"]');
                        if (el && el.easyMDE) { el.value = el.easyMDE.value(); }
                    });
                });
            }
            area.easyMDE = mde;
        });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
})();
<?php $this->Html->scriptEnd(); ?>
