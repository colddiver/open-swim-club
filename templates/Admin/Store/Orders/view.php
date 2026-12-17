<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreOrder $order
 * @var array $paymentItems
 * @var array $refundable
 * @var array<int, string> $refundReasons
 * @var array{locked: bool, reason: string, source: string} $lockState
 * @var \App\Service\RefundService $refundService
 */

use App\Lib\LocalDate;

// Each piece goes back on the shelf once, however many refunds the order gets.
$canRestock = false;
foreach ($order->store_order_items ?? [] as $line) {
    $canRestock = $canRestock || (int)$line->quantity_received > (int)$line->quantity_returned;
}
$this->assign('title', __('Order') . ' #' . substr($order->id, 0, 8) . '…');

$statusBadge = match ($order->store_order_status_id ?? 1) {
    2       => 'success',
    3, 4    => 'primary',
    5       => 'danger',
    default => 'warning',
};
?>
<div class="mb-3 d-flex justify-content-between align-items-center">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/orders', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/store/orders/edit/' . $order->id, ['class' => 'btn btn-warning btn-sm', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/store/orders/delete/' . $order->id, ['class' => 'btn btn-danger btn-sm', 'escapeTitle' => false, 'confirm' => __('Delete this order?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Order Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Buyer') ?></dt>
                    <dd class="col-sm-7">
                        <?= hd($order->user->full_name
                            ?? $order->meet_swimmer_registration->meet_swimmer->full_name
                            ?? '—') ?>
                        <?php if ($order->meet_swimmer_registration): ?>
                            <span class="badge text-bg-info ms-1"><?= __('Meet entry') ?></span>
                        <?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Season') ?></dt>
                    <dd class="col-sm-7"><?= hd($order->season->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Status') ?></dt>
                    <dd class="col-sm-7"><span class="badge text-bg-<?= $statusBadge ?>"><?= hd($order->store_order_status->name ?? '—') ?></span></dd>
                    <dt class="col-sm-5"><?= __('Total') ?></dt>
                    <dd class="col-sm-7"><?= $order->total ? $this->Number->currency($order->total) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Date') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::day($order->created) ?: '—') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Items') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Product') ?></th>
                            <th><?= __('Variant') ?></th>
                            <th><?= __('Qty') ?></th>
                            <th><?= __('Unit Price') ?></th>
                            <th><?= __('Subtotal') ?></th>
                            <th><?= __('Gift') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($order->store_order_items ?? [] as $item): ?>
                        <tr>
                            <td>
                                <?php $product = $item->store_product_variant?->store_product ?>
                                <?= $product
                                    ? $this->Html->link(hd($product->name), '/admin/store/products/view/' . $product->id, ['escapeTitle' => false])
                                    : '—' ?>
                            </td>
                            <td><?= h($item->store_product_variant?->label ?? '—') ?></td>
                            <td><?= h($item->quantity ?? 1) ?></td>
                            <td><?= $item->unit_price ? $this->Number->currency($item->unit_price) : '—' ?></td>
                            <td><?= ($item->unit_price && $item->quantity) ? $this->Number->currency($item->unit_price * $item->quantity) : '—' ?></td>
                            <td><?= !empty($item->is_gift) ? '<span class="badge text-bg-info">' . __('Yes') . '</span>' : '' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<div class="mt-3">
    <?= $this->element('admin/payment_ledger', ['items' => $paymentItems, 'title' => __('Payments')]) ?>
</div>

<?php
// Refunding is the store's answer to a buyer who changed their mind. It used to
// have none: an order could be cancelled and the buyer emailed about it while
// the club kept the money.
$booksClosed = (bool)$lockState['locked'];
$stillOwed   = round((float)array_sum(array_column($refundable, 'refundable')), 2);
?>
<?php if ($booksClosed): ?>
<div class="alert alert-secondary d-flex align-items-start gap-2 mt-3">
    <i class="bi bi-lock-fill fs-5" aria-hidden="true"></i>
    <span><strong><?= __('These accounts are closed.') ?></strong> <?= h($lockState['reason']) ?>
        <?= __('This order can no longer be refunded.') ?></span>
</div>
<?php elseif ($stillOwed > 0): ?>
<div class="card mt-3">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Refund this order') ?></span>
        <span class="text-muted small ms-auto"><?= __('{0} still refundable', $this->Number->currency($stillOwed)) ?></span>
    </div>
    <div class="card-body">
        <?php
        // Whether the money can go back by itself decides what the operator is
        // promising when they press the button.
        $byApi = false;
        foreach ($refundable as $r) {
            if ($refundService->refundableByApi($r['payment'])) { $byApi = true; break; }
        }
        ?>
        <p class="small">
            <?php if ($byApi): ?>
            <i class="bi bi-credit-card me-1" aria-hidden="true"></i>
            <?= __('This was paid by card. Refunding here really does send the money back through the payment provider.') ?>
            <?php else: ?>
            <i class="bi bi-journal-check me-1" aria-hidden="true"></i>
            <?= __('This cannot be returned automatically, so pay the buyer yourself — this records that you did, so the books stay right.') ?>
            <?php endif; ?>
        </p>

        <?= $this->Form->create(null, ['url' => '/admin/store/orders/refund/' . $order->id, 'id' => 'store-refund']) ?>
        <?php /* Identifies this rendered form, so a double press collapses into one refund at the
                 provider rather than two. */ ?>
        <?= $this->Form->hidden('refund_form_token', ['value' => bin2hex(random_bytes(16))]) ?>
        <div class="row g-3 align-items-end">
            <div class="col-sm-3">
                <?= $this->Form->control('refund_type', [
                    'type'    => 'radio',
                    'options' => [
                        ['value' => 'full',    'id' => 'refund-full',    'text' => __('All of it ({0})', $this->Number->currency($stillOwed))],
                        ['value' => 'partial', 'id' => 'refund-partial', 'text' => __('Part of it')],
                    ],
                    'value'       => 'full',
                    'label'       => false,
                    'legend'      => false,
                    'hiddenField' => false,
                ]) ?>
            </div>
            <div class="col-sm-3">
                <?= $this->Form->control('amount', [
                    'type'     => 'number', 'min' => '0.01', 'step' => '0.01',
                    'max'      => number_format($stillOwed, 2, '.', ''),
                    'value'    => number_format($stillOwed, 2, '.', ''),
                    'label'    => __('Amount ($)'),
                    'disabled' => true,
                ]) ?>
            </div>
            <div class="col-sm-6">
                <?= $this->Form->control('payment_refund_reason_id', [
                    'type'     => 'select',
                    'options'  => $refundReasons,
                    'empty'    => __('-- No reason given --'),
                    'label'    => __('Reason'),
                    'required' => false,
                ]) ?>
            </div>
            <?php if (!$byApi): ?>
            <div class="col-sm-6">
                <?= $this->element('admin/refund_method_field', [
                    'fieldId'  => 'store-refund-method',
                    'paidWith' => $refundable[0]['payment']->provider ?? null,
                ]) ?>
            </div>
            <?php endif; ?>
        </div>

        <?php if ($canRestock): ?>
        <div class="form-check mt-3">
            <input class="form-check-input" type="checkbox" name="restock" value="1" id="restock" checked>
            <label class="form-check-label" for="restock">
                <?= __('Put the items back on the shelf') ?>
            </label>
            <div class="form-text"><?= __('Untick if the goods came back damaged, or never left.') ?></div>
        </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-danger mt-3" data-by-api="<?= $byApi ? '1' : '0' ?>">
            <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i><?= __('Issue Refund') ?>
        </button>
        <?= $this->Form->end() ?>
    </div>
</div>

<script>
(function () {
    var form = document.getElementById('store-refund');
    if (!form) { return; }
    var amount = form.querySelector('input[type="number"]');
    form.querySelectorAll('input[name="refund_type"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            amount.disabled = form.querySelector('input[name="refund_type"]:checked').value !== 'partial';
        });
    });
    form.addEventListener('submit', function (e) {
        var full = form.querySelector('input[name="refund_type"]:checked').value === 'full';
        var sum  = full ? amount.value : (parseFloat(amount.value) || 0).toFixed(2);
        var msg  = form.querySelector('[data-by-api]').dataset.byApi === '1'
            ? <?= json_encode(__('Send ${0} back to the buyer’s card? This moves real money and cannot be undone.')) ?>
            : <?= json_encode(__('Record that you refunded ${0} to the buyer outside the site? This does NOT move any money itself.')) ?>;
        if (!window.confirm(msg.replace('{0}', sum))) { e.preventDefault(); }
    });
}());
</script>
<?php endif; ?>
