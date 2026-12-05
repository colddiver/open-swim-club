<?php
/**
 * How the club is handing the money back, for a payment the provider cannot return.
 *
 * Shown only when there is a choice to make. A card payment inside the provider's refund window is
 * sent back the way it came and nobody is asked anything; everything else — cash at the door, a
 * cheque, a legacy charge older than any integration we hold — the club pays by hand, and which
 * way it pays is a real decision that belongs in the ledger.
 *
 * The method the payment arrived by is pre-selected because it is usually the right answer, not
 * because it has to be: somebody who paid by cheque is often refunded by transfer.
 *
 * @var \App\View\AppView $this
 * @var string $fieldId Unique id — several of these can share a page, one per payment.
 * @var string|null $paidWith The provider the original payment came in by, if known.
 */
$labels = [
    'etransfer' => __('e-Transfer'),
    'cheque'    => __('Cheque'),
    'cash'      => __('Cash'),
];

$options = [];
foreach (\App\Service\RefundService::MANUAL_METHODS as $code) {
    $options[$code] = $labels[$code] ?? $code;
}

$default = in_array($paidWith ?? '', \App\Service\RefundService::MANUAL_METHODS, true)
    ? $paidWith
    : 'etransfer';
?>
<?= $this->Form->control('refund_method', [
    'type'    => 'select',
    'options' => $options,
    'value'   => $default,
    'label'   => __('Paid back by'),
    'id'      => $fieldId,
]) ?>
<div class="form-text">
    <?= __('This records how the club returned the money. It does not send anything — you still make the payment yourself.') ?>
</div>
