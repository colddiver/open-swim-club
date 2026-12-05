<?php
/**
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var array $practiceCosts
 * @var \Cake\ORM\ResultSet $storeProducts
 * @var bool  $editMode
 * @var int|null $seasonId
 */
$editMode = $editMode ?? false;
$seasonId = $seasonId ?? null;
$s1 = $wizardData['step1'] ?? [];
$s2 = $wizardData['step2'] ?? [];
$s3 = $wizardData['step3'] ?? [];
$s4 = $wizardData['step4'] ?? [];
$s5 = $wizardData['step5'] ?? [];
$s6 = $wizardData['step6'] ?? [];
$s7 = $wizardData['step7'] ?? [];
$s8 = $wizardData['step8'] ?? [];

// Build a product name map for the store products review section
$productsMap = [];
if (!empty($storeProducts)) {
    foreach ($storeProducts as $p) {
        $productsMap[$p->id] = $p->name;
    }
}

$locale = $configuredLocales[0] ?? 'en';

$dayNames = [
    1 => __('Monday'),    2 => __('Tuesday'),   3 => __('Wednesday'),
    4 => __('Thursday'),  5 => __('Friday'),    6 => __('Saturday'),  7 => __('Sunday'),
];

// Normalise lookup maps (may be Collection objects from controller)
$clubRolesMap  = is_array($clubRoles)  ? $clubRoles  : (method_exists($clubRoles,  'toArray') ? $clubRoles->toArray()  : []);
$coachRolesMap = is_array($coachRoles) ? $coachRoles : (method_exists($coachRoles, 'toArray') ? $coachRoles->toArray() : []);
$usersMap      = is_array($users)      ? $users      : (method_exists($users,      'toArray') ? $users->toArray()      : []);

// Build a human-readable recurrence label from the new field structure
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
        $offset   = (int)($ev['prac_offset'] ?? 0);
        $ba       = $ev['prac_before_after'] ?? 'after';
        $occ      = $ev['prac_occurrence'] ?? 'all';
        $pracDay  = (int)($ev['prac_day'] ?? 0);
        $period   = $ev['prac_period'] ?? 'month';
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

    // Legacy recurrence_type
    $legacyMap = [
        'after_every_practice'          => __('After every practice'),
        'after_first_practice_of_month' => __('After first practice of each month'),
        'after_last_practice_of_month'  => __('After last practice of each month'),
        'specific_day_of_week'          => __('Every [weekday] (weekly)'),
        'nth_weekday_of_month'          => __('On the Nth [weekday] of each month'),
    ];
    return $legacyMap[$ev['recurrence_type'] ?? ''] ?? ($ev['recurrence_type'] ?? '—');
};
?>
<?= $this->Form->create(null, ['url' => ($wizardBase ?? '/seasons/wizard') . '/8', 'id' => 'wizard-review']) ?>

<div class="alert alert-warning" role="alert">
    <strong><?= $editMode ? __('Please review all information before updating the season.') : __('Please review all information before creating the season.') ?></strong>
    <?= __('Use the Back button or the breadcrumb links above to return to any step and make changes.') ?>
    <?php if ($editMode): ?>
    <br><small class="text-muted"><?= __('Note: Membership packages, store products, and executives/coaches will be replaced. Recurring events are additive by default — see the "Recurring Events Changes" section below for details.') ?></small>
    <?php endif; ?>
</div>

<!-- Step 1: Basic Info -->
<section>
    <h3>
        <?= __('Basic Information') ?>
        <?= $this->Html->link(__('Edit'), ($wizardBase ?? '/seasons/wizard') . '/1', ['class' => 'btn btn-sm btn-secondary float-end']) ?>
    </h3>
    <table class="table table-sm table-bordered">
        <caption class="visually-hidden"><?= __('Basic season information') ?></caption>
        <tbody>
            <?php foreach ($configuredLocales as $reviewLocale): ?>
            <tr><th scope="row" class="col-md-3"><?= __('Season Name') ?> (<?= strtoupper(h($reviewLocale)) ?>)</th><td><?= h($s1['_translations'][$reviewLocale]['name'] ?? '') ?></td></tr>
            <?php endforeach; ?>
            <tr><th scope="row"><?= __('Start Date') ?></th><td><?= h($s1['start_date'] ?? '') ?></td></tr>
            <tr><th scope="row"><?= __('End Date') ?></th><td><?= h($s1['end_date'] ?? '') ?></td></tr>
            <tr><th scope="row"><?= __('Liability Waiver') ?></th><td><?= !empty($s1['club_liability_waiver_id']) ? __('Waiver #{0}', h($s1['club_liability_waiver_id'])) : __('None') ?></td></tr>
        </tbody>
    </table>
