<?php
/**
 * Coach swimmer membership completion page.
 *
 * @var \App\View\AppView                  $this
 * @var \App\Model\Entity\SeasonMembership $membership
 * @var float                              $fee
 * @var bool                               $isFree
 */
$pkg    = $membership->season_membership_package;
$season = $membership->season;
$user   = $membership->user;

$needsWaiver  = !($membership->is_waiver_accepted ?? false);
$needsPayment = !$isFree && !($membership->is_paid ?? false);
$isComplete   = $membership->is_complete ?? false;

$this->assign('title', __('Complete Your Membership'));
?>
<div class="container py-5" style="max-width:640px">

    <h1 class="h3 fw-bold mb-1"><?= __('Swimmer Membership') ?></h1>
    <p class="text-muted mb-4"><?= __('Complete the steps below to activate your membership.') ?></p>

    <div class="card mb-4">
        <div class="card-header fw-semibold"><?= __('Membership Details') ?></div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-5"><?= __('Member') ?></dt>
                <dd class="col-sm-7"><?= h(trim(($user->first_name ?? '') . ' ' . ($user->last_name ?? '')) ?: '—') ?></dd>
                <dt class="col-sm-5"><?= __('Season') ?></dt>
                <dd class="col-sm-7"><?= h($season->name ?? '—') ?></dd>
                <dt class="col-sm-5"><?= __('Package') ?></dt>
                <dd class="col-sm-7"><?= h($pkg->name ?? '—') ?></dd>
                <?php if ($membership->club_practice_group): ?>
                <dt class="col-sm-5"><?= __('Practice Group') ?></dt>
                <dd class="col-sm-7"><?= h($membership->club_practice_group->name ?? '—') ?></dd>
                <?php endif; ?>
                <dt class="col-sm-5"><?= __('Membership Fee') ?></dt>
                <dd class="col-sm-7">
                    <?php if ($isFree): ?>
                        <span class="badge text-bg-success"><?= __('Complimentary') ?></span>
                    <?php else: ?>
                        <strong><?= $this->Number->currency($fee) ?></strong>
                    <?php endif; ?>
                </dd>
            </dl>
        </div>
    </div>

    <?php if ($isComplete): ?>
    <div class="alert alert-success d-flex align-items-center gap-2">
        <i class="bi bi-check-circle-fill fs-5"></i>
        <span><?= __('Your membership is complete and active. See you on the pool deck!') ?></span>
    </div>

    <?php elseif (!$needsWaiver && !$needsPayment): ?>
    <div class="alert alert-info d-flex align-items-center gap-2">
        <i class="bi bi-hourglass-split fs-5"></i>
        <span><?= __('Your waiver is signed and payment is confirmed. The club will finalize your registration shortly.') ?></span>
    </div>

    <?php else: ?>
    <div class="card mb-4">
        <div class="card-header fw-semibold"><?= __('Steps Required') ?></div>
        <ul class="list-group list-group-flush">
            <li class="list-group-item d-flex align-items-center gap-3">
                <?php if ($needsWaiver): ?>
                    <i class="bi bi-circle text-warning fs-5"></i>
                    <div>
                        <div class="fw-semibold"><?= __('Liability Waiver') ?></div>
                        <small class="text-muted"><?= __('You must read and accept the club liability waiver.') ?></small>
                    </div>
                    <span class="ms-auto badge text-bg-warning"><?= __('Pending') ?></span>
                <?php else: ?>
                    <i class="bi bi-check-circle-fill text-success fs-5"></i>
                    <div class="fw-semibold text-muted"><?= __('Liability Waiver') ?></div>
                    <span class="ms-auto badge text-bg-success"><?= __('Accepted') ?></span>
                <?php endif; ?>
            </li>
            <li class="list-group-item d-flex align-items-center gap-3">
                <?php if ($needsPayment): ?>
                    <i class="bi bi-circle text-warning fs-5"></i>
                    <div>
                        <div class="fw-semibold"><?= __('Payment') ?></div>
                        <small class="text-muted"><?= __('A fee of {0} is required.', $this->Number->currency($fee)) ?></small>
                    </div>
                    <span class="ms-auto badge text-bg-warning"><?= __('Pending') ?></span>
                <?php elseif ($isFree): ?>
                    <i class="bi bi-check-circle-fill text-success fs-5"></i>
                    <div class="fw-semibold text-muted"><?= __('Payment') ?></div>
                    <span class="ms-auto badge text-bg-success"><?= __('Not required') ?></span>
                <?php else: ?>
                    <i class="bi bi-check-circle-fill text-success fs-5"></i>
                    <div class="fw-semibold text-muted"><?= __('Payment') ?></div>
                    <span class="ms-auto badge text-bg-success"><?= __('Paid') ?></span>
                <?php endif; ?>
            </li>
            <li class="list-group-item d-flex align-items-center gap-3">
                <i class="bi bi-circle text-secondary fs-5"></i>
                <div>
                    <div class="fw-semibold text-muted"><?= __('Governing Body Registration') ?></div>
                    <small class="text-muted"><?= __('Completed by the club once your waiver and payment are received.') ?></small>
                </div>
                <span class="ms-auto badge text-bg-secondary"><?= __('Club action') ?></span>
            </li>
        </ul>
    </div>

    <div class="alert alert-info">
        <?= __('Online payment and waiver signing are coming soon. Please contact the club administrator to complete these steps.') ?>
    </div>

    <?php endif; ?>

    <p class="text-muted small mt-4"><?= __('Questions? Contact the club administrator.') ?></p>
</div>
