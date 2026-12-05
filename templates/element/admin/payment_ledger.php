<?php
/**
 * Payments recorded against one record, with what the processor kept.
 *
 * payment_items is polymorphic, so this works for a membership, a store order or
 * a meet registration alike — the point of having it once rather than three
 * near-copies. The club is not paid the sticker price on a card payment, and the
 * screens that show what something cost were all showing the gross.
 *
 * @var \App\View\AppView $this
 * @var array<int, \App\Model\Entity\PaymentItem> $items
 * @var string|null $title
 */
$gross = $fees = $net = 0.0;
$anyUnknownFee = false;
foreach ($items as $i) {
    $p = $i->payment;
    if ($p->direction === 'outbound' || $p->status !== 'succeeded') {
        continue;
    }
    $gross += (float)$i->amount;
    if ($p->fee === null && $this->Finance->chargesAFee($p)) {
        $anyUnknownFee = true;
        continue;
    }
    $fees += (float)($p->fee ?? 0);
}
$net = round($gross - $fees, 2);
?>
<div class="card">
    <div class="card-header fw-semibold"><?= h($title ?? __('Payments')) ?></div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Date') ?></th>
                    <th><?= __('Handled by') ?></th>
                    <th><?= __('Method') ?></th>
                    <th class="text-end"><?= __('Amount') ?></th>
                    <th class="text-end"><?= __('Fee') ?></th>
                    <th class="text-end"><?= __('Net') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($items)): ?>
                <tr><td colspan="6" class="text-center text-muted py-3"><?= __('No payments recorded.') ?></td></tr>
                <?php endif; ?>
                <?php foreach ($items as $item): ?>
                <?php
                $p        = $item->payment;
                $isRefund = $p->direction === 'outbound';
                $amount   = (float)$item->amount;
                $fee      = $p->fee === null ? null : (float)$p->fee;
                ?>
                <tr class="<?= $isRefund ? 'table-warning-subtle' : '' ?>">
                    <td class="text-nowrap small"><?= h($p->created?->i18nFormat(\IntlDateFormatter::MEDIUM) ?? '—') ?></td>
                    <td><?= $this->element('admin/payment_provider_tag', ['provider' => $p->provider]) ?></td>
                    <td class="small">
                        <?php if ($isRefund): ?><span class="badge text-bg-warning me-1"><?= __('Refunded') ?></span><?php endif; ?>
                        <?= hd($p->payment_type->name ?? $p->provider ?? '—') ?>
                        <?php if ($p->status !== 'succeeded'): ?>
                        <span class="badge text-bg-secondary ms-1"><?= $p->status ? h($p->status) : __('status unrecorded') ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end <?= $isRefund ? 'text-danger' : '' ?>">
                        <?= ($isRefund ? '− ' : '') . $this->Number->currency($amount) ?>
                    </td>
                    <td class="text-end small">
                        <?php if ($isRefund): ?>
                        <span class="text-muted">—</span>
                        <?php elseif ($fee === null && $this->Finance->chargesAFee($p)): ?>
                        <span class="text-warning-emphasis" title="<?= __('Nobody asked the payment provider what this payment cost.') ?>"><?= __('not recorded') ?></span>
                        <?php elseif ($fee !== null && $fee > 0): ?>
                        <span class="text-danger">− <?= $this->Number->currency($fee) ?></span>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end small">
                        <?= $isRefund || $fee === null ? '<span class="text-muted">—</span>' : $this->Number->currency(round($amount - $fee, 2)) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
            <?php if (!empty($items)): ?>
            <tfoot class="table-light fw-semibold">
                <tr>
                    <td colspan="3"><?= __('Received') ?></td>
                    <td class="text-end"><?= $this->Number->currency(round($gross, 2)) ?></td>
                    <td class="text-end text-danger"><?= $fees > 0 ? '− ' . $this->Number->currency(round($fees, 2)) : '—' ?></td>
                    <td class="text-end text-success"><?= $this->Number->currency($net) ?></td>
                </tr>
            </tfoot>
            <?php endif; ?>
        </table>
    </div>
    <?php if ($anyUnknownFee): ?>
    <div class="card-footer bg-white small text-warning-emphasis">
        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
        <?= __('A card payment here has no fee recorded, so the net is higher than what actually arrived.') ?>
    </div>
    <?php endif; ?>
</div>
