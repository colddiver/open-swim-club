<?php
/**
 * Who is waiting on a variant, and whether they have paid.
 *
 * Reserved stock is only useful if the club can see whose it is -- the point of
 * the list is walking up to the box and knowing which shirt goes to whom.
 *
 * @var \App\View\AppView $this
 * @var array $claims  Claims for one variant, as StoreStockService returns them.
 */
?>
<?php foreach ($claims as $claim): ?>
    <div class="d-flex align-items-center flex-wrap gap-2 small py-1">
        <span class="fw-semibold"><?= h($claim['who']) ?></span>
        <span class="badge text-bg-secondary">×<?= (int)$claim['quantity'] ?></span>
        <?= $this->element('admin/payment_status_tag', [
            'paid'  => $claim['paid'],
            'label' => (string)$claim['payment_label'],
        ]) ?>
        <span class="text-muted"><?= h($claim['context']) ?></span>
        <?= $this->Html->link(
            '<i class="bi bi-box-arrow-up-right"></i>',
            $claim['url'],
            ['escapeTitle' => false, 'class' => 'text-muted', 'title' => __('Open the order')]
        ) ?>
    </div>
<?php endforeach; ?>
