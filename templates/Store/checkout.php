<?php
/**
 * Storefront checkout — order summary + Stripe Payment Element (shared element).
 *
 * @var \App\View\AppView $this
 * @var array  $lines
 * @var float  $subtotal
 * @var string $paymentIntentUrl
 * @var string $returnUrl
 */
$this->assign('title', __('Checkout'));
?>
<div class="container py-4" style="max-width:640px">
    <h1 class="h3 mb-4"><i class="bi bi-lock-fill me-2"></i><?= __('Checkout') ?></h1>
    <?= $this->element('stripe_pay', [
        'lines'            => $lines,
        'subtotal'         => $subtotal,
        'paymentIntentUrl' => $paymentIntentUrl,
        'returnUrl'        => $returnUrl,
        'backUrl'          => '/store/cart',
    ]) ?>
</div>
