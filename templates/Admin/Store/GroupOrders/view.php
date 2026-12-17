<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreGroupOrder $storeGroupOrder
 * @var array $variantTotals
 * @var array $storeOrderStatuses
 * @var int $totalUserItems
 * @var int $receivedCount
 * @var int $paidCount
 * @var float $orderTotal
 */

use App\Lib\LocalDate;

$linkedName = $storeGroupOrder->season?->name
    ?? $storeGroupOrder->meet?->name
    ?? null;
$this->assign('title', __('Group Order') . ($linkedName ? ' — ' . hd($linkedName) : ''));

$statusBadge = match ($storeGroupOrder->store_order_status?->code) {
    'fulfilled'      => 'success',
    'paid', 'ready'  => 'primary',
    'cancelled'      => 'danger',
    'refunded'       => 'secondary',
    default          => 'warning',
};
$isPastDeadline = $storeGroupOrder->deadline && $storeGroupOrder->deadline->getTimestamp() < time();

$pickupPct = $totalUserItems > 0 ? (int)round($receivedCount / $totalUserItems * 100) : 0;
?>
<div class="mb-3 d-flex justify-content-between align-items-center">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/group-orders', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-megaphone"></i> ' . __('Create jumbotron'), '/admin/store/group-orders/jumbotron/' . $storeGroupOrder->id, ['class' => 'btn btn-outline-primary btn-sm', 'escapeTitle' => false]) ?>
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/store/group-orders/edit/' . $storeGroupOrder->id, ['class' => 'btn btn-warning btn-sm', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/store/group-orders/delete/' . $storeGroupOrder->id, ['class' => 'btn btn-danger btn-sm', 'escapeTitle' => false, 'confirm' => __('Delete this group order?')]) ?>
    </div>
</div>

<!-- A group order has two distinct phases. The cards below make that explicit:
     (1) Procurement — the club's bulk order to its supplier;
     (2) Distribution — handing each item to the member who ordered it. -->

<!-- ============ PHASE 1: PROCUREMENT (club → supplier) ============ -->
<div class="d-flex align-items-baseline gap-2 mb-2">
    <h5 class="mb-0"><i class="bi bi-truck me-2"></i><?= __('Procurement') ?></h5>
    <span class="text-muted small"><?= __('What the club orders in bulk from its supplier, and how that order is progressing.') ?></span>
</div>

