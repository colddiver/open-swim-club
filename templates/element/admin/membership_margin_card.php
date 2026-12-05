<?php
/**
 * What this one registration left the club with.
 *
 * The Cost card next to this one says what the member was charged. That is not what the club kept,
 * and on a refunded membership it is not even close: the processor keeps its cut of a payment after
 * the payment has been handed back, and the governing body bills the club for the swimmer whether
 * or not the swimmer paid anything. Comp somebody's membership and the club is out both -- a real
 * loss on a registration every other screen describes as free.
 *
 * Shown only once money has actually moved. On a registration nobody has paid yet this would be a
 * row of zeroes dressed up as an insight.
 *
 * @var \App\View\AppView $this
 * @var array{charged: float, received: float, refunded: float, netReceived: float,
 *     processorFees: float, governingBody: float, net: float, hasActivity: bool,
 *     uncostedPayments: int} $margin
 * @var string|null $govBodyName
 */
if (!$margin['hasActivity']) {
    return;
}

$net      = $margin['net'];
$isLoss   = $net < 0;
$hasCosts = $margin['processorFees'] > 0 || $margin['governingBody'] > 0;
?>
<div class="col-md-6">
    <div class="card h-100 <?= $isLoss ? 'border-danger-subtle' : '' ?>">
        <div class="card-header d-flex align-items-center">
            <span class="fw-semibold"><?= __('What the club kept') ?></span>
            <span class="badge ms-auto <?= $isLoss ? 'text-bg-danger' : 'text-bg-success' ?>">
                <?= $isLoss
                    ? __('Loss of {0}', $this->Number->currency(abs($net)))
                    : $this->Number->currency($net) ?>
            </span>
        </div>
        <div class="card-body p-0">
            <table class="table table-sm mb-0">
                <tbody>
                    <tr>
                        <td class="text-muted ps-3"><?= __('Received') ?></td>
                        <td class="text-end pe-3"><?= $this->Number->currency($margin['received']) ?></td>
                    </tr>
                    <?php if ($margin['refunded'] > 0): ?>
                    <tr>
                        <td class="text-muted ps-3"><?= __('Refunded') ?></td>
                        <td class="text-end text-danger pe-3">− <?= $this->Number->currency($margin['refunded']) ?></td>
                    </tr>
                    <?php endif; ?>

                    <?php if ($margin['processorFees'] > 0): ?>
                    <tr>
                        <td class="text-muted ps-3">
                            <?php /* Not "card": PayPal takes a cut too, and so would the next
                                     provider a club signs up with. */ ?>
                            <?= __('Processing fee') ?>
                            <?php if ($margin['refunded'] > 0): ?>
                            <small class="text-muted d-block"><?= __('Not returned when a payment is refunded') ?></small>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-danger pe-3">− <?= $this->Number->currency($margin['processorFees']) ?></td>
                    </tr>
                    <?php endif; ?>

                    <?php if ($margin['governingBody'] > 0): ?>
                    <tr>
                        <td class="text-muted ps-3">
                            <?= hd($govBodyName ?: __('Governing body')) ?>
                            <small class="text-muted d-block"><?= __('Owed by the club for filing this swimmer') ?></small>
                        </td>
                        <td class="text-end text-danger pe-3">− <?= $this->Number->currency($margin['governingBody']) ?></td>
                    </tr>
                    <?php endif; ?>

                    <tr class="table-light fw-semibold">
                        <td class="ps-3"><?= __('Net to the club') ?></td>
                        <td class="text-end pe-3 <?= $isLoss ? 'text-danger' : '' ?>">
                            <?= $this->Number->currency($net) ?>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <?php if ($margin['uncostedPayments'] > 0 || !$hasCosts): ?>
        <div class="card-footer bg-white small text-muted">
            <?php if ($margin['uncostedPayments'] > 0): ?>
            <?= __(
                '{0} payment(s) here have no processing fee recorded, so this figure is better than the truth.',
                $margin['uncostedPayments'],
            ) ?>
            <?php else: ?>
            <?= __('No processing fee or governing-body fee applies to this registration.') ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>
