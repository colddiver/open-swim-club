<?php
/**
 * Where the link in the confirmation email lands. The address is confirmed by the button, not by
 * the visit: see UsersController::validateEmail().
 *
 * @var \App\View\AppView $this
 * @var string|null $token
 * @var string $state ready, expired or unknown
 */
?>
<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white text-center py-3">
                <h4 class="mb-0">
                    <span class="bi bi-envelope-check me-2" aria-hidden="true"></span>
                    <?= __('Confirm your email address') ?>
                </h4>
            </div>
            <div class="card-body">
                <?= $this->Flash->render() ?>
                <?php if ($state === 'ready'): ?>
                    <p><?= __('One more click: press the button to confirm this address and finish creating your account.') ?></p>
                    <?= $this->Form->create(null, ['url' => ['action' => 'validateEmail', $token]]) ?>
                    <?= $this->Form->button(__('Confirm my address'), [
                        'type' => 'submit',
                        'class' => 'btn btn-primary w-100',
                    ]) ?>
                    <?= $this->Form->end() ?>
                    <p class="small text-muted mt-3 mb-0">
                        <?= __('If you did not sign up, close this page: nothing happens unless the button is pressed.') ?>
                    </p>
                <?php elseif ($state === 'expired'): ?>
                    <p><?= __('This link has expired. Ask for a new one and use it soon after it arrives.') ?></p>
                    <?= $this->Html->link(
                        __('Send me a new link'),
                        ['action' => 'resendTokenValidation'],
                        ['class' => 'btn btn-primary w-100'],
                    ) ?>
                <?php else: ?>
                    <p><?= __('This link has already been used, or it is not a link we sent. If your address is confirmed, you can sign in.') ?></p>
                    <?= $this->Html->link(__('Sign in'), ['action' => 'login'], ['class' => 'btn btn-primary w-100']) ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
