<?php
/**
 * A membership's payments: every payment and refund, recording money received by
 * hand, refunding, and deleting a manual payment that was entered by mistake.
 *
 * Shared by the membership's view and edit screens. The edit screen renders it
 * after its own form has closed: the refund and delete forms in here would
 * otherwise be nested inside it, and the browser discards a nested form.
 *
 * @var \App\View\AppView $this
 * @var bool $isSuperuser Set for every page (AppController).
 * @var \App\Model\Entity\SeasonMembership $membership
 * @var array{history: array, refundable: array} $ledger
 * @var float $totalPaid
 * @var float $amountDue
 * @var array<string, string> $paymentMethods
 * @var array<int, string> $refundReasons
 * @var bool $booksClosed
 * @var array{locked: bool, explicit: bool, at: ?object, reason: string} $lockState
 * @var string $returnTo local path the money actions send the registrar back to, or '' for the view screen
 * @var array<string, string|null> $deleteBlockers payment id => why it cannot be deleted (null: it can); manual payments only
 */

use App\Lib\LocalDate;

?>
<?php
// Money in and money back out, on the screen the registrar is already on.
// Cash and cheques arrive by hand and have to be typed in; a refund goes
// back through the processor when one took it, and is recorded as done at
// the bank when it wasn't.
$canTakeMoney = !($membership->is_cancelled ?? false) && !$booksClosed;

// Past this, the provider will refuse a refund and the club sends a cheque
// instead, so offering the automatic one would be offering a failure.
$refundWindowDays = 180;
?>
<?php if ($booksClosed): ?>
<div class="alert alert-secondary d-flex align-items-start gap-2 mb-3">
    <i class="bi bi-lock-fill fs-5" aria-hidden="true"></i>
    <span>
        <strong><?= __('This season’s accounts are closed.') ?></strong>
        <?= h($lockState['reason'] ?? '') ?>
        <?= __('Payments, refunds and cancellations are read-only here. An administrator can reopen the season from its Finances tab.') ?>
    </span>
