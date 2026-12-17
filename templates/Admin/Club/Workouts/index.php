<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubWorkout[]|\Cake\Collection\CollectionInterface $workouts
 */
$this->assign('title', __('ClubWorkouts'));
$fields = [
    'club_workout_type.name' => ['label' => __('Type'), 'hd' => true, 'sortable' => false],
    'description'       => ['label' => __('Description'), 'link' => true],
    'distance'          => ['label' => __('Distance (m)')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Workout'), '/admin/club/workouts/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('ClubWorkouts', $fields, $workouts, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
