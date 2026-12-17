<?php
/**
 * The words a script shows, in the language of the page, for it to read in `window.oscText`.
 *
 * A file in webroot/js is the same for everybody and the catalogues never see it, so it holds the
 * English and asks for each word by it: `T('Clear')`. The page that loads it says them here, through
 * `__()`, which is what puts them before the translators; ScriptTextTest fails when one is missing.
 * Load it before the script.
 *
 * @var \App\View\AppView $this
 * @var array<string, string> $words English => as said here
 */
?>
<script>
window.oscText = Object.assign(window.oscText || {}, <?= json_encode($words, JSON_HEX_TAG | JSON_UNESCAPED_UNICODE) ?>);
</script>
