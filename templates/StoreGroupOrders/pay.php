<?php
/**
 * Group-order wizard — step 2: payment (shared Stripe element).
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreGroupOrder $groupOrder
 * @var array  $lines
 * @var float  $subtotal
 * @var string $id
 * @var string $paymentIntentUrl
 * @var string $returnUrl
 */
$this->assign('title', __('Group Order — Payment'));
?>
<div class="container py-4" style="max-width:640px">
    <h1 class="h3 mb-4"><i class="bi bi-lock-fill me-2"></i><?= __('Group Order Payment') ?></h1>
    <?= $this->element('stripe_pay', [
        'lines'            => $lines,
        'subtotal'         => $subtotal,
        'paymentIntentUrl' => $paymentIntentUrl,
        'returnUrl'        => $returnUrl,
        'backUrl'          => '/store/group-order/' . $id,
    ]) ?>
</div>
