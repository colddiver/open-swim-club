<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubEventType[]|\Cake\Collection\CollectionInterface $eventTypes
 */
$this->assign('title', __('Event Types'));
$fields = [
    'icon' => ['label' => __('Icon'), 'format' => 'icon'],
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'is_retired' => ['label' => __('Status'), 'sortable' => false, 'escape' => false,
        'format' => fn($t) => $t->is_retired
            ? '<span class="badge text-bg-secondary">' . __('Retired') . '</span>'
            : '<span class="badge text-bg-success">' . __('In use') . '</span>'],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Event Type'), '/admin/club/event-types/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubEventTypes', $fields, $eventTypes, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
