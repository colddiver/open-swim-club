<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Group $group
 */
$this->assign('title', __('Group') . ': ' . h($group->name ?? ''));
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
<div class="mb-3 d-flex justify-content-between align-items-center">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/groups', ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), ['action' => 'edit', $group->id], ['class' => 'btn btn-warning btn-sm', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), ['action' => 'delete', $group->id], ['confirm' => __('Are you sure you want to delete this group?'), 'class' => 'btn btn-danger btn-sm', 'escape' => false]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Group Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Name') ?></dt>
                    <dd class="col-sm-8"><?= h($group->name ?? '') ?></dd>
                    <dt class="col-sm-4"><?= __('Description') ?></dt>
                    <dd class="col-sm-8"><?= h($group->description ?? '') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-12">
        <?php
        $usersFields = [
            'full_name'    => ['label' => __('Name')],
            'email'        => ['label' => __('Email')],
            'username'     => ['label' => __('Username')],
            'phone'        => ['label' => __('Phone')],
            'date_of_birth' => ['label' => __('Date of Birth')],
        ];
        echo $this->List->relatedPanel('Users', $usersFields, $group->users, ['paginator' => false, 'id' => $group->id]);
        ?>
    </div>
</div>
