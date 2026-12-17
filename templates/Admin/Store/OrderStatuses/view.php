<?php
$this->assign('title', __('Order Status'));
?>
<div class="mb-3 d-flex gap-2">
    <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/store/order-statuses/edit/' . $storeOrderStatus->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/order-statuses', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/store/order-statuses/delete/' . $storeOrderStatus->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this record?')]) ?>
</div>
<div class="card">
    <div class="card-body">
        <dl class="row">
            <dt class="col-sm-3"><?= __('Name') ?></dt>
            <dd class="col-sm-9"><?= h($storeOrderStatus->name) ?></dd>

            <dt class="col-sm-3"><?= __('Individual Orders') ?></dt>
            <dd class="col-sm-9">
                <?php if ($storeOrderStatus->applies_to_individual_orders): ?>
                <i class="bi bi-check-circle-fill text-success"></i> <?= __('Yes') ?>
                <?php else: ?>
                <i class="bi bi-x-circle text-muted"></i> <?= __('No') ?>
                <?php endif; ?>
            </dd>

            <dt class="col-sm-3"><?= __('Group Orders') ?></dt>
            <dd class="col-sm-9">
                <?php if ($storeOrderStatus->applies_to_group_orders): ?>
                <i class="bi bi-check-circle-fill text-success"></i> <?= __('Yes') ?>
                <?php else: ?>
                <i class="bi bi-x-circle text-muted"></i> <?= __('No') ?>
                <?php endif; ?>
            </dd>

            <dt class="col-sm-3"><?= __('Display Order') ?></dt>
            <dd class="col-sm-9"><?= h($storeOrderStatus->display_order) ?></dd>
        </dl>
    </div>
</div>
