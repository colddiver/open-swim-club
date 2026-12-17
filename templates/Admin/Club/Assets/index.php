<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubAsset[]|\Cake\Collection\CollectionInterface $clubAssets
 */
$this->assign('title', __('Club Assets'));
$fields = [
    'name'          => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'quantity'      => ['label' => __('Qty')],
    'purchase_date' => ['label' => __('Purchase Date')],
    'is_discarded'  => ['label' => __('Status'), 'bool' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Asset'), '/admin/club/assets/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubAssets', $fields, $clubAssets, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
