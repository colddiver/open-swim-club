<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSwimmerEventCombo[]|\Cake\Collection\CollectionInterface $meetSwimmerEventCombos
 */
$this->assign('title', __('Swimmer Event Combo Selections'));
$fields = [
    'meet_swimmer.first_name'   => ['label' => __('Swimmer'), 'hd' => true, 'sortable' => false, 'link' => true],
    'meet_event_combo.name'     => ['label' => __('Event Combo'), 'hd' => true, 'sortable' => false],
    'status'                    => ['label' => __('Status')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Selection'), '/admin/meet/registration-event-combos/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetRegistrationEventCombos', $fields, $meetSwimmerEventCombos, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
