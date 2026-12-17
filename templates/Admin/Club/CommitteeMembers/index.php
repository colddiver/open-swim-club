<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCommitteeMember[]|\Cake\Collection\CollectionInterface $committeeMembers
 */
$this->assign('title', __('Committee Members'));
$fields = [
    'user.full_name'  => ['label' => __('Member'), 'hd' => true, 'link' => true, 'sortable' => false],
    'club_committee.name'     => ['label' => __('Committee'), 'hd' => true, 'sortable' => false],
    'season.name'        => ['label' => __('Season'), 'hd' => true, 'sortable' => false],
    'is_chair'           => ['label' => __('Chair'), 'bool' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Member'), '/admin/club/committee-members/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubCommitteeMembers', $fields, $committeeMembers, [
            'paginate'    => true,
            'adminPrefix' => true,
            'actions'     => ['edit', 'delete'],
        ]) ?>
    </div>
</div>
