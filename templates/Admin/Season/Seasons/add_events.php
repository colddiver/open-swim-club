<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var array $wizardData
 * @var string $wizardBase
 * @var int $step
 * @var \Cake\Collection\CollectionInterface $eventTypes
 * @var array $configuredLocales
 */
$this->assign('title', __('Add Events — {0}', hd($season->name ?? '')));

$locale   = $configuredLocales[0] ?? 'en';
$dayNames = [
    1 => __('Monday'),    2 => __('Tuesday'),   3 => __('Wednesday'),
    4 => __('Thursday'),  5 => __('Friday'),    6 => __('Saturday'),  7 => __('Sunday'),
];

// Build recurrence label (mirrors step7 logic)
$buildRecurrenceLabel = function (array $ev) use ($dayNames): string {
    $mode = $ev['recurrence_mode'] ?? null;

    if ($mode === 'standard') {
        $freq     = $ev['std_frequency'] ?? 'weekly';
        $interval = max(1, (int)($ev['std_interval'] ?? 1));
        $stdDays  = array_map('intval', (array)($ev['std_days'] ?? []));
        $unitMap  = ['daily' => __('day(s)'), 'weekly' => __('week(s)'), 'monthly' => __('month(s)'), 'yearly' => __('year(s)')];
        $label    = __('Every {0} {1}', $interval, $unitMap[$freq] ?? $freq);
        if ($stdDays) {
            $dayLabels = array_map(fn($d) => $dayNames[$d] ?? $d, $stdDays);
            $label    .= ' ' . __('on {0}', implode(', ', $dayLabels));
        }
        return $label;
    }

    if ($mode === 'practice') {
        $offset    = (int)($ev['prac_offset'] ?? 0);
        $ba        = $ev['prac_before_after'] ?? 'after';
        $occ       = $ev['prac_occurrence'] ?? 'all';
        $pracDay   = (int)($ev['prac_day'] ?? 0);
        $period    = $ev['prac_period'] ?? 'month';
        $occMap    = ['all' => __('every'), 'first' => __('first'), 'last' => __('last')];
        $baMap     = ['before' => __('before'), 'after' => __('after')];
        $periodMap = ['week' => __('week'), 'month' => __('month'), 'year' => __('year')];
        $dayStr    = $pracDay > 0 ? ($dayNames[$pracDay] ?? '') . ' ' : '';
        if ($offset === 0) {
            $label = __('On the {0} {1}practice', $occMap[$occ] ?? $occ, $dayStr);
        } else {
            $unit  = $offset === 1 ? __('day') : __('days');
            $label = __('{0} {1} {2} the {3} {4}practice', $offset, $unit, $baMap[$ba] ?? $ba, $occMap[$occ] ?? $occ, $dayStr);
        }
        if ($occ !== 'all') {
            $label .= ' ' . __('of every {0}', $periodMap[$period] ?? $period);
        }
        return $label;
    }

    $legacyMap = [
        'after_every_practice'          => __('After every practice'),
        'after_first_practice_of_month' => __('After first practice of each month'),
        'after_last_practice_of_month'  => __('After last practice of each month'),
    ];
    return $legacyMap[$ev['recurrence_type'] ?? ''] ?? ($ev['recurrence_type'] ?? '—');
};
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="mb-0"><?= __('Add Recurring Events to {0}', hd($season->name ?? '')) ?></h1>
    <?= $this->Html->link(
        '<i class="bi bi-x-lg" aria-hidden="true"></i> ' . __('Cancel'),
        '/admin/season/seasons/view/' . $season->id,
        ['class' => 'btn btn-outline-secondary', 'escape' => false]
    ) ?>
</div>

<!-- Step indicator -->
<nav aria-label="<?= __('Mini-wizard progress') ?>">
    <ol class="breadcrumb mb-3">
        <li class="breadcrumb-item <?= $step === 1 ? 'active fw-semibold' : 'text-muted' ?>">
            <?= __('1. Recurring Events') ?>
        </li>
        <li class="breadcrumb-item <?= $step === 2 ? 'active fw-semibold' : 'text-muted' ?>">
            <?= __('2. Review & Confirm') ?>
        </li>
    </ol>
</nav>

<?php if ($step === 1): ?>

    <?= $this->element('season_wizard/step5', [
        'wizardData'    => $wizardData,
        'eventTypes'    => $eventTypes,
        'wizardBase'    => $wizardBase,
        'wizardStep'    => 1,
        'nextStepLabel' => __('Review Events'),
    ]) ?>

<?php elseif ($step === 2): ?>

    <div class="alert alert-warning" role="alert">
        <strong><?= __('Please review the recurring events before adding.') ?></strong>
        <?= __('Use the Back button to make changes.') ?>
    </div>

    <?= $this->Form->create(null, ['url' => $wizardBase . '/2', 'id' => 'review-form']) ?>

    <?php $eventTemplates = $wizardData['step5']['events'] ?? []; ?>
    <?php $hasEvents = false; ?>
    <?php foreach ($eventTemplates as $ev): ?>
        <?php if (!empty($ev['_translations'][$locale]['name'] ?? '')): ?>
            <?php $hasEvents = true; break; ?>
        <?php endif; ?>
    <?php endforeach; ?>

    <?php if (!$hasEvents): ?>
        <div class="alert alert-danger"><?= __('No events were configured. Please go back and add at least one recurring event.') ?></div>
    <?php else: ?>
    <section class="mb-4">
        <h3><?= __('Recurring Events ({0})', count($eventTemplates)) ?></h3>
        <table class="table table-sm table-bordered">
            <caption class="visually-hidden"><?= __('Recurring events summary') ?></caption>
            <thead><tr>
                <th><?= __('Name') ?></th>
                <th><?= __('Time') ?></th>
                <th><?= __('Recurrence') ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($eventTemplates as $ev): ?>
            <?php if (empty($ev['_translations'][$locale]['name'] ?? '')) continue; ?>
            <tr>
                <td><?= h($ev['_translations'][$locale]['name']) ?></td>
                <td><?= h($ev['start_time'] ?? '') ?> – <?= h($ev['end_time'] ?? '') ?></td>
                <td><?= h($buildRecurrenceLabel($ev)) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </section>
    <?php endif; ?>

    <div class="mt-3">
        <?= $this->Form->hidden('_wizard_action', ['value' => 'create', 'id' => 'wizard-action']) ?>
        <button type="submit" class="btn btn-secondary me-2"
                formnovalidate onclick="document.getElementById('wizard-action').value='back'">
            <span class="bi bi-chevron-left" aria-hidden="true"></span>
            <?= __('Back') ?>
        </button>
        <?php if ($hasEvents): ?>
        <button type="submit" class="btn btn-success btn-lg">
            <span class="bi bi-check-lg" aria-hidden="true"></span>
            <?= __('Add Events to Season') ?>
        </button>
        <?php endif; ?>
    </div>

    <?= $this->Form->end() ?>

<?php endif; ?>