</section>

<!-- Step 2: Fee Schedules -->
<?php $s2FeeTypes = []; foreach ($feeTypes ?? [] as $ft) { $s2FeeTypes[$ft->id] = $ft->translation('en')->description ?? $ft->description ?? $ft->code; } ?>
<section>
    <h3>
        <?= __('Fee Schedules') ?>
        <?= $this->Html->link(__('Edit'), ($wizardBase ?? '/seasons/wizard') . '/2', ['class' => 'btn btn-sm btn-secondary float-end']) ?>
    </h3>
    <?php $s2Fees = $s2['fees'] ?? []; ?>
    <?php if (!empty($s2Fees)): ?>
    <table class="table table-sm table-bordered">
        <caption class="visually-hidden"><?= __('Fee schedule summary') ?></caption>
        <thead><tr><th><?= __('Fee Type') ?></th><th class="text-end"><?= __('Amount') ?></th></tr></thead>
        <tbody>
        <?php foreach ($s2Fees as $fee): ?>
        <tr>
            <td><?= h($s2FeeTypes[$fee['fee_type_id'] ?? ''] ?? ('ID ' . ($fee['fee_type_id'] ?? '?'))) ?></td>
            <td class="text-end"><?= $this->Number->currency($fee['amount'] ?? 0) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="text-muted small"><?= __('No fee schedules defined.') ?></p>
    <?php endif; ?>
</section>

<!-- Step 3: Practices -->
<section>
    <h3>
        <?= __('Practice Schedule') ?> — <?= __('Total: {0} practices, estimated cost {1}', $practiceCosts['practices'], $this->Number->currency($practiceCosts['total'])) ?>
        <?= $this->Html->link(__('Edit'), ($wizardBase ?? '/seasons/wizard') . '/3', ['class' => 'btn btn-sm btn-secondary float-end']) ?>
    </h3>
    <table class="table table-sm table-bordered">
        <caption class="visually-hidden"><?= __('Practice schedule summary') ?></caption>
        <thead><tr>
            <th><?= __('Day') ?></th>
            <th><?= __('Slots') ?></th>
            <th><?= __('Cost Type') ?></th>
            <th><?= __('Place Fee') ?></th>
            <th><?= __('Coaching Fee') ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($dayNames as $dow => $label): ?>
        <?php $d = ($s3['days'] ?? [])[$dow] ?? []; ?>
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
</section>

<?php if ($editMode): ?>
<?php
    $pi                   = $practiceImpact ?? [];
    $regenEnabled         = !empty($pi['regen_enabled']);
    $needDeleteConfirm    = $regenEnabled && ($pi['future_unprotected'] ?? 0) > 0;
    $needCreateConfirm    = $regenEnabled && ($pi['new_total'] ?? 0) > 0;
    $anyConfirmRequired   = $needDeleteConfirm || $needCreateConfirm;
