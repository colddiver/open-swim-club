<?php
/**
 * Re-authentication before a destructive tool (audit finding F12), or a change to two-factor.
 *
 * @var \App\View\AppView $this
 * @var bool $needsCode Whether an authenticator code is also required.
 */
$this->assign('title', __('Confirm it is you'));
?>
<div class="row justify-content-center">
    <div class="col-md-5 col-lg-4">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white text-center py-3">
                <h4 class="mb-0"><span class="bi bi-shield-lock me-2" aria-hidden="true"></span><?= __('Confirm it is you') ?></h4>
            </div>
            <div class="card-body">
                <?= $this->Flash->render() ?>
                <?= $this->Flash->render('auth') ?>
                <p class="text-muted small"><?= __('Please enter your password again, so that we know it is you.') ?></p>
                <?= $this->Form->create() ?>
                <div class="mb-3">
                    <label class="form-label" for="password"><?= __('Password') ?></label>
                    <?= $this->Form->password('password', [
                        'class' => 'form-control', 'id' => 'password', 'required' => true, 'autofocus' => true,
                        'autocomplete' => 'current-password',
                    ]) ?>
                </div>
                <?php if ($needsCode): ?>
                <div class="mb-3">
                    <label class="form-label" for="code"><?= __('Authenticator code') ?></label>
                    <?= $this->Form->text('code', [
                        'class' => 'form-control', 'id' => 'code', 'required' => true,
                        'autocomplete' => 'one-time-code', 'inputmode' => 'numeric',
                    ]) ?>
                </div>
                <?php endif; ?>
                <?= $this->Form->button(__('Continue'), ['class' => 'btn btn-primary w-100']) ?>
                <?= $this->Form->end() ?>
                <p class="small mt-3 mb-0">
                    <?= __d('cake_d_c/users', 'Forgot your current password?') ?>
                    <?= $this->Html->link(__d('cake_d_c/users', 'Request a reset link'), '/users/request-reset-password') ?>
                </p>
            </div>
        </div>
    </div>
</div>
