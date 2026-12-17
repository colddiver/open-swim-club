<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SwimCourse[]|\Cake\Collection\CollectionInterface $courses
 */
$this->assign('title', __('SwimCourses'));
$fields = [
    'name'     => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'acronym'  => ['label' => __('Acronym'), 'hd' => true, 'format' => 'badge', 'badgeMap' => []],
    'distance' => ['label' => __('Distance')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Course'), '/admin/swim/courses/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('SwimCourses', $fields, $courses, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
