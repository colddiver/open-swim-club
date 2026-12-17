<?php
$this->assign('title', __('Swim Events'));
$fields = [
    'swim_event_definition.swim_event_type.name' => ['label' => __('Type'),     'hd' => true, 'sortable' => false],
    'swim_event_definition.distance'             => ['label' => __('Distance (m)'), 'format' => 'integer'],
    'swim_event_definition.swim_stroke.name'     => ['label' => __('Stroke'),   'hd' => true, 'link' => true, 'sortable' => false],
    'swim_event_definition.is_relay'             => ['label' => __('Relay'),    'bool' => true, 'sortable' => false],
    'swim_gender.name'                           => ['label' => __('Gender'),   'hd' => true, 'sortable' => false],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Swim Event'), '/admin/swim/events/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('SwimEvents', $fields, $swimEvents, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