<div class="row g-3 mb-4">

    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Order Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Linked to') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($storeGroupOrder->season): ?>
                            <span class="badge text-bg-info me-1"><?= __('Season') ?></span>
                            <?= $this->Html->link(hd($storeGroupOrder->season->name), '/admin/season/seasons/view/' . $storeGroupOrder->season->id, ['escapeTitle' => false]) ?>
                        <?php elseif ($storeGroupOrder->meet): ?>
                            <span class="badge text-bg-info me-1"><?= __('Meet') ?></span>
                            <?= $this->Html->link(hd($storeGroupOrder->meet->name), '/admin/meet/meets/view/' . $storeGroupOrder->meet->id, ['escapeTitle' => false]) ?>
                        <?php else: ?>
                            <span class="text-muted"><?= __('Standalone (not linked)') ?></span>
                        <?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Deadline') ?></dt>
                    <dd class="col-sm-7">
                        <?= h(LocalDate::moment($storeGroupOrder->deadline) ?: '—') ?>
                        <?php if ($storeGroupOrder->deadline): ?>
                            <?php if ($isPastDeadline): ?>
                                <span class="badge text-bg-secondary ms-1"><?= __('closed') ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-success ms-1"><?= __('open') ?></span>
                            <?php endif; ?>
                        <?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Created') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::day($storeGroupOrder->created) ?: '—') ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header d-flex align-items-center gap-2">
                <span class="fw-semibold"><?= __('Items to Order from Supplier') ?></span>
                <?php if (!empty($variantTotals)): ?>
                <?= $this->Html->link(
                    '<i class="bi bi-truck me-1"></i>' . __('Order from supplier'),
                    '/admin/store/purchase-orders/add?group_order=' . $storeGroupOrder->id,
                    [
                        'escapeTitle' => false,
                        'class'  => 'btn btn-sm ms-auto ' . ($isPastDeadline ? 'btn-primary' : 'btn-outline-primary'),
                        'title'  => $isPastDeadline
                            ? __('Raise a restock from these quantities')
                            : __('The deadline has not passed yet — members may still add to this order'),
                    ]
                ) ?>
                <?php endif; ?>
            </div>
            <div class="card-body p-0">
                <p class="text-muted small px-3 pt-2 mb-2"><?= __('Total quantities to order in bulk, summed across all members.') ?></p>
                <?php if (empty($variantTotals)): ?>
                    <p class="text-muted px-3 pb-3 mb-0"><?= __('No items ordered yet.') ?></p>
                <?php else: ?>
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Product') ?></th>
                            <th><?= __('Variant') ?></th>
                            <th class="text-end"><?= __('Qty') ?></th>
                            <th class="text-end"><?= __('Paid') ?></th>
                            <th class="text-end"><?= __('Subtotal') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($variantTotals as $vt): ?>
                        <tr>
                            <td><?= h($vt['product']?->name ?? '—') ?></td>
                            <td><?= h($vt['variant']?->label ?? '—') ?></td>
                            <td class="text-end fw-semibold"><?= h($vt['quantity']) ?></td>
                            <td class="text-end">
                                <?= (int)($vt['paid'] ?? 0) ?>
                                <?php if ((int)($vt['unpaid'] ?? 0) > 0): ?>
                                    <div class="small text-warning-emphasis">
                                        <?= __('{0} unpaid', (int)$vt['unpaid']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?= $this->Number->currency($vt['subtotal']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                    <tfoot class="table-light">
                        <tr>
                            <th colspan="4" class="text-end"><?= __('Total order value') ?></th>
                            <th class="text-end"><?= $this->Number->currency($orderTotal) ?></th>
                        </tr>
                    </tfoot>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Supplier Order Status') ?></div>
            <div class="card-body d-flex flex-column gap-2">
                <p class="text-muted small mb-1"><?= __('Progress of the bulk order the club places with its supplier.') ?></p>
                <div>
                    <span class="badge text-bg-<?= $statusBadge ?> fs-6">
                        <?= h($storeGroupOrder->store_order_status?->name ?? '—') ?>
                    </span>
                </div>
                <?= $this->Form->create(null, ['url' => '/admin/store/group-orders/update-status/' . $storeGroupOrder->id]) ?>
                <div class="input-group">
                    <?= $this->Form->select('store_order_status_id', $storeOrderStatuses, [
                        'class'   => 'form-select form-select-sm',
                        'value'   => $storeGroupOrder->store_order_status_id,
                        'empty'   => false,
                    ]) ?>
                    <button type="submit" class="btn btn-sm btn-primary">
                        <i class="bi bi-check-lg"></i> <?= __('Update') ?>
                    </button>
                </div>
                <?= $this->Form->end() ?>

                <?php if (!empty($storeGroupOrder->store_purchase_orders)): ?>
                <hr class="my-2">
                <div class="text-muted text-uppercase fw-semibold small"><?= __('Restocks raised') ?></div>
                <ul class="list-unstyled mb-0 small">
                    <?php foreach ($storeGroupOrder->store_purchase_orders as $po): ?>
                    <li class="d-flex justify-content-between align-items-center gap-2 py-1">
                        <?= $this->Html->link(
                            hd($po->supplier ?: ($po->reference ?: __('Restock'))),
                            '/admin/store/purchase-orders/view/' . $po->id,
                            ['escapeTitle' => false]
                        ) ?>
                        <span class="badge <?= $po->received_on ? 'text-bg-success' : 'text-bg-secondary' ?>">
                            <?= $po->received_on
                                ? __('Received {0}', $po->received_on->i18nFormat(\IntlDateFormatter::MEDIUM))
                                : __('Ordered {0}', $po->ordered_on?->i18nFormat(\IntlDateFormatter::MEDIUM) ?? '') ?>
                        </span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- ============ PHASE 2: DISTRIBUTION (club → members) ============ -->
<div class="d-flex align-items-baseline justify-content-between flex-wrap gap-2 mb-2">
    <div class="d-flex align-items-baseline gap-2">
        <h5 class="mb-0"><i class="bi bi-box-seam me-2"></i><?= __('Distribution to Members') ?></h5>
        <span class="text-muted small"><?= __('Once the club has received the shipment, hand each member their item and mark it picked up.') ?></span>
    </div>
    <?php if ($totalUserItems > 0): ?>
    <div class="d-flex gap-2 flex-wrap">
        <?= $this->Form->postLink(
            '<i class="bi bi-envelope me-1"></i>' . __('Notify members for pickup'),
            '/admin/store/group-orders/notify-pickup/' . $storeGroupOrder->id,
            ['escapeTitle' => false, 'class' => 'btn btn-sm btn-outline-primary',
             'confirm' => __('Email every member with an item not yet picked up?')]
        ) ?>
        <?php if ($receivedCount < $totalUserItems): ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-check2-all me-1"></i>' . __('Mark all picked up'),
            '/admin/store/group-orders/mark-all-received/' . $storeGroupOrder->id,
            ['escapeTitle' => false, 'class' => 'btn btn-sm btn-outline-success',
             'confirm' => __('Mark all remaining items as picked up?')]
        ) ?>
        <?php endif; ?>
        <?= $this->Html->link(
            '<i class="bi bi-printer me-1"></i>' . __('Print checklist'),
            '/admin/store/group-orders/pickup-checklist/' . $storeGroupOrder->id,
            ['escapeTitle' => false, 'class' => 'btn btn-sm btn-outline-secondary', 'target' => '_blank']
        ) ?>
    </div>
    <?php endif; ?>
</div>

<div class="card">
    <div class="card-header d-flex align-items-center flex-wrap gap-2">
        <span class="fw-semibold"><?= __('Who Ordered What') ?></span>
        <?php if ($totalUserItems > 0): ?>
        <span class="d-flex align-items-center gap-3 small flex-wrap ms-auto">
            <span class="text-muted">
                <i class="bi bi-cash-coin me-1"></i><?= __('Paid: {0} of {1}', $paidCount, $totalUserItems) ?>
            </span>
            <span class="d-flex align-items-center gap-2">
                <span class="text-muted"><?= __('Picked up: {0} of {1}', $receivedCount, $totalUserItems) ?></span>
                <span class="progress" role="progressbar" style="width:120px;height:8px">
                    <span class="progress-bar bg-success" style="width:<?= $pickupPct ?>%"></span>
                </span>
            </span>
        </span>
        <?php endif; ?>
    </div>
    <div class="card-body p-0">
        <p class="text-muted small px-3 pt-2 mb-0">
            <i class="bi bi-info-circle me-1"></i>
            <?= __('“Picked up” means the member has collected their item from the club — not that the club has received the shipment from the supplier (that is the Supplier Order Status above).') ?>
        </p>
        <?php if (empty($storeGroupOrder->store_group_order_user_items)): ?>
            <p class="text-muted p-3 mb-0"><?= __('No individual orders yet.') ?></p>
        <?php else: ?>
        <table class="table table-sm mb-0 align-middle">
            <thead class="table-light">
                <tr>
                    <th><?= __('Member') ?></th>
                    <th><?= __('Product') ?></th>
                    <th><?= __('Variant') ?></th>
                    <th class="text-end"><?= __('Qty') ?></th>
                    <th class="text-center"><?= __('Paid') ?></th>
                    <th class="text-center"><?= __('Picked Up') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($storeGroupOrder->store_group_order_user_items as $ui): ?>
                <tr>
                    <td>
                        <?php
                        // Member: prefer meet_swimmer (via registration), fall back to site user
                        $swimmer = $ui->meet_swimmer_registration?->meet_swimmer;
                        $purchaserName = $swimmer?->full_name
                            ?? $ui->user?->full_name
                            ?? '—';
                        $purchaserEmail = $swimmer?->email ?? $ui->user?->email ?? null;
                        ?>
                        <?= h($purchaserName) ?>
                        <?php if ($purchaserEmail): ?>
                            <div class="text-muted small"><?= h($purchaserEmail) ?></div>
                        <?php endif; ?>
                    </td>
                    <td><?= h($ui->store_product_variant?->store_product?->name ?? '—') ?></td>
                    <td><?= h($ui->store_product_variant?->label ?? '—') ?></td>
                    <td class="text-end"><?= h($ui->quantity) ?></td>
                    <td class="text-center">
                        <?php if ($ui->is_paid): ?>
                            <span class="badge text-bg-success"><?= __('Paid') ?></span>
                        <?php else: ?>
                            <span class="badge text-bg-warning"><?= __('Unpaid') ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?= $this->Form->postLink(
                            $ui->is_received
                                ? '<i class="bi bi-check-circle-fill text-success fs-5"></i>'
                                : '<i class="bi bi-circle text-secondary fs-5"></i>',
                            '/admin/store/group-orders/toggle-received/' . $storeGroupOrder->id . '/' . $ui->id,
                            ['escapeTitle' => false, 'class' => 'btn btn-link p-0 border-0', 'title' => $ui->is_received ? __('Mark as not picked up') : __('Mark as picked up')]
                        ) ?>
                        <?php if ($ui->is_received && $ui->received_at): ?>
                            <small class="text-muted d-block"><?= h(LocalDate::day($ui->received_at)) ?></small>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>
