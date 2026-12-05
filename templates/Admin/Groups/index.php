<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Group[]|\Cake\Collection\CollectionInterface $groups
 */
$this->assign('title', __('Groups'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
];
?>
<div class="alert alert-info d-flex gap-2 align-items-start">
    <i class="bi bi-info-circle fs-5 mt-1" aria-hidden="true"></i>
    <div>
        <strong><?= __('Groups do not currently control anything.') ?></strong><br>
        <span class="small">
            <?= __('Nothing in the site reads a member\'s group when deciding what they may see or do. Access comes from being a superuser, from the account\'s role, or from being an executive or coach for the current season. Groups are kept for a future use, so a member can be filed under one without it having any effect today.') ?>
            <?= $this->Html->link(__('See how access actually works'), '/admin/permissions') ?>.
        </span>
    </div>
</div>

<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Group'), ['action' => 'add'], ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('Groups', $fields, $groups, ['paginate' => true]) ?>
</div></div>
