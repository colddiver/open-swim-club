<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSessionRoleRequirement[]|\Cake\Collection\CollectionInterface $meetSessionRoleRequirements
 */
$this->assign('title', __('Session Role Requirements'));
$fields = [
    'meet_session.name' => ['label' => __('Session'), 'hd' => true, 'sortable' => false, 'link' => true],
    'meet_role.name'    => ['label' => __('Role'), 'hd' => true, 'sortable' => false],
    'required_count'    => ['label' => __('Required Count')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Requirement'), '/admin/meet/session-role-requirements/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetSessionRoleRequirements', $fields, $meetSessionRoleRequirements, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
