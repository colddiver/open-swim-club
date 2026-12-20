<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonMembership[]|\Cake\Collection\CollectionInterface $memberships
 */
$this->assign('title', __('SeasonMemberships'));
$fields = [
    'user.full_name'              => ['label' => __('Member'), 'hd' => true, 'sortable' => false, 'link' => true],
    'season.name'                    => ['label' => __('Season'), 'hd' => true, 'sortable' => false],
    'season_membership_package.labelled_name' => ['label' => __('Package'), 'hd' => true, 'sortable' => false],
    'total_cost'                     => ['label' => __('Cost'), 'format' => 'currency'],
    'is_cancelled'                   => ['label' => __('Status'), 'format' => 'badge', 'badgeMap' => [
        '1' => 'danger',
        '0' => 'success',
    ]],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Membership'), '/admin/season/memberships/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('SeasonMemberships', $fields, $memberships, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
