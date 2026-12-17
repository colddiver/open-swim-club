<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExecutiveRole[]|\Cake\Collection\CollectionInterface $clubRoles
 */
$this->assign('title', __('Club Roles'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Club Role'), '/admin/club/executive-roles/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubRoles', $fields, $clubRoles, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
