<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubAward[]|\Cake\Collection\CollectionInterface $awards
 */
$this->assign('title', __('ClubAwards'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Award'), '/admin/club/awards/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubAwards', $fields, $awards, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
