<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubWorkoutType[]|\Cake\Collection\CollectionInterface $workoutTypes
 */
$this->assign('title', __('Workout Types'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true, 'search' => 'name'],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Workout Type'), '/admin/club/workout-types/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('Workout Types', $fields, $workoutTypes, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
