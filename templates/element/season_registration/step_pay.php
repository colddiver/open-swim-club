<?php
/**
 * Final step — Payment summary & Stripe Payment Element.
 *
 * The card form (stripe_form) comes back to paymentReturn, where the registration is finished.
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

// Regular (pre-rebate) package fee — rebates are itemised below it.
$regularFee = (float)($membership?->season_membership_package?->fee ?? $membership->total_cost ?? 0);
$rebates    = $membership->season_membership_rebates ?? [];
$amountPaid = (float)($amountPaid ?? 0);
$storeLines = $storeLines ?? [];
$fee        = (float)($grandTotal ?? $regularFee);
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
            <td><?= hd($membership?->season_membership_package?->labelled_name ?? '—') ?></td>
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

<?= $this->element('stripe_form', [
    'amount' => $fee,
    'paymentIntentUrl' => $paymentIntentUrl,
    'returnUrl' => $this->Url->build("/seasons/payment-return/{$seasonId}", ['fullBase' => true]),
    'backUrl' => $wizardBase . '/' . ($payStep - 1),
]) ?>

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

        <div class="mb-3"><?= $this->RichText->html($offlineInstructions) ?></div>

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
