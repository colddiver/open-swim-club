<?php
/**
 * Whether something has been paid for, said the same way everywhere.
 *
 * Payment is what decides whether goods can be handed over, so it is shown
 * beside anything the club is holding for somebody: orders, group order items,
 * reserved stock.
 *
 * @var \App\View\AppView $this
 * @var bool|null $paid
 * @var string|null $label  Wording for this context ("Paid with registration").
 */
$paid  = (bool)($paid ?? false);
$label = (string)($label ?? ($paid ? __('Paid') : __('Unpaid')));
?>
<span class="badge <?= $paid ? 'text-bg-success' : 'text-bg-warning' ?>">
    <i class="bi <?= $paid ? 'bi-cash-coin' : 'bi-hourglass-split' ?> me-1" aria-hidden="true"></i><?= h($label) ?>
</span>
