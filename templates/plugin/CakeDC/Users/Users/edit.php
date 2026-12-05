<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 */
use Cake\Core\Configure;
$user = ${$tableAlias};
?>

<?= $this->Form->create($user, ['type' => 'file']) ?>
<fieldset>
    <legend><?= __('Edit User') ?></legend>

    <!-- Account -->
    <div class="row">
        <div class="col-md-6">
            <?= $this->Form->control('username', ['label' => __d('cake_d_c/users', 'Username')]) ?>
        </div>
        <div class="col-md-6">
            <?= $this->Form->control('email', ['label' => __d('cake_d_c/users', 'Email')]) ?>
        </div>
    </div>

    <!-- Name -->
    <div class="row">
        <div class="col-md-6">
            <?= $this->Form->control('first_name', ['label' => __d('cake_d_c/users', 'First name')]) ?>
        </div>
        <div class="col-md-6">
            <?= $this->Form->control('last_name', ['label' => __d('cake_d_c/users', 'Last name')]) ?>
        </div>
    </div>
    <div class="row">
        <div class="col-md-12">
        </div>
    </div>

    <!-- Profile details -->
    <div class="row">
        <?php if (!empty($genders)): ?>
        <div class="col-md-4">
            <?= $this->Form->control('gender_id', ['options' => $genders, 'empty' => __('-- Select --'), 'label' => __('Gender')]) ?>
        </div>
        <?php endif; ?>
        <div class="col-md-4">
            <?= $this->Form->control('date_of_birth', ['type' => 'date', 'label' => __('Date of Birth'), 'max' => date('Y-m-d')]) ?>
        </div>
        <div class="col-md-4">
            <?= $this->Form->control('phone', ['label' => __('Phone')]) ?>
        </div>
    </div>

    <?php if (isset($this->element)): ?>
    <div class="row">
        <div class="col-md-12 position-relative">
            <?= $this->element('HereGeocoding.autocomplete', [
                'fieldName'     => 'location_id',
                'label'         => __('Address'),
                'type'          => 'address',
                'locationId'    => $user->location_id,
                'locationTitle' => $user->location ? hd($user->location->title) : null,
                'showUnit'      => true,
                'unitValue'     => $user->address_unit,
            ]) ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Photo -->
    <div class="row">
        <div class="col-md-12">
            <?= $this->element('photo_upload', ['entity' => $user]) ?>
        </div>
    </div>

    <!-- SNC registration -->
    <div class="row">
        <div class="col-md-6">
            <?= $this->Form->control('snc_registration', ['label' => __('SNC Registration')]) ?>
        </div>
    </div>

    <!-- CakeDC account management fields -->
    <hr>
    <div class="row">
        <div class="col-md-6">
            <?= $this->Form->control('active', ['label' => __d('cake_d_c/users', 'Active')]) ?>
        </div>
        <div class="col-md-6">
            <?= $this->Form->control('is_superuser') ?>
        </div>
    </div>
    <div class="row">
        <div class="col-md-6">
            <?= $this->Form->control('role') ?>
        </div>
    </div>
    <div class="row">
        <div class="col-md-6">
            <?= $this->Form->control('token', ['label' => __d('cake_d_c/users', 'Token')]) ?>
        </div>
        <div class="col-md-6">
            <?= $this->Form->control('token_expires', ['label' => __d('cake_d_c/users', 'Token expires')]) ?>
        </div>
    </div>
    <div class="row">
        <div class="col-md-6">
            <?= $this->Form->control('api_token', ['label' => __d('cake_d_c/users', 'API token')]) ?>
        </div>
        <div class="col-md-6">
            <?= $this->Form->control('activation_date', ['label' => __d('cake_d_c/users', 'Activation date')]) ?>
        </div>
    </div>
    <div class="row">
        <div class="col-md-6">
            <?= $this->Form->control('tos_date', ['label' => __d('cake_d_c/users', 'TOS date')]) ?>
        </div>
    </div>
</fieldset>

<?= $this->Form->submit(__('Submit'), ['type' => 'submit']) ?>
<?= $this->Form->button(__('Reset'), ['type' => 'reset']) ?>
<?= $this->Html->link(__('Cancel'), ['action' => 'view', $user->id], ['class' => 'btn btn-danger']) ?>
<?= $this->Form->end() ?>

<?php if (Configure::read('OneTimePasswordAuthenticator.login')) : ?>
    <fieldset>
        <legend><?= __d('cake_d_c/users', 'Reset Google Authenticator') ?></legend>
        <?= $this->Form->postLink(
            __d('cake_d_c/users', 'Reset Google Authenticator Token'),
            \CakeDC\Users\Utility\UsersUrl::actionUrl('resetOneTimePasswordAuthenticator', [$user->id]),
            [
                'class'   => 'btn btn-danger',
                'confirm' => __d('cake_d_c/users', 'Are you sure you want to reset token for user "{0}"?', $user->username),
            ]
        ) ?>
    </fieldset>
<?php endif; ?>
