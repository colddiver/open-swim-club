<?php
/**
 * What a purchase comes to, and the card form under it (stripe_form): the storefront checkout, the
 * group order and a club entry's payment link.
 *
 * @var \App\View\AppView $this
 * @var array  $lines             [['name','size','qty','line_total'], ...]
 * @var float  $subtotal
 * @var string $paymentIntentUrl  AJAX endpoint returning {client_secret, payment_intent_id, error}
 * @var string $returnUrl         Stripe redirect target (fullBase) — the controller's paymentReturn
 * @var string $backUrl           Where the "Back" button goes
 * @var string|null $publishableKey  The sandbox's key, for a test meet; the club's otherwise
 */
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

<?= $this->element('stripe_form', [
    'amount' => (float)$subtotal,
    'paymentIntentUrl' => $paymentIntentUrl,
    'returnUrl' => $returnUrl,
    'backUrl' => $backUrl ?? '/store',
    'publishableKey' => $publishableKey ?? null,
]) ?>
