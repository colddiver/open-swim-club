<?php
/**
 * Payment Step — Stripe Payment Element (card, Apple Pay, Google Pay).
 *
 * Creates a PaymentIntent on page load via AJAX, then mounts the Stripe
 * Payment Element. On submit, confirms the payment and redirects to the
 * payment-return route where the registration is finalised.
 *
 * @var \App\View\AppView $this
 * @var array  $wizardData
 * @var string $wizardBase
 * @var int    $meetId
 * @var string $csrfToken
 * @var string|null $sandboxPublishableKey set for a test meet
 */

use Cake\Core\Configure;

// A test meet's card form is on the processor's sandbox (MeetsController::register()).
$stripePublishableKey = $sandboxPublishableKey ?? Configure::read('Stripe.publishableKey', '');
$isStripeTestMode     = str_starts_with($stripePublishableKey, 'pk_test_');
$totalAmount = (float)($wizardData['total_amount'] ?? 0);
$returnUrl   = $this->Url->build("/meets/payment-return/{$meetId}", ['fullBase' => true]);
$intentUrl   = "/meets/payment-intent/{$meetId}";
$firstName   = $wizardData['step1']['first_name'] ?? '';
$lastName    = $wizardData['step1']['last_name'] ?? '';
$email       = $wizardData['email'] ?? '';
?>

<?php if ($isStripeTestMode): ?>
<div class="alert alert-warning py-2 small mb-3">
    <i class="bi bi-flask me-1" aria-hidden="true"></i>
    <strong><?= __('Test mode') ?></strong> —
    <?= __('This payment form is running in Stripe test mode. Use card number') ?>
    <code>4242 4242 4242 4242</code>
    <?= __('with any future expiry and any 3-digit CVC. No real charge will occur.') ?>
</div>
<?php endif; ?>

<div class="mb-3">
    <p class="text-muted small">
        <?= __('Total due: ') ?>
        <strong class="text-dark fs-5"><?= $this->Number->currency($totalAmount) ?></strong>
    </p>
</div>

<!-- Payment form container -->
<div id="payment-section">

    <!-- Loading indicator while PI is created -->
    <div id="payment-loading" class="text-muted small mb-3">
        <span class="spinner-border spinner-border-sm me-1"></span>
        <?= __('Preparing payment form…') ?>
    </div>

    <!-- Stripe Payment Element mounts here -->
    <div id="payment-element" class="mb-3" style="display:none"></div>

    <!-- Payment errors -->
    <div id="payment-message" class="alert alert-danger py-2 small mb-3" style="display:none" role="alert"></div>

    <div class="d-flex gap-2 flex-wrap" id="payment-actions" style="display:none!important">
        <a href="<?= h($wizardBase) ?>/<?= $reviewStep ?? ($payStep - 1) ?>"
           class="btn btn-outline-secondary" id="payment-back-btn">
            <i class="bi bi-arrow-left me-1"></i> <?= __('Back') ?>
        </a>
        <button type="button" id="submit-payment" class="btn btn-primary ms-auto" disabled>
            <span id="submit-spinner" class="spinner-border spinner-border-sm me-1 d-none"></span>
            <i class="bi bi-lock-fill me-1" id="submit-lock-icon"></i>
            <?= __('Pay {0}', $this->Number->currency($totalAmount)) ?>
        </button>
    </div>
</div>

<?php if (empty($stripePublishableKey)): ?>
<div class="alert alert-warning">
    <?= isset($sandboxPublishableKey)
        ? __('This test meet takes card payments on the card processor’s sandbox, and its test keys are not set: add the test-payment key and the test-payment publishable key in Site Settings → Payments (Stripe).')
        : __('Payment processing is not configured. Please contact the organiser.') ?>
</div>
<?php endif; ?>

<!-- Stripe.js v3 -->
<script src="https://js.stripe.com/v3/"></script>

<script>
(function () {
    var PK          = <?= json_encode($stripePublishableKey) ?>;
    var INTENT_URL  = <?= json_encode($intentUrl) ?>;
    var CSRF        = <?= json_encode($csrfToken) ?>;
    var RETURN_URL  = <?= json_encode($returnUrl) ?>;
    var BUYER_NAME  = <?= json_encode(trim($firstName . ' ' . $lastName)) ?>;
    var BUYER_EMAIL = <?= json_encode($email) ?>;

    if (!PK) { return; }   // Not configured

    var stripe = Stripe(PK);
    var elements;

    var loadingEl  = document.getElementById('payment-loading');
    var elementEl  = document.getElementById('payment-element');
    var actionsEl  = document.getElementById('payment-actions');
    var messageEl  = document.getElementById('payment-message');
    var submitBtn  = document.getElementById('submit-payment');
    var spinner    = document.getElementById('submit-spinner');
    var lockIcon   = document.getElementById('submit-lock-icon');

    function showMessage(msg) {
        messageEl.textContent = msg;
        messageEl.style.display = '';
    }

    function hideMessage() {
        messageEl.style.display = 'none';
    }

    function setLoading(isLoading) {
        submitBtn.disabled = isLoading;
        spinner.classList.toggle('d-none', !isLoading);
        lockIcon.classList.toggle('d-none', isLoading);
    }

    // Step 1 — Create PaymentIntent
    var fd = new FormData();
    fd.append('_csrfToken', CSRF);

    fetch(INTENT_URL, { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (json) {
            loadingEl.style.display = 'none';

            if (json.error) {
                showMessage(json.error);
                return;
            }

            // Free registration — server already confirmed it
            if (json.payment_intent_id === 'free') {
                window.location.href = json.complete_url;
                return;
            }

            var clientSecret = json.client_secret;

            // Step 2 — Mount Payment Element
            elements = stripe.elements({
                clientSecret: clientSecret,
                locale: <?= json_encode(str_replace('_', '-', \Cake\I18n\I18n::getLocale() ?: 'auto')) ?>,
                appearance: {
                    theme: 'stripe',
                    variables: { borderRadius: '6px' }
                }
            });

            var paymentEl = elements.create('payment', {
                defaultValues: {
                    billingDetails: {
                        name:  BUYER_NAME,
                        email: BUYER_EMAIL
                    }
                }
            });

            paymentEl.mount('#payment-element');
            elementEl.style.display  = '';
            actionsEl.style.cssText  = '';          // un-hide actions
            submitBtn.disabled       = false;
        })
        .catch(function () {
            loadingEl.style.display = 'none';
            showMessage('<?= addslashes(__('Could not load payment form. Please refresh and try again.')) ?>');
        });

    // Step 3 — Submit
    submitBtn.addEventListener('click', function () {
        if (!elements) { return; }
        hideMessage();
        setLoading(true);

        stripe.confirmPayment({
            elements: elements,
            confirmParams: {
                return_url: RETURN_URL,
                payment_method_data: {
                    billing_details: {
                        name:  BUYER_NAME,
                        email: BUYER_EMAIL
                    }
                }
            }
        }).then(function (result) {
            if (result.error) {
                // Immediate errors (card declined, validation, etc.)
                showMessage(result.error.message);
                setLoading(false);
            }
            // On success, Stripe redirects to RETURN_URL — no else needed
        });
    });
}());
</script>
