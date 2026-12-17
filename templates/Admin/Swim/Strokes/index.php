<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SwimStroke[]|\Cake\Collection\CollectionInterface $strokes
 */
$this->assign('title', __('Strokes'));
$fields = [
    'name'    => ['label' => __('Name'), 'hd' => true, 'link' => true, 'search' => 'name'],
    'acronym' => ['label' => __('Acronym'), 'hd' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Stroke'), '/admin/swim/strokes/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('SwimStrokes', $fields, $strokes, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