</div>
<?php endif; ?>
<div class="col-12" id="payments">
    <div class="card">
        <div class="card-header d-flex align-items-center">
            <span class="fw-semibold"><?= __('Payments') ?></span>
            <?php if ($canTakeMoney): ?>
            <button class="btn btn-sm btn-outline-success ms-auto" type="button"
                    data-bs-toggle="collapse" data-bs-target="#record-payment"
                    aria-expanded="false" aria-controls="record-payment">
                <i class="bi bi-cash-stack me-1" aria-hidden="true"></i><?= __('Record a Payment') ?>
            </button>
            <?php endif; ?>
        </div>

        <?php if ($canTakeMoney): ?>
        <div class="collapse border-bottom" id="record-payment">
            <div class="card-body bg-light-subtle">
                <?= $this->Form->create(null, ['url' => '/admin/season/memberships/record-payment/' . $membership->id]) ?>
                <?php // The payment this form makes, named now: pressed twice, it is still one payment. ?>
                <?= $this->Form->hidden('entry_id', ['value' => \Cake\Utility\Text::uuid()]) ?>
                <?php if ($returnTo !== ''): ?>
                <?= $this->Form->hidden('redirect', ['value' => $returnTo]) ?>
                <?php endif; ?>
                <p class="small text-muted">
                    <?= __('For money received outside the site — cash, a cheque, an e-transfer. Card payments record themselves.') ?>
                </p>
                <div class="row g-2 align-items-end">
                    <div class="col-sm-3">
                        <?= $this->Form->control('method', [
                            'type'    => 'select',
                            'options' => $paymentMethods,
                            'empty'   => __('-- How was it paid? --'),
                            'label'   => __('Method'),
                            'required' => true,
                        ]) ?>
                    </div>
                    <div class="col-sm-2">
                        <?= $this->Form->control('amount', [
                            'type'  => 'number',
                            'min'   => '0.01',
                            'step'  => '0.01',
                            'value' => $amountDue > 0 ? number_format($amountDue, 2, '.', '') : '',
                            'label' => __('Amount ($)'),
                            'required' => true,
                        ]) ?>
                    </div>
                    <div class="col-sm-3">
                        <?= $this->Form->control('reference', [
                            'label'       => __('Reference'),
                            'required'    => false,
                            'placeholder' => __('Cheque # or e-transfer code'),
                        ]) ?>
                    </div>
                    <div class="col-sm-4">
                        <?= $this->Form->control('notes', [
                            'label'    => __('Note'),
                            'required' => false,
                        ]) ?>
                    </div>
                </div>
                <button type="submit" class="btn btn-sm btn-success mt-3">
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i><?= __('Record Payment') ?>
                </button>
                <?= $this->Form->end() ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!$booksClosed && !empty($deleteBlockers)): ?>
        <?php // Two buttons that both make a payment go away look interchangeable, and they
              // are not: one tells the member money is coming back, the other quietly
              // rewrites the ledger. Said once, above the rows, where the choice is made. ?>
        <div class="card-body border-bottom small py-2">
            <p class="mb-1 fw-semibold"><i class="bi bi-signpost-split me-1" aria-hidden="true"></i><?= __('Refund or delete?') ?></p>
            <ul class="mb-0 ps-3">
                <li><?= __('<strong>Refund</strong> when the member really paid and is getting money back. The payment and the refund both stay on record, and the member is emailed.') ?></li>
                <li><?= __('<strong>Delete</strong> only a payment recorded by hand in error — money that never arrived, entered twice, or entered on the wrong membership. It is removed from the ledger and the member is not told.') ?></li>
            </ul>
            <p class="mb-0 mt-1 text-muted"><?= __('Card payments cannot be deleted, and neither can a payment that has been partly or fully refunded.') ?></p>
        </div>
        <?php endif; ?>

        <div class="card-body p-0">
            <?php
            // The refundable amounts are keyed by payment so a history row can
            // ask whether the payment it shows still has room to give back.
            $refundableBy = [];
            foreach ($ledger['refundable'] as $r) {
                $refundableBy[(string)$r['payment']->id] = $r;
            }
            ?>
            <table class="table table-sm mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th><?= __('Date') ?></th>
                        <th><?= __('Handled by') ?></th>
                        <th><?= __('Method') ?></th>
                        <th><?= __('Reference') ?></th>
                        <th><?= __('Reason') ?></th>
                        <th class="text-end"><?= __('Amount') ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($ledger['history'])): ?>
                    <tr><td colspan="7" class="text-center text-muted py-3"><?= __('No payments recorded yet.') ?></td></tr>
                    <?php endif; ?>
                    <?php foreach ($ledger['history'] as $row): ?>
                    <?php
                    $p         = $row['payment'];
                    $isRefund  = $p->direction === 'outbound';
                    $entry     = $refundableBy[(string)$p->id] ?? null;
                    $panelId   = 'refund-' . h($p->id);
                    $reference = (string)$p->provider_transaction_id;
                    $blank     = in_array($reference, ['', 'offline', 'manual'], true);
                    // Whether we can send this money back ourselves. Only the
                    // provider we hold an integration for can be refunded through
                    // its API; a PayPal charge from 2016 was taken online but has
                    // to be returned by hand like a cheque.
                    $ageInDays       = $p->created ? $p->created->diffInDays() : null;
                    $withinWindow    = $ageInDays === null || $ageInDays <= $refundWindowDays;
                    $refundableByApi = $p->provider === 'stripe' && !$blank && $withinWindow;
                    ?>
                    <tr class="<?= $isRefund ? 'table-warning-subtle' : '' ?>">
                        <td class="text-nowrap"><?= h(LocalDate::day($p->created) ?: '—') ?></td>
                        <td><?= $this->element('admin/payment_provider_tag', ['provider' => $p->provider]) ?></td>
                        <td>
                            <?php if ($isRefund): ?>
                            <span class="badge text-bg-warning me-1"><?= __('Refunded') ?></span>
                            <?php endif; ?>
                            <?= hd($p->payment_type->name ?? $p->provider ?? '—') ?>
                            <?php if ($row['settled'] === false): ?>
                            <?php // Imported legacy rows carry no status at all; like a pending
                                  // charge they are shown but not counted, which is what the
                                  // balance below already assumes. ?>
                            <span class="badge text-bg-secondary ms-1"
                                  title="<?= __('Only settled payments count toward the balance and can be refunded here.') ?>">
                                <?= $p->status ? h($p->status) : __('status unrecorded') ?>
                            </span>
                            <?php endif; ?>
                        </td>
                        <td class="small text-muted text-break"><?= $blank ? '—' : h($reference) ?></td>
                        <td class="small"><?= $isRefund ? hd($p->payment_refund_reason->name ?? $p->notes ?? '—') : '—' ?></td>
                        <td class="text-end <?= $isRefund ? 'text-danger' : '' ?>">
                            <?= ($isRefund ? '− ' : '') . $this->Number->currency($row['amount']) ?>
                            <?php
                            // What the processor kept. Shown only where it is
                            // knowable and non-zero: cash costs nothing to
                            // accept, and a refund gets no fee back.
                            $fee = $p->fee === null ? null : (float)$p->fee;
                            ?>
                            <?php /*
                             * Whoever took the cut, not only Stripe. The schema has always been
                             * provider-agnostic and PayPal's fees were being stored all along --
                             * this screen simply declined to print them, so a decade of PayPal
                             * seasons looked as though they had cost the club nothing.
                             */ ?>
                            <?php if (!$isRefund && $fee !== null && $fee > 0): ?>
                            <small class="d-block text-muted">
                                <?= __('− {0} fee → {1} net', $this->Number->currency($fee), $this->Number->currency(round($row['amount'] - $fee, 2))) ?>
                            </small>
                            <?php elseif (!$isRefund && $fee === null && $this->Finance->chargesAFee($p)): ?>
                            <small class="d-block text-warning-emphasis"
                                   title="<?= __('Nobody asked the payment provider what this payment cost.') ?>">
                                <?= __('fee not recorded') ?>
                            </small>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?php if (!$isRefund && $entry !== null && $entry['refundable'] > 0 && !$booksClosed): ?>
                            <button class="btn btn-sm btn-outline-danger" type="button"
                                    data-bs-toggle="collapse" data-bs-target="#<?= $panelId ?>"
                                    aria-expanded="false" aria-controls="<?= $panelId ?>">
                                <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i><?= __('Refund') ?>
                            </button>
                            <?php elseif (!$isRefund && $entry !== null && $entry['refunded'] > 0): ?>
                            <span class="small text-muted"><?= __('fully refunded') ?></span>
                            <?php endif; ?>
                            <?php if ($isSuperuser && !$isRefund && !$booksClosed && array_key_exists((string)$p->id, $deleteBlockers)): ?>
                            <?php $deleteBlocker = $deleteBlockers[(string)$p->id]; ?>
                            <?php if ($deleteBlocker === null): ?>
                            <?= $this->Form->postLink(
                                '<i class="bi bi-trash me-1" aria-hidden="true"></i>' . __('Delete'),
                                '/admin/season/memberships/delete-payment/' . $membership->id . '/' . $p->id,
                                [
                                    'class'   => 'btn btn-sm btn-outline-secondary ms-1',
                                    'escapeTitle'  => false,
                                    'data'    => $returnTo !== '' ? ['redirect' => $returnTo] : [],
                                    'confirm' => __('Delete this {0} payment? Only do this if it was recorded in error: it is removed from the ledger and the member is not told. If the member is getting money back, use Refund instead.', $this->Number->currency($row['amount'])),
                                ]
                            ) ?>
                            <?php else: ?>
                            <button class="btn btn-sm btn-outline-secondary ms-1" type="button" disabled
                                    aria-describedby="<?= h('delete-why-' . $p->id) ?>">
                                <i class="bi bi-trash me-1" aria-hidden="true"></i><?= __('Delete') ?>
                            </button>
                            <small class="d-block text-muted mt-1" id="<?= h('delete-why-' . $p->id) ?>"><?= h($deleteBlocker) ?></small>
                            <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php if (!$isRefund && $entry !== null && $entry['refundable'] > 0 && !$booksClosed): ?>
                    <tr class="collapse" id="<?= $panelId ?>">
                        <td colspan="7" class="bg-light-subtle">
                            <?= $this->Form->create(null, [
                                'url'   => '/admin/season/memberships/refund/' . $membership->id,
                                'class' => 'refund-form',
                            ]) ?>
                            <?= $this->Form->hidden('payment_id', ['value' => $p->id, 'id' => $panelId . '-payment']) ?>
                            <?php /* Identifies this rendered form. Two presses send the same
                                     value and the provider returns the first refund instead of
                                     issuing a second; reloading the page mints a new one, so a
                                     deliberate second refund is still possible. */ ?>
                            <?= $this->Form->hidden('refund_form_token', [
                                'value' => bin2hex(random_bytes(16)),
                                'id'    => $panelId . '-token',
                            ]) ?>
                            <?php if ($returnTo !== ''): ?>
                            <?= $this->Form->hidden('redirect', ['value' => $returnTo, 'id' => $panelId . '-redirect']) ?>
                            <?php endif; ?>

                            <p class="small mb-2">
                                <?php if ($refundableByApi): ?>
                                <i class="bi bi-credit-card me-1" aria-hidden="true"></i>
                                <?= __('Refunding here really does send the money back to the card, through the payment provider.') ?>
                                <?php elseif ($p->provider === 'stripe' && !$blank && !$withinWindow): ?>
                                <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
                                <?= __('This card payment is older than the provider will refund ({0} days), so send the money back yourself — this records that you did, so the balance stays right.', $refundWindowDays) ?>
                                <?php else: ?>
                                <i class="bi bi-journal-check me-1" aria-hidden="true"></i>
                                <?= __('This one cannot be returned automatically, so refund the member yourself — this records that you did, so the balance stays right.') ?>
                                <?php endif; ?>
                                <?php if ($entry['refunded'] > 0): ?>
                                <span class="text-muted"><?= __('{0} of this payment has already been refunded.', $this->Number->currency($entry['refunded'])) ?></span>
                                <?php endif; ?>
                            </p>

                            <?php // Ids are per-payment: several of these forms share the page,
                                  // and duplicates would point every label at the first one. ?>
                            <div class="row g-3 align-items-end">
                                <div class="col-sm-3">
                                    <?= $this->Form->control('refund_type', [
                                        'type'    => 'radio',
                                        'options' => [
                                            ['value' => 'full', 'id' => $panelId . '-full',
                                             'text'  => __('All of it ({0})', $this->Number->currency($entry['refundable']))],
                                            ['value' => 'partial', 'id' => $panelId . '-partial',
                                             'text'  => __('Part of it')],
                                        ],
                                        'value'  => 'full',
                                        'label'  => false,
                                        'legend' => false,
                                        // One option is always checked, so the empty
                                        // fallback field would only repeat its id in
                                        // every refund form on the page.
                                        'hiddenField' => false,
                                    ]) ?>
                                </div>
                                <div class="col-sm-3">
                                    <?= $this->Form->control('amount', [
                                        'type'     => 'number',
                                        'min'      => '0.01',
                                        'max'      => number_format($entry['refundable'], 2, '.', ''),
                                        'step'     => '0.01',
                                        'value'    => number_format($entry['refundable'], 2, '.', ''),
                                        'label'    => __('Amount ($)'),
                                        'disabled' => true,
                                        'id'       => $panelId . '-amount',
                                    ]) ?>
                                </div>
                                <div class="col-sm-6">
                                    <?= $this->Form->control('payment_refund_reason_id', [
                                        'type'     => 'select',
                                        'id'       => $panelId . '-reason',
                                        'options'  => $refundReasons,
                                        'empty'    => __('-- No reason given --'),
                                        'label'    => __('Reason'),
                                        'required' => false,
                                    ]) ?>
                                </div>
                                <?php if (!$refundableByApi): ?>
                                <div class="col-sm-6">
                                    <?= $this->element('admin/refund_method_field', [
                                        'fieldId'  => $panelId . '-method',
                                        'paidWith' => $p->provider,
                                    ]) ?>
                                </div>
                                <?php endif; ?>
                            </div>

                            <button type="submit" class="btn btn-sm btn-danger mt-3"
                                    data-confirm-api="<?= $refundableByApi ? '1' : '0' ?>">
                                <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i><?= __('Issue Refund') ?>
                            </button>
                            <?= $this->Form->end() ?>
                        </td>
                    </tr>
                    <?php endif; ?>
                    <?php endforeach; ?>
                </tbody>
                <?php if (!empty($ledger['history'])): ?>
                <tfoot>
                    <tr class="table-light fw-semibold">
                        <td colspan="5"><?= __('Net paid') ?></td>
                        <td class="text-end"><?= $this->Number->currency($totalPaid) ?></td>
                        <td class="text-end">
                            <?= $amountDue > 0
                                ? __('{0} still owing', $this->Number->currency($amountDue))
                                : '<span class="text-success">' . __('Paid in full') . '</span>' ?>
                        </td>
                    </tr>
                </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<?php // Refund amount only applies to a partial refund, and a card refund moves real money. ?>
