<?php
/**
 * Public storefront catalog.
 *
 * @var \App\View\AppView $this
 * @var \Cake\Collection\CollectionInterface $products
 * @var \Cake\Collection\CollectionInterface $groupOrders
 * @var int $cartCount
 */

use App\Lib\LocalDate;

$this->assign('title', __('Store'));
?>
<div class="container py-4">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0"><i class="bi bi-bag me-2"></i><?= __('Store') ?></h1>
        <?= $this->Html->link(
            '<i class="bi bi-cart3 me-1"></i>' . __('Cart') . ($cartCount ? ' <span class="badge text-bg-primary">' . (int)$cartCount . '</span>' : ''),
            '/store/cart',
            ['class' => 'btn btn-outline-primary', 'escapeTitle' => false]
        ) ?>
    </div>

    <?php if (!$groupOrders->isEmpty()): ?>
    <div class="mb-4">
        <h2 class="h5 text-muted"><?= __('Group orders open now') ?></h2>
        <div class="row g-3">
            <?php foreach ($groupOrders as $go): ?>
            <div class="col-md-6">
                <div class="card border-warning">
                    <div class="card-body d-flex align-items-center">
                        <div>
                            <div class="fw-semibold"><?= __('Group Order') ?></div>
                            <div class="small text-muted">
                                <i class="bi bi-clock me-1"></i><?= __('Order by {0}', h(LocalDate::moment($go->deadline))) ?>
                            </div>
                        </div>
                        <?= $this->Html->link(__('Order now'), '/store/group-order/' . $go->id, ['class' => 'btn btn-warning btn-sm ms-auto']) ?>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($products->isEmpty()): ?>
        <div class="alert alert-info"><?= __('No products are available to you right now. Check back soon!') ?></div>
    <?php else: ?>
    <div class="row g-4">
        <?php foreach ($products as $product):
            $variants = collection($product->store_product_variants ?? [])->filter(fn($v) => (int)$v->quantity > 0)->toList();
            if (empty($variants)) { continue; }
            $photo = $product->store_product_photos[0]->file_path ?? null;
            $photoAlt = ($product->store_product_photos[0]->alt_text ?? null) ?: $product->name;
        ?>
        <div class="col-sm-6 col-lg-4">
            <div class="card h-100">
                <?php if ($photo): ?>
                <img src="<?= h($photo) ?>" class="card-img-top" alt="<?= h($photoAlt) ?>" style="height:200px;object-fit:contain;background:#f8f9fa">
                <?php endif; ?>
                <div class="card-body d-flex flex-column">
                    <h3 class="h6 card-title"><?= hd($product->name) ?></h3>
                    <?php if (!empty($product->description)):
                        $desc = trim(strip_tags($product->description)); ?>
                    <div class="small text-muted mb-2"><?= h(mb_strlen($desc) > 120 ? mb_substr($desc, 0, 117) . '…' : $desc) ?></div>
                    <?php endif; ?>

                    <?= $this->Form->create(null, ['url' => '/store/add-to-cart', 'class' => 'mt-auto']) ?>
                    <div class="input-group input-group-sm mb-2">
                        <select name="variant_id" class="form-select" aria-label="<?= h(__('Choose an option')) ?>">
                            <?php foreach ($variants as $v): ?>
                            <option value="<?= (int)$v->id ?>">
                                <?= h($v->variant_name ?: __('Standard')) ?> — <?= $this->Number->currency((float)($v->effective_price ?? $product->base_price)) ?>
                            </option>
                            <?php endforeach; ?>
                        </select>
                        <input type="number" name="quantity" value="1" min="1" class="form-control" style="max-width:5rem" aria-label="<?= h(__('Quantity')) ?>">
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm w-100">
                        <i class="bi bi-cart-plus me-1"></i><?= __('Add to cart') ?>
                    </button>
                    <?= $this->Form->end() ?>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
