<?php
$this->assign('title', __('Event Definitions'));
$fields = [
    'swim_event_type.name' => ['label' => __('Type'), 'hd' => true, 'sortable' => false],
    'distance'             => ['label' => __('Distance (m)'), 'format' => 'integer'],
    'swim_stroke.name'     => ['label' => __('Stroke'), 'hd' => true, 'link' => true, 'sortable' => false],
    'is_relay'             => ['label' => __('Relay'), 'bool' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Event Definition'), '/admin/swim/event-definitions/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('SwimEventDefinitions', $fields, $swimEventDefinitions, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
