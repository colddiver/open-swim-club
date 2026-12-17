<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCommitteeMember $committeeMember
 * @var array $seasons
 * @var array $committees
 * @var array $users
 */
$this->assign('title', __('Edit Committee Member'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/committee-members/view/' . $committeeMember->id), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($committeeMember, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Member Details') ?></div>
            <div class="card-body">
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'selId' => $committeeMember->user_id ?? '', 'label' => __('Member (User)'), 'required' => true]) ?>
                <?= $this->Form->control('club_committee_id', ['options' => $committees, 'empty' => __('-- Select Committee --'), 'label' => __('Committee'), 'required' => true]) ?>
                <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
                <?= $this->Form->control('is_chair', ['type' => 'checkbox', 'label' => __('Committee Chair')]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/club/committee-members/view/' . $committeeMember->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
<?= $this->Form->end() ?>
