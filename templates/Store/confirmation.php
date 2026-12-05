<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreOrder $order
 */
$this->assign('title', __('Order Confirmed'));
?>
<div class="container py-5 text-center" style="max-width:560px">
    <i class="bi bi-check-circle-fill text-success" style="font-size:3rem"></i>
    <h1 class="h3 mt-3"><?= __('Thank you for your order!') ?></h1>
    <p class="text-muted">
        <?= __('Your payment of {0} was received. The club will let you know when your items are ready.', $this->Number->currency($order->total)) ?>
    </p>
    <p class="small text-muted"><?= __('Order reference: {0}', h(strtoupper(substr((string)$order->id, 0, 8)))) ?></p>
    <div class="d-flex gap-2 justify-content-center mt-4">
        <?= $this->Html->link(__('Back to store'), '/store', ['class' => 'btn btn-primary']) ?>
        <?= $this->Html->link(__('My profile'), '/users/profile', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
