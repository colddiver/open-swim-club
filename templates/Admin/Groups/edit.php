<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Group $group
 */
$this->assign('title', __('Edit Group'));
?>
<div class="alert alert-info d-flex gap-2 align-items-start">
    <i class="bi bi-info-circle fs-5 mt-1" aria-hidden="true"></i>
    <div>
        <strong><?= __('Groups do not currently control anything.') ?></strong><br>
        <span class="small">
            <?= __('Nothing in the site reads a member\'s group when deciding what they may see or do. Access comes from being a superuser, from the account\'s role, or from being an executive or coach for the current season. Groups are kept for a future use, so a member can be filed under one without it having any effect today.') ?>
        </span>
    </div>
</div>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/groups/view/' . $group->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($group) ?>
<div class="row g-3">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Group Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', ['entity' => $group, 'field' => 'name', 'label' => __('Name')]) ?>
                <?= $this->element('translation-row', ['entity' => $group, 'field' => 'description', 'label' => __('Description'), 'type' => 'textarea']) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/groups/view/' . $group->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
