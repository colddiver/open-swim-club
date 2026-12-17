<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreOrder $order
 * @var array $seasons
 * @var array $users
 * @var array $statuses
 */
$this->assign('title', __('New Order'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/orders', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($order) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Order Details') ?></div>
            <div class="card-body">
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'selId' => $order->user_id ?? '', 'label' => __('Buyer'), 'required' => true]) ?>
                <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
                <?= $this->Form->control('store_order_status_id', ['options' => $statuses, 'empty' => __('-- Select --'), 'label' => __('Status')]) ?>
                <?= $this->Form->control('total', ['type' => 'number', 'label' => __('Total ($)'), 'min' => 0, 'step' => '0.01']) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Order') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/store/orders', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
<?= $this->Form->end() ?>
