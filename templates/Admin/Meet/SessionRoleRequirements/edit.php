<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSessionRoleRequirement $meetSessionRoleRequirement
 * @var array $meetSessions
 * @var array $meetRoles
 */
$this->assign('title', __('Edit Session Role Requirement') . ' #' . $meetSessionRoleRequirement->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/session-role-requirements/view/' . $meetSessionRoleRequirement->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($meetSessionRoleRequirement, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Requirement Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('meet_session_id', ['options' => $meetSessions, 'empty' => __('-- Select Session --'), 'label' => __('Session'), 'required' => true]) ?>
                <?= $this->Form->control('meet_role_id', ['options' => $meetRoles, 'empty' => __('-- Select Role --'), 'label' => __('Role'), 'required' => true]) ?>
                <?= $this->Form->control('required_count', ['type' => 'number', 'label' => __('Required Count'), 'min' => 1, 'required' => true]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/meet/session-role-requirements/view/' . $meetSessionRoleRequirement->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
