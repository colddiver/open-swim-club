<?php
/**
 * @var \App\View\AppView $this
 * @var int $step
 * @var int $totalSteps
 * @var array $wizardData
 * @var array $activeSteps
 * @var \Cake\Collection\CollectionInterface $courses
 * @var array $places
 * @var \Cake\ORM\ResultSet $placesWithLanes
 * @var \Cake\ORM\ResultSet $meetEvents
 * @var \Cake\Collection\CollectionInterface $strokes
 * @var string $wizardBase
 * @var array<string, mixed>|null $documentProposals What the meet document proposes for this step
 */
$this->assign('title', __('New Meet — Setup Wizard'));

$stepTitles = [
    1 => __('Basic Information'),
    2 => __('Sessions'),
    3 => __('Events'),
    4 => __('Registration Rules'),
    5 => __('Volunteering'),
    6 => __('Store Products'),
    7 => __('Financials'),
    8 => __('Review & Create'),
];
$stepPos  = array_search($step, $activeSteps);
$numSteps = count($activeSteps);
// step 5 skipped for all external; step 7 skipped for all external;
// steps 2,3,4,6,8 skipped for external+individual only
$skipExternal         = [5, 7];
$skipExternalIndivual = [2, 3, 4, 6, 8];
?>

<!-- Step breadcrumb -->
<nav aria-label="<?= __('Wizard progress') ?>" class="mb-3">
    <ol id="wizard-progress" class="d-flex flex-wrap gap-2 list-unstyled mb-0 align-items-center">
        <?php $badgePos = 1; foreach ($stepTitles as $i => $title):
            $isActive = in_array($i, $activeSteps, true);
            $skipAttr = '';
            if (in_array($i, $skipExternal, true))         $skipAttr = ' data-skip="external"';
            elseif (in_array($i, $skipExternalIndivual, true)) $skipAttr = ' data-skip="external-individual"';
        ?>
        <li class="d-flex align-items-center gap-1<?= !$isActive ? ' d-none' : '' ?>"
            data-step="<?= $i ?>"<?= $skipAttr ?>>
            <?php if ($i < $step): ?>
                <a href="<?= $wizardBase . '/' . $i ?>" class="d-flex align-items-center gap-1 text-decoration-none">
                    <span class="badge text-bg-success step-badge"><?= $isActive ? $badgePos : '' ?></span>
                    <span class="text-muted small"><?= h($title) ?></span>
                </a>
            <?php elseif ($i === $step): ?>
                <span class="badge text-bg-primary step-badge" aria-current="step"><?= $isActive ? $badgePos : '' ?></span>
                <strong class="small"><?= h($title) ?></strong>
            <?php else: ?>
                <a href="<?= $wizardBase . '/' . $i ?>" class="d-flex align-items-center gap-1 text-decoration-none">
                    <span class="badge text-bg-secondary step-badge"><?= $isActive ? $badgePos : '' ?></span>
                    <span class="text-muted small"><?= h($title) ?></span>
                </a>
            <?php endif; ?>
            <?php if ($i < 8): ?><i class="bi bi-chevron-right text-muted small step-sep"></i><?php endif; ?>
        </li>
        <?php if ($isActive) $badgePos++; endforeach; ?>
    </ol>
</nav>

<!-- Progress bar -->
<div id="wizard-progress-bar-wrap" class="progress mb-3" style="height:6px" role="progressbar"
     aria-valuenow="<?= $numSteps > 1 ? round((($stepPos + 1) / $numSteps) * 100) : 100 ?>"
     aria-valuemin="0" aria-valuemax="100">
    <div id="wizard-progress-bar" class="progress-bar"
         style="width:<?= $numSteps > 1 ? round((($stepPos + 1) / $numSteps) * 100) : 100 ?>%"></div>
</div>

<!-- Step card -->
<div class="card">
    <div class="card-header fw-semibold">
        <?= __('Step {0}: {1}', $step, h($stepTitles[$step])) ?>
    </div>
    <div class="card-body">
        <?php if (!empty($documentProposals)): ?>
        <?= $this->element('meet_wizard/document_proposals', ['proposals' => $documentProposals, 'step' => $step]) ?>
        <?php endif; ?>
        <?= $this->element("meet_wizard/step{$step}", compact(
            'wizardData', 'swimCourses', 'places', 'placesWithLanes', 'swimEvents',
            'swimStrokes', 'swimGenders',
            'storeProducts', 'meetRoles', 'step', 'totalSteps', 'activeSteps', 'wizardBase'
        )) ?>
    </div>
</div>

<div class="mt-3">
    <?= $this->Html->link('<i class="bi bi-x-circle"></i> ' . __('Cancel'), $exit ?: '/admin/meet/meets', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
