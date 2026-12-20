<?php
/**
 * Registration confirmation page.
 *
 * @var \App\View\AppView $this
 * @var object $meet
 * @var object|null $reg   MeetSwimmerRegistration entity (with MeetSwimmers)
 * @var list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}> $entered
 */

$meetName = hd($meet->name ?? '');
$swimmer  = $reg?->meet_swimmer ?? null;
$this->assign('title', __('Registration Confirmed — {0}', $meetName));
?>

<div class="container py-5" style="max-width:640px">
    <div class="text-center mb-5">
        <div class="display-1 mb-3" style="line-height:1">&#127881;</div>
        <h1 class="h2 fw-bold"><?= __("You're all set!") ?></h1>
        <p class="text-muted"><?= __('Your registration for <strong>{0}</strong> has been confirmed.', h($meetName)) ?></p>
    </div>

    <?php if ($swimmer): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-5"><?= __('Swimmer') ?></dt>
                <dd class="col-sm-7">
                    <?= h(trim(($swimmer->first_name ?? '') . ' ' . ($swimmer->last_name ?? ''))) ?>
                </dd>

                <dt class="col-sm-5"><?= __('Email') ?></dt>
                <dd class="col-sm-7"><?= h($swimmer->email ?? '') ?></dd>

                <?php if ($meet->start_datetime): ?>
                <dt class="col-sm-5"><?= __('Meet Date') ?></dt>
                <dd class="col-sm-7"><?= h($meet->start_datetime->i18nFormat([\IntlDateFormatter::FULL, \IntlDateFormatter::SHORT])) ?></dd>
                <?php endif; ?>

                <?php if ((float)$reg->total_amount > 0): ?>
                <dt class="col-sm-5"><?= __('Amount Paid') ?></dt>
                <dd class="col-sm-7"><?= $this->Number->currency($reg->total_amount) ?></dd>
                <?php endif; ?>
            </dl>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($entered): ?>
    <div class="card shadow-sm mb-4">
        <div class="card-header"><h2 class="h6 mb-0"><?= __('Your events') ?></h2></div>
        <div class="card-body pb-0">
            <?= $this->element('meet_entries/events_list', ['sessions' => $entered]) ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="alert alert-info small">
        <i class="bi bi-envelope me-1"></i>
        <?= __('A confirmation email has been sent to your email address with the details of your registration.') ?>
    </div>

    <div class="text-center mt-4">
        <a href="/" class="btn btn-outline-secondary">
            <i class="bi bi-house me-1"></i> <?= __('Return to Home') ?>
        </a>
    </div>
</div>
