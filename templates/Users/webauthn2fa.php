<?php
/**
 * @var \App\View\AppView $this
 * @var bool $isRegister
 * @var string $username
 */
$this->Html->script('CakeDC/Users.webauthn.js', ['block' => true]);
$this->assign('title', __d('cake_d_c/users', 'Two-factor authentication'));
?>
<div class="container">
    <div class="row">
        <div class="col-10 offset-1 col-sm-8 offset-sm-2 col-md-6 offset-md-3">
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white text-center py-3">
                    <h4 class="mb-0">
                        <span class="bi bi-shield-check me-2" aria-hidden="true"></span>
                        <?= __d('cake_d_c/users', 'Two-Factor Authentication') ?>
                    </h4>
                </div>
                <div class="card-body">
                    <?= $this->Flash->render('auth') ?>
                    <?= $this->Flash->render() ?>

                    <div id="webauthn2faRegisterInfo" style="display:none;">
                        <h5 class="text-center"><?= __d('cake_d_c/users', 'Registering your yubico key') ?></h5>
                        <h6 class="text-center"><?= __d('cake_d_c/users', 'Please insert and tap your yubico key') ?></h6>
                        <p><?= __d('cake_d_c/users', 'In order to enable your YubiKey the first step is to perform a registration.') ?></p>
                        <p><?= __d('cake_d_c/users', 'When the YubiKey starts blinking, press the golden disc to activate it. Depending on the web browser you might need to confirm the use of extended information from the YubiKey.') ?></p>
                    </div>

                    <div id="webauthn2faAuthenticateInfo" style="display:none;">
                        <h5 class="text-center"><?= __d('cake_d_c/users', 'Verify your registered yubico key') ?></h5>
                        <h6 class="text-center"><?= __d('cake_d_c/users', 'Please insert and tap your yubico key') ?></h6>
                        <p><?= __d('cake_d_c/users', 'You can now finish the authentication process using the registered device.') ?></p>
                        <p><?= __d('cake_d_c/users', 'When the YubiKey starts blinking, press the golden disc to activate it. Depending on the web browser you might need to confirm the use of extended information from the YubiKey.') ?></p>
                    </div>

                    <p class="text-center mb-0">
                        <?= $this->Html->link(
                            '<span class="bi bi-arrow-clockwise me-1" aria-hidden="true"></span>' . __d('cake_d_c/users', 'Reload'),
                            ['action' => 'webauthn2fa'],
                            ['class' => 'btn btn-primary', 'escapeTitle' => false]
                        ) ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
<?php
$options = [
    'authenticateActionUrl' => $this->Url->build(['action' => 'webauthn2faAuthenticate']),
    'authenticateOptionsUrl' => $this->Url->build(['action' => 'webauthn2faAuthenticateOptions']),
    'registerActionUrl' => $this->Url->build(['action' => 'webauthn2faRegister']),
    'registerOptionsUrl' => $this->Url->build(['action' => 'webauthn2faRegisterOptions']),
    'isRegister' => $isRegister,
    'username' => h($username),
    'registerElemId' => 'webauthn2faRegisterInfo',
    'authenticateElemId' => 'webauthn2faAuthenticateInfo',
];
$this->Html->scriptStart(['block' => true]);
?>
setTimeout(function() {
  Webauthn2faHelper.run(<?= json_encode($options) ?>);
}, 1000);
<?php $this->Html->scriptEnd(); ?>
