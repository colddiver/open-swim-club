<?php

use Cake\Core\Configure;

$formData = isset($user) ? $user->toArray() : [];
?>
<div class="row justify-content-center">
    <div class="col-md-7 col-lg-6">
        <div class="card shadow-sm">
            <div class="card-header bg-primary text-white text-center py-3">
                <h4 class="mb-0">
                    <span class="bi bi-person-plus me-2" aria-hidden="true"></span>
                    <?= __d('cake_d_c/users', 'Register') ?>
                </h4>
            </div>
            <div class="card-body">
                <?= $this->Flash->render() ?>
                <?= $this->Form->create($user, ['enctype' => 'multipart/form-data']) ?>

                <?= $this->element('user_registration', [
                    'genders'            => $genders ?? [],
                    'formData'           => $formData,
                    'showLocationFields' => true,
                    'showPrivacyConsent' => true,
                    'showPhoto'          => true,
                    'isSetupWizard'      => false,
                    'entity'             => $user,
                ]) ?>

                <?php if (Configure::read('Users.Tos.required')): ?>
                    <div class="mb-3 form-check">
                        <?= $this->Form->checkbox('tos', [
                            'class' => 'form-check-input',
                            'id' => 'tos',
                            'required' => true,
                        ]) ?>
                        <label class="form-check-label" for="tos">
                            <?= __d('cake_d_c/users', 'Accept TOS conditions?') ?>
                        </label>
                    </div>
                <?php endif; ?>

                <?php if (Configure::read('Users.reCaptcha.registration')): ?>
                    <div class="mb-3">
                        <?= $this->User->addReCaptcha() ?>
                    </div>
                <?php endif; ?>

                <?= $this->Form->button(__d('cake_d_c/users', 'Submit'), [
                    'id' => 'btn-submit',
                    'type' => 'submit',
                    'class' => 'btn btn-primary w-100',
                ]) ?>

                <?= $this->Form->end() ?>
            </div>
            <div class="card-footer text-center small">
                <?= $this->Html->link(__d('cake_d_c/users', 'Already have an account? Sign in'), ['action' => 'login']) ?>
            </div>
        </div>
    </div>
</div>
