<?php
/**
 * Member opt-in enrolment for two-factor authentication (audit finding F10).
 *
 * @var \App\View\AppView $this
 * @var string $secretDataUri  data: URI of the QR code
 * @var string $secret         the shared secret, for manual entry
 */
$this->assign('title', __('Set up two-factor authentication'));
?>
<div class="row justify-content-center">
    <div class="col-md-7 col-lg-6">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white">
                <h4 class="mb-0"><span class="bi bi-shield-lock me-2" aria-hidden="true"></span><?= __('Set up two-factor authentication') ?></h4>
            </div>
            <div class="card-body">
                <?= $this->Flash->render() ?>
                <?php
                // Same guidance as the mandatory enrolment screen, from the same elements: one
                // place to name the apps, so the two screens cannot drift.
                //
                // But not the same reason for being here. This screen is reached by choice, from
                // the profile, so the "your account is required to do this" note is suppressed --
                // it was shown to every member who opted in, telling them something untrue about
                // their own account. An administrator who lands here still gets it.
                $identity = $this->request->getAttribute('identity');
                $twoFaMandatory = (bool)$identity?->get('is_superuser')
                    || in_array($identity?->get('role'), ['admin', 'superuser'], true);
                ?>
                <?= $this->element('two_factor_instructions', [
                    'enrolling' => true,
                    'secret' => $secret,
                    'mandatory' => $twoFaMandatory,
                ]) ?>
                <?php if (!empty($secretDataUri)): ?>
                <p class="text-center mb-2"><img src="<?= $secretDataUri ?>" alt="<?= h(__('QR code for setting up your authenticator app')) ?>" class="img-fluid" style="max-width:200px"></p>
                <?= $this->element('two_factor_after_qr', ['secret' => $secret]) ?>
                <?php endif; ?>
                <?= $this->Form->create() ?>
                <div class="mb-3">
                    <label class="form-label" for="code"><?= __('Six-digit code') ?></label>
                    <?= $this->Form->text('code', [
                        'class' => 'form-control', 'id' => 'code', 'required' => true,
                        'autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'autofocus' => true,
                    ]) ?>
                </div>
                <?= $this->Form->button(__('Turn on two-factor'), ['class' => 'btn btn-primary w-100']) ?>
                <?= $this->Form->end() ?>
                <div class="text-center mt-3">
                    <?= $this->Html->link(__('Cancel'), ['action' => 'profile'], ['class' => 'btn btn-link btn-sm']) ?>
                </div>
            </div>
        </div>
    </div>
</div>
