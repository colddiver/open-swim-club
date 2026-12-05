<?php
/**
 * Copyright 2010 - 2025, Cake Development Corporation (https://www.cakedc.com)
 *
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright 2010 - 2025, Cake Development Corporation (https://www.cakedc.com)
 * @license MIT License (http://www.opensource.org/licenses/mit-license.php)
 */

/**
 * @var \App\View\AppView $this
 * @var string|null $duplicateReference  Set when the entered email maps to several accounts.
 * @var int|null $duplicateCount
 */
?>
<div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white text-center py-3">
                <h4 class="mb-0">
                    <span class="bi bi-envelope-check me-2" aria-hidden="true"></span>
                    <?= __d('cake_d_c/users', 'Magic Login Link') ?>
                </h4>
            </div>
            <div class="card-body">
                <?= $this->Flash->render('auth') ?>
                <?php if (!empty($duplicateReference)): ?>
                    <?php // Several accounts share this email — ask which one, or offer to send links for all. ?>
                    <p class="text-muted small mb-3">
                        <?= __('More than one account uses this email address. Enter the username of the account you want to sign in to, or we can send a login link for every account on file.') ?>
                    </p>
                    <?= $this->Form->create(null, ['url' => ['action' => 'requestLoginLink']]) ?>
                        <?= $this->Form->hidden('email', ['value' => $duplicateReference]) ?>
                        <div class="mb-3">
                            <label class="form-label" for="username"><?= __d('cake_d_c/users', 'Username') ?></label>
                            <?= $this->Form->text('username', ['class' => 'form-control', 'id' => 'username', 'autofocus' => true]) ?>
                        </div>
                        <?= $this->Form->button(__('Continue'), ['type' => 'submit', 'class' => 'btn btn-primary w-100']) ?>
                    <?= $this->Form->end() ?>

                    <div class="d-flex align-items-center my-3 text-muted small">
                        <hr class="flex-grow-1"><span class="px-2"><?= __('or') ?></span><hr class="flex-grow-1">
                    </div>

                    <?= $this->Form->create(null, ['url' => ['action' => 'requestLoginLink']]) ?>
                        <?= $this->Form->hidden('email', ['value' => $duplicateReference]) ?>
                        <?= $this->Form->hidden('send_all', ['value' => 1]) ?>
                        <?= $this->Form->button(
                            __('Send a login link to all {0} accounts', (int)($duplicateCount ?? 0)),
                            ['type' => 'submit', 'class' => 'btn btn-outline-primary w-100']
                        ) ?>
                    <?= $this->Form->end() ?>
                <?php else: ?>
                    <p class="text-muted small mb-3">
                        <?= __d('cake_d_c/users', 'Enter your email and we\'ll send you a one-click login link.') ?>
                    </p>
                    <?= $this->Form->create(null) ?>

                    <div class="mb-3">
                        <label class="form-label" for="email"><?= __d('cake_d_c/users', 'Email') ?></label>
                        <?= $this->Form->email('email', [
                            'class' => 'form-control',
                            'id' => 'email',
                        ]) ?>
                    </div>

                    <?php if (\Cake\Core\Configure::read('Users.reCaptcha.login')): ?>
                        <div class="mb-3">
                            <?= $this->User->addReCaptcha() ?>
                        </div>
                    <?php endif; ?>

                    <?= $this->Form->button(__d('cake_d_c/users', 'Submit'), [
                        'type' => 'submit',
                        'class' => 'btn btn-primary w-100',
                    ]) ?>

                    <?= $this->Form->end() ?>
                <?php endif; ?>
            </div>
            <div class="card-footer text-center small">
                <?= $this->Html->link(__d('cake_d_c/users', 'Back to login'), ['action' => 'login']) ?>
            </div>
        </div>
    </div>
</div>
