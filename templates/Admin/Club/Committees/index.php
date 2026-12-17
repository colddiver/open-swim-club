<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCommittee[]|\Cake\Collection\CollectionInterface $committees
 */
$this->assign('title', __('ClubCommittees'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Committee'), '/admin/club/committees/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubCommittees', $fields, $committees, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
