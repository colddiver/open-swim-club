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
$this->assign('title', __('Group Order'));
$csrfToken = $this->request->getAttribute('csrfToken') ?? '';
?>
<div class="container py-4" style="max-width:820px">
    <h1 class="h3 mb-1"><i class="bi bi-people me-2"></i><?= __('Group Order') ?></h1>
    <p class="text-muted">
        <i class="bi bi-clock me-1"></i><?= __('Order by {0}', h($groupOrder->deadline->i18nFormat(\IntlDateFormatter::FULL))) ?>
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

        <div class="alert alert-secondary py-2 small mb-3">
            <?= __('Subtotal:') ?> <strong id="store-subtotal"><?= $this->Number->currency(0) ?></strong>
        </div>

        <div class="d-flex gap-2 justify-content-between">
            <?= $this->Html->link('<i class="bi bi-arrow-left me-1"></i>' . __('Back to store'), '/store', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
            <button type="submit" class="btn btn-primary"><?= __('Proceed to payment') ?> <i class="bi bi-arrow-right ms-1"></i></button>
        </div>
    </form>
</div>

<script>
(function () {
    document.querySelectorAll('.variant-cb').forEach(function (cb) {
        cb.addEventListener('change', function () {
            var wrapper = document.getElementById(this.dataset.qtyId);
            if (!wrapper) return;
            var inp = wrapper.querySelector('.variant-qty');
            if (this.checked) {
                wrapper.classList.remove('d-none');
                if (inp && (parseInt(inp.value, 10) || 0) < 1) { inp.value = 1; }
            } else {
                wrapper.classList.add('d-none');
                if (inp) { inp.value = 0; }
            }
            updateSubtotal();
        });
    });
    document.querySelectorAll('.variant-qty').forEach(function (inp) {
        inp.addEventListener('input', updateSubtotal);
    });
    function computeSubtotal() {
        var total = 0;
        document.querySelectorAll('.variant-cb:checked').forEach(function (cb) {
            var wrapper = document.getElementById(cb.dataset.qtyId);
            if (!wrapper) return;
            var inp   = wrapper.querySelector('.variant-qty');
            var qty   = inp ? (parseInt(inp.value, 10) || 1) : 1;
            var price = parseFloat(cb.dataset.price) || 0;
            total += price * qty;
        });
        return total;
    }
    function formatCurrency(amount) {
        return amount.toLocaleString('en-CA', { style: 'currency', currency: 'CAD', minimumFractionDigits: 2 });
    }
    function updateSubtotal() {
        var el = document.getElementById('store-subtotal');
        if (el) { el.textContent = formatCurrency(computeSubtotal()); }
    }
    updateSubtotal();
}());
</script>
