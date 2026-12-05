<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSessionRoleRequirement $meetSessionRoleRequirement
 */
$this->assign('title', __('Session Role Requirement') . ' #' . $meetSessionRoleRequirement->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/session-role-requirements', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/session-role-requirements/edit/' . $meetSessionRoleRequirement->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/session-role-requirements/delete/' . $meetSessionRoleRequirement->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this requirement?')]) ?>
    </div>
</div>
<div class="col-md-5">
    <div class="card">
        <div class="card-header fw-semibold"><?= __('Session Role Requirement') ?></div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-5"><?= __('Session') ?></dt>
                <dd class="col-sm-7"><?= hd($meetSessionRoleRequirement->meet_session->name ?? '#' . $meetSessionRoleRequirement->meet_session_id) ?></dd>
                <dt class="col-sm-5"><?= __('Role') ?></dt>
                <dd class="col-sm-7"><?= hd($meetSessionRoleRequirement->meet_role->name ?? '#' . $meetSessionRoleRequirement->meet_role_id) ?></dd>
                <dt class="col-sm-5"><?= __('Required Count') ?></dt>
                <dd class="col-sm-7"><?= h($meetSessionRoleRequirement->required_count) ?></dd>
            </dl>
        </div>
    </div>
</div>