?>
<section>
    <h3 class="d-flex align-items-center gap-2">
        <?php if ($regenEnabled): ?>
        <span class="badge bg-danger"><i class="bi bi-exclamation-triangle-fill"></i></span>
        <?= __('Practice Schedule Changes — Action Required') ?>
        <?php else: ?>
        <span class="badge bg-secondary"><i class="bi bi-info-circle"></i></span>
        <?= __('Practice Schedule Changes') ?>
        <?php endif; ?>
        <?= $this->Html->link(__('Edit'), ($wizardBase ?? '/seasons/wizard') . '/3', ['class' => 'btn btn-sm btn-secondary float-end']) ?>
    </h3>

    <?php if ($regenEnabled): ?>
    <?php
        $fromLabel = match($pi['from_label'] ?? 'today') {
            'season_start' => __('Season start ({0})', h($s1['start_date'] ?? '')),
            'custom'       => __('Custom date: {0}', h($pi['from_date'] ?? '')),
            default        => __('Today ({0})', h($pi['from_date'] ?? date('Y-m-d'))),
        };
    ?>
    <div class="card border-danger mb-3">
        <div class="card-header bg-danger text-white fw-semibold">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <?= __('Schedule regeneration is ON — starting from: {0}', $fromLabel) ?>
        </div>
        <div class="card-body">
            <div class="row g-3 mb-3">

                <!-- Deletions -->
                <div class="col-md-6">
                    <div class="card h-100 border-danger-subtle">
                        <div class="card-body">
                            <h5 class="card-title text-danger h6">
                                <i class="bi bi-trash-fill me-1"></i><?= __('What will be DELETED') ?>
                            </h5>
                            <?php if (($pi['future_unprotected'] ?? 0) > 0): ?>
                            <p class="mb-1">
                                <span class="fs-4 fw-bold text-danger"><?= $pi['future_unprotected'] ?></span>
                                <?= __('future practice(s) will be <strong>permanently deleted</strong>.') ?>
                            </p>
                            <p class="small text-muted mb-1">
                                <?= __('These are unprotected practices from {0} through {1}.', h($pi['from_date'] ?? ''), h($s1['end_date'] ?? '')) ?>
                            </p>
                            <?php else: ?>
                            <p class="text-success mb-1"><i class="bi bi-check-circle-fill me-1"></i><?= __('No existing practices will be deleted.') ?></p>
                            <?php endif; ?>

                            <?php if (($pi['future_protected'] ?? 0) > 0): ?>
                            <div class="alert alert-success py-1 px-2 mb-0 small">
                                <i class="bi bi-shield-fill-check me-1"></i>
                                <strong><?= $pi['future_protected'] ?></strong>
                                <?= __('practice(s) have attendance or coach data and will NOT be deleted.') ?>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Creations -->
                <div class="col-md-6">
                    <div class="card h-100 border-success-subtle">
                        <div class="card-body">
                            <h5 class="card-title text-success h6">
                                <i class="bi bi-plus-circle-fill me-1"></i><?= __('What will be CREATED') ?>
                            </h5>
                            <?php if (($pi['new_total'] ?? 0) > 0): ?>
                            <p class="mb-1">
                                <span class="fs-4 fw-bold text-success"><?= $pi['new_total'] ?></span>
                                <?= __('new practice(s) will be <strong>created</strong>.') ?>
                            </p>
                            <p class="small text-muted mb-1"><?= __('From {0} through {1}:', h($pi['from_date'] ?? ''), h($s1['end_date'] ?? '')) ?></p>
                            <?php if (!empty($pi['new_by_day'])): ?>
                            <ul class="small mb-0">
                                <?php foreach ($pi['new_by_day'] as $dayInfo): ?>
                                <li>
                                    <strong><?= h($dayInfo['label']) ?></strong>:
                                    <?= h(implode(', ', $dayInfo['slot_times'])) ?>
                                    — <?= $dayInfo['occurrences'] ?> <?= __('week(s)') ?>
                                    × <?= $dayInfo['slot_count'] ?> <?= __('slot(s)') ?>
                                    = <strong><?= $dayInfo['total'] ?></strong> <?= __('practice(s)') ?>
                                </li>
                                <?php endforeach; ?>
                            </ul>
                            <?php endif; ?>
                            <?php else: ?>
                            <p class="text-muted mb-0 small"><?= __('No practices would be created — no active days are defined in the schedule above.') ?></p>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Confirmation checkboxes -->
            <?php if ($anyConfirmRequired): ?>
            <div class="card border-warning bg-warning-subtle">
                <div class="card-body">
                    <p class="fw-bold mb-2">
                        <i class="bi bi-hand-index-fill me-1"></i>
                        <?= __('You must confirm the following before the Update button becomes available:') ?>
                    </p>
                    <?php if ($needDeleteConfirm): ?>
                    <div class="form-check mb-2">
                        <input class="form-check-input regen-confirm" type="checkbox" id="confirm-delete" value="1">
                        <label class="form-check-label" for="confirm-delete">
                            <strong class="text-danger">
                                <?= __('I understand that {0} practice(s) will be permanently deleted and this action cannot be undone.', $pi['future_unprotected']) ?>
                            </strong>
                        </label>
                    </div>
                    <?php endif; ?>
                    <?php if ($needCreateConfirm): ?>
                    <div class="form-check mb-0">
                        <input class="form-check-input regen-confirm" type="checkbox" id="confirm-create" value="1">
                        <label class="form-check-label" for="confirm-create">
                            <?= __('I confirm that {0} new practice(s) will be created starting from {1}.', $pi['new_total'], h($pi['from_date'] ?? '')) ?>
                        </label>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php else: ?>
    <div class="alert alert-info mb-3">
        <i class="bi bi-info-circle me-1"></i>
        <?= __('Practice schedule regeneration is OFF — existing practices will not be changed.') ?>
        <a href="<?= ($wizardBase ?? '/seasons/wizard') . '/3' ?>" class="alert-link ms-1"><?= __('Go to Step 3 to enable it.') ?></a>
    </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<!-- Recurring Events Changes (edit mode) -->
