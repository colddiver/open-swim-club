<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetEventComboItem[]|\Cake\Collection\CollectionInterface $meetEventComboItems
 */
$this->assign('title', __('Meet Event Combo Items'));
$fields = [
    'meet_event_combo.name'    => ['label' => __('Combo'), 'hd' => true, 'link' => true, 'sortable' => false],
    'meet_session_event.name'  => ['label' => __('Session Event'), 'hd' => true, 'sortable' => false],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Combo Item'), '/admin/meet/event-combo-items/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetEventComboItems', $fields, $meetEventComboItems, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
