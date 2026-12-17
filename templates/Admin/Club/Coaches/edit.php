<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCoach $coach
 * @var \App\Model\Entity\User $photoUser
 * @var array $users
 * @var array $seasons
 * @var array $coachRoles
 * @var array $configuredLocales
 */
$this->assign('title', __('Edit Coach') . ' #' . $coach->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/coaches/view/' . $coach->id), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($coach, ['url' => $this->request->getRequestTarget(), 'type' => 'file']) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Coach Details') ?></div>
            <div class="card-body">
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'selId' => $coach->user_id ?? '', 'label' => __('Coach'), 'required' => true]) ?>
                <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
                <?= $this->Form->control('club_coach_role_id', ['options' => $coachRoles, 'empty' => __('-- Select Role --'), 'label' => __('Role')]) ?>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('fee', ['type' => 'number', 'label' => __('Fee ($)'), 'min' => 0, 'step' => '0.01']) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('fee_type', ['type' => 'select', 'options' => ['hourly' => __('Hourly'), 'per_practice' => __('Per Practice')], 'label' => __('Fee Type')]) ?>
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <?= $this->Form->control('is_swimmer_registration_paid', ['type' => 'checkbox', 'label' => __('Swimmer Reg. Paid')]) ?>
                    </div>
                    <div class="col-6">
                        <?= $this->Form->control('is_coach_registration_paid', ['type' => 'checkbox', 'label' => __('Coach Reg. Paid')]) ?>
                    </div>
                    <div class="col-6">
                        <?= $this->Form->control('is_place_pass_provided', ['type' => 'checkbox', 'label' => __('Place Pass Provided')]) ?>
                    </div>
                    <div class="col-6">
                        <?= $this->Form->control('is_club_membership_waived', ['type' => 'checkbox', 'label' => __('Membership Waived')]) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Coach Photo') ?></div>
            <div class="card-body">
                <p class="text-muted small mb-3"><?= __('Saved to the selected coach’s user profile.') ?></p>
                <?= $this->element('photo_upload', ['entity' => $photoUser]) ?>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Biography') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $coach,
                    'field'    => 'biography',
                    'label'    => __('Biography'),
                    'type'     => 'rich',
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/club/coaches/view/' . $coach->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
