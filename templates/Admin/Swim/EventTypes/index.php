<?php
$this->assign('title', __('Event Types'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Event Type'), '/admin/swim/event-types/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('SwimEventTypes', $fields, $swimEventTypes, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
