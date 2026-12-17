<?php
/**
 * Swimmer registration wizard — main container.
 *
 * @var \App\View\AppView $this
 * @var object $meet
 * @var int    $step
 * @var int    $totalSteps
 * @var array  $stepTitles
 * @var array  $wizardData
 * @var int    $meetId
 * @var int|null $storeStep
 * @var int    $reviewStep
 * @var int    $payStep
 * @var array  $sessions
 * @var array  $ruleGroups
 * @var array  $storeProducts
 * @var array  $swimGenders
 * @var array  $feeBreakdown
 */

$meetName = hd($meet->name ?? '');
$this->assign('title', __('Register — {0}', $meetName));

$wizardBase = "/meets/register/{$meetId}";
$csrfToken  = $this->request->getAttribute('csrfToken');
?>

<div class="container py-4" style="max-width:820px">

    <!-- Meet header -->
    <div class="mb-4">
        <h1 class="h3 fw-bold mb-1"><?= h($meetName) ?></h1>
        <?php if ($meet->start_datetime): ?>
        <p class="text-muted mb-0">
            <i class="bi bi-calendar3 me-1"></i>
            <?= h($meet->start_datetime->i18nFormat([\IntlDateFormatter::FULL, \IntlDateFormatter::SHORT])) ?>
        </p>
        <?php endif; ?>
    </div>

    <?= $this->element('wizard_progress', compact('stepTitles', 'step', 'totalSteps', 'wizardBase')) ?>

    <!-- Step card -->
    <div class="card shadow-sm">
        <div class="card-header fw-semibold bg-white">
            <?= __('Step {0}: {1}', $step, h($stepTitles[$step] ?? '')) ?>
        </div>
        <div class="card-body">
            <?php
            if ($step === 1) {
                if ($this->request->getAttribute('identity')) {
                    echo $this->element('meet_registration/step1_info', compact(
                        'wizardData', 'swimGenders', 'wizardBase', 'meetId', 'csrfToken'
                    ));
                } else {
                    echo $this->element('meet_registration/step1_email', compact(
                        'wizardData', 'wizardBase', 'meetId', 'csrfToken'
                    ));
                }
            } elseif ($step === 2) {
                echo $this->element('meet_registration/step2', compact(
                    'meet', 'wizardData', 'wizardBase', 'meetId', 'csrfToken'
                ));
            } elseif ($step === 3) {
                echo $this->element('meet_registration/step3', compact(
                    'meet', 'sessions', 'ruleGroups', 'wizardData', 'wizardBase', 'meetId', 'csrfToken'
                ));
            } elseif (isset($storeStep) && $step === $storeStep) {
                echo $this->element('meet_registration/step4_store', compact(
                    'storeProducts', 'storeGroupOrder', 'wizardData', 'wizardBase', 'meetId', 'step', 'csrfToken'
                ));
            } elseif ($step === $reviewStep) {
                echo $this->element('meet_registration/step_review', compact(
                    'meet', 'sessions', 'wizardData', 'feeBreakdown', 'wizardBase', 'meetId',
                    'storeStep', 'reviewStep', 'payStep', 'csrfToken'
                ));
            } elseif ($step === $payStep) {
                echo $this->element('meet_registration/step_payment', compact(
                    'wizardData', 'wizardBase', 'meetId', 'reviewStep', 'payStep', 'csrfToken'
                ));
            }
            ?>
        </div>
    </div>
</div>
