<?php
/**
 * Already-registered page — shown when a non-logged-in swimmer tries to
 * start a registration but a confirmed registration already exists for their
 * email address.  No personal information is displayed.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 */
$this->assign('title', __('Already Registered — {0}', h($meet->name)));
?>

<div class="container py-5" style="max-width:560px">

    <div class="text-center mb-4">
        <i class="bi bi-person-check-fill text-success" style="font-size:3rem"></i>
        <h1 class="h4 mt-3"><?= __('You are already registered') ?></h1>
        <p class="text-muted">
            <?= h($meet->name) ?>
        </p>
    </div>

    <?= $this->Flash->render() ?>

    <div class="card mb-4">
        <div class="card-body">
            <p class="mb-3">
                <?= __('An account with this email address already has a confirmed registration for this meet.') ?>
            </p>
            <p class="mb-0 text-muted small">
                <?= __('If you completed this registration, check your inbox for a confirmation email containing a link to review your registration details.') ?>
            </p>
        </div>
    </div>

    <div class="card mb-4">
        <div class="card-header fw-semibold small">
            <?= __("Didn't receive the confirmation email?") ?>
        </div>
        <div class="card-body">
            <p class="small text-muted mb-3">
                <?= __('Click the button below and we will resend the confirmation email.') ?>
            </p>
            <?= $this->Form->create(null, [
                'url'    => "/meets/resend-confirmation/{$meet->id}",
                'method' => 'post',
            ]) ?>
            <button type="submit" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-envelope me-1"></i><?= __('Resend confirmation email') ?>
            </button>
            <?= $this->Form->end() ?>
        </div>
    </div>

    <div class="text-center">
        <?= $this->Html->link(
            __('Back to Meets'),
            '/meets',
            ['class' => 'btn btn-outline-secondary btn-sm']
        ) ?>
    </div>

</div>
