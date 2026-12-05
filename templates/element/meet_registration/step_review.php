<?php
/**
 * Review Step — summary of all selections before payment.
 *
 * @var \App\View\AppView $this
 * @var object $meet
 * @var array  $sessions     MeetSession entities (for event label lookup)
 * @var array  $wizardData
 * @var array  $feeBreakdown [['label' => string, 'amount' => float], ...]
 * @var string $wizardBase
 * @var int    $meetId
 * @var int    $reviewStep
 * @var int    $payStep
 * @var string $csrfToken
 */

$step1      = $wizardData['step1'] ?? [];
$step3      = $wizardData['step3'] ?? [];
$totalAmount = array_sum(array_column($feeBreakdown, 'amount'));

// Build a lookup: seId => label (from sessions already loaded for step 3)
$seLabels   = [];
$comboLabels = [];
foreach ($sessions as $session) {
    foreach ($session->meet_session_events ?? [] as $se) {
        $evt = $se->swim_event ?? null;
        $seLabels[$se->id] = $evt ? hd($evt->label ?? "Event #{$se->id}") : "Event #{$se->id}";
    }
    foreach ($session->meet_event_combos ?? [] as $combo) {
        $comboLabels[$combo->id] = hd($combo->name ?? "Combo #{$combo->id}");
    }
}

$seedTimes    = $step3['seed_times'] ?? [];
$selectedSEIds = $step3['session_event_ids'] ?? [];
$selectedComboIds = $step3['combo_ids'] ?? [];
?>

<p class="text-muted small mb-4">
    <?= __('Please review your registration details below. Click "Edit" to go back and make changes, or "Proceed to Payment" when everything looks correct.') ?>
</p>

<!-- ── Section 1: Swimmer Info ───────────────────────────────────────────── -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <strong class="small text-uppercase text-muted"><?= __('Swimmer Information') ?></strong>
        <a href="<?= h($wizardBase) ?>/1" class="btn btn-sm btn-outline-secondary py-0 ms-auto">
            <i class="bi bi-pencil me-1"></i><?= __('Edit') ?>
        </a>
    </div>
    <div class="card-body py-2">
        <dl class="row mb-0 small">
            <dt class="col-sm-4"><?= __('Name') ?></dt>
            <dd class="col-sm-8"><?= h(trim(($step1['first_name'] ?? '') . ' ' . ($step1['last_name'] ?? ''))) ?></dd>

            <?php if (!empty($step1['date_of_birth'])): ?>
            <dt class="col-sm-4"><?= __('Date of Birth') ?></dt>
            <dd class="col-sm-8"><?= h($step1['date_of_birth']) ?></dd>
            <?php endif; ?>

            <?php if (!empty($step1['club_name'])): ?>
            <dt class="col-sm-4"><?= __('Club') ?></dt>
            <dd class="col-sm-8">
                <?= h($step1['club_name']) ?>
                <?php if (!empty($step1['club_code'])): ?>
                <span class="text-muted">(<?= h($step1['club_code']) ?>)</span>
                <?php endif; ?>
            </dd>
            <?php endif; ?>

            <dt class="col-sm-4"><?= __('Email') ?></dt>
            <dd class="col-sm-8"><?= h($wizardData['email'] ?? '') ?></dd>
        </dl>
    </div>
</div>

<!-- ── Section 2: Events ─────────────────────────────────────────────────── -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <strong class="small text-uppercase text-muted"><?= __('Events Selected') ?></strong>
        <a href="<?= h($wizardBase) ?>/3" class="btn btn-sm btn-outline-secondary py-0 ms-auto">
            <i class="bi bi-pencil me-1"></i><?= __('Edit') ?>
        </a>
    </div>
    <div class="card-body py-2">
        <?php if (empty($selectedSEIds) && empty($selectedComboIds)): ?>
        <p class="text-muted small mb-0"><?= __('No events selected.') ?></p>
        <?php else: ?>

        <?php if (!empty($selectedComboIds)): ?>
        <p class="small fw-semibold mb-1"><?= __('Combos') ?></p>
        <ul class="list-unstyled mb-2 small">
            <?php foreach ($selectedComboIds as $cId): ?>
            <li><i class="bi bi-check2 text-success me-1"></i><?= $comboLabels[$cId] ?? "Combo #{$cId}" ?></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>

        <?php if (!empty($selectedSEIds)): ?>
        <p class="small fw-semibold mb-1"><?= __('Individual Events') ?></p>
        <table class="table table-sm table-borderless mb-0">
            <tbody>
            <?php foreach ($selectedSEIds as $seId): ?>
            <tr>
                <td class="py-0 pe-3">
                    <i class="bi bi-check2 text-success me-1"></i>
                    <?= $seLabels[$seId] ?? "Event #{$seId}" ?>
                </td>
                <td class="py-0 text-muted text-end font-monospace" style="white-space:nowrap;min-width:6rem">
                    <?= h(($seedTimes[$seId] ?? '') ?: 'NT') ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <?php endif; ?>
    </div>
</div>


<!-- ── Section 4: Fee Breakdown ─────────────────────────────────────────── -->
<div class="card mb-4">
    <div class="card-header py-2">
        <strong class="small text-uppercase text-muted"><?= __('Fee Summary') ?></strong>
    </div>
    <div class="card-body py-2">
        <table class="table table-sm mb-0">
            <tbody>
            <?php foreach ($feeBreakdown as $line): ?>
            <tr>
                <td><?= h($line['label']) ?></td>
                <td class="text-end"><?= $this->Number->currency($line['amount']) ?></td>
            </tr>
            <?php endforeach; ?>
            <?php if (empty($feeBreakdown)): ?>
            <tr><td colspan="2" class="text-muted small"><?= __('No fees applicable.') ?></td></tr>
            <?php endif; ?>
            </tbody>
            <tfoot class="table-group-divider">
                <tr class="fw-bold">
                    <td><?= __('Total') ?></td>
                    <td class="text-end"><?= $this->Number->currency($totalAmount) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
</div>

<!-- ── Actions ───────────────────────────────────────────────────────────── -->
<form method="post" action="<?= h($wizardBase) ?>/<?= $reviewStep ?>">
    <input type="hidden" name="_csrfToken" value="<?= h($csrfToken) ?>">
    <div class="d-flex gap-2 flex-wrap">
        <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> <?= __('Back') ?>
        </button>
        <button type="submit" name="_wizard_action" value="save_for_later" class="btn btn-outline-secondary">
            <i class="bi bi-floppy me-1"></i> <?= __('Save for Later') ?>
        </button>
        <button type="submit" name="_wizard_action" value="next" class="btn btn-primary ms-auto">
            <?= __('Proceed to Payment') ?> <i class="bi bi-lock me-1"></i>
        </button>
    </div>
</form>
