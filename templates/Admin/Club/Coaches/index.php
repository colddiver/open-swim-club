<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCoach[]|\Cake\Collection\CollectionInterface $coaches
 */
$this->assign('title', __('ClubCoaches'));
$fields = [
    'user.full_name' => ['label' => __('Coach'), 'hd' => true, 'link' => true, 'sortable' => false],
    'season.name'       => ['label' => __('Season'), 'hd' => true, 'sortable' => false],
    'fee'               => ['label' => __('Fee'), 'format' => 'currency'],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Coach'), '/admin/club/coaches/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubCoaches', $fields, $coaches, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
