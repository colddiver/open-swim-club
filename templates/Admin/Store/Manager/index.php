<?php
/**
 * @var \App\View\AppView $this
 * @var array $activeOrders
 * @var array $activeGroupOrders
 * @var array $fulfilledOrders
 * @var array $fulfilledGroupOrders
 * @var array $activeProducts
 * @var array $discontinuedProducts
 * @var array $productMetrics  [productId => ['sold','inventory','reserved','available']]
 * @var array $reservedRows     One row per variant somebody is waiting on
 * @var array $paymentByOrder   [orderId => ['paid' => bool, 'label' => string]]
 */

use App\Lib\LocalDate;

$this->assign('title', __('Store Manager'));

$activeOrdersCount  = count($activeOrders) + count($activeGroupOrders);
$fulfilledCount     = count($fulfilledOrders) + count($fulfilledGroupOrders);
$reservedTotal      = array_sum(array_column($reservedRows ?? [], 'reserved'));
$shortRows          = array_filter($reservedRows ?? [], fn($r) => $r['short'] > 0);
?>

<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Group Order'), '/admin/store/group-orders/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>

<ul class="nav nav-tabs mb-4" id="managerTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" id="tab-active-orders" data-bs-toggle="tab"
                data-bs-target="#pane-active-orders" type="button" role="tab">
            <?= __('Active Orders') ?>
            <?php if ($activeOrdersCount): ?>
                <span class="badge text-bg-primary ms-1"><?= $activeOrdersCount ?></span>
            <?php endif; ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-fulfilled-orders" data-bs-toggle="tab"
                data-bs-target="#pane-fulfilled-orders" type="button" role="tab">
            <?= __('Fulfilled Orders') ?>
            <?php if ($fulfilledCount): ?>
                <span class="badge text-bg-success ms-1"><?= $fulfilledCount ?></span>
            <?php endif; ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-reserved" data-bs-toggle="tab"
                data-bs-target="#pane-reserved" type="button" role="tab">
            <?= __('Reserved Stock') ?>
            <?php if ($reservedTotal): ?>
                <span class="badge <?= $shortRows ? 'text-bg-danger' : 'text-bg-warning' ?> ms-1"><?= (int)$reservedTotal ?></span>
            <?php endif; ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-active-products" data-bs-toggle="tab"
                data-bs-target="#pane-active-products" type="button" role="tab">
            <?= __('Active Products') ?>
            <span class="badge text-bg-secondary ms-1"><?= count($activeProducts) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" id="tab-discontinued" data-bs-toggle="tab"
                data-bs-target="#pane-discontinued" type="button" role="tab">
            <?= __('Discontinued') ?>
            <?php if (count($discontinuedProducts)): ?>
                <span class="badge text-bg-secondary ms-1"><?= count($discontinuedProducts) ?></span>
            <?php endif; ?>
        </button>
    </li>
    <?php
    // Restocking and the finances both need a page of their own, so they sit in
    // this strip as links rather than panes. Somebody looking after the store
    // looks here, not in the site-wide menu.
    ?>
    <li class="nav-item ms-auto" role="presentation">
        <a class="nav-link" href="/admin/store/purchase-orders">
            <i class="bi bi-box-seam me-1" aria-hidden="true"></i><?= __('Restocking') ?>
        </a>
    </li>
    <li class="nav-item" role="presentation">
        <a class="nav-link" href="/admin/store/manager/finances">
            <i class="bi bi-graph-up-arrow me-1" aria-hidden="true"></i><?= __('Store Finances') ?>
        </a>
    </li>
</ul>

