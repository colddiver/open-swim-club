<?php
/**
 * Final step — Payment summary & Stripe Payment Element.
 *
 * Creates a PaymentIntent on page load via AJAX, mounts the Stripe Payment
 * Element, then confirms and redirects to paymentReturn where registration
 * is finalised. Free memberships are handled server-side via the AJAX call.
 *
 * @var \App\View\AppView $this
 * @var object   $season
 * @var object|null $membership   SeasonMembership entity
 * @var string   $wizardBase
 * @var array    $wizardData
 * @var int      $payStep
 * @var string   $paymentIntentUrl
 * @var array    $storeLines     Selected store line items (name, size, qty, unit_price, line_total)
 * @var float    $storeSubtotal  Sum of the store line items
 * @var float    $amountPaid     Amount already paid (e.g. an admin-recorded offline payment)
 * @var float    $grandTotal     Outstanding balance + store subtotal — the amount actually charged
 * @var string|null $offlineInstructions Club's cheque / e-transfer details; null hides the option
 */

use Cake\Core\Configure;

$stripePublishableKey = Configure::read('Stripe.publishableKey', '');
$isStripeTestMode     = str_starts_with($stripePublishableKey, 'pk_test_');
// Regular (pre-rebate) package fee — rebates are itemised below it.
$regularFee = (float)($membership?->season_membership_package?->fee ?? $membership->total_cost ?? 0);
$rebates    = $membership->season_membership_rebates ?? [];
$amountPaid = (float)($amountPaid ?? 0);
$storeLines = $storeLines ?? [];
$fee        = (float)($grandTotal ?? $regularFee);
$csrfToken  = $this->request->getAttribute('csrfToken') ?? '';
$returnUrl  = $this->Url->build("/seasons/payment-return/{$seasonId}", ['fullBase' => true]);
$identity   = $this->request->getAttribute('identity');
$firstName  = $identity?->get('first_name') ?? '';
$lastName   = $identity?->get('last_name') ?? '';
$email      = $identity?->get('email') ?? '';
?>

<!-- Summary table -->
<table class="table table-sm table-bordered mb-4">
    <tbody>
        <tr>
            <th class="col-5 fw-normal text-muted"><?= __('Season') ?></th>
            <td><?= hd($season->name ?? '') ?></td>
        </tr>
        <tr>
            <th class="fw-normal text-muted"><?= __('Package') ?></th>
            <td><?= hd($membership?->season_membership_package?->name ?? '—') ?></td>
        </tr>
        <?php if ($membership?->club_practice_group): ?>
        <tr>
            <th class="fw-normal text-muted"><?= __('Practice Group') ?></th>
            <td><?= hd($membership->club_practice_group->name ?? '') ?></td>
        </tr>
        <?php endif; ?>
    </tbody>
    <tbody class="border-top">
        <tr>
            <th class="fw-normal text-muted"><?= __('Membership fee') ?></th>
            <td class="text-end"><?= $this->Number->currency($regularFee) ?></td>
        </tr>
        <?php foreach ($rebates as $rebate): ?>
        <tr>
            <th class="fw-normal text-success">
                <?= hd($rebate->season_rebate_type->name ?? $rebate->season_rebate_type->code ?? __('Rebate')) ?>
                <?php // The reason matters more than the category on a one-off
                      // discount, whose type reads "Other". ?>
                <?php if (!empty($rebate->notes)): ?>
                <small class="text-muted d-block fw-normal"><?= hd($rebate->notes) ?></small>
                <?php endif; ?>
            </th>
            <td class="text-end text-success">&minus; <?= $this->Number->currency($rebate->amount) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php foreach ($storeLines as $line): ?>
        <tr>
            <th class="fw-normal text-muted">
                <?= hd($line['name']) ?><?= !empty($line['size']) ? ' <span class="text-muted">(' . hd($line['size']) . ')</span>' : '' ?>
                <?php if ((int)$line['qty'] > 1): ?><span class="text-muted">&times; <?= (int)$line['qty'] ?></span><?php endif; ?>
            </th>
            <td class="text-end"><?= $this->Number->currency($line['line_total']) ?></td>
        </tr>
        <?php endforeach; ?>
        <?php if ($amountPaid > 0): ?>
        <tr>
            <th class="fw-normal text-success"><?= __('Already paid') ?></th>
            <td class="text-end text-success">&minus; <?= $this->Number->currency($amountPaid) ?></td>
        </tr>
        <?php endif; ?>
    </tbody>
    <tfoot class="border-top">
        <tr>
            <th><?= __('Total due') ?></th>
            <td class="text-end fw-semibold"><?= $this->Number->currency($fee) ?></td>
        </tr>
    </tfoot>
</table>

<?php if ($isStripeTestMode): ?>
<div class="alert alert-warning py-2 small mb-3">
    <i class="bi bi-flask me-1" aria-hidden="true"></i>
    <strong><?= __('Test mode') ?></strong> —
    <?= __('This payment form is running in Stripe test mode. Use card number') ?>
    <code>4242 4242 4242 4242</code>
    <?= __('with any future expiry and any 3-digit CVC. No real charge will occur.') ?>
</div>
<?php endif; ?>

