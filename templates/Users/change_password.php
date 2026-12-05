<?php
/**
 * Changing a password.
 *
 * Built with Form->control() rather than Form->password(), and that is the whole point of the
 * screen: control() renders the field's own validation error beneath it, password() renders only
 * the input. A password refused for being too short, or for appearing in a known breach, produced
 * a flash saying "Password could not be changed" and nothing else -- the reason was on the entity
 * the whole time and no part of the page was showing it.
 *
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $user
 * @var bool $validatePassword  Whether the current password is required (a change, not a reset).
 */

use App\Service\PasswordPolicy;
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
                    <?= $this->Form->control('current_password', [
                        'type' => 'password',
                        'label' => __d('cake_d_c/users', 'Current password'),
                        'required' => true,
                        'autocomplete' => 'current-password',
                        'templateVars' => ['help' => ''],
                    ]) ?>
                    <div class="form-text mb-3">
                        <?= __d('cake_d_c/users', 'Forgot your current password?') ?>
                        <?= $this->Html->link(
                            __d('cake_d_c/users', 'Request a reset link'),
                            '/users/request-reset-password'
                        ) ?>
                    </div>
                <?php endif; ?>

                <?php // Said before it is asked for, not only after it is refused. The breach check
                      // in particular is a rule nobody can guess at. ?>
                <?= $this->Form->control('password', [
                    'type' => 'password',
                    'label' => __d('cake_d_c/users', 'New password'),
                    'required' => true,
                    'minlength' => PasswordPolicy::MIN_LENGTH,
                    'autocomplete' => 'new-password',
                    'help' => PasswordPolicy::hint(),
                ]) ?>
                <?php if (Configure::read('Users.passwordMeter.enabled')): ?>
                    <?= $this->User->addPasswordMeter() ?>
                <?php endif; ?>

                <?= $this->Form->control('password_confirm', [
                    'type' => 'password',
                    'label' => __d('cake_d_c/users', 'Confirm password'),
                    'required' => true,
                    'minlength' => PasswordPolicy::MIN_LENGTH,
                    'autocomplete' => 'new-password',
                ]) ?>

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
