<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var array<string, float> $paymentFees Stripe's cut per registration.
 * @var float $feeTotal
 * @var int $feeUnknown
 * @var \App\Model\Entity\MeetSwimmerRegistration[] $registrations
 * @var array<string,int> $eventCounts   registration_id → event count
 * @var array<string, list<string>> $brokenRules registration_id → the rules it does not follow
 */

use App\Lib\LocalDate;

$this->assign('title', $title ?? '');

$statusBadge = [
    'confirmed' => 'success',
    'pending'   => 'warning',
    'cancelled' => 'danger',
];
$payBadge = [
    'paid'         => 'success',
    'not_required' => 'secondary',
    'pending'      => 'warning',
    'failed'       => 'danger',
];
?>

<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'registrations']) ?>

<div class="d-flex justify-content-end mb-3">
    <a href="<?= h($this->Back->from('/admin/email/campaigns/add?recipient_type=swimmers&meet_id=' . $meet->id)) ?>"
       class="btn btn-sm btn-outline-info">
        <i class="bi bi-envelope me-1"></i><?= __('Email Swimmers') ?>
    </a>
</div>

<?php if ($brokenRules): ?>
<div class="alert alert-warning">
    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
    <?= __n('{0} registration does not follow the registration rules. The rule is named beside it.', '{0} registrations do not follow the registration rules. The rules are named beside each one.', count($brokenRules), count($brokenRules)) ?>
    <?= __('Nothing was changed: ask the swimmer to correct it, or let it stand.') ?>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Registrations & Payments') ?></span>
        <span class="ms-auto">
            <?php if ($feeTotal > 0): ?>
            <span class="badge text-bg-warning me-1"
                  title="<?= __('Stripe kept this much of the registration payments for this meet.') ?>">
                <?= __('{0} in card fees', $this->Number->currency($feeTotal)) ?>
            </span>
            <?php endif; ?>
            <?php if ($feeUnknown > 0): ?>
            <span class="badge text-bg-secondary me-1"
                  title="<?= __('Nobody has asked Stripe what these cost. Run bin/cake backfill_stripe_fees.') ?>">
                <?= __('{0} without a recorded fee', $feeUnknown) ?>
            </span>
            <?php endif; ?>
            <span class="badge text-bg-secondary"><?= __('{0} total', count($registrations)) ?></span>
        </span>
    </div>
    <div class="card-body p-0">
        <?php if (empty($registrations)): ?>
        <p class="text-muted p-3 mb-0"><?= __('No registrations yet.') ?></p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0" id="reg-table">
                <thead class="table-light">
                    <tr>
                        <th><?= __('Swimmer') ?></th>
                        <th><?= __('Email') ?></th>
                        <th class="text-center"><?= __('Events') ?></th>
                        <th class="text-end"><?= __('Total') ?></th>
                        <th class="text-end"><?= __('Card fee') ?></th>
                        <th><?= __('Registration') ?></th>
                        <th><?= __('Payment') ?></th>
                        <th><?= __('Registered') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($registrations as $reg):
                        $swimmer = $reg->meet_swimmer;
                        $regClass = $statusBadge[$reg->registration_status ?? ''] ?? 'secondary';
                        $payClass = $payBadge[$reg->payment_status ?? ''] ?? 'secondary';
                        $events   = $eventCounts[$reg->id] ?? 0;
                    ?>
                    <tr>
                        <td class="fw-semibold">
                            <?= h(($swimmer->first_name ?? '') . ' ' . ($swimmer->last_name ?? '')) ?>
                        </td>
                        <td class="text-muted small"><?= h($swimmer->email ?? '') ?></td>
                        <td class="text-center">
                            <?= $events ?: '—' ?>
                            <?php foreach ($brokenRules[$reg->id] ?? [] as $rule): ?>
                            <div class="small text-danger"><?= h($rule) ?></div>
                            <?php endforeach; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?= $reg->total_amount !== null ? $this->Number->currency((float)$reg->total_amount) : '—' ?>
                        </td>
                        <?php // The club is paid the total less this; a screen showing only
                              // the total says the club received money it never saw. ?>
                        <td class="text-end text-nowrap small">
                            <?php $regFee = $paymentFees[$reg->id] ?? null; ?>
                            <?= $regFee !== null && $regFee > 0
                                ? '<span class="text-danger">− ' . $this->Number->currency($regFee) . '</span>'
                                : '<span class="text-muted">—</span>' ?>
                        </td>
                        <td>
                            <span class="badge text-bg-<?= h($regClass) ?>">
                                <?= h($reg->registration_status ?? '—') ?>
                            </span>
                        </td>
                        <td>
                            <span class="badge text-bg-<?= h($payClass) ?>">
                                <?= h($reg->payment_status ?? '—') ?>
                            </span>
                        </td>
                        <td class="text-muted small text-nowrap">
                            <?= h(LocalDate::moment($reg->created) ?: '—') ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($registrations)): ?>
<script>
// Simple client-side search
(function () {
    var input = document.createElement('input');
    input.type = 'text';
    input.placeholder = <?= json_encode(__('Filter by swimmer name or email…')) ?>;
    input.className = 'form-control form-control-sm mb-2';
    var card = document.querySelector('.card');
    card.parentNode.insertBefore(input, card);
    input.addEventListener('input', function () {
        var q = input.value.toLowerCase();
        document.querySelectorAll('#reg-table tbody tr').forEach(function (row) {
            row.style.display = row.textContent.toLowerCase().includes(q) ? '' : 'none';
        });
    });
}());
</script>
<?php endif; ?>