<div class="tab-content">

    <!-- ── Tab 1: Active Orders ──────────────────────────────────────────── -->
    <div class="tab-pane fade show active" id="pane-active-orders" role="tabpanel">

        <?php if (empty($activeOrders) && empty($activeGroupOrders)): ?>
            <div class="text-center text-muted py-5">
                <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                <?= __('No active orders.') ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($activeGroupOrders)): ?>
        <h6 class="text-muted text-uppercase fw-semibold mb-3 small">
            <?= __('Group Orders') ?>
            <span class="badge text-bg-secondary"><?= count($activeGroupOrders) ?></span>
        </h6>
        <div class="row g-3 mb-4">
        <?php foreach ($activeGroupOrders as $go): ?>
            <?php
            $pendingItems = array_values($go->store_group_order_user_items ?? []);
            $pendingCount = count($pendingItems);
            // Group by purchaser (meet_swimmer or site user)
            $bySwimmer = [];
            foreach ($pendingItems as $ui) {
                $swimmer = $ui->meet_swimmer_registration?->meet_swimmer;
                $user    = $ui->user ?? null;
                // prefer meet_swimmer id/name; fall back to site user
                $key     = $swimmer?->id ?? $user?->id ?? 'anon';
                $name    = $swimmer?->full_name ?? $user?->full_name ?? __('Unknown');
                if (!isset($bySwimmer[$key])) {
                    $bySwimmer[$key] = ['name' => $name, 'items' => []];
                }
                $bySwimmer[$key]['items'][] = $ui;
            }
            ?>
            <div class="col-12 col-lg-6">
                <div class="card h-100">
                    <div class="card-header d-flex align-items-center gap-2">
                        <span class="fw-semibold">
                            <?php if ($go->meet): ?>
                                <?= $this->Html->link(hd($go->meet->name ?? '—'), '/admin/meet/meets/view/' . $go->meet_id, ['escapeTitle' => false, 'class' => 'text-reset']) ?>
                            <?php elseif ($go->season): ?>
                                <?= $this->Html->link(hd($go->season->name ?? '—'), '/admin/season/seasons/view/' . $go->season_id, ['escapeTitle' => false, 'class' => 'text-reset']) ?>
                            <?php else: ?>
                                <?= __('Standalone Group Order') ?>
                            <?php endif; ?>
                        </span>
                        <div class="d-flex align-items-center gap-2 ms-auto">
                            <span class="badge text-bg-warning">
                                <?= __('{0} pending', $pendingCount) ?>
                            </span>
                            <?= $this->Html->link(
                                '<i class="bi bi-box-arrow-up-right"></i>',
                                '/admin/store/group-orders/view/' . $go->id,
                                ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View group order')]
                            ) ?>
                        </div>
                    </div>
                    <div class="card-body p-0">
                        <?php foreach ($bySwimmer as $swimmerGroup): ?>
                            <div class="border-bottom px-3 py-2 bg-light">
                                <strong class="small"><?= h($swimmerGroup['name']) ?></strong>
                            </div>
                            <ul class="list-unstyled mb-0">
                            <?php foreach ($swimmerGroup['items'] as $ui): ?>
                                <li class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                                    <div>
                                        <span><?= h($ui->store_product_variant?->store_product?->name ?? '—') ?></span>
                                        <?php if ($ui->store_product_variant?->variant_name): ?>
                                            <span class="text-muted small ms-1"><?= h($ui->store_product_variant->variant_name) ?></span>
                                        <?php endif; ?>
                                        <span class="badge text-bg-secondary ms-1">×<?= (int)$ui->quantity ?></span>
                                        <?= $this->element('admin/payment_status_tag', ['paid' => (bool)$ui->is_paid]) ?>
                                    </div>
                                    <div class="d-flex gap-1">
                                        <button class="btn btn-sm btn-success fulfill-group-btn"
                                                data-order-id="<?= h($go->id) ?>"
                                                data-item-id="<?= (int)$ui->id ?>">
                                            <i class="bi bi-check-circle"></i> <?= __('Fulfill') ?>
                                        </button>
                                        <button class="btn btn-sm btn-outline-danger cancel-group-btn"
                                                data-order-id="<?= h($go->id) ?>"
                                                data-item-id="<?= (int)$ui->id ?>"
                                                data-paid="<?= $ui->is_paid ? '1' : '0' ?>"
                                                title="<?= $ui->is_paid ? __('Cancel and refund') : __('Cancel item') ?>">
                                            <i class="bi bi-x-circle"></i>
                                        </button>
                                    </div>
                                </li>
                            <?php endforeach; ?>
                            </ul>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($activeOrders)): ?>
        <h6 class="text-muted text-uppercase fw-semibold mb-3 small">
            <?= __('Regular Orders') ?>
            <span class="badge text-bg-secondary"><?= count($activeOrders) ?></span>
        </h6>
        <div class="card">
            <div class="card-body p-0">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Buyer') ?></th>
                            <th><?= __('Season') ?></th>
                            <th><?= __('Items') ?></th>
                            <th class="text-end"><?= __('Total') ?></th>
                            <th><?= __('Payment') ?></th>
                            <th><?= __('Status') ?></th>
                            <th><?= __('Date') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($activeOrders as $order): ?>
                        <tr>
                            <td class="fw-semibold">
                                <?= h($order->user?->full_name
                                    ?? $order->meet_swimmer_registration?->meet_swimmer?->full_name
                                    ?? '—') ?>
                                <div class="mt-1">
                                    <?= $this->element('admin/order_origin_tag', ['order' => $order]) ?>
                                </div>
                            </td>
                            <td><?= h($order->season?->name ?? '—') ?></td>
                            <td>
                                <?php foreach ($order->store_order_items ?? [] as $item): ?>
                                    <div class="small">
                                        <?= h($item->store_product_variant?->store_product?->name ?? '—') ?>
                                        <?php if ($item->store_product_variant?->variant_name): ?>
                                            <span class="text-muted">(<?= h($item->store_product_variant->variant_name) ?>)</span>
                                        <?php endif; ?>
                                        ×<?= (int)$item->quantity ?>
                                    </div>
                                <?php endforeach; ?>
                            </td>
                            <td class="text-end"><?= '$' . number_format((float)($order->total ?? 0), 2) ?></td>
                            <td>
                                <?php
                                // Whether the goods can be handed over: the club
                                // does not deliver what has not been paid for.
                                $pay = $paymentByOrder[(string)$order->id] ?? ['paid' => false, 'label' => __('Unpaid')];
                                ?>
                                <?= $this->element('admin/payment_status_tag', ['paid' => $pay['paid'], 'label' => (string)$pay['label']]) ?>
                            </td>
                            <td>
                                <?php
                                // Keyed by code, not id. Keyed by id, this painted a
                                // finished order amber and a cancelled one green,
                                // because the ids it assumed were never in this database.
                                $sBadge = match ($statusCodes[(int)($order->store_order_status_id ?? 0)] ?? '') {
                                    'fulfilled' => 'success',
                                    'paid', 'ready' => 'primary',
                                    'cancelled' => 'danger',
                                    'refunded'  => 'secondary',
                                    default     => 'warning',
                                };
                                ?>
                                <span class="badge text-bg-<?= $sBadge ?>">
                                    <?= h($order->store_order_status?->name ?? '—') ?>
                                </span>
                            </td>
                            <td class="text-muted small"><?= h(LocalDate::day($order->created) ?: '—') ?></td>
                            <td>
                                <div class="d-flex gap-1">
                                    <?= $this->Form->postLink(
                                        '<i class="bi bi-check-circle"></i>',
                                        '/admin/store/manager/fulfill-order/' . $order->id,
                                        ['class' => 'btn btn-sm btn-success', 'escapeTitle' => false, 'title' => __('Mark as fulfilled + notify buyer'), 'confirm' => __('Mark this order as fulfilled and notify the buyer?')]
                                    ) ?>
                                    <?= $this->Form->postLink(
                                        '<i class="bi bi-x-circle"></i>',
                                        '/admin/store/manager/cancel-order/' . $order->id,
                                        ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'title' => __('Cancel order + notify buyer'), 'confirm' => __('Cancel this order and notify the buyer?')]
                                    ) ?>
                                    <?= $this->Html->link(
                                        '<i class="bi bi-eye"></i>',
                                        '/admin/store/orders/view/' . $order->id,
                                        ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]
                                    ) ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- ── Tab 2: Fulfilled Orders ───────────────────────────────────────── -->
    <div class="tab-pane fade" id="pane-fulfilled-orders" role="tabpanel">

        <?php if (empty($fulfilledOrders) && empty($fulfilledGroupOrders)): ?>
            <div class="text-center text-muted py-5">
                <i class="bi bi-check2-circle fs-1 d-block mb-2"></i>
                <?= __('No fulfilled orders yet.') ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($fulfilledGroupOrders)): ?>
        <h6 class="text-muted text-uppercase fw-semibold mb-3 small">
            <?= __('Fulfilled Group Orders') ?>
            <span class="badge text-bg-secondary"><?= count($fulfilledGroupOrders) ?></span>
        </h6>
        <div class="card mb-4">
            <div class="card-body p-0">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Meet / Context') ?></th>
                            <th><?= __('Items') ?></th>
                            <th><?= __('Deadline') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($fulfilledGroupOrders as $go): ?>
                        <tr>
                            <td class="fw-semibold">
                                <?= hd($go->meet?->name ?? $go->season?->name ?? __('Standalone')) ?>
                            </td>
                            <td><?= count($go->store_group_order_user_items ?? []) ?></td>
                            <td class="text-muted small"><?= h(LocalDate::day($go->deadline) ?: '—') ?></td>
                            <td>
                                <?= $this->Html->link(
                                    '<i class="bi bi-eye"></i>',
                                    '/admin/store/group-orders/view/' . $go->id,
                                    ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]
                                ) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($fulfilledOrders)): ?>
        <h6 class="text-muted text-uppercase fw-semibold mb-3 small">
            <?= __('Fulfilled Regular Orders') ?>
            <span class="badge text-bg-secondary"><?= count($fulfilledOrders) ?></span>
        </h6>
        <div class="card">
            <div class="card-body p-0">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Buyer') ?></th>
                            <th><?= __('Season') ?></th>
                            <th class="text-end"><?= __('Total') ?></th>
                            <th><?= __('Date') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($fulfilledOrders as $order): ?>
                        <tr>
                            <td class="fw-semibold">
                                <?= h($order->user?->full_name
                                    ?? $order->meet_swimmer_registration?->meet_swimmer?->full_name
                                    ?? '—') ?>
                                <div class="mt-1">
                                    <?= $this->element('admin/order_origin_tag', ['order' => $order]) ?>
                                </div>
                            </td>
                            <td><?= h($order->season?->name ?? '—') ?></td>
                            <td class="text-end"><?= '$' . number_format((float)($order->total ?? 0), 2) ?></td>
                            <td class="text-muted small"><?= h(LocalDate::day($order->modified) ?: '—') ?></td>
                            <td>
                                <?= $this->Html->link(
                                    '<i class="bi bi-eye"></i>',
                                    '/admin/store/orders/view/' . $order->id,
                                    ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]
                                ) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- ── Tab 3: Reserved Stock ─────────────────────────────────────────── -->
    <div class="tab-pane fade" id="pane-reserved" role="tabpanel">

        <?php if (empty($reservedRows)): ?>
            <div class="text-center text-muted py-5">
                <i class="bi bi-bookmark-check fs-1 d-block mb-2"></i>
                <?= __('Nothing is waiting to be handed over.') ?>
            </div>
        <?php else: ?>
        <p class="text-muted small">
            <?= __('Stock leaves the shelf when it is handed over, so anything already ordered stays counted but reserved. What is left over is what the shop may still sell.') ?>
        </p>
        <?php if ($shortRows): ?>
        <div class="alert alert-warning d-flex align-items-start gap-2">
            <i class="bi bi-exclamation-triangle-fill mt-1" aria-hidden="true"></i>
            <div>
                <strong><?= __('More is owed than is on the shelf.') ?></strong>
                <div class="small">
                    <?= __('The highlighted lines need restocking before everyone waiting can be served.') ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <div class="card">
            <div class="card-body p-0">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Product') ?></th>
                            <th class="text-end"><?= __('On hand') ?></th>
                            <th class="text-end"><?= __('Reserved') ?></th>
                            <th class="text-end"><?= __('Available') ?></th>
                            <th><?= __('Waiting for it') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($reservedRows as $row): ?>
                        <tr class="<?= $row['short'] > 0 ? 'table-warning' : '' ?>">
                            <td class="fw-semibold">
                                <?= $this->Html->link(
                                    hd($row['product']),
                                    '/admin/store/products/view/' . $row['product_id'],
                                    ['escapeTitle' => false, 'class' => 'text-reset']
                                ) ?>
                                <?php if ($row['size'] !== ''): ?>
                                    <span class="text-muted small ms-1"><?= h($row['size']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end"><?= (int)$row['on_hand'] ?></td>
                            <td class="text-end fw-semibold"><?= (int)$row['reserved'] ?></td>
                            <td class="text-end <?= $row['available'] <= 0 ? 'text-danger fw-semibold' : '' ?>">
                                <?= (int)$row['available'] ?>
                                <?php if ($row['short'] > 0): ?>
                                    <div class="small text-danger"><?= __('{0} short', (int)$row['short']) ?></div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?= $this->element('admin/stock_claims', ['claims' => $row['claims']]) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- ── Tab 4: Active Products ─────────────────────────────────────────── -->
    <div class="tab-pane fade" id="pane-active-products" role="tabpanel">

        <?php if (empty($activeProducts)): ?>
            <div class="text-center text-muted py-5">
                <i class="bi bi-bag fs-1 d-block mb-2"></i>
                <?= __('No active products.') ?>
            </div>
        <?php else: ?>
        <div class="d-flex justify-content-end mb-3">
            <?= $this->Html->link(
                '<i class="bi bi-magic"></i> ' . __('New Product'),
                '/admin/store/products/wizard',
                ['class' => 'btn btn-primary btn-sm', 'escapeTitle' => false]
            ) ?>
        </div>
        <div class="row g-3">
        <?php foreach ($activeProducts as $product): ?>
            <?php
            $pid       = $product->id;
            $metrics   = $productMetrics[$pid] ?? ['sold' => 0, 'inventory' => 0, 'reserved' => 0, 'available' => 0];
            $photoUrl  = $product->photo_url;
            ?>
            <div class="col-md-6 col-xl-4">
                <div class="card h-100">
                    <div class="card-header d-flex align-items-center">
                        <span class="fw-semibold"><?= h($product->name) ?></span>
                        <div class="d-flex gap-1 ms-auto">
                            <?= $this->Html->link(
                                '<i class="bi bi-pencil"></i>',
                                '/admin/store/products/edit/' . $product->id,
                                ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit')]
                            ) ?>
                            <button class="btn btn-sm btn-outline-warning"
                                    onclick="toggleDiscontinued(<?= (int)$product->id ?>, this)"
                                    title="<?= __('Discontinue product') ?>">
                                <i class="bi bi-archive"></i>
                            </button>
                        </div>
                    </div>
                    <?php if ($photoUrl): ?>
                    <img src="<?= h($photoUrl) ?>" class="card-img-top" style="height:140px;object-fit:cover">
                    <?php endif; ?>
                    <div class="card-body pb-2">
                        <div class="d-flex gap-3 mb-3">
                            <div class="text-center flex-fill">
                                <div class="fs-4 fw-bold"><?= (int)$metrics['sold'] ?></div>
                                <div class="text-muted small"><?= __('Sold') ?></div>
                            </div>
                            <div class="text-center flex-fill">
                                <div class="fs-4 fw-bold <?= $metrics['inventory'] <= 0 ? 'text-danger' : '' ?>">
                                    <?= (int)$metrics['inventory'] ?>
                                </div>
                                <div class="text-muted small"><?= __('On Hand') ?></div>
                            </div>
                            <div class="text-center flex-fill">
                                <div class="fs-4 fw-bold <?= ($metrics['available'] ?? 0) <= 0 ? 'text-danger' : '' ?>">
                                    <?= (int)($metrics['available'] ?? 0) ?>
                                </div>
                                <div class="text-muted small" title="<?= h(__('On hand, less what is owed to buyers')) ?>">
                                    <?= __('Sellable') ?>
                                </div>
                            </div>
                            <div class="text-center flex-fill">
                                <div class="fs-4 fw-bold <?= ($metrics['reserved'] ?? 0) > 0 ? 'text-warning' : '' ?>">
                                    <?= (int)($metrics['reserved'] ?? 0) ?>
                                </div>
                                <div class="text-muted small"><?= __('Reserved') ?></div>
                            </div>
                        </div>
                        <div class="text-muted small mb-2">
                            <?= __('Base price:') ?> <strong><?= '$' . number_format((float)($product->base_price ?? 0), 2) ?></strong>
                        </div>
                    </div>
                    <div class="card-footer d-flex gap-2">
                        <?= $this->Html->link(
                            '<i class="bi bi-box-seam"></i> ' . __('Adjust Inventory'),
                            '/admin/store/inventory-movements/adjust/' . $product->id,
                            ['class' => 'btn btn-sm btn-outline-primary flex-fill text-center', 'escapeTitle' => false]
                        ) ?>
                        <?= $this->Html->link(
                            '<i class="bi bi-eye"></i>',
                            '/admin/store/products/view/' . $product->id,
                            ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]
                        ) ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>

    <!-- ── Tab 5: Discontinued Products ──────────────────────────────────── -->
    <div class="tab-pane fade" id="pane-discontinued" role="tabpanel">

        <?php if (empty($discontinuedProducts)): ?>
            <div class="text-center text-muted py-5">
                <i class="bi bi-archive fs-1 d-block mb-2"></i>
                <?= __('No discontinued products.') ?>
            </div>
        <?php else: ?>
        <div class="card">
            <div class="card-body p-0">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Product') ?></th>
                            <th class="text-end"><?= __('Base Price') ?></th>
                            <th class="text-center"><?= __('Variants') ?></th>
                            <th class="text-center"><?= __('Total Sold') ?></th>
                            <th class="text-center"><?= __('In Stock') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($discontinuedProducts as $product): ?>
                        <?php
                        $pid     = $product->id;
                        $metrics = $productMetrics[$pid] ?? ['sold' => 0, 'inventory' => 0];
                        ?>
                        <tr>
                            <td class="fw-semibold"><?= h($product->name) ?></td>
                            <td class="text-end"><?= '$' . number_format((float)($product->base_price ?? 0), 2) ?></td>
                            <td class="text-center"><?= count($product->store_product_variants ?? []) ?></td>
                            <td class="text-center fw-semibold"><?= (int)$metrics['sold'] ?></td>
                            <td class="text-center <?= $metrics['inventory'] > 0 ? 'text-warning' : 'text-muted' ?>">
                                <?= (int)$metrics['inventory'] ?>
                            </td>
                            <td class="text-end">
                                <div class="d-flex gap-1 justify-content-end">
                                    <button class="btn btn-sm btn-outline-success"
                                            onclick="toggleDiscontinued(<?= (int)$product->id ?>, this)"
                                            title="<?= __('Reactivate') ?>">
                                        <i class="bi bi-arrow-counterclockwise"></i> <?= __('Restore') ?>
                                    </button>
                                    <?= $this->Html->link(
                                        '<i class="bi bi-eye"></i>',
                                        '/admin/store/products/view/' . $product->id,
                                        ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]
                                    ) ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php endif; ?>
    </div>

