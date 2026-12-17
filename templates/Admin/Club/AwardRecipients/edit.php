<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubAwardRecipient $awardRecipient
 * @var array $seasons
 * @var array $users
 * @var array $awards
 */
$this->assign('title', __('Edit Award Recipient'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/award-recipients/view/' . $awardRecipient->id), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($awardRecipient, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Recipient Details') ?></div>
            <div class="card-body">
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'selId' => $awardRecipient->user_id ?? '', 'label' => __('Recipient (User)'), 'required' => true]) ?>
                <?= $this->Form->control('club_award_id', ['options' => $awards, 'empty' => __('-- Select Award --'), 'label' => __('Award'), 'required' => true]) ?>
                <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Message') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $awardRecipient,
                    'field'    => 'message',
                    'label'    => __('Message'),
                    'type'     => 'rich',
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/club/award-recipients/view/' . $awardRecipient->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
