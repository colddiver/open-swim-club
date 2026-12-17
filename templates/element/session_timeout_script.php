<?php
/**
 * Loads the idle-timeout script, for a signed-in visitor only (audit finding F11). The data that
 * drives it is on <body>, from the session_timeout_attrs element.
 *
 * @var \App\View\AppView $this
 */
if (!$this->request->getAttribute('identity')) {
    return;
}
?>
<?= $this->Html->script('session-timeout') ?>
