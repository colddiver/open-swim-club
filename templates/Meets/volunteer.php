<?php
/**
 * Volunteer Registration Wizard (public)
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var int $step
 * @var int $totalSteps
 * @var array $wizardData
 * @var string $wizardBase
 * @var \Cake\ORM\ResultSet $sessions
 * @var array $roles
 */
$this->assign('title', __('Volunteer — {0}', h($meet->name)));

$stepTitles = [
    1 => __('Your Information'),
    2 => __('Roles and Availabilities'),
    3 => __('Review'),
];
?>

<div class="container py-4" style="max-width:700px">

<h1 class="h4 mb-1"><?= h($meet->name) ?></h1>
<p class="text-muted small mb-3"><?= __('Volunteer Registration') ?></p>

<!-- Breadcrumb -->
<nav class="mb-3" aria-label="<?= __('Volunteer registration progress') ?>">
    <ol class="d-flex flex-wrap gap-2 list-unstyled mb-0 align-items-center">
        <?php for ($i = 1; $i <= $totalSteps; $i++): ?>
        <li class="d-flex align-items-center gap-1">
            <?php if ($i < $step): ?>
                <a href="<?= $wizardBase . '/' . $i ?>" class="d-flex align-items-center gap-1 text-decoration-none">
                    <span class="badge text-bg-success"><?= $i ?></span>
                    <span class="text-muted small"><?= h($stepTitles[$i]) ?></span>
                </a>
            <?php elseif ($i === $step): ?>
                <span class="badge text-bg-primary" aria-current="step"><?= $i ?></span>
                <strong class="small"><?= h($stepTitles[$i]) ?></strong>
            <?php else: ?>
                <span class="badge text-bg-secondary"><?= $i ?></span>
                <span class="text-muted small"><?= h($stepTitles[$i]) ?></span>
            <?php endif; ?>
            <?php if ($i < $totalSteps): ?><i class="bi bi-chevron-right text-muted small"></i><?php endif; ?>
        </li>
        <?php endfor; ?>
    </ol>
</nav>

<!-- Progress bar -->
<div class="progress mb-3" style="height:6px" role="progressbar"
     aria-valuenow="<?= round(($step / $totalSteps) * 100) ?>"
     aria-valuemin="0" aria-valuemax="100">
    <div class="progress-bar" style="width:<?= round(($step / $totalSteps) * 100) ?>%"></div>
</div>

<!-- Step card -->
<div class="card">
    <div class="card-header fw-semibold">
        <?= __('Step {0}: {1}', $step, h($stepTitles[$step])) ?>
    </div>
    <div class="card-body">
        <?php
            // Anonymous users only ever see step 1 — show the email + magic-link
            // form instead of the personal-info form, which expects an authenticated
            // user (see MeetsController::volunteer for the auth gate).
            if ($step === 1 && !$this->request->getAttribute('identity')) {
                echo $this->element('volunteer_wizard/step1_email', compact('meetId'));
            } else {
                echo $this->element("volunteer_wizard/step{$step}", compact(
                    'wizardData', 'meet', 'sessions', 'roles', 'rolesById', 'slotData', 'step', 'totalSteps', 'wizardBase'
                ));
            }
        ?>
    </div>
</div>

</div>
