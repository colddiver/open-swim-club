<?php
/**
 * Where a card is typed: Stripe's fields, the Pay button, and the script that joins them
 * (webroot/js/osc-stripe-pay.js). The page prints what is being paid for above it.
 *
 * @var \App\View\AppView $this
 * @var float $amount
 * @var string $paymentIntentUrl Answers {client_secret, payment_intent_id, error}, and complete_url
 *   in place of a secret when nothing is owed.
 * @var string $returnUrl Where Stripe brings the visitor back, with the host
 * @var string $backUrl
 * @var string|null $publishableKey The sandbox's key, for a test meet; the club's otherwise
 * @var array{name: string, email: string}|null $buyer Whoever is signed in, unless told
 */

use Cake\Core\Configure;
use Cake\I18n\I18n;

$key = $publishableKey ?? (string)Configure::read('Stripe.publishableKey', '');
$identity = $this->request->getAttribute('identity');
$buyer ??= [
    'name' => trim($identity?->get('first_name') . ' ' . $identity?->get('last_name')),
    'email' => (string)$identity?->get('email'),
];
?>
<?php if (str_starts_with($key, 'pk_test_')): ?>
<div class="alert alert-warning py-2 small mb-3">
    <i class="bi bi-flask me-1" aria-hidden="true"></i><strong><?= __('Test mode') ?></strong> —
    <?= __('This payment form is running in Stripe test mode. Use card number') ?>
    <code>4242 4242 4242 4242</code>
    <?= __('with any future expiry and any 3-digit CVC. No real charge will occur.') ?>
</div>
<?php endif; ?>

<?= $this->Html->tag('div', null, [
    'id' => 'payment-section',
    'data-key' => $key,
    'data-intent-url' => $paymentIntentUrl,
    'data-return-url' => $returnUrl,
    'data-csrf' => $this->request->getAttribute('csrfToken') ?? '',
    'data-buyer-name' => $buyer['name'],
    'data-buyer-email' => $buyer['email'],
    'data-locale' => str_replace('_', '-', I18n::getLocale() ?: 'auto'),
    'data-failed' => __('Could not load payment form. Please refresh and try again.'),
]) ?>
    <?php if ($key !== ''): ?>
    <div id="payment-loading" class="text-muted small mb-3">
        <span class="spinner-border spinner-border-sm me-1"></span><?= __('Preparing payment form…') ?>
    </div>
    <?php endif; ?>
    <div id="payment-element" class="mb-3" style="display:none"></div>
    <div id="payment-message" class="alert alert-danger py-2 small mb-3" style="display:none" role="alert"></div>
    <div class="d-flex gap-2 flex-wrap" id="payment-actions" style="display:none!important">
        <?= $this->Html->link(
            '<i class="bi bi-arrow-left me-1"></i>' . __('Back'),
            $backUrl,
            ['class' => 'btn btn-outline-secondary', 'id' => 'payment-back-btn', 'escapeTitle' => false],
        ) ?>
        <button type="button" id="submit-payment" class="btn btn-primary ms-auto" disabled>
            <i class="bi bi-lock-fill me-1"></i><?= __('Pay {0}', $this->Number->currency($amount)) ?>
        </button>
    </div>
</div>

<?php if ($key === ''): ?>
<?php
// phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence
$testKeysMissing = __('This test meet takes card payments on the card processor’s sandbox, and its test keys are not set: add the test-payment key and the test-payment publishable key in Site Settings → Payments (Stripe).');
?>
<div class="alert alert-warning mt-3"><?= isset($publishableKey)
    ? $testKeysMissing
    : __('Payment processing is not configured. Please contact the club administrator.') ?></div>
<?php else: ?>
<script src="https://js.stripe.com/v3/"></script>
<?= $this->Html->script('osc-stripe-pay') ?>
<?php endif; ?>
