<?php
/**
 * The two-factor challenge, and — the first time — enrolment.
 *
 * Mandatory for administrators and superusers, which means this screen is where somebody who has
 * never heard of an authenticator app meets one, mid-sign-in, with no way round it. It said nothing
 * at all until now: a QR code and a box marked "Verification Code". The guidance lives in shared
 * elements so this template and the plugin-path copy of it cannot drift apart.
 *
 * @var \App\View\AppView $this
 * @var string|null $secretDataUri Present only while the shared secret is unverified, i.e. enrolment.
 * @var string|null $secret
 */
$enrolling = !empty($secretDataUri);
$secret = $secret ?? null;
$this->assign('title', $enrolling
    ? __('Set up two-factor authentication')
    : __('Two-factor authentication'));
?>
<div class="container">
    <div class="row">
        <div class="col-12 col-sm-10 offset-sm-1 col-md-8 offset-md-2 col-lg-6 offset-lg-3">
            <div class="card shadow-sm">
                <div class="card-header bg-primary text-white">
                    <h4 class="mb-0">
                        <span class="bi bi-shield-lock me-2" aria-hidden="true"></span>
                        <?= $enrolling
                            ? __('Set up two-factor authentication')
                            : __('Two-factor authentication') ?>
                    </h4>
                </div>
                <div class="card-body">
                    <?= $this->Flash->render('auth') ?>
                    <?= $this->Flash->render() ?>

                    <?php // Only a mandatory account ever reaches the enrolment branch here: a member who
                          // has not opted in is never challenged (App\Auth\TwoFactorRequirement), and one
                          // who has enrols through their profile instead. ?>
                    <?= $this->element('two_factor_instructions', [
                        'enrolling' => $enrolling,
                        'secret' => $secret,
                        'mandatory' => true,
                    ]) ?>

                    <?php if ($enrolling): ?>
                        <p class="text-center mb-2">
                            <img src="<?= $secretDataUri ?>" alt="<?= h(__('QR code for setting up your authenticator app')) ?>"
                                 class="img-fluid" style="max-width:200px">
                        </p>
                        <?= $this->element('two_factor_after_qr', ['secret' => $secret]) ?>
                    <?php endif; ?>

                    <?= $this->Form->create() ?>
                    <div class="mb-3">
                        <label class="form-label" for="code"><?= __('Six-digit code') ?></label>
                        <?= $this->Form->text('code', [
                            'class' => 'form-control',
                            'id' => 'code',
                            'required' => true,
                            'autocomplete' => 'one-time-code',
                            'inputmode' => 'numeric',
                            'autofocus' => true,
                        ]) ?>
                    </div>

                    <?= $this->Form->button(
                        '<span class="bi bi-box-arrow-in-right me-1" aria-hidden="true"></span>'
                            . ($enrolling ? __('Finish setting up') : __('Sign in')),
                        ['class' => 'btn btn-primary w-100', 'escapeTitle' => false],
                    ) ?>

                    <?= $this->Form->end() ?>

                    <p class="text-muted small mt-3 mb-0">
                        <?= __('Lost the phone with the app on it? An administrator can clear your setup so you can start again.') ?>
                    </p>
                </div>
            </div>
        </div>
    </div>
</div>
