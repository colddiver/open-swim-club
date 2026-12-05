<?php
/**
 * App override of CakeDC/Users' reset-password email (text part). Mirrors the
 * html override — names the account so recipients whose email is shared by
 * several accounts can tell the per-account messages apart.
 *
 * @var \App\View\AppView $this
 * @var array $activationUrl
 * @var string|null $first_name
 * @var string|null $username
 */
?>
<?= __d('cake_d_c/users', "Hi {0}", isset($first_name) ? $first_name : '') ?>,

<?= __('We received a request to reset the password for the account "{0}".', $username ?? '') ?>


<?= __d('cake_d_c/users', 'Reset your password here: {0}', $this->Url->build($activationUrl)) ?>


<?= __d('cake_d_c/users', 'Thank you') ?>,
