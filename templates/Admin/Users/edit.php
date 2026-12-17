<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var array $genders
 */
$this->assign('title', __('{0}: {1}', __('Edit User'), hd($user->full_name ?? $user->username)));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/users/view/' . $user->id), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($user, ['url' => $this->request->getRequestTarget(), 'type' => 'file']) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Account') ?></div>
            <div class="card-body">
                <?= $this->Form->control('username', ['required' => true, 'maxlength' => 100]) ?>
                <?= $this->Form->control('email', ['type' => 'email', 'required' => true]) ?>
                <div class="mb-3">
                    <label class="form-label" for="password"><?= __('New Password') ?> <small class="text-muted"><?= __('(leave blank to keep current)') ?></small></label>
                    <input type="password" name="password" id="password" class="form-control<?= $user->getError('password') ? ' is-invalid' : '' ?>" autocomplete="new-password">
                    <?php if ($user->getError('password')): ?>
                        <div class="invalid-feedback"><?= h(implode(' ', $user->getError('password'))) ?></div>
                    <?php endif; ?>
                    <div class="form-text"><?= \App\Service\PasswordPolicy::hint() ?></div>
                </div>

                <?php // Self-registration leaves this off until the member confirms
                      // their address; a registrar can let them through here when
                      // the validation email never arrives. ?>
                <div class="form-check form-switch mt-3">
                    <?= $this->Form->checkbox('active', [
                        'class' => 'form-check-input',
                        'role'  => 'switch',
                        'id'    => 'user-active',
                        'checked' => (bool)$user->active,
                    ]) ?>
                    <label class="form-check-label" for="user-active"><?= __('Can sign in') ?></label>
                    <div class="form-text">
                        <?= $user->active
                            ? __('This account is active.')
                            : __('Not activated — the member cannot sign in. They activate it themselves by clicking the link in their registration email; switch this on if that never reached them.') ?>
                    </div>
                </div>

                <?php // Only a superuser sees this, and never on their own account:
                      // with one superuser on most sites, switching yourself off
                      // would close the only door that can reopen it. ?>
                <?php if (!empty($canGrantSuperuser)): ?>
                <div class="form-check form-switch mt-3">
                    <?= $this->Form->checkbox('is_superuser', [
                        'class' => 'form-check-input',
                        'role'  => 'switch',
                        'id'    => 'user-superuser',
                        'checked' => (bool)$user->is_superuser,
                    ]) ?>
                    <label class="form-check-label" for="user-superuser"><?= __('Superuser') ?></label>
                    <div class="form-text">
                        <?= __('Full access to everything, including the actions reserved from other administrators: deleting members, merging accounts, and removing practices, events or meets that have already happened. Grant it sparingly.') ?>
                    </div>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Profile') ?></div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('first_name', ['label' => __('First Name')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('last_name', ['label' => __('Last Name')]) ?>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('swim_gender_id', ['options' => $genders, 'empty' => __('-- Select --'), 'label' => __('Gender')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('date_of_birth', ['type' => 'date', 'label' => __('Date of Birth'), 'max' => date('Y-m-d')]) ?>
                    </div>
                </div>
                <?= $this->Form->control('phone', ['label' => __('Phone')]) ?>
                <div class="mb-3 position-relative">
                    <?= $this->element('HereGeocoding.autocomplete', [
                        'fieldName'     => 'location_id',
                        'label'         => __('Address'),
                        'type'          => 'address',
                        'locationId'    => $user->location_id,
                        'locationTitle' => $user->location ? hd($user->location->title) : null,
                        'showUnit'      => true,
                        'unitValue'     => $user->address_unit,
                    ]) ?>
                </div>
                <?= $this->element('photo_upload', ['entity' => $user]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/users/view/' . $user->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
