<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetVolunteerAssignment[]|\Cake\Collection\CollectionInterface $meetVolunteerAssignments
 */
$this->assign('title', __('Volunteer Assignments'));
$fields = [
    'meet_volunteer.first_name' => ['label' => __('Volunteer'), 'hd' => true, 'sortable' => false, 'link' => true],
    'meet_session.name'         => ['label' => __('Session'), 'hd' => true, 'sortable' => false],
    'meet_role.name'            => ['label' => __('Role'), 'hd' => true, 'sortable' => false],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Assignment'), '/admin/meet/volunteer-assignments/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetVolunteerAssignments', $fields, $meetVolunteerAssignments, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
