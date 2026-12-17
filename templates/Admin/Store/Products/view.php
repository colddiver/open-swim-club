<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreProduct $product
 * @var array $variantOrderCounts  variant_id → order item count
 * @var iterable $orderItems       flat list of StoreOrderItem entities with _variant, store_order, user
 * @var array $claimsByVariant     variant_id → who is waiting on it (StoreStockService)
 */

use App\Lib\LocalDate;

$this->assign('title', hd($product->name ?? ''));
?>
<?php if (!empty($product->is_discontinued)): ?>
<div class="alert alert-danger d-flex align-items-center gap-2 mb-3" role="alert">
    <i class="bi bi-exclamation-triangle-fill flex-shrink-0 fs-5"></i>
    <div>
        <strong><?= __('This product is discontinued.') ?></strong>
        <?= __('It is hidden from the store and retained for historical records only.') ?>
        <?= $this->Html->link(__('Edit product'), '/admin/store/products/edit/' . $product->id, ['class' => 'alert-link ms-1']) ?>
    </div>
</div>
<?php endif; ?>
<div class="mb-3 d-flex justify-content-between align-items-center">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/products', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-sliders"></i> ' . __('Adjust Quantities'), '/admin/store/inventory-movements/adjust/' . $product->id, ['class' => 'btn btn-outline-primary btn-sm', 'escapeTitle' => false]) ?>
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/store/products/edit/' . $product->id, ['class' => 'btn btn-warning btn-sm', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/store/products/delete/' . $product->id, ['class' => 'btn btn-danger btn-sm', 'escapeTitle' => false, 'confirm' => __('Delete this product and all its variants?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Product Details') ?></div>
            <div class="card-body">
                <?php if (!empty($product->store_product_photos)): ?>
                <?php $photos = $product->store_product_photos; $multiPhoto = count($photos) > 1; ?>
                <div class="mb-3">
                    <?php if ($multiPhoto): ?>
                    <div id="productPhotoCarousel" class="carousel slide mb-1" data-bs-ride="false">
                        <div class="carousel-inner rounded">
                            <?php foreach ($photos as $i => $ph): ?>
                            <div class="carousel-item<?= $i === 0 ? ' active' : '' ?>">
                                <img src="<?= h($ph->file_path) ?>"
                                     class="d-block w-100"
                                     alt="<?= hd($product->name ?? '') ?>"
                                     style="max-height:280px; object-fit:contain; background:#f8f9fa;">
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <button class="carousel-control-prev" type="button" data-bs-target="#productPhotoCarousel" data-bs-slide="prev">
                            <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                            <span class="visually-hidden"><?= __('Previous') ?></span>
                        </button>
                        <button class="carousel-control-next" type="button" data-bs-target="#productPhotoCarousel" data-bs-slide="next">
                            <span class="carousel-control-next-icon" aria-hidden="true"></span>
                            <span class="visually-hidden"><?= __('Next') ?></span>
                        </button>
                        <div class="carousel-indicators" style="position:static; margin:0; margin-top:6px;">
                            <?php foreach ($photos as $i => $ph): ?>
                            <button type="button"
                                    data-bs-target="#productPhotoCarousel"
                                    data-bs-slide-to="<?= $i ?>"
                                    class="<?= $i === 0 ? 'active' : '' ?>"
                                    style="width:36px; height:36px; border-radius:4px; overflow:hidden; opacity:<?= $i === 0 ? '1' : '.5' ?>; background:none; border:2px solid transparent; padding:0;"
                                    aria-label="<?= __('Photo') . ' ' . ($i + 1) ?>">
                                <img src="<?= h($ph->file_path) ?>" alt="" style="width:36px; height:36px; object-fit:cover; display:block;">
                            </button>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php else: ?>
                    <img src="<?= h($photos[0]->file_path) ?>"
                         alt="<?= hd($product->name ?? '') ?>"
                         class="img-thumbnail d-block w-100"
                         style="max-height:280px; object-fit:contain;">
                    <?php endif; ?>
                </div>
                <?php endif; ?>
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($product->name ?? '') ?></dd>
                    <dt class="col-sm-5"><?= __('Base Price') ?></dt>
                    <dd class="col-sm-7"><?= (float)$product->base_price ? $this->Number->currency($product->base_price) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Active') ?></dt>
                    <dd class="col-sm-7"><?= $product->is_active ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Discontinued') ?></dt>
                    <dd class="col-sm-7"><?= !empty($product->is_discontinued) ? '<span class="badge text-bg-danger">' . __('Yes') . '</span>' : '<span class="badge text-bg-light text-dark border">' . __('No') . '</span>' ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->RichText->html($product->description) ?>
            </div>
        </div>
    </div>

    <!-- Variants -->
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold d-flex align-items-center">
                <?= __('Variants') ?>
                <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('Add Variant'), '/admin/store/product-variants/add?product_id=' . $product->id, ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escapeTitle' => false]) ?>
            </div>
            <div class="card-body p-0">
                <?php if (empty($product->store_product_variants)): ?>
                <p class="p-3 text-muted mb-0"><?= __('No variants yet.') ?></p>
                <?php else: ?>
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th style="width:60px"></th>
                            <th><?= __('Size') ?></th>
                            <th><?= __('Colour') ?></th>
                            <th><?= __('Price Override') ?></th>
                            <th class="text-end"><?= __('On hand') ?></th>
                            <th class="text-end"><?= __('Reserved') ?></th>
                            <th class="text-end"><?= __('Available') ?></th>
                            <th><?= __('Orders') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($product->store_product_variants as $variant): ?>
                        <?php
                            $displayPhoto = $variant->display_photo_url;
                            $orderCount   = (int)($variantOrderCounts[$variant->id] ?? 0);
                            // On hand is what the club holds; some of it is owed
                            // to buyers who have not collected yet, and only the
                            // rest can be sold to anybody else.
                            $claims       = $claimsByVariant[$variant->id] ?? [];
                            $onHand       = (int)($variant->quantity ?? 0);
                            $reserved     = (int)array_sum(array_column($claims, 'quantity'));
                            $available    = max(0, $onHand - $reserved);
                        ?>
                        <tr>
                            <td class="text-center">
                                <?php if ($displayPhoto): ?>
                                <img src="<?= h($displayPhoto) ?>" alt="" class="img-thumbnail" style="height:40px;width:40px;object-fit:cover">
                                <?php else: ?>
                                <span class="text-muted">—</span>
                                <?php endif; ?>
                            </td>
                            <td><?= h($variant->size ?? '—') ?></td>
                            <td><?= h($variant->color ?? '—') ?></td>
                            <td><?= $variant->price ? $this->Number->currency($variant->price) : '<span class="text-muted small">' . __('base') . '</span>' ?></td>
                            <td class="text-end"><?= $onHand ?></td>
                            <td class="text-end <?= $reserved > 0 ? 'fw-semibold' : 'text-muted' ?>"><?= $reserved ?></td>
                            <td class="text-end <?= $available <= 0 ? 'text-danger fw-semibold' : '' ?>"><?= $available ?></td>
                            <td><?= $orderCount ?></td>
                            <td class="text-end">
                                <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/store/product-variants/edit/' . $variant->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                                <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/store/product-variants/delete/' . $variant->id, ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this variant?')]) ?>
                            </td>
                        </tr>
                        <?php if ($claims): ?>
                        <tr class="table-light">
                            <td></td>
                            <td colspan="7">
                                <div class="text-muted text-uppercase fw-semibold small mb-1">
                                    <?= __('Waiting for it') ?>
                                </div>
                                <?= $this->element('admin/stock_claims', ['claims' => $claims]) ?>
                            </td>
                        </tr>
                        <?php endif; ?>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Order history across all variants -->
    <?php if (!empty($orderItems)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Order History') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Buyer') ?></th>
                            <th><?= __('Variant') ?></th>
                            <th><?= __('Qty') ?></th>
                            <th><?= __('Unit Price') ?></th>
                            <th><?= __('Date') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($orderItems as $item): ?>
                        <tr>
                            <td><?= h($item->store_order->user->full_name ?? '—') ?></td>
                            <td><?= h($item->_variant->label ?? '—') ?></td>
                            <td><?= h($item->quantity ?? 1) ?></td>
                            <td><?= $item->unit_price ? $this->Number->currency($item->unit_price) : '—' ?></td>
                            <td><?= h(LocalDate::day($item->store_order->created) ?: '—') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Inventory Movement History -->
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold d-flex align-items-center">
                <span><?= __('Inventory Movement History') ?></span>
                <?= $this->Html->link('<i class="bi bi-sliders"></i> ' . __('Adjust Quantities'), '/admin/store/inventory-movements/adjust/' . $product->id, ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escapeTitle' => false]) ?>
            </div>
            <?php if (empty($movements)): ?>
            <div class="card-body">
                <p class="text-muted small mb-0"><?= __('No inventory adjustments have been recorded yet.') ?></p>
            </div>
            <?php else: ?>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Date') ?></th>
                            <th><?= __('Variant') ?></th>
                            <th class="text-center"><?= __('Change') ?></th>
                            <th><?= __('Reason') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($movements as $mv): ?>
                    <?php
                        $variant  = $mv->store_product_variant ?? null;
                        $varLabel = trim(($variant->size ?? '') . ' ' . ($variant->color ?? '')) ?: __('Default');
                        $reason   = $mv->store_inventory_movement_reason->name ?? '—';
                        $delta    = (int)$mv->change_amount;
                    ?>
                    <tr>
                        <td class="text-nowrap"><?= h(LocalDate::moment($mv->created) ?: '—') ?></td>
                        <td><?= h($varLabel) ?></td>
                        <td class="text-center font-monospace">
                            <?php if ($delta > 0): ?>
                            <span class="badge text-bg-success">+<?= $delta ?></span>
                            <?php elseif ($delta < 0): ?>
                            <span class="badge text-bg-danger"><?= $delta ?></span>
                            <?php else: ?>
                            <span class="badge text-bg-secondary">0</span>
                            <?php endif; ?>
                        </td>
                        <td><?= h($reason) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php $this->Html->scriptBlock(<<<'JS'
(function () {
    var el = document.getElementById('productPhotoCarousel');
    if (!el) return;
    el.addEventListener('slide.bs.carousel', function (e) {
        el.querySelectorAll('.carousel-indicators button').forEach(function (btn, i) {
            btn.style.opacity = i === e.to ? '1' : '.5';
            btn.style.borderColor = i === e.to ? '#0d6efd' : 'transparent';
        });
    });
}());
JS, ['block' => true]); ?>
