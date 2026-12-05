<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var array $groups
 * @var array $genders
 * @var array $roles
 */
$this->assign('title', __('New User'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/users', ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($user, ['url' => $this->request->getRequestTarget(), 'type' => 'file']) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Account') ?></div>
            <div class="card-body">
                <?= $this->Form->control('username', ['required' => true, 'maxlength' => 100]) ?>
                <?= $this->Form->control('email', ['type' => 'email', 'required' => true]) ?>
                <?= $this->Form->control('password', ['type' => 'password', 'required' => true]) ?>
                <?= $this->Form->control('group_id', ['options' => $groups, 'empty' => __('-- Select Group --'), 'label' => __('Group')]) ?>
                <?= $this->Form->control('role', ['options' => array_combine($roles, $roles), 'empty' => __('-- Select Role --'), 'label' => __('Role')]) ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Profile') ?></div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('first_name', ['label' => __('First Name')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('last_name', ['label' => __('Last Name')]) ?>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('swim_gender_id', ['options' => $genders, 'empty' => __('-- Select --'), 'label' => __('Gender')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('date_of_birth', ['type' => 'date', 'label' => __('Date of Birth'), 'max' => date('Y-m-d')]) ?>
                    </div>
                </div>
                <?= $this->Form->control('phone', ['label' => __('Phone')]) ?>
                <div class="mb-3 position-relative">
                    <?= $this->element('HereGeocoding.autocomplete', [
                        'fieldName' => 'location_id',
                        'label'     => __('Address'),
                        'type'      => 'address',
                        'showUnit'  => true,
                        'unitValue' => $user->address_unit ?? null,
                    ]) ?>
                </div>
                <?= $this->Form->control('photo', [
                    'type' => 'file',
                    'label' => __('Photo'),
                    'accept' => 'image/*',
                    'templates' => [
                        // Same request as the cropping widget makes everywhere else a person's
                        // photo is asked for; this screen predates it and takes a plain file field.
                        'inputContainer' => '<div class="mb-3 {{type}}{{required}}">{{content}}'
                            . '<div class="form-text">'
                            . '<i class="bi bi-person-bounding-box me-1" aria-hidden="true"></i>'
                            . '<strong>'
                            . h(__('A head-and-shoulders photo, like a passport picture.'))
                            . '</strong> '
                            . h(__('Coaches use it to match a face to a name on the pool deck, '
                                . 'from a phone, so the face should be facing the camera, well '
                                . 'lit and filling most of the frame. A group photo or a stylised '
                                . 'profile picture will not help them.'))
                            . '</div></div>',
                    ],
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save User') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/users', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
