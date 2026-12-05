<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetEventCombo[]|\Cake\Collection\CollectionInterface $meetEventCombos
 */
$this->assign('title', __('Meet Event Combos'));
$fields = [
    'meet.name' => ['label' => __('Meet'), 'hd' => true, 'sortable' => false],
    'name'      => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'fee'       => ['label' => __('Fee')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Meet Event Combo'), '/admin/meet/event-combos/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetEventCombos', $fields, $meetEventCombos, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
