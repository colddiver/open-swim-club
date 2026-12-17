<?php

use Cake\Core\Configure;

?>
<div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white text-center py-3">
                <h4 class="mb-0">
                    <span class="bi bi-person-lock me-2" aria-hidden="true"></span>
                    <?= __d('cake_d_c/users', 'Sign In') ?>
                </h4>
            </div>
            <div class="card-body">
                <?php
                // A sign-out the site did itself, explained rather than dropped on the visitor as a
                // bare form (audit finding F11). Only the reasons the app sets are honoured.
                $reason = (string)$this->request->getQuery('reason');
                $reasonMessage = [
                    'idle'    => __('You were signed out after {0} minutes of inactivity.', (int)(\Cake\Core\Configure::read('Session.timeout') ?: 60)),
                    'expired' => __('You were signed out because your session had been open too long. Please sign in again.'),
                    'password_changed' => __('You were signed out because the password of your account was changed. Please sign in again.'),
                    'closed' => __('You were signed out because this account can no longer be used. If you think this is a mistake, contact the club.'),
                ][$reason] ?? null;
                ?>
                <?php if ($reasonMessage !== null): ?>
                    <div class="alert alert-info" role="status"><?= h($reasonMessage) ?></div>
                <?php endif; ?>
                <?= $this->Flash->render('auth') ?>
                <?= $this->Form->create() ?>

                <div class="mb-3">
                    <label class="form-label" for="username"><?= __d('cake_d_c/users', 'Username') ?></label>
                    <div class="input-group">
                        <span class="input-group-text"><span class="bi bi-person" aria-hidden="true"></span></span>
                        <?= $this->Form->text('username', [
                            'class' => 'form-control',
                            'required' => true,
                            'autofocus' => 'autofocus',
                            'id' => 'username',
                            'placeholder' => __d('cake_d_c/users', 'Username'),
                        ]) ?>
                    </div>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="password"><?= __d('cake_d_c/users', 'Password') ?></label>
                    <div class="input-group">
                        <span class="input-group-text"><span class="bi bi-key" aria-hidden="true"></span></span>
                        <?= $this->Form->password('password', [
                            'class' => 'form-control',
                            'required' => true,
                            'id' => 'password',
                            'placeholder' => __d('cake_d_c/users', 'Password'),
                        ]) ?>
                    </div>
                </div>

                <?php if (Configure::read('Users.RememberMe.active')): ?>
                    <div class="mb-3 form-check">
                        <?= $this->Form->checkbox(Configure::read('Users.Key.Data.rememberMe'), [
                            'class' => 'form-check-input',
                            'id' => 'remember-me',
                            'checked' => Configure::read('Users.RememberMe.checked'),
                        ]) ?>
                        <label class="form-check-label" for="remember-me">
                            <?= __d('cake_d_c/users', 'Remember me') ?>
                        </label>
                    </div>
                <?php endif; ?>

                <?php if (Configure::read('Users.reCaptcha.login')): ?>
                    <div class="mb-3">
                        <?= $this->User->addReCaptcha() ?>
                    </div>
                <?php endif; ?>

                <?= $this->Form->button(__d('cake_d_c/users', 'Login'), [
                    'type' => 'submit',
                    'class' => 'btn btn-primary w-100',
                ]) ?>

                <?php $socialLinks = $this->User->socialLoginList(); ?>
                <?php if (!empty($socialLinks)): ?>
                    <hr>
                    <div class="d-grid gap-2">
                        <?= implode('', $socialLinks) ?>
                    </div>
                <?php endif; ?>

                <?= $this->Form->end() ?>
            </div>
            <div class="card-footer text-center small">
                <?php
                $registrationActive = Configure::read('Users.Registration.active');
                $links = [];
                if ($registrationActive) {
                    $links[] = $this->Html->link(__d('cake_d_c/users', 'Register'), ['action' => 'register']);
                }
                if (Configure::read('Users.Email.required')) {
                    $links[] = $this->Html->link(__d('cake_d_c/users', 'Forgot password?'), ['action' => 'requestResetPassword']);
                    if (Configure::read('OneTimeLogin.enabled')) {
                        $links[] = $this->Html->link(
                            __d('cake_d_c/users', 'Send me a login link'),
                            \CakeDC\Users\Utility\UsersUrl::actionUrl('requestLoginLink'),
                            ['allowed' => true, 'escapeTitle' => false]
                        );
                    }
                }
                echo implode(' &nbsp;|&nbsp; ', $links);
                ?>
            </div>
        </div>
    </div>
</div>
