<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetVolunteer[]|\Cake\Collection\CollectionInterface $meetVolunteers
 */
$this->assign('title', __('Meet Volunteer Registrations'));
$fields = [
    'first_name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'meet.name'  => ['label' => __('Meet'), 'hd' => true, 'sortable' => false],
    'email'      => ['label' => __('Email'), 'hd' => true],
    'status'     => ['label' => __('Status'), 'format' => 'badge', 'badgeMap' => [
        'confirmed' => 'success',
        'pending'   => 'warning',
        'cancelled' => 'danger',
    ]],
    'created'    => ['label' => __('Registered')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Volunteer'), '/admin/meet/volunteers/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetVolunteers', $fields, $meetVolunteers, [
            'paginate'    => true,
            'search'      => 'first_name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
