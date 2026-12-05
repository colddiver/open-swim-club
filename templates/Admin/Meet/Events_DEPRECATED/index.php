<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetEvent[]|\Cake\Collection\CollectionInterface $meetEvents
 */
$this->assign('title', __('Meet Events'));
$fields = [
    'stroke.name'  => ['label' => __('Stroke'), 'hd' => true, 'link' => true, 'sortable' => false],
    'distance'     => ['label' => __('Distance')],
    'course.name'  => ['label' => __('Course'), 'hd' => true, 'sortable' => false],
    'gender.name'  => ['label' => __('Gender'), 'hd' => true, 'sortable' => false],
    'is_official'  => ['label' => __('Official'), 'bool' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Meet Event'), '/admin/swim/events/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('SwimEvents', $fields, $meetEvents, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
