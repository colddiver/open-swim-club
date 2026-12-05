<?php
/**
 * Season self-registration wizard — main container.
 *
 * @var \App\View\AppView $this
 * @var object   $season
 * @var int      $seasonId
 * @var int      $step
 * @var int      $totalSteps
 * @var int|null $waiverStep
 * @var int|null $storeStep
 * @var int      $payStep
 * @var array    $stepTitles
 * @var array    $wizardData
 * @var array    $practiceSchedule
 * @var int      $totalPracticeCount
 * @var array    $seasonCoaches
 * @var array    $packages    (step 2)
 * @var object|null $waiver   (step 3)
 * @var array    $storeProducts (step 4)
 * @var object|null $membership (step payStep)
 * @var string   $paymentIntentUrl
 */

$seasonName = hd($season->name ?? '');
$this->assign('title', __('Register — {0}', $seasonName));
$wizardBase = "/seasons/register/{$seasonId}";
?>

<div class="container py-4">

    <!-- Season title header -->
    <div class="mb-4">
        <h1 class="h3 fw-bold mb-1"><?= $seasonName ?></h1>
        <p class="text-muted mb-0">
            <i class="bi bi-calendar3 me-1"></i>
            <?= h($season->start_date?->i18nFormat(\IntlDateFormatter::LONG) ?? '') ?>
            <?php if ($season->end_date): ?>
            — <?= h($season->end_date->i18nFormat(\IntlDateFormatter::LONG)) ?>
            <?php endif; ?>
        </p>
    </div>

    <div class="row g-4 align-items-start">

        <!-- ── Left sidebar ───────────────────────────────────────────────── -->
        <div class="col-12 col-md-4 col-lg-3">
            <?= $this->element('season_registration/season_sidebar', compact(
                'season', 'practiceSchedule', 'totalPracticeCount', 'seasonCoaches'
            )) ?>
        </div>

        <!-- ── Wizard (right column) ──────────────────────────────────────── -->
        <div class="col-12 col-md-8 col-lg-9">

            <!-- Progress stepper -->
            <nav aria-label="<?= __('Registration steps') ?>" class="mb-3">
                <ol class="d-flex flex-wrap gap-2 list-unstyled mb-0 align-items-center">
                    <?php foreach ($stepTitles as $i => $title): ?>
                    <li class="d-flex align-items-center gap-1">
                        <?php if ($i < $step): ?>
                            <a href="<?= $wizardBase . '/' . $i ?>" class="d-flex align-items-center gap-1 text-decoration-none">
                                <span class="badge text-bg-success"><?= $i ?></span>
                                <span class="text-muted small"><?= h($title) ?></span>
                            </a>
                        <?php elseif ($i === $step): ?>
                            <span class="badge text-bg-primary" aria-current="step"><?= $i ?></span>
                            <strong class="small"><?= h($title) ?></strong>
                        <?php else: ?>
                            <span class="badge text-bg-secondary"><?= $i ?></span>
                            <span class="text-muted small"><?= h($title) ?></span>
                        <?php endif; ?>
                        <?php if ($i < $totalSteps): ?>
                            <i class="bi bi-chevron-right text-muted small"></i>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ol>
            </nav>

            <!-- Progress bar -->
            <div class="progress mb-4" style="height:5px" role="progressbar"
                 aria-valuenow="<?= round(($step / $totalSteps) * 100) ?>"
                 aria-valuemin="0" aria-valuemax="100">
                <div class="progress-bar" style="width:<?= round(($step / $totalSteps) * 100) ?>%"></div>
            </div>

            <!-- Step card -->
            <div class="card shadow-sm">
                <div class="card-header fw-semibold bg-white">
                    <?= __('Step {0} of {1}: {2}', $step, $totalSteps, h($stepTitles[$step] ?? '')) ?>
                </div>
                <div class="card-body p-4">
                    <?= $this->Flash->render() ?>
                    <?php // Match on the computed step numbers, not literal 3 / 4: the
                          // waiver and store steps are optional, so step 4 is the pay
                          // step on a season that has a waiver but no store products. ?>
                    <?= match (true) {
                        $step === 1           => $this->element('season_registration/step1', compact('season', 'wizardBase', 'wizardData', 'stepTitles', 'totalSteps')),
                        $step === 2           => $this->element('season_registration/step2', compact('season', 'packages', 'wizardBase', 'wizardData')),
                        $step === $waiverStep => $this->element('season_registration/step3', compact('season', 'waiver', 'wizardBase', 'wizardData', 'waiverStep')),
                        $step === $storeStep  => $this->element('season_registration/step4', compact('season', 'storeProducts', 'savedRegular', 'groupOrderProducts', 'storeGroupOrder', 'savedGroup', 'wizardBase', 'wizardData', 'storeStep')),
                        default               => $this->element('season_registration/step_pay', compact(
                            'season', 'membership', 'storeItems', 'wizardBase', 'wizardData',
                            'paymentIntentUrl'
                        )),
                    } ?>
                </div>
            </div>

        </div><!-- /.col wizard -->
    </div><!-- /.row -->
</div>