</div><!-- /.tab-content -->

<div class="modal fade" id="refund-method-modal" tabindex="-1" aria-labelledby="refund-method-title" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="refund-method-title"><?= __('Refund') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= h(__('Close')) ?>"></button>
            </div>
            <div class="modal-body">
                <p id="refund-method-reason"></p>
                <?= $this->element('admin/refund_method_field', ['fieldId' => 'group-refund-method', 'paidWith' => null]) ?>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= __('Close') ?></button>
                <button type="button" class="btn btn-danger" id="refund-method-confirm"><?= __('Cancel the item') ?></button>
            </div>
        </div>
    </div>
</div>

<script>
const csrfToken = <?= json_encode((string)$this->request->getAttribute('csrfToken')) ?>;

// ── Product discontinue toggle ─────────────────────────────────────────────
function toggleDiscontinued(productId, btn) {
    btn.disabled = true;
    fetch('/admin/store/manager/toggle-discontinued/' + productId, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrfToken },
    })
    .then(r => r.json())
    .then(data => {
        if (data.ok) {
            window.location.reload();
        } else {
            btn.disabled = false;
            // The endpoint now returns a reason; show it, like the item handlers do.
            alert(data.error ?? <?= json_encode(__('Could not update product. Please try again.')) ?>);
        }
    })
    .catch(() => { btn.disabled = false; alert(<?= json_encode(__('Network error. Please try again.')) ?>); });
}

