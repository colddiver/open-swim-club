<?php

use Cake\Core\Configure;

?>
<div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white text-center py-3">
                <h4 class="mb-0">
                    <span class="bi bi-shield-lock me-2" aria-hidden="true"></span>
                    <?= $validatePassword
                        ? __d('cake_d_c/users', 'Change Password')
                        : __d('cake_d_c/users', 'Set New Password') ?>
                </h4>
            </div>
            <div class="card-body">
                <?= $this->Flash->render('auth') ?>
                <?= $this->Form->create($user) ?>

                <?php if ($validatePassword): ?>
                    <div class="mb-3">
                        <label class="form-label" for="current-password"><?= __d('cake_d_c/users', 'Current password') ?></label>
                        <?= $this->Form->password('current_password', [
                            'class' => 'form-control',
                            'id' => 'current-password',
                            'required' => true,
                        ]) ?>
                        <div class="form-text">
                            <?= __d('cake_d_c/users', 'Forgot your current password?') ?>
                            <?= $this->Html->link(
                                __d('cake_d_c/users', 'Request a reset link'),
                                '/users/request-reset-password'
                            ) ?>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label" for="new-password"><?= __d('cake_d_c/users', 'New password') ?></label>
                    <?= $this->Form->password('password', [
                        'class' => 'form-control',
                        'id' => 'new-password',
                        'required' => true,
                    ]) ?>
                    <?php if (Configure::read('Users.passwordMeter.enabled')): ?>
                        <?= $this->User->addPasswordMeter() ?>
                    <?php endif; ?>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="password-confirm"><?= __d('cake_d_c/users', 'Confirm password') ?></label>
                    <?= $this->Form->password('password_confirm', [
                        'class' => 'form-control',
                        'id' => 'password-confirm',
                        'required' => true,
                    ]) ?>
                </div>

                <?= $this->Form->button(__d('cake_d_c/users', 'Submit'), [
                    'id' => 'btn-submit',
                    'type' => 'submit',
                    'class' => 'btn btn-primary w-100',
                ]) ?>

                <?= $this->Form->end() ?>
            </div>
            <div class="card-footer text-center small">
                <?= $this->Html->link(
                    __d('cake_d_c/users', 'Back to profile'),
                    Configure::read('Users.Profile.route') ?: ['action' => 'profile']
                ) ?>
            </div>
        </div>
    </div>
</div>
