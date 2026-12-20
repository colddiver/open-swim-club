<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var \App\Model\Entity\MeetSwimmerRegistration[] $registrations
 * @var \App\Model\Entity\StoreGroupOrder|null $groupOrder
 * @var array<string, array> $groupItemsByReg    reg_id → StoreGroupOrderUserItem[]
 * @var array<string, array> $regularItemsByReg  reg_id → [['variant'=>…,'quantity'=>int,'cancelled'=>bool,'is_received'=>bool,'is_paid'=>bool], …]
 * @var array<int, array>    $totals             variantId → ['variant'=>…,'qty'=>int,'type'=>'regular'|'group']
 */

use App\Lib\LocalDate;

$this->assign('title', $title ?? '');
$meetId    = $meet->id;
$csrfToken = $this->request->getAttribute('csrfToken');

$soVariantLabel = function (\App\Model\Entity\StoreProductVariant $v): string {
    $size = $v->variant_name;
    return $size !== '' ? h($size) : '';
};

$statusBadge = function (string $status): string {
    return match($status) {
        'cancelled' => '<span class="badge text-bg-danger">Cancelled</span>',
        'refunded'  => '<span class="badge text-bg-success">Refunded</span>',
        default     => '<span class="badge text-bg-secondary">Active</span>',
    };
};
?>

<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'store_orders']) ?>

<?php if (!$groupOrder && empty($registrations)): ?>
<div class="alert alert-secondary"><?= __('No store products or group orders are configured for this meet.') ?></div>
<?php return; ?>
<?php endif; ?>

<?php if ($groupOrder): ?>
<div class="alert alert-info d-flex align-items-center gap-2 mb-4">
    <i class="bi bi-info-circle-fill"></i>
    <span>
        <?= __('Group order') ?>
        <?php if ($groupOrder->deadline): ?>
            · <?= __('Deadline:') ?> <strong><?= h($groupOrder->deadline->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT])) ?></strong>
        <?php endif; ?>
        · <?= __('Status:') ?> <strong><?= h($groupOrder->store_order_status?->name ?? '—') ?></strong>
    </span>
</div>
<?php endif; ?>

<?php if (!empty($totals)): ?>
<!-- ── Active totals summary ──────────────────────────────────────────────── -->
<div class="card mb-4">
    <div class="card-header fw-semibold d-flex align-items-center gap-2">
        <i class="bi bi-cart3"></i>
        <?= __('Active items to order') ?>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Product') ?></th>
                    <th><?= __('Variant') ?></th>
                    <th class="text-center"><?= __('Type') ?></th>
                    <th class="text-end pe-3"><?= __('Qty') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($totals as $row):
                $v = $row['variant'];
                $productName  = hd($v?->store_product?->name ?? '—');
                $variantLabel = $v ? $soVariantLabel($v) : '';
                $isGroup = ($row['type'] === 'group');
            ?>
            <tr>
                <td class="fw-semibold small"><?= $productName ?></td>
                <td class="text-muted small"><?= $variantLabel ?></td>
                <td class="text-center">
                    <span class="badge <?= $isGroup ? 'text-bg-info' : 'text-bg-success' ?>">
                        <?= $isGroup ? __('Group') : __('Regular') ?>
                    </span>
                </td>
                <td class="text-end pe-3 fw-bold"><?= (int)$row['qty'] ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endif; ?>

<?php if (empty($registrations)): ?>
<p class="text-muted"><?= __('No confirmed registrations yet.') ?></p>
<?php else: ?>

<div class="d-flex justify-content-end mb-3 no-print gap-2">
    <button class="btn btn-sm btn-outline-secondary" onclick="window.print()">
        <i class="bi bi-printer me-1"></i><?= __('Print') ?>
    </button>
</div>