<?php if ($editMode): ?>
<?php
    $ei                     = $eventImpact ?? [];
    $evAnyRegen             = !empty($ei['any_regen_enabled']);
    $evTotalUnprotected     = $ei['total_future_unprotected'] ?? 0;
    $evTotalNew             = $ei['total_new'] ?? 0;
    $evGroupImpacts         = $ei['groups'] ?? [];
    $evNeedDeleteConfirm    = $evAnyRegen && $evTotalUnprotected > 0;
    $evNeedCreateConfirm    = $evAnyRegen && $evTotalNew > 0;
?>
<section>
    <h3 class="d-flex align-items-center gap-2">
        <?php if ($evAnyRegen): ?>
        <span class="badge bg-danger"><i class="bi bi-exclamation-triangle-fill"></i></span>
        <?= __('Recurring Events Changes — Action Required') ?>
        <?php else: ?>
        <span class="badge bg-secondary"><i class="bi bi-info-circle"></i></span>
        <?= __('Recurring Events Changes') ?>
        <?php endif; ?>
        <?= $this->Html->link(__('Edit'), ($wizardBase ?? '/seasons/wizard') . '/5', ['class' => 'btn btn-sm btn-secondary float-end']) ?>
    </h3>

    <?php if ($evAnyRegen): ?>
    <div class="card border-danger mb-3">
        <div class="card-header bg-danger text-white fw-semibold">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <?= __('Event schedule changes are ON for the following groups:') ?>
        </div>
        <div class="card-body p-0">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th><?= __('Event Group') ?></th>
                        <th><?= __('From') ?></th>
                        <th class="text-center text-danger"><?= __('Delete') ?></th>
                        <th class="text-center text-success"><?= __('Create') ?></th>
                        <th><?= __('Protected (kept)') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($evGroupImpacts as $gi): ?>
                <?php if (empty($gi['regen_enabled'])) continue; ?>
                <?php
                    $gFromLabel = match($gi['from_label'] ?? 'today') {
                        'season_start' => __('Season start'),
                        'custom'       => __('Custom: {0}', h($gi['from_date'] ?? '')),
                        default        => __('Today ({0})', h($gi['from_date'] ?? '')),
                    };
                ?>
                <tr>
                    <td class="fw-semibold"><?= h($gi['name']) ?></td>
                    <td class="small"><?= $gFromLabel ?></td>
                    <td class="text-center">
                        <?php if ($gi['future_unprotected'] > 0): ?>
                        <span class="fw-bold text-danger"><?= $gi['future_unprotected'] ?></span>
                        <?php else: ?>
                        <span class="text-success">0</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <span class="fw-bold text-success"><?= $gi['new_total'] ?></span>
                    </td>
                    <td class="small text-muted">
                        <?= $gi['future_protected'] > 0 ? $gi['future_protected'] . ' ' . __('kept') : '—' ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
                <?php if ($evTotalUnprotected > 0 || $evTotalNew > 0): ?>
                <tfoot class="table-light fw-semibold">
                    <tr>
                        <td colspan="2"><?= __('Total') ?></td>
                        <td class="text-center text-danger"><?= $evTotalUnprotected ?></td>
                        <td class="text-center text-success"><?= $evTotalNew ?></td>
                        <td></td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>

    <!-- Confirmation checkboxes -->
    <?php if ($evNeedDeleteConfirm || $evNeedCreateConfirm): ?>
    <div class="card border-warning bg-warning-subtle mb-3">
        <div class="card-body">
            <p class="fw-bold mb-2">
                <i class="bi bi-hand-index-fill me-1"></i>
                <?= __('You must confirm the following before the Update button becomes available:') ?>
            </p>
            <?php if ($evNeedDeleteConfirm): ?>
            <div class="form-check mb-2">
                <input class="form-check-input regen-confirm" type="checkbox" id="ev-confirm-delete" value="1">
                <label class="form-check-label" for="ev-confirm-delete">
                    <strong class="text-danger">
                        <?= __('I understand that {0} event(s) will be permanently deleted across the groups above, and this cannot be undone.', $evTotalUnprotected) ?>
                    </strong>
                </label>
            </div>
            <?php endif; ?>
            <?php if ($evNeedCreateConfirm): ?>
            <div class="form-check mb-0">
                <input class="form-check-input regen-confirm" type="checkbox" id="ev-confirm-create" value="1">
                <label class="form-check-label" for="ev-confirm-create">
                    <?= __('I confirm that {0} new event(s) will be created as shown above.', $evTotalNew) ?>
                </label>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php else: ?>
    <div class="alert alert-info mb-3">
        <i class="bi bi-info-circle me-1"></i>
        <?= __('No event schedule changes are active. New event templates defined in Step 5 will be added alongside existing ones.') ?>
        <a href="<?= ($wizardBase ?? '/seasons/wizard') . '/5' ?>" class="alert-link ms-1"><?= __('Go to Step 5 to redefine a schedule.') ?></a>
    </div>
    <?php endif; ?>
