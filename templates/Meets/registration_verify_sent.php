<?php
/**
 * Shown after the verification email is sent to a new swimmer.
 *
 * @var \App\View\AppView $this
 * @var string $email
 */

$this->assign('title', __('Check Your Email'));
?>

<div class="container py-5" style="max-width:520px">
    <div class="text-center mb-4">
        <i class="bi bi-envelope-check display-4 text-primary"></i>
        <h1 class="h3 fw-bold mt-3"><?= __('Check your inbox!') ?></h1>
    </div>

    <div class="card shadow-sm">
        <div class="card-body text-center py-4">
            <p class="mb-1"><?= __("We've sent a verification link to:") ?></p>
            <p class="fw-semibold fs-5 mb-3"><?= h($email) ?></p>
            <p class="text-muted small">
                <?= __('Click the link in the email to continue your registration. The link expires in 10 minutes.') ?>
            </p>
            <hr>
            <p class="text-muted small mb-0">
                <?= __("Didn't receive the email? Check your spam folder, then go back and try again.") ?>
            </p>
        </div>
    </div>
</div>