<script>
(function () {
    // The season manager links here at #record-payment to take a cheque or an
    // e-transfer; arriving with the panel still shut would look like the link
    // did nothing.
    if (window.location.hash === '#record-payment') {
        var panel = document.getElementById('record-payment');
        if (panel) {
            panel.classList.add('show');
            panel.scrollIntoView({ block: 'center' });
        }
    }

    document.querySelectorAll('.refund-form').forEach(function (form) {
        var amount = form.querySelector('input[type="number"]');
        form.querySelectorAll('input[name="refund_type"]').forEach(function (radio) {
            radio.addEventListener('change', function () {
                amount.disabled = form.querySelector('input[name="refund_type"]:checked').value !== 'partial';
            });
        });
        form.addEventListener('submit', function (e) {
            var full = form.querySelector('input[name="refund_type"]:checked').value === 'full';
            var sum  = full ? amount.value : (parseFloat(amount.value) || 0).toFixed(2);
            var msg  = form.querySelector('[data-confirm-api]').dataset.confirmApi === '1'
                ? <?= json_encode(__('Send ${0} back to the member’s card through the payment provider? This moves real money and cannot be undone.')) ?>
                : <?= json_encode(__('Record that you refunded ${0} to the member outside the site? This does NOT move any money itself.')) ?>;
            if (!window.confirm(msg.replace('{0}', sum))) {
                e.preventDefault();
                return;
            }

            /*
             * Show that it is working. The refund calls the payment provider inside the request,
             * which takes seconds, and until now the page sat there looking untouched the whole
             * time -- a confirm dialog vanishing and nothing else happening reads as a click that
             * did not register, which is an invitation to press it again.
             *
             * The button is disabled after submission is under way, so this cannot block the
             * submit itself. A disabled button is not posted, but this one carries no value.
             */
            var btn = form.querySelector('button[type="submit"], input[type="submit"]');
            if (btn) {
                setTimeout(function () {
                    btn.disabled = true;
                    btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>'
                        + <?= json_encode(__('Contacting the payment provider…')) ?>;
                }, 0);
            }
        });
    });
}());
</script>
