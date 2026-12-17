<?php
/**
 * "Report a problem" — the button that starts a report.
 *
 * ## Where it appears, and why it is not everywhere
 *
 * The host decides. `templates/element/feedback_trigger.php` in the application holds the rule and
 * this element holds the button, because *where feedback is worth asking for* is a question about
 * the application and not about the plugin.
 *
 * ## Why the URL is built here and not by the controller
 *
 * The link carries where you are as an explicit `?from=`, rather than relying on the `Referer`
 * header, which proxies strip and which is empty exactly when somebody has followed a link out of
 * an email — a case worth keeping. The page title comes from the `<h1>` via the small script
 * below, so the report says *Meet registration* and not only `/meets/register/12`.
 *
 * With scripting off the link still works and simply carries less.
 *
 * ## Why it opens in a new tab
 *
 * Reporting a problem means describing the page you were on, and following the link took that page
 * away — so people were writing from memory, or going back and forth losing what they had typed.
 * The screen being reported on stays open beside the form. Announced to a screen reader, because a
 * link that moves you somewhere unexpected has to say so to somebody who cannot see it happen.
 *
 * @var \App\View\AppView $this
 */
$request = $this->getRequest();

// The plugin's own pages are excluded: a "report a problem" link on the reporting form would
// capture the reporting form as the page being reported on.
if ($request->getParam('plugin') === 'Feedback') {
    return;
}

// Nothing to report against when nobody is signed in, and the form would refuse anyway.
if ($request->getAttribute('identity') === null) {
    return;
}

$here = $request->getRequestTarget();
?>
<?php /*
 * Fixed to the corner rather than sat in the footer. The pages this appears on are forms and
 * wizards — long ones, several steps deep — and a link at the bottom of the document is a link
 * somebody has to leave the form to find. Below Bootstrap's modal and offcanvas z-indexes on
 * purpose: a dialog covering the page should cover this too.
 */ ?>
<div class="position-fixed bottom-0 end-0 p-3" style="z-index:1020;">
    <?= $this->Html->link(
        '<i class="bi bi-chat-left-dots me-1" aria-hidden="true"></i>'
            . '<span class="d-none d-sm-inline">' . h(__d('feedback', 'Report a problem')) . '</span>'
            . '<span class="visually-hidden">' . h(__d('feedback', '(opens in a new tab)')) . '</span>',
        ['plugin' => 'Feedback', 'prefix' => false, 'controller' => 'Reports', 'action' => 'choose',
         '?' => ['from' => $here]],
        [
            'escapeTitle' => false,
            'class' => 'btn btn-sm btn-secondary rounded-pill shadow',
            'id' => 'fb-trigger',
            'title' => __d('feedback', 'Report a problem or suggest an improvement'),
            'target' => '_blank',
            // Without this the new tab gets a handle on this one through window.opener.
            'rel' => 'noopener',
            // Hands what the page's console and requests showed to the form — see `recorder.php`.
            'data-feedback-capture' => true,
        ],
    ) ?>
</div>

<script>
(function () {
    'use strict';

    // The page's own heading, appended so the report names the screen the way the reader would.
    // Done in script rather than server-side because the <h1> is set by the view and the layout
    // has already been assembled by the time this element renders.
    var link = document.getElementById('fb-trigger');
    var h1 = document.querySelector('main h1');
    if (!link || !h1) { return; }

    var title = h1.textContent.replace(/\s+/g, ' ').trim().slice(0, 120);
    if (title) {
        link.href += (link.href.indexOf('?') === -1 ? '?' : '&') + 'title=' + encodeURIComponent(title);
    }
})();
</script>
