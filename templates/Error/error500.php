<?php
/**
 * @var \App\View\AppView $this
 * @var string $message
 * @var string $url
 */
use Cake\Core\Configure;
use Cake\Error\Debugger;

$this->layout = 'error';

if (Configure::read('debug')) :
    $this->layout = 'dev_error';

    $this->assign('title', $message);
    $this->assign('templateName', 'error500.php');

    $this->start('file');
    ?>
    <?php if ($error instanceof Error) : ?>
    <?php $file = $error->getFile() ?>
    <?php $line = $error->getLine() ?>
    <strong>Error in: </strong>
    <?= $this->Html->link(sprintf('%s, line %s', Debugger::trimPath($file), $line), Debugger::editorUrl($file, $line)); ?>
<?php endif; ?>
    <?php
    echo $this->element('auto_table_warning');

    $this->end();
endif;
?>
<h2><?= __d('cake', 'An Internal Error Has Occurred.') ?></h2>
<p class="error">
    <strong><?= __d('cake', 'Error') ?>: </strong>
    <?= h($message) ?>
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