</section>
<?php endif; ?>

<!-- Step 4: Membership -->
<section>
    <h3>
        <?= __('Membership Fees & Packages') ?>
        <?= $this->Html->link(__('Edit'), ($wizardBase ?? '/seasons/wizard') . '/4', ['class' => 'btn btn-sm btn-secondary float-end']) ?>
    </h3>
    <?php $packages = $s4['packages'] ?? []; ?>
    <?php if (!empty($packages)): ?>
    <h4><?= __('Membership Packages ({0})', count($packages)) ?></h4>
    <table class="table table-sm table-bordered">
        <caption class="visually-hidden"><?= __('Membership packages') ?></caption>
        <thead><tr>
            <?php foreach ($configuredLocales as $reviewLocale): ?>
            <th><?= __('Name') ?> (<?= strtoupper(h($reviewLocale)) ?>)</th>
            <?php endforeach; ?>
            <th><?= __('Available To') ?></th>
            <th><?= __('Available From') ?></th>
            <th><?= __('Available Until') ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($packages as $pkg): ?>
        <?php if (empty($pkg['_translations'][$locale]['name'] ?? '')) continue; ?>
        <tr>
            <?php foreach ($configuredLocales as $reviewLocale): ?>
            <td><?= h($pkg['_translations'][$reviewLocale]['name'] ?? '') ?></td>
            <?php endforeach; ?>
            <td><?= ($pkg['is_for_new_swimmers'] ?? '') === '1' ? __('New only') : (($pkg['is_for_new_swimmers'] ?? '') === '0' ? __('Returning only') : __('All')) ?></td>
            <td><?= h($pkg['available_start_date'] ?? '') ?></td>
            <td><?= h($pkg['available_end_date'] ?? '') ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>
</section>

<!-- Step 5: Events -->
<?php $eventTemplates = $s5['events'] ?? []; ?>
<?php if (!empty($eventTemplates)): ?>
<section>
    <h3>
        <?= __('Recurring Events ({0})', count($eventTemplates)) ?>
        <?= $this->Html->link(__('Edit'), ($wizardBase ?? '/seasons/wizard') . '/5', ['class' => 'btn btn-sm btn-secondary float-end']) ?>
    </h3>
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
            <td><?= h($ev['_translations'][$locale]['name'] ?? '') ?></td>
            <td><?= h($ev['start_time'] ?? '') ?> – <?= h($ev['end_time'] ?? '') ?></td>
            <td><?= h($buildRecurrenceLabel($ev)) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
