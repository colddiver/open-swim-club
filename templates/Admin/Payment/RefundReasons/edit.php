<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\PaymentRefundReason $refundReason
 */
$this->assign('title', __('Edit Refund Reason'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/payment/refund-reasons', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($refundReason, ['url' => $this->request->getRequestTarget()]) ?>
<?= $this->element('admin/refund_reason_form', ['refundReason' => $refundReason]) ?>
<?= $this->Form->end() ?>
