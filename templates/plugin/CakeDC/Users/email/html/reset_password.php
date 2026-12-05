<?php
/**
 * App override of CakeDC/Users' reset-password email.
 *
 * Adds the account username to the body. Some legacy accounts share a single
 * email address (and can even share a first name), so when a reset is requested
 * for such an address we send one email per account — this line lets the
 * recipient tell which account each message is for.
 *
 * View vars come from UsersMailer::resetPassword():
 *   ['activationUrl' => $link] + $user->toArray()  → $first_name, $username, ...
 *
 * @var \App\View\AppView $this
 * @var array $activationUrl
 * @var string|null $first_name
 * @var string|null $username
 */
?>
<p>
    <?= __d('cake_d_c/users', "Hi {0}", isset($first_name) ? h($first_name) : '') ?>,
</p>
<p>
    <?= __('We received a request to reset the password for the account {0}.', '<strong>' . h($username ?? '') . '</strong>') ?>
</p>
<p>
    <strong><?= $this->Html->link(__d('cake_d_c/users', 'Reset your password here'), $activationUrl) ?></strong>
</p>
<p>
<?= __d(
    'cake_d_c/users',
    "If the link is not correctly displayed, please copy the following address in your web browser {0}",
    $this->Url->build($activationUrl)
) ?>
</p>
<p>
    <?= __d('cake_d_c/users', 'Thank you') ?>,
</p>