<!-- Notes modal (shared, populated by JS) -->
<div class="modal fade" id="notesModal" tabindex="-1" aria-labelledby="notesModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="notesModalLabel"><?= __('Add a note (optional)') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= h(__('Close')) ?>"></button>
            </div>
            <div class="modal-body">
                <p id="modal-action-desc" class="text-muted small mb-2"></p>
                <textarea class="form-control" id="modal-notes" rows="3"
                          placeholder="<?= h(__('Reason for cancellation or refund (sent to swimmer)…')) ?>"></textarea>

                <?php /*
                 * Shown only when the thing being cancelled was paid for by something the provider
                 * cannot return -- cash, a cheque, a legacy charge. A card order is sent back the
                 * way it came and nobody is asked anything.
                 *
                 * Without this the cancellation simply failed: the refund could not be issued, so
                 * the item stayed active and the swimmer stayed registered for a meet they had
                 * withdrawn from.
                 */ ?>
                <div id="modal-method-wrap" class="mt-3" hidden>
                    <label class="form-label" for="modal-method"><?= __('Paid back by') ?></label>
                    <select class="form-select" id="modal-method">
                        <?php foreach (\App\Service\RefundService::MANUAL_METHODS as $code): ?>
                        <option value="<?= h($code) ?>"><?= h([
                            'etransfer' => __('e-Transfer'),
                            'cheque'    => __('Cheque'),
                            'cash'      => __('Cash'),
                        ][$code] ?? $code) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <div class="form-text">
                        <?= __('This was not paid by card, so the club returns the money itself. This records how; it does not send anything.') ?>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="modal-confirm-btn"><?= __('Confirm') ?></button>
            </div>
        </div>
    </div>
</div>

<!-- Hidden form used to POST cancel/refund actions -->
<form method="post" id="action-form" style="display:none">
    <input type="hidden" name="_csrfToken" value="<?= h($csrfToken) ?>">
    <input type="hidden" name="notes" id="action-notes">
    <input type="hidden" name="refund_method" id="action-method">
</form>

<div class="row g-4">
<?php foreach ($registrations as $reg):
    $swimmer    = $reg->meet_swimmer;
    $fullName   = h(($swimmer->first_name ?? '') . ' ' . ($swimmer->last_name ?? ''));
    $groupItems = $groupItemsByReg[$reg->id] ?? [];
    $regItems   = $regularItemsByReg[$reg->id] ?? [];
    if (empty($groupItems) && empty($regItems)) continue;

    // Count totals for header summary
    $totalItems     = 0;
    $fulfilledItems = 0;
    foreach ($groupItems as $item) {
        if ($item->status !== 'active') continue;
        $totalItems++;
        if ($item->is_received) $fulfilledItems++;
    }
    foreach ($regItems as $item) {
        if ($item['cancelled']) continue;
        $totalItems++;
        if ($item['is_received']) $fulfilledItems++;
    }

    $allFulfilled = ($totalItems > 0 && $fulfilledItems === $totalItems);

    /*
     * Can the provider send this registration's money back by itself?
     *
     * Only if what was filed against it is a real provider reference. A place paid for in cash or
     * by cheque carries a placeholder, or nothing at all, and the club returns that money by hand —
     * which it now has to say it is doing, or the cancellation cannot proceed.
     */
    $paymentRef        = (string)($reg->provider_payment_reference ?? '');
    $providerCanRefund = str_starts_with($paymentRef, 'pi_') || str_starts_with($paymentRef, 'ch_');

    $hasActiveCancellableGroup = !empty(array_filter($groupItems,
        fn($i) => $i->status === 'active' && !$i->is_received));
    $hasActiveReg = !empty(array_filter($regItems,
        fn($i) => !($i['cancelled'] ?? false) && !($i['is_received'] ?? false)));
    $hasActive    = $hasActiveCancellableGroup || $hasActiveReg;
    $anyPaid      = !empty(array_filter($groupItems,
        fn($i) => $i->status === 'active' && !$i->is_received && $i->is_paid))
        || !empty(array_filter($regItems,
        fn($i) => !($i['cancelled'] ?? false) && !($i['is_received'] ?? false) && ($i['is_paid'] ?? false)));

    $cancelAllUrl  = $this->Url->build(['action' => 'cancelSwimmerStoreOrder', $meetId, $reg->id, 'prefix' => 'Admin/Meet']);
    $fulfillAllUrl = $this->Url->build(['action' => 'fulfillSwimmerOrder', $meetId, $reg->id, 'prefix' => 'Admin/Meet']);