// ── Group item fulfill ─────────────────────────────────────────────────────
document.querySelectorAll('.fulfill-group-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        if (!confirm(<?= json_encode(__('Mark this item as fulfilled and notify the swimmer?')) ?>)) return;
        const orderId = btn.dataset.orderId;
        const itemId  = btn.dataset.itemId;
        btn.disabled  = true;

        fetch(`/admin/store/manager/fulfill-group-item/${orderId}/${itemId}`, {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrfToken },
        })
        .then(r => r.json())
        .then(data => {
            if (data.ok) {
                const row = btn.closest('li');
                row.classList.add('bg-success-subtle');
                row.querySelectorAll('button').forEach(b => b.disabled = true);
                row.querySelector('.fulfill-group-btn').innerHTML = '<i class="bi bi-check-circle-fill"></i> ' + <?= json_encode(h(__('Fulfilled'))) ?>;
            } else {
                btn.disabled = false;
                alert(data.error ?? <?= json_encode(__('Could not fulfill item.')) ?>);
            }
        })
        .catch(() => { btn.disabled = false; alert(<?= json_encode(__('Network error.')) ?>); });
    });
});

// ── Group item cancel ──────────────────────────────────────────────────────
document.querySelectorAll('.cancel-group-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        const isPaid  = btn.dataset.paid === '1';
        const msg     = isPaid
            ? <?= json_encode(__('Cancel this item and refund what was paid? This cannot be undone.')) ?>
            : <?= json_encode(__('Cancel this item? This cannot be undone.')) ?>;
        if (!confirm(msg)) return;

        cancelGroupItem(btn, null);
    });
});

