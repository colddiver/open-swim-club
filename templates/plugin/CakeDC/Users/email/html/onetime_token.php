<?php
/**
 * App override of CakeDC/Users' one-time login-link email.
 *
 * Names the account (username) in the body. When an email address is shared by
 * several legacy accounts we send one login link per account, so this lets the
 * recipient pick the right one.
 *
 * View vars from UsersMailer::sendToken(): $user, $loginLink, $token.
 *
 * @var \App\View\AppView $this
 * @var \CakeDC\Users\Model\Entity\User $user
 * @var string $loginLink
 * @var string $token
 */
?>
<p>
    <?= __d('cake_d_c/users', "Hi {0}", h($user->first_name ?? ($user->username ?? ''))) ?>,
</p>
<p>
    <?= __('Here is a one-click login link for the account {0}.', '<strong>' . h($user->username ?? '') . '</strong>') ?>
</p>
<p>
    <strong><?= __d('cake_d_c/users', 'Your one-time login token is: {0}. Please click {1} to login.', h($token), $this->Html->link(__d('cake_d_c/users', 'here'), $loginLink)) ?></strong>
</p>
<p>
<?= __d(
    'cake_d_c/users',
    "If the link is not correctly displayed, please copy the following address in your web browser {0}",
    $this->Url->build($loginLink)
) ?>
</p>
<p>
    <?= __d('cake_d_c/users', 'Thank you') ?>,
</p>
