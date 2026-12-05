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
            </div>
            <div class="card-footer text-center small">
                <?= $this->Html->link(__d('cake_d_c/users', 'Back to login'), ['action' => 'login']) ?>
            </div>
        </div>
    </div>
</div>
