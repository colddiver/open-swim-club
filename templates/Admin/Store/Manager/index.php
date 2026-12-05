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
$this->assign('title', __('Store Manager'));

$activeOrdersCount  = count($activeOrders) + count($activeGroupOrders);
$fulfilledCount     = count($fulfilledOrders) + count($fulfilledGroupOrders);
$reservedTotal      = array_sum(array_column($reservedRows ?? [], 'reserved'));
$shortRows          = array_filter($reservedRows ?? [], fn($r) => $r['short'] > 0);
?>

<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Group Order'), '/admin/store/group-orders/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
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
                                <?= $this->Html->link(hd($go->meet->name ?? '—'), '/admin/meet/meets/view/' . $go->meet_id, ['escape' => false, 'class' => 'text-reset']) ?>
                            <?php elseif ($go->season): ?>
                                <?= $this->Html->link(hd($go->season->name ?? '—'), '/admin/season/seasons/view/' . $go->season_id, ['escape' => false, 'class' => 'text-reset']) ?>
                            <?php else: ?>
                                <?= __('Standalone Group Order') ?>
                            <?php endif; ?>
                        </span>
                        <div class="d-flex align-items-center gap-2 ms-auto">
                            <span class="badge text-bg-warning">
                                <?= $pendingCount ?> <?= __('pending') ?>
                            </span>
                            <?= $this->Html->link(
                                '<i class="bi bi-box-arrow-up-right"></i>',
                                '/admin/store/group-orders/view/' . $go->id,
                                ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false, 'title' => __('View group order')]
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
                                                title="<?= $ui->is_paid ? __('Cancel and issue Stripe refund') : __('Cancel item') ?>">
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
                            <td class="text-muted small"><?= h($order->created?->format('Y-m-d') ?? '—') ?></td>
                            <td>
                                <div class="d-flex gap-1">
                                    <?= $this->Form->postLink(
                                        '<i class="bi bi-check-circle"></i>',
                                        '/admin/store/manager/fulfill-order/' . $order->id,
                                        ['class' => 'btn btn-sm btn-success', 'escape' => false, 'title' => __('Mark as fulfilled + notify buyer'), 'confirm' => __('Mark this order as fulfilled and notify the buyer?')]
                                    ) ?>
                                    <?= $this->Form->postLink(
                                        '<i class="bi bi-x-circle"></i>',
                                        '/admin/store/manager/cancel-order/' . $order->id,
                                        ['class' => 'btn btn-sm btn-outline-danger', 'escape' => false, 'title' => __('Cancel order + notify buyer'), 'confirm' => __('Cancel this order and notify the buyer?')]
                                    ) ?>
                                    <?= $this->Html->link(
                                        '<i class="bi bi-eye"></i>',
                                        '/admin/store/orders/view/' . $order->id,
                                        ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]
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
                            <td class="text-muted small"><?= h($go->deadline?->format('Y-m-d') ?? '—') ?></td>
                            <td>
                                <?= $this->Html->link(
                                    '<i class="bi bi-eye"></i>',
                                    '/admin/store/group-orders/view/' . $go->id,
                                    ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]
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
                            <td class="text-muted small"><?= h($order->modified?->format('Y-m-d') ?? '—') ?></td>
                            <td>
                                <?= $this->Html->link(
                                    '<i class="bi bi-eye"></i>',
                                    '/admin/store/orders/view/' . $order->id,
                                    ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]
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
                                    ['escape' => false, 'class' => 'text-reset']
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
                ['class' => 'btn btn-primary btn-sm', 'escape' => false]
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
                                ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false, 'title' => __('Edit')]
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
                            ['class' => 'btn btn-sm btn-outline-primary flex-fill text-center', 'escape' => false]
                        ) ?>
                        <?= $this->Html->link(
                            '<i class="bi bi-eye"></i>',
                            '/admin/store/products/view/' . $product->id,
                            ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]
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
                                        ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]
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

<script>
const csrfToken = document.querySelector('meta[name="csrfToken"]')?.content ?? '';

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
            alert(data.error ?? '<?= addslashes(__('Could not update product. Please try again.')) ?>');
        }
    })
    .catch(() => { btn.disabled = false; alert('<?= addslashes(__('Network error. Please try again.')) ?>'); });
}

// ── Group item fulfill ─────────────────────────────────────────────────────
document.querySelectorAll('.fulfill-group-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        if (!confirm('<?= addslashes(__('Mark this item as fulfilled and notify the swimmer?')) ?>')) return;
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
                row.querySelector('.fulfill-group-btn').innerHTML = '<i class="bi bi-check-circle-fill"></i> <?= addslashes(__('Fulfilled')) ?>';
            } else {
                btn.disabled = false;
                alert(data.error ?? '<?= addslashes(__('Could not fulfill item.')) ?>');
            }
        })
        .catch(() => { btn.disabled = false; alert('<?= addslashes(__('Network error.')) ?>'); });
    });
});

// ── Group item cancel ──────────────────────────────────────────────────────
document.querySelectorAll('.cancel-group-btn').forEach(btn => {
    btn.addEventListener('click', () => {
        const isPaid  = btn.dataset.paid === '1';
        const msg     = isPaid
            ? '<?= addslashes(__('Cancel this item and issue a Stripe refund? This cannot be undone.')) ?>'
            : '<?= addslashes(__('Cancel this item? This cannot be undone.')) ?>';
        if (!confirm(msg)) return;

        const orderId = btn.dataset.orderId;
        const itemId  = btn.dataset.itemId;
        btn.disabled  = true;

        fetch(`/admin/store/manager/cancel-group-item/${orderId}/${itemId}`, {
            method: 'POST',
            headers: { 'X-CSRF-Token': csrfToken },
        })
        .then(r => r.json())
        .then(data => {
            if (data.ok) {
                const row = btn.closest('li');
                row.classList.add('bg-light', 'text-muted');
                row.querySelectorAll('button').forEach(b => b.disabled = true);
                const badge = document.createElement('span');
                badge.className = 'badge text-bg-' + (data.status === 'refunded' ? 'success' : 'secondary') + ' ms-2';
                badge.textContent = data.status === 'refunded' ? '<?= addslashes(__('Refunded')) ?>' : '<?= addslashes(__('Cancelled')) ?>';
                row.querySelector('div').appendChild(badge);
            } else {
                btn.disabled = false;
                alert(data.error ?? '<?= addslashes(__('Could not cancel item.')) ?>');
            }
        })
        .catch(() => { btn.disabled = false; alert('<?= addslashes(__('Network error.')) ?>'); });
    });
});
</script>
