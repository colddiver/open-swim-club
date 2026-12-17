<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubEventParticipant[]|\Cake\Collection\CollectionInterface $eventParticipants
 */
$this->assign('title', __('Meet Entries'));
$fields = [
    'user.full_name' => ['label' => __('Participant'), 'hd' => true, 'link' => true, 'sortable' => false],
    'club_event.name'   => ['label' => __('Event'), 'hd' => true, 'sortable' => false],
    'is_needing_transportation'   => ['label' => __('Needs Ride'), 'bool' => true],
    'is_providing_transportation' => ['label' => __('Providing Ride'), 'bool' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Entry'), '/admin/club/event-participants/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubEventParticipants', $fields, $eventParticipants, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
