<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCommitteeObjective[]|\Cake\Collection\CollectionInterface $committeeObjectives
 */
$this->assign('title', __('Committee Objectives'));
$fields = [
    'title'          => ['label' => __('Title'), 'hd' => true, 'link' => true],
    'club_committee.name' => ['label' => __('Committee'), 'hd' => true, 'sortable' => false],
    'season.name'    => ['label' => __('Season'), 'hd' => true, 'sortable' => false],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Objective'), '/admin/club/committee-objectives/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubCommitteeObjectives', $fields, $committeeObjectives, [
            'paginate'    => true,
            'search'      => 'title',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
