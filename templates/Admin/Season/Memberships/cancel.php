<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonMembership $membership
 * @var array $context
 * @var array<int, string> $reasons
 * @var array{history: array, refundable: array} $ledger
 * @var int|null $defaultReasonId
 */

use App\Lib\LocalDate;

$this->assign('title', __('Cancel Membership'));

$fees      = $context['fees'];
$practices = $context['practices'];
$money     = $context['money'];
$window    = $context['window'];
$suggested = $context['suggested'];

$recoverable = max(0, round($money['refundable'] - $fees['non_refundable'], 2));
$unusedPct   = round($practices['unused_fraction'] * 100);

$returnTo = (string)$this->getRequest()->getQuery('redirect');
$returnTo = str_starts_with($returnTo, '/') && !str_starts_with($returnTo, '//') ? $returnTo : '';
?>
<div class="mb-3">
    <?= $this->element('admin/back_button', ['default' => '/admin/season/memberships/view/' . $membership->id]) ?>
</div>

<div class="alert alert-warning d-flex align-items-center gap-2">
    <i class="bi bi-exclamation-triangle-fill fs-5" aria-hidden="true"></i>
    <span>
        <?= __('You are about to cancel {0}’s membership for {1}.',
            '<strong>' . hd($membership->user->full_name ?? '—') . '</strong>',
            '<strong>' . hd($membership->season->name ?? '—') . '</strong>') ?>
        <?php if ($money['refundable'] > 0): ?>
        <?= __('They have {0} that could still be refunded — decide below how much to give back.', $this->Number->currency($money['refundable'])) ?>
        <?php endif; ?>
    </span>
</div>

<div class="row g-3">
    <?php /* ── What the fee was made of ── */ ?>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('What they paid for') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <tbody>
                        <tr>
                            <td class="ps-3 text-muted"><?= __('Package') ?></td>
                            <td class="text-end pe-3"><?= hd($membership->season_membership_package->name ?? '—') ?></td>
                        </tr>
                        <tr>
                            <td class="ps-3 text-muted"><?= __('Package fee') ?></td>
                            <td class="text-end pe-3"><?= $this->Number->currency($fees['package_fee']) ?></td>
                        </tr>
                        <?php if ($fees['rebates'] > 0): ?>
                        <tr>
                            <td class="ps-3 text-muted"><?= __('Rebates already applied') ?></td>
                            <td class="text-end pe-3 text-success">− <?= $this->Number->currency($fees['rebates']) ?></td>
                        </tr>
                        <?php endif; ?>
                        <tr class="table-light fw-semibold">
                            <td class="ps-3"><?= __('Total cost') ?></td>
                            <td class="text-end pe-3"><?= $this->Number->currency($fees['total_cost']) ?></td>
                        </tr>
                        <?php if ($fees['governing_body'] > 0): ?>
                        <tr>
                            <td class="ps-3">
                                <?= __('of which governing-body fee') ?>
                                <span class="badge <?= $fees['governing_body_registered'] ? 'text-bg-danger' : 'text-bg-success' ?> ms-1">
                                    <?= $fees['governing_body_registered'] ? __('registered — spent') : __('not registered yet') ?>
                                </span>
                            </td>
                            <td class="text-end pe-3"><?= $this->Number->currency($fees['governing_body']) ?></td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <?php if (!empty($fees['notes'])): ?>
            <div class="card-footer bg-white small text-muted">
                <?php foreach ($fees['notes'] as $note): ?>
                <div><i class="bi bi-info-circle me-1" aria-hidden="true"></i><?= h($note) ?></div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <?php /* ── How much of the season they had ── */ ?>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('How much of the season is left') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <tbody>
                        <tr>
                            <td class="ps-3 text-muted"><?= __('Their season runs') ?></td>
                            <td class="text-end pe-3 small">
                                <?= h($window['start']?->i18nFormat(\IntlDateFormatter::MEDIUM) ?? '—') ?>
                                → <?= h($window['end']?->i18nFormat(\IntlDateFormatter::MEDIUM) ?? '—') ?>
                            </td>
                        </tr>
                        <tr>
                            <td class="ps-3 text-muted"><?= __('Practices in that window') ?></td>
                            <td class="text-end pe-3"><?= (int)$practices['total'] ?></td>
                        </tr>
                        <tr>
                            <td class="ps-3 text-muted"><?= __('Still to come') ?></td>
                            <td class="text-end pe-3 fw-semibold"><?= (int)$practices['remaining'] ?> <span class="text-muted">(<?= $unusedPct ?>%)</span></td>
                        </tr>
                        <tr>
                            <td class="ps-3 text-muted"><?= __('Practices they attended') ?></td>
                            <td class="text-end pe-3"><?= (int)$practices['attended'] ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
            <div class="card-footer bg-white small text-muted">
                <i class="bi bi-info-circle me-1" aria-hidden="true"></i>
                <?= __('Attendance is shown for context only — the suggestion below is based on the practices still to come, which is what the club has yet to deliver.') ?>
            </div>
        </div>
    </div>

    <?php /* ── The money ── */ ?>
    <div class="col-lg-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('What has been paid') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <tbody>
                        <?php foreach ($ledger['history'] as $row): ?>
                        <?php $p = $row['payment']; $isRefund = $p->direction === 'outbound'; ?>
                        <tr>
                            <td class="ps-3 small">
                                <?= h(LocalDate::day($p->created) ?: '—') ?>
                                <?= $this->element('admin/payment_provider_tag', ['provider' => $p->provider]) ?>
                                <span class="text-muted"><?= hd($p->payment_type->name ?? $p->provider ?? '—') ?></span>
                                <?php if ($isRefund): ?><span class="badge text-bg-warning ms-1"><?= __('Refunded') ?></span><?php endif; ?>
                            </td>
                            <td class="text-end pe-3 <?= $isRefund ? 'text-danger' : '' ?>">
                                <?= ($isRefund ? '− ' : '') . $this->Number->currency($row['amount']) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php if (empty($ledger['history'])): ?>
                        <tr><td colspan="2" class="text-center text-muted py-3"><?= __('Nothing has been paid on this membership.') ?></td></tr>
                        <?php endif; ?>
                        <tr class="table-light fw-semibold">
                            <td class="ps-3"><?= __('Net paid') ?></td>
                            <td class="text-end pe-3"><?= $this->Number->currency($money['paid']) ?></td>
                        </tr>
                        <tr>
                            <td class="ps-3 text-muted"><?= __('Still refundable') ?></td>
                            <td class="text-end pe-3"><?= $this->Number->currency($money['refundable']) ?></td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?= $this->Form->create(null, ['url' => $this->request->getRequestTarget()]) ?>
