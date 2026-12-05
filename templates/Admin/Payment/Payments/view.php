<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Payment $payment
 * @var list<\App\Model\Entity\Payment> $refunds
 * @var float $refundedTotal
 * @var list<\App\Model\Entity\Payment> $chargebacks
 * @var float $chargedBackTotal
 * @var \App\Model\Entity\Payment|null $reverses
 */
$this->assign('title', __('Payment') . ' #' . $payment->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/payment/payments', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/payment/payments/edit/' . $payment->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/payment/payments/delete/' . $payment->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this payment?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Payment Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Payer') ?></dt>
                    <dd class="col-sm-7"><?= hd($payment->user->full_name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Type') ?></dt>
                    <dd class="col-sm-7"><?= hd($payment->payment_type->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Season') ?></dt>
                    <dd class="col-sm-7"><?= hd($payment->season->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Handled by') ?></dt>
                    <dd class="col-sm-7"><?= $this->element('admin/payment_provider_tag', ['provider' => $payment->provider]) ?></dd>
                    <?php /* The provider's own reference. Without it there is no way to line a row
                             here up against the provider's dashboard, which is exactly what you
                             need when the two disagree about whether money went back. */ ?>
                    <?php if ($payment->provider_transaction_id): ?>
                    <dt class="col-sm-5"><?= __('Provider reference') ?></dt>
                    <dd class="col-sm-7"><code class="small"><?= h($payment->provider_transaction_id) ?></code></dd>
                    <?php endif; ?>
                    <dt class="col-sm-5"><?= __('Amount') ?></dt>
                    <dd class="col-sm-7"><?= $payment->amount ? $this->Number->currency($payment->amount) : '—' ?></dd>
                    <?php // A fee of null is "nobody asked the processor", which is not the
                          // same thing as a payment that cost the club nothing. ?>
                    <dt class="col-sm-5"><?= __('Processing fee') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($payment->fee === null): ?>
                        <span class="text-warning-emphasis"><?= __('not recorded') ?></span>
                        <?php elseif ((float)$payment->fee > 0): ?>
                        <span class="text-danger">− <?= $this->Number->currency((float)$payment->fee) ?></span>
                        <?php else: ?>
                        <span class="text-muted"><?= __('none') ?></span>
                        <?php endif; ?>
                    </dd>
                    <?php if ($payment->fee !== null && (float)$payment->fee > 0): ?>
                    <dt class="col-sm-5"><?= __('Net received') ?></dt>
                    <dd class="col-sm-7 fw-semibold"><?= $this->Number->currency(round((float)$payment->amount - (float)$payment->fee, 2)) ?></dd>
                    <?php endif; ?>
                    <?php if ($payment->membership_id): ?>
                    <dt class="col-sm-5"><?= __('Membership') ?></dt>
                    <dd class="col-sm-7"><?= $this->Html->link('#' . $payment->membership_id, '/admin/season/memberships/view/' . $payment->membership_id) ?></dd>
                    <?php endif; ?>
                    <?php if ($payment->sale_id): ?>
                    <dt class="col-sm-5"><?= __('Sale') ?></dt>
                    <dd class="col-sm-7"><?= $this->Html->link('#' . $payment->sale_id, '/admin/store/orders/view/' . $payment->sale_id) ?></dd>
                    <?php endif; ?>
                    <?php if ($payment->notes): ?>
                    <dt class="col-sm-5"><?= __('Notes') ?></dt>
                    <dd class="col-sm-7"><?= hd($payment->notes) ?></dd>
                    <?php endif; ?>
                    <dt class="col-sm-5"><?= __('Date') ?></dt>
                    <dd class="col-sm-7"><?= h($payment->created?->format('Y-m-d H:i') ?? '—') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Refunds') ?></span>
                <?php /* Both badges can show at once, and either can be the only one, so the auto
                         margin goes on a wrapper rather than on each: on each, the second would
                         push itself away from the first. */ ?>
                <span class="ms-auto d-flex gap-1">
                    <?php if ($chargedBackTotal > 0): ?>
                    <span class="badge text-bg-danger"><?= $this->Number->currency($chargedBackTotal) ?> <?= __('charged back') ?></span>
                    <?php endif; ?>
                    <?php if ($refundedTotal > 0): ?>
                    <span class="badge text-bg-warning"><?= $this->Number->currency($refundedTotal) ?> <?= __('refunded') ?></span>
                    <?php endif; ?>
                </span>
            </div>
            <div class="card-body">
                <?php /* Said first and said plainly: this is money the club lost without choosing
                         to, and it costs more than the payment because the provider charges a fee
                         on top of returning it. */ ?>
                <?php if ($chargebacks): ?>
                <div class="alert alert-danger py-2 mb-3">
                    <div class="d-flex justify-content-between align-items-baseline">
                        <strong><?= __('Charged back') ?></strong>
                        <strong><?= h($this->Number->currency($chargedBackTotal)) ?></strong>
                    </div>
                    <div class="small mt-1">
                        <?= __('The cardholder’s bank took this payment back. The amount includes the provider’s dispute fee, so it is more than the payment itself.') ?>
                    </div>
                    <ul class="small mb-0 mt-2 ps-3">
                        <?php foreach ($chargebacks as $cb): ?>
                        <li>
                            <?= h($cb->created?->format('Y-m-d H:i') ?? '—') ?> —
                            <?= h($this->Number->currency((float)$cb->amount)) ?>
                            <code><?= h($cb->provider_transaction_id) ?></code>
                        </li>
                        <?php endforeach; ?>
                    </ul>
                </div>
                <?php endif; ?>

                <?php if ($reverses !== null): ?>
                <p class="small mb-3">
                    <i class="bi bi-arrow-return-left me-1" aria-hidden="true"></i>
                    <?= __('This row is itself a refund. It reverses {0}.', $this->Html->link(
                        __('a payment of {0} from {1}',
                            $this->Number->currency((float)$reverses->amount),
                            $reverses->user->full_name ?? __('an unknown payer')),
                        '/admin/payment/payments/view/' . $reverses->id,
                    )) ?>
                </p>
                <?php endif; ?>

                <?php /* Three cases, and they have to be separated or a refund row renders an
                         empty totals table: something was refunded; nothing was, and this is an
                         ordinary payment, which is worth saying plainly; or nothing was and this
                         row is itself a refund, where it has already said what it reverses and
                         anything further is noise about the wrong charge. */ ?>
                <?php if (empty($refunds) && $reverses === null && empty($chargebacks)): ?>
                <p class="text-muted mb-2">
                    <?= __('Nothing has been refunded against this payment.') ?>
                    <?php if ($payment->provider === 'stripe'): ?>
                    <br>
                    <span class="small">
                        <?= __('If the payment provider shows a refund for this charge, it was issued outside the site and the books here are short by that amount.') ?>
                    </span>
                    <?php endif; ?>
                </p>
                <?php elseif (!empty($refunds)): ?>
                <?php $remaining = round((float)$payment->amount - $refundedTotal, 2); ?>
                <dl class="row mb-3">
                    <dt class="col-sm-6"><?= __('Refunded') ?></dt>
                    <dd class="col-sm-6"><?= $this->Number->currency($refundedTotal) ?></dd>
                    <dt class="col-sm-6"><?= __('Still refundable') ?></dt>
                    <dd class="col-sm-6 fw-semibold"><?= $this->Number->currency(max(0, $remaining)) ?></dd>
                </dl>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                            <tr>
                                <th><?= __('Date') ?></th>
                                <th class="text-end"><?= __('Amount') ?></th>
                                <th><?= __('Reason') ?></th>
                                <th><?= __('Reference') ?></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($refunds as $refund): ?>
                            <tr>
                                <td class="small"><?= h($refund->created?->format('Y-m-d H:i') ?? '—') ?></td>
                                <td class="text-end"><?= $this->Number->currency((float)$refund->amount) ?></td>
                                <td class="small"><?= hd($refund->payment_refund_reason->name ?? $refund->notes ?? '—') ?></td>
                                <td class="small">
                                    <?php if ($refund->provider_transaction_id === 'manual'): ?>
                                    <span class="text-muted"><?= __('returned by hand') ?></span>
                                    <?php else: ?>
                                    <code><?= h($refund->provider_transaction_id ?: '—') ?></code>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>

                <?php
                /*
                 * Offered on any card payment that is not already fully recorded as refunded. It
                 * asks the provider what it holds and writes only the difference, so pressing it on
                 * a payment that was never refunded says so and changes nothing -- which is why it
                 * does not need to be hidden behind a guess about whether a refund exists.
                 */
                $couldBeUnrecorded = $payment->provider === 'stripe'
                    && $reverses === null
                    && $refundedTotal < (float)$payment->amount;
                ?>
                <?php if ($couldBeUnrecorded): ?>
                <div class="mt-3 pt-3 border-top">
                    <?= $this->Form->postLink(
                        '<i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>'
                            . __('Record a refund made elsewhere'),
                        '/admin/payment/payments/record-provider-refund/' . $payment->id,
                        [
                            'class'   => 'btn btn-outline-secondary btn-sm',
                            'escape'  => false,
                            'confirm' => __('Ask the payment provider what it has refunded on this charge, and record anything missing? No money moves.'),
                        ],
                    ) ?>
                    <div class="form-text">
                        <?= __('Use this when the provider has sent money back without it being started here. Nothing is sent to the member; only the record is corrected.') ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
