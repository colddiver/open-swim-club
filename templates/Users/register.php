<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var array{issued: int, signature: string} $formTimer Checked by App\Service\FormTimer.
 * @var string $puzzle Checked by App\Service\BrowserPuzzle.
 */

use App\Service\BrowserPuzzle;
use App\Service\FormTimer;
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
                <?= $this->Form->create($user, [
                    'enctype' => 'multipart/form-data',
                    'data-puzzle' => $puzzle,
                    'data-zeros' => BrowserPuzzle::ZEROS,
                ]) ?>
                <noscript>
                    <div class="alert alert-warning">
                        <?= __('Creating an account needs JavaScript. Turn it on in your browser, then load this page again.') ?>
                    </div>
                </noscript>

                <p class="text-muted small">
                    <?= __('Step 1 of 2. Choose how you will sign in, and we will email you a link to confirm your address. That link brings you back to finish your profile.') ?>
                </p>

                <?= $this->element('user_registration', [
                    'genders'            => [],
                    'formData'           => $formData,
                    'showName'           => false,
                    'showCredentials'    => true,
                    'showPersonal'       => false,
                    // The address field is a geocoder that bills the club per
                    // lookup. It is asked for on the next step, behind a verified
                    // address and a sign-in, rather than on a public form anyone
                    // can type into.
                    'showLocationFields' => false,
                    'showPrivacyConsent' => true,
                    'showPhoto'          => false,
                    'isSetupWizard'      => false,
                    'entity'             => $user,
                ]) ?>

                <?= $this->element('honeypot', ['name' => \App\Controller\UsersController::REGISTRATION_HONEYPOT]) ?>
                <?= $this->Form->hidden(FormTimer::TIMESTAMP_FIELD, ['value' => (string)$formTimer['issued']]) ?>
                <?= $this->Form->hidden(FormTimer::SIGNATURE_FIELD, ['value' => $formTimer['signature']]) ?>

                <?= $this->Form->hidden(BrowserPuzzle::PUZZLE_FIELD, ['value' => $puzzle]) ?>
                <?= $this->Form->hidden(BrowserPuzzle::ANSWER_FIELD, ['value' => '', 'autocomplete' => 'off']) ?>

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
<?= $this->Html->script('browser-puzzle') ?>
