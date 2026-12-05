<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSwimmerEvent[]|\Cake\Collection\CollectionInterface $meetSwimmerEvents
 */
$this->assign('title', __('Swimmer Event Entries'));
$fields = [
    'meet_swimmer.first_name'  => ['label' => __('Swimmer'), 'hd' => true, 'sortable' => false, 'link' => true],
    'meet_session_event_id'    => ['label' => __('Session Event')],
    'seed_time'                => ['label' => __('Seed Time')],
    'status'                   => ['label' => __('Status')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Entry'), '/admin/meet/registration-events/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetRegistrationEvents', $fields, $meetSwimmerEvents, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
