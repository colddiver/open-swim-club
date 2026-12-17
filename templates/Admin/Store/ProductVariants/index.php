<?php
/**
 * @var \App\View\AppView $this
 * @var iterable $storeProductVariants
 */
$this->assign('title', __('Product Variants'));
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Product Variant'), '/admin/store/product-variants/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <table class="table table-sm table-hover align-middle mb-0">
        <thead class="table-light">
            <tr>
                <th><?= __('Product') ?></th>
                <th><?= __('Size') ?></th>
                <th><?= __('Colour') ?></th>
                <th><?= __('Price') ?></th>
                <th class="text-center"><?= __('Stock') ?></th>
                <th></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($storeProductVariants as $v):
            $product      = $v->store_product;
            $discontinued = !empty($product->is_discontinued);
        ?>
        <tr class="<?= $discontinued ? 'table-danger' : '' ?>">
            <td>
                <?php if ($product): ?>
                <?= $this->Html->link(hd($product->name ?? ''), '/admin/store/products/view/' . $product->id, ['escapeTitle' => false]) ?>
                <?php if ($discontinued): ?>
                <span class="badge text-bg-danger ms-1"><?= __('Discontinued') ?></span>
                <?php endif; ?>
                <?php else: ?>
                <span class="text-muted">—</span>
                <?php endif; ?>
            </td>
            <td><?= h($v->size ?? '—') ?></td>
            <td><?= h($v->color ?? '—') ?></td>
            <td><?= $v->price ? $this->Number->currency($v->price) : '<span class="text-muted small">' . __('base') . '</span>' ?></td>
            <td class="text-center"><?= h($v->quantity ?? 0) ?></td>
            <td class="text-end">
                <?= $this->Html->link('<i class="bi bi-eye"></i>', '/admin/store/product-variants/view/' . $v->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View')]) ?>
                <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/store/product-variants/edit/' . $v->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/store/product-variants/delete/' . $v->id, ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this variant?')]) ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?= $this->element('paging') ?>
</div></div>
