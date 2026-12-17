<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubRevenueType[]|\Cake\Collection\CollectionInterface $revenueTypes
 */
$this->assign('title', __('Revenue Types'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true, 'search' => 'name'],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Revenue Type'), '/admin/club/revenue-types/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('Revenue Types', $fields, $revenueTypes, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
