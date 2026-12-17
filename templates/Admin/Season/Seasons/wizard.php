<?php
/**
 * @var \App\View\AppView $this
 * @var int $step
 * @var int $totalSteps
 * @var array $wizardData
 * @var \Cake\Collection\CollectionInterface $places
 * @var \Cake\Collection\CollectionInterface $eventTypes
 * @var array $practiceCosts
 * @var \App\Model\Entity\Season|null $previousSeason
 * @var string $wizardBase  Base URL for wizard steps (e.g. /admin/season/seasons/wizard)
 * @var bool   $editMode    True when editing an existing season.
 * @var int|null $seasonId  Season ID in edit mode.
 * @var list<string> $overtaken What somebody else changed since the edit wizard was opened.
 */
$editMode = $editMode ?? false;
$seasonId = $seasonId ?? null;
$this->assign('title', $editMode ? __('Edit Season — Setup Wizard') : __('New Season — Setup Wizard'));

$stepTitles = [
    1 => __('Basic Information'),
    2 => __('Fee Schedules'),
    3 => __('Practice Schedule'),
    4 => __('Membership Fees & Packages'),
    5 => __('Recurring Events'),
    6 => __('Club Executives & Coaches'),
    7 => __('Store Products'),
    8 => $editMode ? __('Review & Update') : __('Review & Create'),
];

// Steps that can be safely skipped.
$optionalSteps = [6, 7];

// Per-step "What this does" guidance (rendered as a collapsible help panel).
$stepHelp = [
    1 => __('Name your season and set its start and end dates. The name and description appear on the public season page. Optionally attach a liability waiver that members must accept when registering.'),
    2 => __('Define the individual fees for this season (registration, club, coach, etc.). You will bundle these into membership packages in a later step. Each fee can have a validity window and a non-refundable portion.'),
    3 => __('Set the weekly practice schedule. Enable each day that has practices and add one slot per practice time. For each slot choose the place, start/end times, practice groups, and the pool/coaching cost — the estimated season total is calculated for you.'),
    4 => __('Create the packages swimmers and coaches register for. Each package bundles fees from the Fee Schedules step and can be limited to certain practice groups, availability dates, or new vs. returning swimmers.'),
    5 => __('Define events that repeat through the season (meetings, socials, meets). Use Standard recurrence for calendar rules (e.g. every second Tuesday), or Practice-based recurrence to anchor events to your practice schedule.'),
    6 => __('Optional. Record this season\'s board members and coaches — you can also do this later. Assigning a coach a package automatically creates their swimmer membership.'),
    7 => __('Optional. Offer store products during registration: in-stock items for immediate purchase, or a group order with a deadline. You can manage products anytime from the store.'),
    8 => __('Review everything before creating the season. Use the Edit links to jump back to any step. When editing an existing season, confirm any practice or event regeneration before saving.'),
];
?>
<style>.hidden { display: none !important; }</style>

<!-- Step breadcrumb -->
<nav aria-label="<?= __('Wizard progress') ?>" class="mb-3">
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
                <a href="<?= $wizardBase . '/' . $i ?>" class="d-flex align-items-center gap-1 text-decoration-none">
                    <span class="badge text-bg-secondary"><?= $i ?></span>
                    <span class="text-muted small"><?= h($stepTitles[$i]) ?></span>
                </a>
            <?php endif; ?>
            <?php if (in_array($i, $optionalSteps, true)): ?><span class="badge rounded-pill text-bg-light border text-muted" style="font-size:.6rem"><?= __('optional') ?></span><?php endif; ?>
            <?php if ($i < $totalSteps): ?><i class="bi bi-chevron-right text-muted small"></i><?php endif; ?>
        </li>
        <?php endfor; ?>
    </ol>
</nav>

<!-- Progress bar -->
<div class="progress mb-3" style="height:6px" role="progressbar"
     aria-valuenow="<?= round(($step / $totalSteps) * 100) ?>"
     aria-valuemin="0" aria-valuemax="100"
     aria-label="<?= __('Step {0} of {1}', $step, $totalSteps) ?>">
    <div class="progress-bar" style="width:<?= round(($step / $totalSteps) * 100) ?>%"></div>
</div>

<?php if (!empty($overtaken)): ?>
<div class="alert alert-warning d-flex align-items-center gap-3" role="alert">
    <span>
        <strong><?= __('This season was changed elsewhere since you opened the wizard: {0}.', h(implode(', ', $overtaken))) ?></strong>
        <?= __('It cannot be saved from here, since that would undo those changes. Open it again to see them; what you typed here is lost.') ?>
    </span>
    <?= $this->Form->postLink(__('Open it again'), $wizardBase . '/1', [
        'data' => ['_wizard_action' => 'reload'], 'class' => 'btn btn-warning btn-sm ms-auto text-nowrap',
    ]) ?>
</div>
<?php endif; ?>

<!-- Step card -->
<div class="card">
    <div class="card-header fw-semibold d-flex align-items-center gap-2">
        <span><?= __('Step {0}: {1}', $step, h($stepTitles[$step])) ?></span>
        <?php if (in_array($step, $optionalSteps, true)): ?>
        <span class="badge text-bg-secondary fw-normal"><?= __('Optional') ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!empty($stepHelp[$step])): ?>
        <?= $this->element('season_wizard/help', ['title' => $stepTitles[$step], 'body' => h($stepHelp[$step])]) ?>
        <?php endif; ?>
        <?= $this->element("season_wizard/step{$step}", compact(
            'wizardData', 'places', 'placesByType', 'placeLanes', 'placeLaneCapacity', 'eventTypes', 'practiceCosts',
            'previousSeason', 'step', 'totalSteps', 'clubRoles', 'coachRoles',
            'users', 'wizardBase', 'editMode', 'seasonId', 'storeProducts',
            'liabilityWaivers', 'feeTypes', 'governingBodyYears', 'existingSeasonWidget',
            'govBodyYear', 'govFeeTypes', 'govFeesByType', 'govBody',
            'eventImpact', 'eventGroups',
            'practiceImpact', 'totalPracticeCount', 'pastPracticeCount', 'protectedByAssocCount'
        )) ?>
    </div>
</div>

<div class="mt-3">
    <?php if ($editMode && $seasonId): ?>
    <?= $this->Form->postLink('<i class="bi bi-x-circle"></i> ' . __('Cancel Edit'), $wizardBase . '/1', ['data' => ['_wizard_action' => 'cancel'], 'class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    <?php else: ?>
    <?= $this->Html->link('<i class="bi bi-x-circle"></i> ' . __('Cancel Setup'), '/admin/season/seasons', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    <?php endif; ?>
</div>

<script>
// Initialise all field-help "?" popovers rendered by the current step.
// Exposed globally so step JS can re-init after cloning repeatable rows.
window.initFieldHelpPopovers = function (root) {
    if (typeof bootstrap === 'undefined') return;
    (root || document).querySelectorAll('[data-bs-toggle="popover"]').forEach(function (el) {
        if (!bootstrap.Popover.getInstance(el)) {
            new bootstrap.Popover(el, { html: false, container: 'body' });
        }
    });
};
window.initFieldHelpPopovers();
</script>