<!-- Payment form container -->
<div id="payment-section">

    <div id="payment-loading" class="text-muted small mb-3">
        <span class="spinner-border spinner-border-sm me-1"></span>
        <?= __('Preparing payment form…') ?>
    </div>

    <div id="payment-element" class="mb-3" style="display:none"></div>

    <div id="payment-message" class="alert alert-danger py-2 small mb-3" style="display:none" role="alert"></div>

    <div class="d-flex gap-2 flex-wrap" id="payment-actions" style="display:none!important">
        <a href="<?= h($wizardBase) ?>/<?= $payStep - 1 ?>"
           class="btn btn-outline-secondary" id="payment-back-btn">
            <i class="bi bi-arrow-left me-1"></i> <?= __('Back') ?>
        </a>
        <button type="button" id="submit-payment" class="btn btn-primary ms-auto" disabled>
            <span id="submit-spinner" class="spinner-border spinner-border-sm me-1 d-none"></span>
            <i class="bi bi-lock-fill me-1" id="submit-lock-icon"></i>
            <?= __('Pay {0}', $this->Number->currency($fee)) ?>
        </button>
    </div>
</div>

<?php if (empty($stripePublishableKey)): ?>
<div class="alert alert-warning mt-3">
    <?= __('Payment processing is not configured. Please contact the club administrator.') ?>
</div>
<?php endif; ?>

<?php
// Pay by cheque or e-transfer. Offered only when the club has filled in the
// instructions token — telling someone to send money without saying where would
// strand them. Given equal visual weight to the card form on purpose: this is a
// real choice, not a fallback for when Stripe fails.
$offlineInstructions = $offlineInstructions ?? null;
?>
<?php if ($offlineInstructions !== null && $fee > 0): ?>
<div class="d-flex align-items-center gap-3 my-4" aria-hidden="true">
    <hr class="flex-grow-1 m-0">
    <span class="text-muted small text-uppercase"><?= __('or') ?></span>
    <hr class="flex-grow-1 m-0">
</div>

<div class="card border-secondary-subtle">
    <div class="card-header bg-white fw-semibold">
        <i class="bi bi-envelope-paper me-2" aria-hidden="true"></i><?= __('Pay by cheque or e-transfer') ?>
    </div>
    <div class="card-body">
        <div class="alert alert-warning d-flex gap-2">
            <i class="bi bi-exclamation-triangle-fill flex-shrink-0 mt-1" aria-hidden="true"></i>
            <div>
                <strong><?= __('Your registration will stay pending until we receive your payment.') ?></strong>
                <ul class="mb-0 mt-2 ps-3">
                    <li><?= __('A club volunteer records your payment by hand, so this is not instant — allow a few days after your cheque or transfer arrives.') ?></li>
                    <li><?= __('Your registration is only marked complete once that happens.') ?></li>
                    <li><?= __('You can come back and pay by card at any time instead — your choices are saved.') ?></li>
                </ul>
            </div>
        </div>

        <div class="mb-3"><?= $offlineInstructions ?></div>

        <div class="fw-semibold mb-3">
            <?= __('Amount to send: {0}', $this->Number->currency($fee)) ?>
        </div>

        <?= $this->Form->create(null, ['url' => $wizardBase . '/' . $payStep, 'id' => 'reg-pay-offline']) ?>
        <button type="submit" name="_wizard_action" value="pay_offline" class="btn btn-outline-primary">
            <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>
            <?= __('I will pay by cheque or e-transfer') ?>
        </button>
        <?= $this->Form->end() ?>
    </div>
</div>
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

    var stripe = Stripe(PK);
    var elements;

    var loadingEl = document.getElementById('payment-loading');
    var elementEl = document.getElementById('payment-element');
    var actionsEl = document.getElementById('payment-actions');
    var messageEl = document.getElementById('payment-message');
    var submitBtn = document.getElementById('submit-payment');
    var spinner   = document.getElementById('submit-spinner');
    var lockIcon  = document.getElementById('submit-lock-icon');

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

    // Step 1 — Create PaymentIntent on page load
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

            // Free registration — server already confirmed
            if (json.payment_intent_id === 'free') {
                window.location.href = RETURN_URL + '?payment_intent=free&redirect_status=succeeded';
                return;
            }

            var clientSecret = json.client_secret;

            // Step 2 — Mount Payment Element
            elements = stripe.elements({
                clientSecret: clientSecret,
                locale: <?= json_encode(str_replace('_', '-', \Cake\I18n\I18n::getLocale() ?: 'auto')) ?>,
                appearance: { theme: 'stripe', variables: { borderRadius: '6px' } }
            });

            var paymentEl = elements.create('payment', {
                defaultValues: {
                    billingDetails: { name: BUYER_NAME, email: BUYER_EMAIL }
                }
            });

            paymentEl.mount('#payment-element');
            elementEl.style.display = '';
            actionsEl.style.cssText = '';   // un-hide actions
            submitBtn.disabled      = false;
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
                    billing_details: { name: BUYER_NAME, email: BUYER_EMAIL }
                }
            }
        }).then(function (result) {
            if (result.error) {
                showMessage(result.error.message);
                setLoading(false);
            }
        });
    });
}());
</script>
