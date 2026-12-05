<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User[]|\Cake\Collection\CollectionInterface $users
 */
?>

    <h1 id="wb-cont" property="name"><?= __('Users'); ?>
        <span class="pull-right">
    <?= $this->Html->link(__('New User'), ['action' => 'add'], ['class' => 'btn btn-xs btn-primary']) ?>
    </span>
    </h1>
<?php
$userFields = [
        //'id' => ['label' => __('Id')],
        'username' => ['label' => __('Username')],
        'email' => ['label' => __('Email')],
        'first_name' => ['label' => __('First Name')],
        'last_name' => ['label' => __('Last Name')],
        //'token_expires' => ['label' => __('Token Expires')],
        //'api_token' => ['label' => __('Api Token')],
        //'activation_date' => ['label' => __('Activation Date')],
        //'secret' => ['label' => __('Secret')],
        //'secret_verified' => ['label' => __('Secret Verified')],
        //'tos_date' => ['label' => __('Tos Date')],
        'active' => ['label' => __('Active')],
        'is_superuser' => ['label' => __('Is Superuser')],
        'role' => ['label' => __('Role')],
        //'additional_data' => ['label' => __('Additional Data')],
        'last_login' => ['label' => __('Last Login')],
        //'lockout_time' => ['label' => __('Lockout Time')],
        //'login_token' => ['label' => __('Login Token')],
        //'login_token_date' => ['label' => __('Login Token Date')],
        //'token_send_requested' => ['label' => __('Token Send Requested')],
];
echo $this->List->index('users', $userFields, $users, ['paginator'=>true]);
?>