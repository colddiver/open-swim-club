<?php
/**
 * @var \App\View\AppView $this
 * @var string $message
 * @var string $url
 */
use Cake\Core\Configure;

$this->layout = 'error';

if (Configure::read('debug')) :
    $this->layout = 'dev_error';

    $this->assign('title', $message);
    $this->assign('templateName', 'error400.php');

    $this->start('file');
    echo $this->element('auto_table_warning');
    $this->end();
endif;
?>
<h2><?= h($message) ?></h2>
<p class="error">
    <strong><?= __d('cake', 'Error') ?>: </strong>
    <?php
    /*
     * Say what actually happened, not "not found" for everything.
     *
     * This template renders every 4xx, and it used to print the framework's not-found sentence
     * whatever the status was -- so a refusal arrived as a page headed "Forbidden" whose body said
     * the address does not exist. Somebody chasing a permissions problem is then looking for a
     * missing route, which is a long way from where the answer is.
     */
    $status = $this->getResponse()->getStatusCode();
    if ($status === 403) {
        echo __('You are signed in, but this is not yours to open.');
    } elseif ($status === 405) {
        echo __('That address exists, but not for this kind of request.');
    } else {
        echo __d('cake', 'The requested address {0} was not found on this server.', "<strong>'{$url}'</strong>");
    }
    ?>
</p>

<?php
/*
 * What the person who hit this can do about it.
 *
 * Renders nothing unless the Feedback plugin recorded this failure — so a 404 nobody was signed in
 * for, and every failure when capture is off, still get the plain page. Guarded with elementExists
 * so removing the plugin cannot take the error page down with it, which would be a poor day.
 *
 * It has to live here rather than in a layout: CakePHP's exception renderer builds its own
 * controller and does not apply a theme, so these templates are what render.
 *
 * In debug it never appears — CakePHP renders its own developer page and none of this runs.
 */
if ($this->elementExists('Feedback.error_notice')) {
    echo $this->element('Feedback.error_notice');
}
?>
