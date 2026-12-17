<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetRole[]|\Cake\Collection\CollectionInterface $meetRoles
 */
$this->assign('title', __('Meet Roles'));
$fields = [
    'name'             => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'is_core_official' => ['label' => __('Official'), 'bool' => true],
    'number_required'  => ['label' => __('# Required'), 'format' => 'integer'],
    'per_session'      => ['label' => __('Per Session'), 'bool' => true],
    'per_pool_lane'    => ['label' => __('Per Lane'), 'bool' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Meet Role'), '/admin/meet/roles/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetRoles', $fields, $meetRoles, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
