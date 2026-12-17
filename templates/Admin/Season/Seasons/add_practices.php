<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var array $wizardData
 * @var string $wizardBase
 * @var int $step
 * @var array<string|int, mixed>|string $exit Where Cancel goes.
 * @var array<int, string> $places
 * @var array<int, array<int, string>> $placesByType
 * @var array<int, int> $placeLanes
 * @var array<int, int|null> $placeLaneCapacity
 * @var array<\App\Model\Entity\ClubPracticeGroup> $practiceGroups
 * @var array $practiceCosts
 */
$this->assign('title', __('Add Practices — {0}', hd($season->name ?? '')));

$dayNames = [
    1 => __('Monday'),    2 => __('Tuesday'),   3 => __('Wednesday'),
    4 => __('Thursday'),  5 => __('Friday'),    6 => __('Saturday'),  7 => __('Sunday'),
];
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="mb-0"><?= __('Add Practices to {0}', hd($season->name ?? '')) ?></h1>
    <?= $this->Html->link(
        '<i class="bi bi-x-lg" aria-hidden="true"></i> ' . __('Cancel'),
        $exit,
        ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]
    ) ?>
</div>

<!-- Step indicator -->
<nav aria-label="<?= __('Mini-wizard progress') ?>">
    <ol class="breadcrumb mb-3">
        <li class="breadcrumb-item <?= $step === 1 ? 'active fw-semibold' : 'text-muted' ?>">
            <?= __('1. Practice Schedule') ?>
        </li>
        <li class="breadcrumb-item <?= $step === 2 ? 'active fw-semibold' : 'text-muted' ?>">
            <?= __('2. Review & Confirm') ?>
        </li>
    </ol>
</nav>

<?php if ($step === 1): ?>

    <?= $this->element('season_wizard/step3', [
        'wizardData'    => $wizardData,
        'places'    => $places,
        'wizardBase'    => $wizardBase,
        'wizardStep'    => 1,
        'nextStepLabel' => __('Review Practices'),
        'periodLabel'   => __('Practices are added from:'),
        'placesByType'  => $placesByType,
        'placeLanes'    => $placeLanes,
        'placeLaneCapacity' => $placeLaneCapacity,
        'practiceGroups' => $practiceGroups,
    ]) ?>

<?php elseif ($step === 2): ?>

    <div class="alert alert-warning" role="alert">
        <strong><?= __('Please review the practice schedule before adding.') ?></strong>
        <?= __('Use the Back button to make changes.') ?>
        <?= __('A practice the season already has at the same time and place is not added again.') ?>
    </div>

    <?= $this->Form->create(null, ['url' => $wizardBase . '/2', 'id' => 'review-form']) ?>

    <section class="mb-4">
        <h3>
            <?= __('Practice Schedule') ?>
            <small class="text-muted fs-6 ms-2">
                <?= __('Total: {0} practices, estimated cost {1}',
                    $practiceCosts['practices'],
                    $this->Number->currency($practiceCosts['total'])
                ) ?>
            </small>
        </h3>
        <?php $hasDays = false; ?>
        <?php foreach ($dayNames as $dow => $label): ?>
            <?php $d = ($wizardData['step3']['days'] ?? [])[$dow] ?? []; ?>
            <?php if (!empty($d['enabled'])): ?>
                <?php $hasDays = true; break; ?>
            <?php endif; ?>
        <?php endforeach; ?>

        <?php if (!$hasDays): ?>
            <div class="alert alert-danger"><?= __('No practice days are enabled. Please go back and configure the schedule.') ?></div>
        <?php else: ?>
        <table class="table table-sm table-bordered">
            <caption class="visually-hidden"><?= __('Practice schedule summary') ?></caption>
            <thead><tr>
                <th><?= __('Day') ?></th>
                <th><?= __('Time Slot') ?></th>
                <th><?= __('Cost Type') ?></th>
                <th><?= __('Place Fee') ?></th>
                <th><?= __('Coaching Fee') ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($dayNames as $dow => $label): ?>
            <?php $d = ($wizardData['step3']['days'] ?? [])[$dow] ?? []; ?>
            <?php if (!empty($d['enabled'])): ?>
            <?php foreach ($d['slots'] ?? [] as $slotIdx => $slot): ?>
            <tr>
                <td><?= h($label) ?><?= $slotIdx > 0 ? ' (' . __('slot {0}', $slotIdx + 1) . ')' : '' ?></td>
                <td><?= h($slot['start_time'] ?? '') ?> – <?= h($slot['end_time'] ?? '') ?></td>
                <td><?= ($slot['cost_type'] ?? 'per_hour') === 'unit' ? __('Unit $') : __('$/hr') ?></td>
                <td><?= $this->Number->currency($slot['pool_rental_fee_per_hour'] ?? 0) ?></td>
                <td><?= $this->Number->currency($slot['coaching_fee_per_hour'] ?? 0) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </section>

    <div class="mt-3">
        <?= $this->Form->hidden('_wizard_action', ['value' => 'create', 'id' => 'wizard-action']) ?>
        <button type="submit" class="btn btn-secondary me-2"
                formnovalidate onclick="document.getElementById('wizard-action').value='back'">
            <span class="bi bi-chevron-left" aria-hidden="true"></span>
            <?= __('Back') ?>
        </button>
        <?php if ($hasDays): ?>
        <button type="submit" class="btn btn-success btn-lg">
            <span class="bi bi-check-lg" aria-hidden="true"></span>
            <?= __('Add Practices to Season') ?>
        </button>
        <?php endif; ?>
    </div>

    <?= $this->Form->end() ?>

<?php endif; ?>
