<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\EmailTrigger $trigger
 */
$this->assign('title', __('Edit Email Trigger'));
?>
<div class="mb-3"><?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back to triggers'), ['action' => 'index'], ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]) ?></div>
<?= $this->element('Admin/Email/Triggers/trigger_form') ?>
