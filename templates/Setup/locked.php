<?php
/**
 * The site was reset, and whoever goes on must have the code.
 *
 * @var \App\View\AppView $this
 */
?>
<h2><?= __('This site was reset') ?></h2>
<p>
    <?= __('To set it up again, type the code from the file {0} in the site’s folder on the server.', '<code>tmp/setup-code</code>') ?>
</p>
<?= $this->Form->create(null, ['url' => ['action' => 'unlock']]) ?>
    <?= $this->Form->control('code', ['label' => __('Code'), 'required' => true, 'autocomplete' => 'off']) ?>
    <?= $this->Form->button(__('Continue'), ['class' => 'btn btn-primary']) ?>
<?= $this->Form->end() ?>
