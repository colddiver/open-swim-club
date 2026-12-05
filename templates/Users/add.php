<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 */
use Cake\Core\Configure;
?>

<?= $this->Form->create($user ?? (isset($tableAlias) ? ${$tableAlias} : null)); ?>
    <fieldset>
        <legend><?= __('Add User') ?></legend>
        <div class="row">
            <div class="col-md-12">
                <?= $this->Form->control('username', ['label' => __d('cake_d_c/users', 'Username')]) ?>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12">
                <?= $this->Form->control('email', ['label' => __d('cake_d_c/users', 'Email')]) ?>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12">
                <?= $this->Form->control('first_name', ['label' => __d('cake_d_c/users', 'First name')]) ?>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12">
                <?= $this->Form->control('last_name', ['label' => __d('cake_d_c/users', 'Last name')]) ?>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12">
                <?= $this->Form->control('active', ['label' => __d('cake_d_c/users', 'Active')]) ?>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12">
                <?= $this->Form->control('role', ['type' => 'select','options' => Configure::read('Users.roles')]) ?>
            </div>
        </div>
        <div class="row">
            <div class="col-md-12">
                <?= $this->Form->control('is_superuser') ?>
            </div>
        </div>
    </fieldset>

<?= $this->Form->submit(__('Submit'), ['type' => 'submit']) ?>
<?= $this->Form->button(__('Reset'), ['type' => 'reset']) ?>
<?= $this->Html->link(__('Cancel'), ['action' => 'view',1], ['class' => 'btn btn-danger']) ?>
<?= $this->Form->end() ?>