</section>
<?php endif; ?>

<!-- Step 6: Club Executives & Coaches -->
<section>
    <h3>
        <?= __('Club Executives & Coaches') ?>
        <?= $this->Html->link(__('Edit'), ($wizardBase ?? '/seasons/wizard') . '/6', ['class' => 'btn btn-sm btn-secondary float-end']) ?>
    </h3>
    <?php $executives = $s6['executives'] ?? []; ?>
    <?php if (!empty($executives)): ?>
    <h4><?= __('Club Executives ({0})', count($executives)) ?></h4>
    <table class="table table-sm table-bordered">
        <caption class="visually-hidden"><?= __('Club executives summary') ?></caption>
        <thead><tr>
            <th><?= __('Role') ?></th>
            <th><?= __('Executive') ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($executives as $exec): ?>
        <?php if (empty($exec['user_id']) || empty($exec['club_role_id'])) continue; ?>
        <tr>
            <td><?= h($clubRolesMap[$exec['club_role_id']] ?? $exec['club_role_id']) ?></td>
            <td><?= h($usersMap[$exec['user_id']] ?? $exec['user_id']) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="text-muted"><?= __('No executives added.') ?></p>
    <?php endif; ?>

    <?php $coaches = $s6['coaches'] ?? []; ?>
    <?php if (!empty($coaches)): ?>
    <h4><?= __('Coaches ({0})', count($coaches)) ?></h4>
    <table class="table table-sm table-bordered">
        <caption class="visually-hidden"><?= __('Coaches summary') ?></caption>
        <thead><tr>
            <th><?= __('Role') ?></th>
            <th><?= __('Coach') ?></th>
            <th><?= __('Fee') ?></th>
        </tr></thead>
        <tbody>
        <?php foreach ($coaches as $coachData): ?>
        <?php if (empty($coachData['user_id'])) continue; ?>
        <tr>
            <td><?= h($coachRolesMap[$coachData['coach_role_id'] ?? ''] ?? '') ?></td>
            <td><?= h($usersMap[$coachData['user_id']] ?? $coachData['user_id']) ?></td>
            <td><?= $this->Number->currency($coachData['fee'] ?? 0) ?></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php else: ?>
    <p class="text-muted"><?= __('No coaches added.') ?></p>
    <?php endif; ?>
</section>

<!-- Step 7: Store Products -->
<section>
    <h3>
        <?= __('Store Products') ?>
        <?= $this->Html->link(__('Edit'), ($wizardBase ?? '/seasons/wizard') . '/7', ['class' => 'btn btn-sm btn-secondary float-end']) ?>
    </h3>
    <?php
    $regularIds = array_filter((array)($s7['regular_product_ids'] ?? []));
    $groupIds   = array_filter((array)($s7['group_product_ids']   ?? []));
    $deadline   = $s7['deadline'] ?? '';
    ?>
    <?php if (empty($regularIds) && empty($groupIds)): ?>
    <p class="text-muted small"><?= __('No store products selected.') ?></p>
    <?php else: ?>
    <?php if (!empty($regularIds)): ?>
    <h4 class="h6"><i class="bi bi-cart me-1"></i><?= __('Regular Orders') ?></h4>
    <ul class="small mb-2">
        <?php foreach ($regularIds as $pid): ?>
        <li><?= h($productsMap[$pid] ?? __('Product #{0}', $pid)) ?></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php if (!empty($groupIds)): ?>
    <h4 class="h6"><i class="bi bi-people me-1"></i><?= __('Group Orders') ?>
        <?php if ($deadline): ?><small class="text-muted fw-normal ms-1">(<?= __('deadline:') ?> <?= h(str_replace('T', ' ', $deadline)) ?>)</small><?php endif; ?>
    </h4>
    <ul class="small mb-2">
        <?php foreach ($groupIds as $pid): ?>
        <li><?= h($productsMap[$pid] ?? __('Product #{0}', $pid)) ?></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php endif; ?>
</section>