?>
<div class="col-md-6 col-xl-4">
    <div class="card h-100 <?= $allFulfilled ? 'border-success' : '' ?>">
        <!-- Card header: name + fulfilled counter + actions -->
        <div class="card-header d-flex align-items-start gap-2 flex-wrap py-3">
            <div>
                <div class="fw-bold fs-5"><?= $fullName ?></div>
                <?php if ($totalItems > 0): ?>
                <div class="small <?= $allFulfilled ? 'text-success fw-semibold' : 'text-muted' ?>">
                    <?php if ($allFulfilled): ?>
                    <i class="bi bi-check-circle-fill me-1"></i><?= __('All items picked up') ?>
                    <?php else: ?>
                    <?= __("{0} / {1} items picked up", $fulfilledItems, $totalItems) ?>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
            <div class="d-flex flex-column gap-1 align-items-end no-print ms-auto">
                <?php if ($hasActive && !$allFulfilled): ?>
                <button type="button" class="btn btn-success btn-sm fulfill-all-btn"
                        data-url="<?= h($fulfillAllUrl) ?>"
                        data-csrf="<?= h($csrfToken) ?>">
                    <i class="bi bi-check2-all me-1"></i><?= __('Mark All Picked Up') ?>
                </button>
                <?php endif; ?>
                <?php if ($hasActive): ?>
                <button type="button" class="btn btn-outline-danger btn-sm action-btn"
                        data-action-url="<?= h($cancelAllUrl) ?>"
                        data-manual-refund="<?= $anyPaid && !$providerCanRefund ? '1' : '0' ?>"
                        data-action-label="<?= h($anyPaid
                            ? __('Cancel & refund all items for {0}', $fullName)
                            : __('Cancel all items for {0}', $fullName)) ?>"
                        data-bs-toggle="modal" data-bs-target="#notesModal">
                    <i class="bi bi-x-circle me-1"></i><?= $anyPaid ? __('Cancel & Refund All') : __('Cancel All') ?>
                </button>
                <?php endif; ?>
            </div>
        </div>

        <!-- Items list -->
        <div class="card-body p-0">
            <ul class="list-group list-group-flush">

                <?php foreach ($groupItems as $item):
                    $variant     = $item->store_product_variant;
                    $product     = $variant?->store_product;
                    $cancelUrl   = $this->Url->build(['action' => 'cancelGroupItem', $meetId, $item->id, 'prefix' => 'Admin/Meet']);
                    $fulfillUrl  = $this->Url->build(['action' => 'fulfillGroupItem', $meetId, $item->id, 'prefix' => 'Admin/Meet']);
                    $isActive    = $item->status === 'active';
                    $isFulfilled = (bool)$item->is_received;
                    $canCancel   = $isActive && !$isFulfilled;
                    $canFulfill  = $isActive && !$isFulfilled;
                    $btnLabel    = $item->is_paid ? __('Cancel & Refund') : __('Cancel');
                    $actionLabel = $item->is_paid ? __('Cancel and refund this item') : __('Cancel this item');
                    $rowClass    = !$isActive ? 'bg-light text-muted' : ($isFulfilled ? 'bg-success-subtle' : '');
                ?>
                <li class="list-group-item py-3 <?= $rowClass ?>"
                    id="group-item-<?= $item->id ?>">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="flex-grow-1">
                            <div class="fw-semibold <?= !$isActive ? 'text-decoration-line-through text-muted' : '' ?>">
                                <?= hd($product?->name ?? '—') ?>
                            </div>
                            <?php if ($variant && $soVariantLabel($variant) !== ''): ?>
                            <div class="text-muted small"><?= $soVariantLabel($variant) ?></div>
                            <?php endif; ?>
                            <?php if ((int)$item->quantity > 1): ?>
                            <div class="text-muted small">×<?= (int)$item->quantity ?></div>
                            <?php endif; ?>
                            <?php if ($item->status_notes): ?>
                            <div class="small text-muted fst-italic mt-1"><?= h($item->status_notes) ?></div>
                            <?php endif; ?>
                            <?php if ($isFulfilled && $item->received_at): ?>
                            <div class="small text-success mt-1">
                                <i class="bi bi-check-circle me-1"></i><?= h(LocalDate::parts($item->received_at, 'MMMdjm')) ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex flex-column align-items-end gap-2 flex-shrink-0">
                            <div class="d-flex align-items-center gap-1 flex-wrap justify-content-end">
                                <?= $statusBadge($item->status) ?>
                                <?php if ($isFulfilled): ?>
                                <span class="badge text-bg-success"><i class="bi bi-check-circle me-1"></i><?= __('Picked Up') ?></span>
                                <?php elseif ($item->is_paid): ?>
                                <span class="badge text-bg-warning"><?= __('Paid') ?></span>
                                <?php endif; ?>
                                <span class="badge text-bg-info"><?= __('Group') ?></span>
                            </div>
                            <?php if ($canFulfill): ?>
                            <button type="button"
                                    class="btn btn-success btn-sm fulfill-item-btn no-print"
                                    data-url="<?= h($fulfillUrl) ?>"
                                    data-csrf="<?= h($csrfToken) ?>"
                                    data-target="group-item-<?= $item->id ?>">
                                <i class="bi bi-check-lg me-1"></i><?= __('Picked Up') ?>
                            </button>
                            <?php endif; ?>
                            <?php if ($canCancel): ?>
                            <button type="button"
                                    class="btn btn-outline-danger btn-sm action-btn no-print"
                                    data-action-url="<?= h($cancelUrl) ?>"
                                    data-manual-refund="<?= $item->is_paid && !$providerCanRefund ? '1' : '0' ?>"
                                    data-action-label="<?= h($actionLabel) ?>"
                                    data-bs-toggle="modal" data-bs-target="#notesModal">
                                <i class="bi bi-x-circle me-1"></i><?= h($btnLabel) ?>
                            </button>
                            <?php elseif (!$isActive && $item->status_changed_at): ?>
                            <small class="text-muted" style="font-size:.75rem">
                                <?= h(LocalDate::parts($item->status_changed_at, 'MMMdjm')) ?>
                            </small>
                            <?php endif; ?>
                        </div>
                    </div>
                </li>
                <?php endforeach; ?>

                <?php foreach ($regItems as $item):
                    $variant     = $item['variant'];
                    $product     = $variant->store_product;
                    $qty         = $item['quantity'];
                    $cancelled   = $item['cancelled'] ?? false;
                    $isPaid      = $item['is_paid'] ?? false;
                    $isReceived  = $item['is_received'] ?? false;
                    $vid         = $item['variant_id'];
                    $cancelUrl   = $this->Url->build(['action' => 'cancelRegularItem', $meetId, $reg->id, $vid, 'prefix' => 'Admin/Meet']);
                    $fulfillUrl  = $this->Url->build(['action' => 'fulfillRegularItem', $meetId, $reg->id, $vid, 'prefix' => 'Admin/Meet']);
                    $btnLabel    = $isPaid ? __('Cancel & Refund') : __('Cancel');
                    $actionLabel = $isPaid ? __('Cancel and refund this item') : __('Cancel this item');
                    $rowClass    = $cancelled ? 'bg-light text-muted' : ($isReceived ? 'bg-success-subtle' : '');
                    $itemKey     = 'reg-item-' . $reg->id . '-' . $vid;
                ?>
                <li class="list-group-item py-3 <?= $rowClass ?>"
                    id="<?= $itemKey ?>">
                    <div class="d-flex justify-content-between align-items-start gap-2">
                        <div class="flex-grow-1">
                            <div class="fw-semibold <?= $cancelled ? 'text-decoration-line-through text-muted' : '' ?>">
                                <?= hd($product?->name ?? '—') ?>
                            </div>
                            <?php if ($soVariantLabel($variant) !== ''): ?>
                            <div class="text-muted small"><?= $soVariantLabel($variant) ?></div>
                            <?php endif; ?>
                            <?php if ($qty > 1): ?>
                            <div class="text-muted small">×<?= $qty ?></div>
                            <?php endif; ?>
                            <?php if ($isReceived): ?>
                            <div class="small text-success mt-1">
                                <i class="bi bi-check-circle me-1"></i><?= __('Picked up') ?>
                            </div>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex flex-column align-items-end gap-2 flex-shrink-0">
                            <div class="d-flex align-items-center gap-1 flex-wrap justify-content-end">
                                <?= $cancelled
                                    ? '<span class="badge text-bg-danger">' . __('Cancelled') . '</span>'
                                    : ($isReceived
                                        ? '<span class="badge text-bg-success"><i class="bi bi-check-circle me-1"></i>' . __('Picked Up') . '</span>'
                                        : '<span class="badge text-bg-secondary">' . __('Active') . '</span>') ?>
                                <?php if (!$cancelled && !$isReceived && $isPaid): ?>
                                <span class="badge text-bg-warning"><?= __('Paid') ?></span>
                                <?php endif; ?>
                                <span class="badge text-bg-success"><?= __('Regular') ?></span>
                            </div>
                            <?php if (!$cancelled && !$isReceived): ?>
                            <button type="button"
                                    class="btn btn-success btn-sm fulfill-item-btn no-print"
                                    data-url="<?= h($fulfillUrl) ?>"
                                    data-csrf="<?= h($csrfToken) ?>"
                                    data-target="<?= $itemKey ?>">
                                <i class="bi bi-check-lg me-1"></i><?= __('Picked Up') ?>
                            </button>
                            <button type="button"
                                    class="btn btn-outline-danger btn-sm action-btn no-print"
                                    data-action-url="<?= h($cancelUrl) ?>"
                                    data-manual-refund="<?= $isPaid && !$providerCanRefund ? '1' : '0' ?>"
                                    data-action-label="<?= h($actionLabel) ?>"
                                    data-bs-toggle="modal" data-bs-target="#notesModal">
                                <i class="bi bi-x-circle me-1"></i><?= h($btnLabel) ?>
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </li>
                <?php endforeach; ?>

            </ul>
        </div>

        <?php if ($swimmer->email): ?>
        <div class="card-footer text-muted small py-2">
            <i class="bi bi-envelope me-1"></i><?= h($swimmer->email) ?>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php endforeach; ?>
