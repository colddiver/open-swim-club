<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSession[]|\Cake\Collection\CollectionInterface $meetSessions
 */
$this->assign('title', __('Meet Sessions'));
$fields = [
    'meet.name'  => ['label' => __('Meet'), 'hd' => true, 'sortable' => false],
    'name'       => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'date'       => ['label' => __('Date')],
    'start_time' => ['label' => __('Start Time')],
    'end_time'   => ['label' => __('End Time')],
    'place.name' => ['label' => __('Place'), 'hd' => true, 'sortable' => false],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Meet Session'), '/admin/meet/sessions/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetSessions', $fields, $meetSessions, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
