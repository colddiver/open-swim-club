<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubRevenue[]|\Cake\Collection\CollectionInterface $clubRevenues
 */
$this->assign('title', __('Season Revenues'));
$fields = [
    'season.name'       => ['label' => __('Season'), 'hd' => true, 'link' => true, 'sortable' => false],
    'club_revenue_type.name' => ['label' => __('Type'), 'hd' => true, 'sortable' => false],
    'amount'            => ['label' => __('Amount'), 'format' => 'currency'],
    'date'              => ['label' => __('Date')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Revenue'), '/admin/season/revenues/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('ClubRevenues', $fields, $clubRevenues, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