</div>

<?php endif; ?>

<style>
@media print {
    .no-print, .nav-tabs, .alert, button, .btn, .modal { display: none !important; }
    .card { break-inside: avoid; }
    .text-decoration-line-through { text-decoration: line-through; }
}
.fulfill-item-btn:disabled { opacity: .5; }
</style>

<script>
(function () {
    /* ── Cancel / refund modal ─────────────────────────────────────── */
    var modal      = document.getElementById('notesModal');
    var notesEl    = document.getElementById('modal-notes');
    var descEl     = document.getElementById('modal-action-desc');
    var confirmBtn = document.getElementById('modal-confirm-btn');
    var form       = document.getElementById('action-form');
    var notesInput = document.getElementById('action-notes');
    var pendingUrl = null;

    var methodWrap = document.getElementById('modal-method-wrap');
    var methodEl   = document.getElementById('modal-method');
    var methodInput= document.getElementById('action-method');

    document.querySelectorAll('.action-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            pendingUrl = this.dataset.actionUrl;
            descEl.textContent = this.dataset.actionLabel || '';
            notesEl.value = '';
            // Asked for only when there is money to return and the provider cannot return it.
            if (methodWrap) { methodWrap.hidden = this.dataset.manualRefund !== '1'; }
        });
    });

    if (confirmBtn) {
        confirmBtn.addEventListener('click', function () {
            if (!pendingUrl) return;
            form.action = pendingUrl;
            notesInput.value = notesEl.value;
            if (methodInput) {
                methodInput.value = (methodWrap && !methodWrap.hidden && methodEl) ? methodEl.value : '';
            }
            var bsModal = bootstrap.Modal.getInstance(modal);
            if (bsModal) bsModal.hide();
            form.submit();
        });
    }

    /* ── Fulfill helpers ───────────────────────────────────────────── */
    function markRowFulfilled(rowEl) {
        if (!rowEl) return;
        rowEl.classList.remove('bg-light', 'text-muted');
        rowEl.classList.add('bg-success-subtle');
        // Replace the button area with a static badge
        var btns = rowEl.querySelectorAll('.fulfill-item-btn, .action-btn');
        btns.forEach(function (b) { b.remove(); });
        var badgeArea = rowEl.querySelector('.d-flex.align-items-center.gap-1');
        if (badgeArea) {
            var picked = document.createElement('span');
            picked.className = 'badge text-bg-success';
            picked.innerHTML = '<i class="bi bi-check-circle me-1"></i><?= h(__('Picked Up')) ?>';
            badgeArea.prepend(picked);
            // Remove 'Active' badge if present
            badgeArea.querySelectorAll('.text-bg-secondary').forEach(function (b) { b.remove(); });
        }
    }

    /* ── Per-item fulfill buttons ──────────────────────────────────── */
    document.querySelectorAll('.fulfill-item-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var url    = this.dataset.url;
            var csrf   = this.dataset.csrf;
            var target = this.dataset.target;
            var self   = this;
            self.disabled = true;

            fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-Token': csrf, 'Content-Type': 'application/x-www-form-urlencoded' },
                body:    '_csrfToken=' + encodeURIComponent(csrf),
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.ok) {
                    var row = document.getElementById(target);
                    markRowFulfilled(row);
                    updateCardProgress(self.closest('.card'));
                } else {
                    alert(data.error || 'Error');
                    self.disabled = false;
                }
            })
            .catch(function () { self.disabled = false; });
        });
    });

    /* ── Mark-all fulfilled buttons ────────────────────────────────── */
    document.querySelectorAll('.fulfill-all-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var url  = this.dataset.url;
            var csrf = this.dataset.csrf;
            var card = this.closest('.card');
            var self = this;
            self.disabled = true;

            fetch(url, {
                method: 'POST',
                headers: { 'X-CSRF-Token': csrf, 'Content-Type': 'application/x-www-form-urlencoded' },
                body:    '_csrfToken=' + encodeURIComponent(csrf),
            })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.ok) {
                    // Mark every unfulfilled active row green
                    card.querySelectorAll('.fulfill-item-btn').forEach(function (b) {
                        var row = document.getElementById(b.dataset.target);
                        markRowFulfilled(row);
                    });
                    self.remove(); // hide Mark-All button once done
                    updateCardProgress(card);
                } else {
                    alert(data.error || 'Error');
                    self.disabled = false;
                }
            })
            .catch(function () { self.disabled = false; });
        });
    });

    /* ── Update the card's "N / M items picked up" counter ────────── */
    function updateCardProgress(card) {
        if (!card) return;
        // Only count active (non-cancelled) items: those without bg-light class
        var activeItems = card.querySelectorAll('.list-group-item[id]:not(.bg-light)');
        var allItems    = activeItems.length;
        var fulfilled   = card.querySelectorAll('.list-group-item[id].bg-success-subtle').length;
        var label       = card.querySelector('.card-header .text-success, .card-header .text-muted');
        if (!label) return;

        if (allItems > 0 && fulfilled === allItems) {
            label.className = label.className.replace('text-muted', 'text-success fw-semibold');
            label.innerHTML = '<i class="bi bi-check-circle-fill me-1"></i><?= h(__('All items picked up')) ?>';
            card.classList.add('border-success');
        } else {
            label.textContent = fulfilled + ' / ' + allItems + ' ' + <?= json_encode(__('items picked up')) ?>;
        }
    }
}());
</script>
