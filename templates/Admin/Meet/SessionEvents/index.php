<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSessionEvent[]|\Cake\Collection\CollectionInterface $meetSessionEvents
 */
$this->assign('title', __('Meet Session Events'));
$fields = [
    'meet_session.name'  => ['label' => __('Session'), 'hd' => true, 'sortable' => false],
    'event_number'       => ['label' => __('Event #')],
    'event_letter'       => ['label' => __('Letter')],
    'meet_event.stroke.name' => ['label' => __('Meet Event'), 'hd' => true, 'sortable' => false],
    'is_open'            => ['label' => __('Open'), 'bool' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Session Event'), '/admin/meet/session-events/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetSessionEvents', $fields, $meetSessionEvents, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
