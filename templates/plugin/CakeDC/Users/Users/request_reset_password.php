<?php
/**
 * Copyright 2010 - 2020, Cake Development Corporation (https://www.cakedc.com)
 *
 * Licensed under The MIT License
 * Redistributions of files must retain the above copyright notice.
 *
 * @copyright Copyright 2010 - 2020, Cake Development Corporation (https://www.cakedc.com)
 * @license MIT License (http://www.opensource.org/licenses/mit-license.php)
 */

/**
 * @var \CakeDC\Users\Model\Entity\User $user
 */
?>
<div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white text-center py-3">
                <h4 class="mb-0">
                    <span class="bi bi-envelope-arrow-up me-2" aria-hidden="true"></span>
                    <?= __d('cake_d_c/users', 'Reset Password') ?>
                </h4>
            </div>
            <div class="card-body">
                <?= $this->Flash->render('auth') ?>
                <p class="text-muted small mb-3">
                    <?= __d('cake_d_c/users', 'Enter your username or email address and we\'ll send you a link to reset your password.') ?>
                </p>
                <?= $this->Form->create($user) ?>

                <div class="mb-3">
                    <label class="form-label" for="reference"><?= __d('cake_d_c/users', 'Username or Email') ?></label>
                    <?= $this->Form->text('reference', [
                        'class' => 'form-control',
                        'id' => 'reference',
                    ]) ?>
                </div>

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
