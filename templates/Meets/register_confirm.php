<?php
/**
 * Swimmer Registration Confirmation
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var string $token
 */
$this->assign('title', __('Registration Confirmed — {0}', h($meet->name)));
?>

<div class="container py-4" style="max-width:640px">
    <div class="text-center mb-4">
        <i class="bi bi-check-circle-fill text-success" style="font-size:3rem"></i>
        <h1 class="h4 mt-2"><?= __('Registration Submitted!') ?></h1>
        <p class="text-muted"><?= __('You have been registered for {0}.', '<strong>' . h($meet->name) . '</strong>') ?></p>
    </div>

    <div class="card mb-4">
        <div class="card-header fw-semibold small"><?= __('Your Registration Token') ?></div>
        <div class="card-body text-center">
            <p class="small text-muted mb-1"><?= __('Save this token — you will need it to make changes to your registration.') ?></p>
            <code class="fs-5 user-select-all"><?= h($token) ?></code>
        </div>
    </div>

    <div class="alert alert-info small">
        <?= __('Your registration is <strong>pending</strong> and will be confirmed by the meet organizer. Check your email for updates.') ?>
    </div>

    <div class="text-center">
        <?= $this->Html->link(__('Back to Meets'), '/meets', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
