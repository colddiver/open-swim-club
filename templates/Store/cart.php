<?php
/**
 * @var \App\View\AppView $this
 * @var array $lines
 * @var float $subtotal
 */
$this->assign('title', __('Your Cart'));
?>
<div class="container py-4" style="max-width:760px">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h1 class="h3 mb-0"><i class="bi bi-cart3 me-2"></i><?= __('Your Cart') ?></h1>
        <?= $this->Html->link('<i class="bi bi-arrow-left me-1"></i>' . __('Continue shopping'), '/store', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    </div>

    <?php if (empty($lines)): ?>
        <div class="alert alert-info"><?= __('Your cart is empty.') ?></div>
    <?php else: ?>
    <?= $this->Form->create(null, ['url' => '/store/update-cart']) ?>
    <table class="table align-middle">
        <thead><tr><th><?= __('Item') ?></th><th class="text-end"><?= __('Price') ?></th><th style="width:7rem"><?= __('Qty') ?></th><th class="text-end"><?= __('Total') ?></th><th></th></tr></thead>
        <tbody>
            <?php foreach ($lines as $l): ?>
            <tr>
                <td>
                    <div class="d-flex align-items-center gap-2">
                        <?php if (!empty($l['photo'])): ?>
                        <img src="<?= h($l['photo']) ?>" alt="<?= h($l['name']) ?>" width="48"
                             style="width:48px;height:48px;object-fit:contain;border-radius:4px;background:#f8f9fa;flex-shrink:0">
                        <?php endif; ?>
                        <span><?= hd($l['name']) ?><?= $l['size'] !== '' ? ' <span class="text-muted">(' . hd($l['size']) . ')</span>' : '' ?></span>
                    </div>
                </td>
                <td class="text-end"><?= $this->Number->currency($l['unit_price']) ?></td>
                <td><input type="number" name="qty[<?= (int)$l['variant_id'] ?>]" value="<?= (int)$l['qty'] ?>" min="1" class="form-control form-control-sm"></td>
                <td class="text-end"><?= $this->Number->currency($l['line_total']) ?></td>
                <td class="text-end">
                    <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/store/remove-from-cart', ['data' => ['variant_id' => $l['variant_id']], 'class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'title' => __('Remove')]) ?>
                </td>
            </tr>
            <?php endforeach; ?>
        </tbody>
        <tfoot>
            <tr class="border-top"><th colspan="3" class="text-end"><?= __('Subtotal') ?></th><th class="text-end"><?= $this->Number->currency($subtotal) ?></th><th></th></tr>
        </tfoot>
    </table>
    <div class="d-flex gap-2 justify-content-end">
        <button type="submit" class="btn btn-outline-secondary"><i class="bi bi-arrow-clockwise me-1"></i><?= __('Update cart') ?></button>
        <?= $this->Html->link('<i class="bi bi-lock-fill me-1"></i>' . __('Checkout'), '/store/checkout', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
    </div>
    <?= $this->Form->end() ?>
    <?php endif; ?>
</div>