<?= $this->Form->hidden('refund_form_token', ['value' => bin2hex(random_bytes(16))]) ?>
<?php if ($returnTo !== ''): ?>
<?= $this->Form->hidden('redirect', ['value' => $returnTo]) ?>
<?php endif; ?>
<div class="card mt-3">
    <div class="card-header fw-semibold"><?= __('Cancellation') ?></div>
    <div class="card-body">
        <?php if ($money['refundable'] > 0): ?>
        <div class="alert alert-light border small">
            <div class="fw-semibold mb-1"><?= __('Suggested refund: {0}', $this->Number->currency($suggested)) ?></div>
            <?php // Shown as arithmetic rather than a bare figure: the registrar is
                  // meant to judge it, and cannot judge a number with no working. ?>
            <?= __('{0} still refundable − {1} the club cannot recover = {2}, of which {3}% of the season is still to come ({4} of {5} practices).',
                $this->Number->currency($money['refundable']),
                $this->Number->currency($fees['non_refundable']),
                $this->Number->currency($recoverable),
                $unusedPct,
                (int)$practices['remaining'],
                (int)$practices['total']
            ) ?>
            <div class="mt-1"><?= __('Change it to whatever the club decided — this is a starting point, not a rule.') ?></div>
        </div>
        <?php endif; ?>

        <div class="row g-3">
            <div class="col-sm-3">
                <?= $this->Form->control('refund_amount', [
                    'type'  => 'number',
                    'min'   => '0',
                    'max'   => number_format($money['refundable'], 2, '.', ''),
                    'step'  => '0.01',
                    'value' => number_format($suggested, 2, '.', ''),
                    'label' => __('Refund now ($)'),
                    'disabled' => $money['refundable'] <= 0,
                ]) ?>
                <div class="form-text"><?= __('Enter 0 to cancel without refunding anything.') ?></div>
            </div>
            <div class="col-sm-4">
                <?= $this->Form->control('payment_refund_reason_id', [
                    'type'     => 'select',
                    'options'  => $reasons,
                    'empty'    => __('-- No reason given --'),
                    'value'    => $defaultReasonId,
                    'label'    => __('Refund reason'),
                    'required' => false,
                    'disabled' => $money['refundable'] <= 0,
                ]) ?>
            </div>
            <div class="col-sm-5">
                <?= $this->Form->control('notes', [
                    'type'     => 'textarea',
                    'rows'     => 2,
                    'label'    => __('Why is it being cancelled?'),
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="card-footer bg-white d-flex gap-2">
        <button type="submit" class="btn btn-danger"
                data-refundable="<?= $money['refundable'] > 0 ? '1' : '0' ?>">
            <i class="bi bi-x-octagon me-1" aria-hidden="true"></i><?= __('Cancel this membership') ?>
        </button>
        <?= $this->Html->link(__('Never mind'), '/admin/season/memberships/view/' . $membership->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>

<script>
(function () {
    var form = document.querySelector('form[method="post"]');
    if (!form) { return; }
    form.addEventListener('submit', function (e) {
        var amount = form.querySelector('input[name="refund_amount"]');
        var value  = amount && !amount.disabled ? (parseFloat(amount.value) || 0) : 0;
        var msg = value > 0
            ? <?= json_encode(__('Cancel this membership and refund ${0}? Card payments are sent back through the payment provider immediately.')) ?>
                  .replace('{0}', value.toFixed(2))
            : <?= json_encode(__('Cancel this membership without refunding anything?')) ?>;
        if (!window.confirm(msg)) { e.preventDefault(); }
    });
}());
</script>
