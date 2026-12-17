<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season[]|\Cake\Collection\CollectionInterface $seasons
 */
$this->assign('title', __('Seasons'));
$fields = [
    'name'             => ['label' => __('Name'), 'hd' => true, 'link' => true],
    'start_date'       => ['label' => __('Start')],
    'end_date'         => ['label' => __('End')],
    // Derived in the query, so there is no column to sort on.
    'practice_count'   => ['label' => __('Practices'), 'sortable' => false],
    'membership_count' => ['label' => __('Members'), 'sortable' => false],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Season (Wizard)'), '/admin/season/seasons/start', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-plus"></i> ' . __('New Season'), '/admin/season/seasons/add', ['class' => 'btn btn-outline-secondary ms-2', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('Seasons', $fields, $seasons, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
            'actions'     => ['manage', 'view', 'edit', 'delete'],
            'actionUrls'  => ['edit' => '/admin/season/seasons/edit-wizard/{id}/1'],
        ]) ?>
    </div>
</div>
