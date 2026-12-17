<?php
/**
 * Group-order wizard — step 1: pick items, using the same product card as the
 * season/meet registration wizards.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreGroupOrder $groupOrder
 * @var array $products   [['product'=>StoreProduct, 'variants'=>[StoreProductVariant]], ...]
 * @var array $selection  [variantId => qty]
 * @var string $id
 */

use App\Lib\LocalDate;

$this->assign('title', __('Group Order'));
$csrfToken = $this->request->getAttribute('csrfToken') ?? '';
?>
<div class="container py-4" style="max-width:820px">
    <h1 class="h3 mb-1"><i class="bi bi-people me-2"></i><?= __('Group Order') ?></h1>
    <p class="text-muted">
        <i class="bi bi-clock me-1"></i><?= __('Order by {0}', h(LocalDate::moment($groupOrder->deadline, \IntlDateFormatter::FULL))) ?>
    </p>
    <div class="alert alert-info py-2 small">
        <i class="bi bi-bag-check me-1"></i>
        <?= __('You can order even if an item shows no stock — orders are collected and fulfilled together by the club.') ?>
    </div>

    <form method="post" action="/store/group-order/<?= h($id) ?>" id="gorder-form">
        <input type="hidden" name="_csrfToken" value="<?= h($csrfToken) ?>">

        <?php foreach ($products as $p):
            $variantIds = array_map(fn($v) => $v->id, $p['variants']);
            $saved      = array_intersect_key($selection, array_flip($variantIds));
        ?>
        <?= $this->element('meet_registration/product_card', [
            'product'        => $p['product'],
            'productPhotos'  => $p['product']->store_product_photos ?? [],
            'variants'       => $p['variants'],
            'savedSelection' => $saved,
            'isGroupOrder'   => true,
            'fieldPrefix'    => 'store_group',
        ]) ?>
        <?php endforeach; ?>

        <?= $this->element('store_subtotal') ?>

        <div class="d-flex gap-2 justify-content-between">
            <?= $this->Html->link('<i class="bi bi-arrow-left me-1"></i>' . __('Back to store'), '/store', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
            <button type="submit" class="btn btn-primary"><?= __('Proceed to payment') ?> <i class="bi bi-arrow-right ms-1"></i></button>
        </div>
    </form>
</div>
