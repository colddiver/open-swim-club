<?php
/**
 * Reusable Stripe Payment Element block: order summary + payment form + JS.
 * Used by the storefront checkout and the group-order wizard.
 *
 * @var \App\View\AppView $this
 * @var array  $lines             [['name','size','qty','line_total'], ...]
 * @var float  $subtotal
 * @var string $paymentIntentUrl  AJAX endpoint returning {client_secret, payment_intent_id, error}
 * @var string $returnUrl         Stripe redirect target (fullBase) — the controller's paymentReturn
 * @var string $backUrl           Where the "Back" button goes
 * @var string|null $publishableKey  The sandbox's key, for a test meet; the club's otherwise
 */
use Cake\Core\Configure;

$stripePublishableKey = $publishableKey ?? Configure::read('Stripe.publishableKey', '');
$isStripeTestMode     = str_starts_with($stripePublishableKey, 'pk_test_');
$csrfToken  = $this->request->getAttribute('csrfToken') ?? '';
$identity   = $this->request->getAttribute('identity');
$firstName  = $identity?->get('first_name') ?? '';
$lastName   = $identity?->get('last_name') ?? '';
$email      = $identity?->get('email') ?? '';
$backUrl    = $backUrl ?? '/store';
?>
<table class="table table-sm table-bordered mb-4">
    <tbody>
        <?php foreach ($lines as $l): ?>
        <tr>
            <th class="fw-normal text-muted">
                <?= hd($l['name']) ?><?= !empty($l['size']) ? ' <span class="text-muted">(' . hd($l['size']) . ')</span>' : '' ?>
                <?php if ((int)$l['qty'] > 1): ?><span class="text-muted">&times; <?= (int)$l['qty'] ?></span><?php endif; ?>
            </th>
            <td class="text-end"><?= $this->Number->currency($l['line_total']) ?></td>
        </tr>
        <?php endforeach; ?>
    </tbody>
    <tfoot class="border-top">
        <tr><th><?= __('Total due') ?></th><td class="text-end fw-semibold"><?= $this->Number->currency($subtotal) ?></td></tr>
    </tfoot>
</table>

<?php if ($isStripeTestMode): ?>
<div class="alert alert-warning py-2 small mb-3">
    <i class="bi bi-flask me-1"></i><strong><?= __('Test mode') ?></strong> —
    <?= __('Use card number') ?> <code>4242 4242 4242 4242</code> <?= __('with any future expiry and any 3-digit CVC.') ?>
</div>
<?php endif; ?>

<div id="payment-section">
    <div id="payment-loading" class="text-muted small mb-3">
        <span class="spinner-border spinner-border-sm me-1"></span><?= __('Preparing payment form…') ?>
    </div>
    <div id="payment-element" class="mb-3" style="display:none"></div>
    <div id="payment-message" class="alert alert-danger py-2 small mb-3" style="display:none" role="alert"></div>
    <div class="d-flex gap-2 flex-wrap" id="payment-actions" style="display:none!important">
        <?= $this->Html->link('<i class="bi bi-arrow-left me-1"></i>' . __('Back'), $backUrl, ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
        <button type="button" id="submit-payment" class="btn btn-primary ms-auto" disabled>
            <span id="submit-spinner" class="spinner-border spinner-border-sm me-1 d-none"></span>
            <i class="bi bi-lock-fill me-1" id="submit-lock-icon"></i>
            <?= __('Pay {0}', $this->Number->currency($subtotal)) ?>
        </button>
    </div>
</div>

<?php if (empty($stripePublishableKey)): ?>
<div class="alert alert-warning mt-3"><?= isset($publishableKey)
    ? __('This test meet takes card payments on the card processor’s sandbox, and its test keys are not set: add the test-payment key and the test-payment publishable key in Site Settings → Payments (Stripe).')
    : __('Payment processing is not configured. Please contact the club administrator.') ?></div>
<?php endif; ?>

<script src="https://js.stripe.com/v3/"></script>
<script>
(function () {
    var PK          = <?= json_encode($stripePublishableKey) ?>;
    var INTENT_URL  = <?= json_encode($paymentIntentUrl) ?>;
    var CSRF        = <?= json_encode($csrfToken) ?>;
    var RETURN_URL  = <?= json_encode($returnUrl) ?>;
    var BUYER_NAME  = <?= json_encode(trim($firstName . ' ' . $lastName)) ?>;
    var BUYER_EMAIL = <?= json_encode($email) ?>;
    if (!PK) { return; }

    var stripe = Stripe(PK), elements;
    var loadingEl = document.getElementById('payment-loading');
    var elementEl = document.getElementById('payment-element');
    var actionsEl = document.getElementById('payment-actions');
    var messageEl = document.getElementById('payment-message');
    var submitBtn = document.getElementById('submit-payment');
    var spinner   = document.getElementById('submit-spinner');
    var lockIcon  = document.getElementById('submit-lock-icon');

    function showMessage(m) { messageEl.textContent = m; messageEl.style.display = ''; }
    function hideMessage() { messageEl.style.display = 'none'; }
    function setLoading(b) { submitBtn.disabled = b; spinner.classList.toggle('d-none', !b); lockIcon.classList.toggle('d-none', b); }

    var fd = new FormData();
    fd.append('_csrfToken', CSRF);
    fetch(INTENT_URL, { method: 'POST', body: fd })
        .then(function (r) { return r.json(); })
        .then(function (json) {
            loadingEl.style.display = 'none';
            if (json.error) { showMessage(json.error); return; }
            elements = stripe.elements({
                clientSecret: json.client_secret,
                locale: <?= json_encode(str_replace('_', '-', \Cake\I18n\I18n::getLocale() ?: 'auto')) ?>,
                appearance: { theme: 'stripe', variables: { borderRadius: '6px' } }
            });
            elements.create('payment', { defaultValues: { billingDetails: { name: BUYER_NAME, email: BUYER_EMAIL } } }).mount('#payment-element');
            elementEl.style.display = '';
            actionsEl.style.cssText = '';
            submitBtn.disabled = false;
        })
        .catch(function () {
            loadingEl.style.display = 'none';
            showMessage('<?= addslashes(__('Could not load payment form. Please refresh and try again.')) ?>');
        });

    submitBtn.addEventListener('click', function () {
        if (!elements) { return; }
        hideMessage(); setLoading(true);
        stripe.confirmPayment({
            elements: elements,
            confirmParams: { return_url: RETURN_URL, payment_method_data: { billing_details: { name: BUYER_NAME, email: BUYER_EMAIL } } }
        }).then(function (result) {
            if (result.error) { showMessage(result.error.message); setLoading(false); }
        });
    });
}());
</script>
