<?php
/**
 * Payment Step — Stripe Payment Element (card, Apple Pay, Google Pay).
 *
 * The card form (stripe_form) comes back to the payment-return route, where the registration is finished.
 *
 * @var \App\View\AppView $this
 * @var array  $wizardData
 * @var string $wizardBase
 * @var int    $meetId
 * @var string|null $sandboxPublishableKey set for a test meet
 */

$totalAmount = (float)($wizardData['total_amount'] ?? 0);
$step1 = $wizardData['step1'] ?? [];
?>

<div class="mb-3">
    <p class="text-muted small">
        <?= __('Total due: ') ?>
        <strong class="text-dark fs-5"><?= $this->Number->currency($totalAmount) ?></strong>
    </p>
</div>

<?= $this->element('stripe_form', [
    'amount' => $totalAmount,
    'paymentIntentUrl' => "/meets/payment-intent/{$meetId}",
    'returnUrl' => $this->Url->build("/meets/payment-return/{$meetId}", ['fullBase' => true]),
    'backUrl' => $wizardBase . '/' . ($reviewStep ?? ($payStep - 1)),
    // A test meet's card form is on the processor's sandbox (MeetsController::register()).
    'publishableKey' => $sandboxPublishableKey ?? null,
    'buyer' => [
        'name' => trim(($step1['first_name'] ?? '') . ' ' . ($step1['last_name'] ?? '')),
        'email' => (string)($wizardData['email'] ?? ''),
    ],
]) ?>