<?php
// Default widget name from first non-empty locale
$existingSeasonWidget = $existingSeasonWidget ?? null;
$defaultWidgetName = '';
foreach ($configuredLocales as $rl) {
    if (!empty($s1['_translations'][$rl]['name'])) {
        $defaultWidgetName = $s1['_translations'][$rl]['name'];
        break;
    }
}
$createWidget   = !empty($s8['create_widget']);
$widgetName     = $s8['widget_name']      ?? $defaultWidgetName;
$widgetIsActive = isset($s8['widget_is_active']) ? !empty($s8['widget_is_active']) : true;
?>
<!-- Jumbotron Widget Option -->
<div class="card mb-3 border-info mt-4">
    <div class="card-header fw-semibold text-info-emphasis bg-info-subtle d-flex align-items-center gap-2">
        <i class="bi bi-layout-text-window-reverse"></i>
        <?= __('Jumbotron Widget (optional)') ?>
    </div>
    <div class="card-body">
        <?php if ($existingSeasonWidget): ?>
        <p class="mb-2">
            <i class="bi bi-check-circle-fill text-success"></i>
            <?= __('This season already has a widget:') ?>
            <strong><?= h($existingSeasonWidget->name) ?></strong>
        </p>
        <a href="/admin/widgets/edit/<?= (int)$existingSeasonWidget->id ?>" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-pencil"></i> <?= __('Manage widget') ?>
        </a>
        <?php else: ?>
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="create_widget" id="create-widget" value="1"
                   <?= $createWidget ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold" for="create-widget">
                <?= __('Create and publish a jumbotron widget for this season') ?>
            </label>
            <div class="form-text">
                <?= __('Generates a hero section on your public site with the season name and key details.') ?>
            </div>
        </div>
        <div id="widget-options" <?= $createWidget ? '' : 'style="display:none"' ?>>
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label small" for="widget-name"><?= __('Widget Name') ?></label>
                    <input type="text" name="widget_name" id="widget-name" class="form-control form-control-sm"
                           value="<?= h($widgetName) ?>" placeholder="<?= h($defaultWidgetName) ?>">
                    <div class="form-text"><?= __('Internal admin name — not shown publicly.') ?></div>
                </div>
                <div class="col-md-4 d-flex align-items-end pb-1">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="widget_is_active" id="widget-is-active" value="1"
                               <?= $widgetIsActive ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="widget-is-active">
                            <?= __('Activate immediately') ?>
                        </label>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>
<?php if (!$existingSeasonWidget): ?>
<script>
(function () {
    var cb = document.getElementById('create-widget');
    var opts = document.getElementById('widget-options');
    if (cb) cb.addEventListener('change', function () {
        opts.style.display = this.checked ? '' : 'none';
    });
}());
</script>
<?php endif; ?>

<div class="mt-3 d-flex align-items-center gap-2 flex-wrap">
    <?= $this->Form->hidden('_wizard_action', ['value' => $editMode ? 'update' : 'create', 'id' => 'wizard-action']) ?>
    <button type="submit" class="btn btn-secondary"
            formnovalidate onclick="document.getElementById('wizard-action').value='back'">
        <span class="bi bi-chevron-left" aria-hidden="true"></span>
        <?= __('Back') ?>
    </button>
    <button type="submit" class="btn btn-success btn-lg" id="wizard-submit-btn">
        <span class="bi bi-check-lg" aria-hidden="true"></span>
        <?= $editMode ? __('Update Season') : __('Create Season') ?>
    </button>
    <span id="submit-blocked-msg" class="text-danger small d-none">
        <i class="bi bi-lock-fill me-1"></i><?= __('Check all confirmation boxes above to enable this button.') ?>
    </span>
</div>
<?= $this->Form->end() ?>

<script>
(function () {
    'use strict';
    var confirms  = document.querySelectorAll('.regen-confirm');
    var submitBtn = document.getElementById('wizard-submit-btn');
    var blockedMsg = document.getElementById('submit-blocked-msg');
    if (!submitBtn) return;

    function updateSubmit() {
        var allChecked = Array.from(confirms).every(function (cb) { return cb.checked; });
        submitBtn.disabled = !allChecked;
        if (blockedMsg) blockedMsg.classList.toggle('d-none', allChecked);
    }

    if (confirms.length) {
        confirms.forEach(function (cb) { cb.addEventListener('change', updateSubmit); });
        updateSubmit(); // set initial disabled state
    }
}());
</script>