// Without a method, the money goes back to the card. The answer says when it cannot, and the
// question is then how the club is paying it back.
function cancelGroupItem(btn, method) {
    const body = new FormData();
    if (method) { body.append('refund_method', method); }
    oscBusy.button(btn, true);

    fetch(`/admin/store/manager/cancel-group-item/${btn.dataset.orderId}/${btn.dataset.itemId}`, {
        method: 'POST',
        headers: { 'X-CSRF-Token': csrfToken },
        body: body,
    })
    .then(r => r.json())
    .then(data => {
        oscBusy.button(btn, false);
        if (data.ok) {
            const row = btn.closest('li');
            row.classList.add('bg-light', 'text-muted');
            row.querySelectorAll('button').forEach(b => b.disabled = true);
            const badge = document.createElement('span');
            badge.className = 'badge text-bg-' + (data.status === 'refunded' ? 'success' : 'secondary') + ' ms-2';
            badge.textContent = data.status === 'refunded' ? <?= json_encode(__('Refunded')) ?> : <?= json_encode(__('Cancelled')) ?>;
            row.querySelector('div').appendChild(badge);
        } else if (data.needs_method) {
            document.getElementById('refund-method-reason').textContent = data.error;
            const modal = bootstrap.Modal.getOrCreateInstance(document.getElementById('refund-method-modal'));
            document.getElementById('refund-method-confirm').onclick = () => {
                modal.hide();
                cancelGroupItem(btn, document.getElementById('group-refund-method').value);
            };
            modal.show();
        } else {
            alert(data.error ?? <?= json_encode(__('Could not cancel item.')) ?>);
        }
    })
    .catch(() => { oscBusy.button(btn, false); alert(<?= json_encode(__('Network error.')) ?>); });
}
</script>
