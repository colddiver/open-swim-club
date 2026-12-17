<?php
$this->assign('title', __('Relay Sizes'));
$fields = [
    'team_size' => ['label' => __('Team Size'), 'hd' => true, 'link' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Relay Size'), '/admin/swim/relay-sizes/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('SwimRelaySizes', $fields, $swimRelaySizes, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
