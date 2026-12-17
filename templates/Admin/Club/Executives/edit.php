<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExecutive $clubExecutive
 * @var array $clubRoles
 * @var array $users
 * @var array $seasons
 * @var bool $mayMove Whether they may say who it is, and of which season: superusers only.
 */
$this->assign('title', __('Edit Club Executive'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/executives/view/' . $clubExecutive->id), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($clubExecutive, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Executive Details') ?></div>
            <div class="card-body">
                <?php if ($mayMove): ?>
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'selId' => $clubExecutive->user_id ?? '', 'label' => __('Member (User)'), 'required' => true]) ?>
                <?php else: ?>
                <p><?= h($users[$clubExecutive->user_id] ?? '—') ?></p>
                <?php endif; ?>
                <?= $this->Form->control('club_executive_role_id', ['options' => $clubRoles, 'empty' => __('-- Select Role --'), 'label' => __('Role'), 'required' => true]) ?>
                <?php if ($mayMove): ?>
                <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/club/executives/view/' . $clubExecutive->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
<?= $this->Form->end() ?>
