<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCoachRole[]|\Cake\Collection\CollectionInterface $coachRoles
 */
$this->assign('title', __('Coach Roles'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Coach Role'), '/admin/club/coach-roles/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubCoachRoles', $fields, $coachRoles, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
