<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Payment|null $payment
 * @var string|null $redirectStatus
 */
$this->assign('title', __('Payment Confirmation'));
$succeeded = $payment && $payment->status === 'succeeded';
?>
<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-6 text-center">

            <?php if ($succeeded): ?>
            <div class="mb-4 text-success" style="font-size:4rem"><i class="bi bi-check-circle-fill"></i></div>
            <h2><?= __('Payment Successful!') ?></h2>
            <p class="text-muted"><?= __('Your payment of {0} has been received.', \Cake\I18n\Number::currency((float)$payment->amount)) ?></p>
            <?php if (!empty($payment->provider_transaction_id)): ?>
            <p class="small text-muted"><?= __('Reference: {0}', h($payment->provider_transaction_id)) ?></p>
            <?php endif; ?>

            <?php elseif ($redirectStatus === 'failed' || $redirectStatus === 'canceled'): ?>
            <div class="mb-4 text-danger" style="font-size:4rem"><i class="bi bi-x-circle-fill"></i></div>
            <h2><?= __('Payment Unsuccessful') ?></h2>
            <p class="text-muted"><?= __('Your payment was not completed. No charge was made.') ?></p>
            <a href="javascript:history.back()" class="btn btn-primary mt-2"><?= __('Try Again') ?></a>

            <?php else: ?>
            <div class="mb-4 text-warning" style="font-size:4rem"><i class="bi bi-hourglass-split"></i></div>
            <h2><?= __('Payment Pending') ?></h2>
            <p class="text-muted"><?= __('Your payment is being processed. You will receive a confirmation shortly.') ?></p>
            <?php endif; ?>

            <a href="/" class="btn btn-outline-secondary mt-3"><?= __('Back to Home') ?></a>

        </div>
    </div>
</div>
