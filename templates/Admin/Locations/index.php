<?php
/**
 * @var \App\View\AppView $this
 * @var iterable $locations
 */
$this->assign('title', __('Locations'));
$fields = [
    'title'        => ['label' => __('Title'), 'hd' => true, 'link' => true],
    'city'         => ['label' => __('City'), 'hd' => true],
    'state'        => ['label' => __('State / Province'), 'hd' => true],
    'country_name' => ['label' => __('Country'), 'hd' => true],
    'country_code' => ['label' => __('Code')],
    'result_type'  => ['label' => __('Type')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-building"></i> ' . __('Places'),
        '/admin/places',
        ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]
    ) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('Locations', $fields, $locations, [
            'paginate'    => true,
            'search'      => 'title',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
