<?php
/**
 * Pay a coach for practices already coached.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCoach $coach
 * @var array<string, array{label: string, assignments: list<object>}> $months
 * @var array $defaultFees
 * @var array $expenseTypes
 * @var int $seasonId
 * @var string $connectState 'ready' | 'pending' | 'none'
 * @var \Cake\I18n\DateTime|null $invitedAt When the coach was last asked to set up being paid this way
 * @var bool $stripeConfigured
 */

use App\Lib\LocalDate;

$this->assign('title', __('Pay {0}', $coach->user->full_name));

$payee     = $coach->user;
$backUrl   = $this->Back->to('/admin/season/season-manager/roles/' . $seasonId . '#coaches');
$hasWork   = !empty($months);
$canStripe = $connectState === 'ready' && $stripeConfigured;

$methodLabels = [
    'etransfer' => __('e-Transfer'),
    'cheque'    => __('Cheque'),
    'cash'      => __('Cash'),
];
?>
<div class="mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left"></i> ' . __('Back to coaches'),
        $backUrl,
        ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false],
    ) ?>
</div>

<?php if (!$hasWork): ?>
<div class="card">
    <div class="card-body text-center text-muted py-5">
        <i class="bi bi-check2-circle fs-3 d-block mb-2" aria-hidden="true"></i>
        <?= __('{0} has nothing outstanding — every practice they have coached has been paid.', h($payee->full_name)) ?>
    </div>
</div>
<?php return; endif; ?>

<?= $this->Form->create(null, ['url' => $this->request->getRequestTarget(), 'id' => 'payout-form']) ?>
<div class="row g-3">

    <div class="col-lg-7">
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('How are you paying?') ?></span>
            </div>
            <div class="card-body">
                <?php /*
                 * Card payouts first when they are available, because that is the one option that
                 * actually moves the money. When they are not set up the panel below explains what
                 * they are rather than offering a disabled control with no explanation.
                 */ ?>
                <?php if ($canStripe): ?>
                <div class="form-check mb-2">
                    <input class="form-check-input method-radio" type="radio" name="payment_method"
                           id="method-connect" value="stripe_connect" data-moves-money="1" checked>
                    <label class="form-check-label" for="method-connect">
                        <strong><?= __('Send it now through the payment provider') ?></strong>
                        <div class="form-text mb-0">
                            <?= __('Sends the money to {0}’s bank account. This really does move money.', h($payee->full_name)) ?>
                        </div>
                    </label>
                </div>
                <hr>
                <?php endif; ?>

                <?php foreach ($methodLabels as $code => $label): ?>
                <div class="form-check mb-2">
                    <input class="form-check-input method-radio" type="radio" name="payment_method"
                           id="method-<?= h($code) ?>" value="<?= h($code) ?>" data-moves-money="0"
                           <?= !$canStripe && $code === 'etransfer' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="method-<?= h($code) ?>">
                        <?= h($label) ?>
                    </label>
                </div>
                <?php endforeach; ?>

                <div class="alert alert-warning mt-3 mb-0 py-2 small" id="manual-warning" hidden>
                    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                    <?= __('No money moves. You pay {0} yourself; this only records that you did, marks the practices paid and puts the expense in the season’s books.', h($payee->full_name)) ?>
                </div>
            </div>
        </div>

        <?php if (!$canStripe): ?>
        <div class="card mb-3 border-primary-subtle">
            <div class="card-header fw-semibold">
                <i class="bi bi-bank me-1" aria-hidden="true"></i><?= __('Paying coaches straight from the site') ?>
            </div>
            <div class="card-body">
                <?php /* The invite used to be a bare button in a status column on the coaches tab,
                         with nothing anywhere explaining what pressing it would do to the coach or
                         cost the club. It belongs here, beside the decision it belongs to. */ ?>
                <p class="mb-2"><?= __('The club can pay coaches directly from the site instead of writing cheques. It works like this:') ?></p>
                <ol class="small mb-3">
                    <li><?= __('You invite the coach. The site emails them a link, which opens once they have signed in.') ?></li>
                    <li><?= __('They enter their own banking and tax details with the provider. The club never sees them.') ?></li>
                    <li><?= __('Once they are done, this page can send them money in a couple of clicks and it lands in their account in a few days.') ?></li>
                </ol>
                <p class="small mb-2">
                    <strong><?= __('What it costs the club:') ?></strong>
                    <?= __('the provider charges a fee for each payout and a small monthly fee for each active account. Sending money this way costs more than a cheque; what it buys is that nobody has to chase anybody, and every payment records itself here.') ?>
                </p>
                <p class="small text-muted mb-3">
                    <?= __('The club needs money in its provider balance to send a payout — takings sit there before they reach the bank. A payout cannot be sent from an empty balance.') ?>
                </p>

                <?php if (!$stripeConfigured): ?>
                <div class="alert alert-secondary mb-0 py-2 small">
                    <?= __('The payment provider is not configured for this site yet, so this cannot be set up.') ?>
                </div>
                <?php else: ?>
                    <?php if ($connectState === 'pending' || $invitedAt !== null): ?>
                <p class="small mb-2">
                    <i class="bi bi-hourglass-split text-warning me-1" aria-hidden="true"></i>
                        <?php if ($connectState === 'pending'): ?>
                            <?= __('{0} has started but not finished.', h($payee->full_name)) ?>
                        <?php endif; ?>
                        <?php if ($invitedAt !== null): ?>
                            <?= __('Last invited on {0}.', $invitedAt->i18nFormat([\IntlDateFormatter::LONG, \IntlDateFormatter::NONE])) ?>
                        <?php endif; ?>
                </p>
                    <?php endif; ?>
                <?= $this->Form->postLink(
                    '<i class="bi bi-envelope me-1"></i>' . ($invitedAt !== null
                        ? __('Send the invitation again')
                        : __('Invite {0} to set this up', h($payee->full_name))),
                    '/admin/payment/staff-payouts/invite/' . $payee->id,
                    ['class' => 'btn btn-outline-primary btn-sm', 'escapeTitle' => false, 'block' => 'invite'],
                ) ?>
                <div class="form-text"><?= __('You can pay by any other method in the meantime.') ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header d-flex align-items-center flex-wrap gap-2">
                <span class="fw-semibold"><?= __('Which practices?') ?></span>
                <div class="btn-group btn-group-sm ms-auto">
                    <button type="button" class="btn btn-outline-secondary" data-select="all"><?= __('Select all') ?></button>
                    <button type="button" class="btn btn-outline-secondary" data-select="none"><?= __('Select none') ?></button>
                </div>
            </div>
            <div class="card-body p-0">
                <?php foreach ($months as $key => $month): ?>
                <div class="border-bottom month-block" data-month="<?= h($key) ?>">
                    <div class="d-flex justify-content-between align-items-center px-3 py-2 bg-body-tertiary">
                        <div class="form-check mb-0">
                            <input class="form-check-input month-cb" type="checkbox" id="month-<?= h($key) ?>" checked>
                            <label class="form-check-label fw-semibold" for="month-<?= h($key) ?>">
                                <?= h($month['label']) ?>
                            </label>
                        </div>
                        <span class="small text-muted">
                            <?= __n('{0} practice', '{0} practices', count($month['assignments']), count($month['assignments'])) ?>
                        </span>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-sm mb-0 align-middle">
                            <tbody>
                            <?php foreach ($month['assignments'] as $a): ?>
                                <tr>
                                    <td style="width:42px">
                                        <input type="checkbox" name="assignment_ids[]" value="<?= h($a->id) ?>"
                                               class="form-check-input assignment-cb" checked>
                                    </td>
                                    <td>
                                        <?= h(LocalDate::parts($a->season_practice->date, 'yMMMEd') ?: '—') ?>
                                        <?php if (!empty($a->season_practice->name)): ?>
                                        <span class="text-muted small"><?= h($a->season_practice->name) ?></span>
                                        <?php endif; ?>
                                    </td>
                                    <td style="width:150px">
                                        <div class="input-group input-group-sm">
                                            <span class="input-group-text">$</span>
                                            <input type="number" name="fees[<?= h($a->id) ?>]"
                                                   value="<?= number_format((float)($a->coach_fee ?? $defaultFees[$a->id] ?? 0), 2, '.', '') ?>"
                                                   min="0" step="0.01" class="form-control fee-input">
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <div class="col-lg-5">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('This payment') ?></div>
            <div class="card-body">
                <dl class="row mb-3">
                    <dt class="col-5"><?= __('Coach') ?></dt>
                    <dd class="col-7"><?= h($payee->full_name) ?></dd>
                    <dt class="col-5"><?= __('Their rate') ?></dt>
                    <dd class="col-7">
                        <?= h($this->Number->currency((float)$coach->fee)) ?>
                        <span class="text-muted small">
                            <?= ($coach->fee_type ?? 'hourly') === 'hourly' ? __('per hour') : __('per practice') ?>
                        </span>
                    </dd>
                    <dt class="col-5"><?= __('Selected') ?></dt>
                    <dd class="col-7"><span id="count-selected">0</span></dd>
                </dl>

                <?= $this->Form->control('club_expense_type_id', [
                    'options'  => $expenseTypes,
                    'empty'    => __('-- Select --'),
                    'label'    => __('Expense type'),
                    'required' => true,
                ]) ?>
                <?= $this->Form->control('notes', [
                    'type'  => 'textarea',
                    'rows'  => 2,
                    'label' => __('Notes (optional)'),
                ]) ?>

                <div class="d-flex justify-content-between align-items-baseline mt-3 p-2 rounded bg-body-tertiary">
                    <strong><?= __('Total') ?></strong>
                    <strong class="fs-5" id="payout-total">—</strong>
                </div>

                <button type="submit" class="btn btn-success w-100 mt-3" id="submit-btn" disabled>
                    <span id="submit-label"><?= __('Record payment') ?></span>
                </button>
                <div class="form-text text-center" id="submit-hint"></div>
            </div>
        </div>
    </div>
</div>
<?= $this->Form->end() ?>
<?php // Their own forms: inside the one above, the browser would discard them. ?>
<?= $this->fetch('invite') ?>

<script>
(function () {
    var form      = document.getElementById('payout-form');
    if (!form) { return; }
    var totalEl   = document.getElementById('payout-total');
    var countEl   = document.getElementById('count-selected');
    var submitBtn = document.getElementById('submit-btn');
    var labelEl   = document.getElementById('submit-label');
    var hintEl    = document.getElementById('submit-hint');
    var warnEl    = document.getElementById('manual-warning');

    var PAY_NOW  = <?= json_encode(__('Pay {0}', '%s')) ?>;
    var RECORD   = <?= json_encode(__('Record payment of {0}', '%s')) ?>;
    var HINT_PAY = <?= json_encode(__('This sends the money.')) ?>;
    var HINT_REC = <?= json_encode(__('This records it only — you still pay it yourself.')) ?>;

    function boxes() { return [].slice.call(form.querySelectorAll('.assignment-cb')); }

    function chosenMethod() {
        return form.querySelector('.method-radio:checked');
    }

    function money(n) { return '$' + n.toFixed(2); }

    function refresh() {
        var total = 0, count = 0;
        boxes().forEach(function (cb) {
            if (!cb.checked) { return; }
            var row = cb.closest('tr');
            var fee = parseFloat(row.querySelector('.fee-input').value) || 0;
            total += fee;
            count += 1;
        });

        totalEl.textContent = count ? money(total) : '—';
        countEl.textContent = count;

        // A month's box reflects its practices rather than driving them once they diverge.
        [].slice.call(form.querySelectorAll('.month-block')).forEach(function (block) {
            var inMonth = [].slice.call(block.querySelectorAll('.assignment-cb'));
            var ticked  = inMonth.filter(function (cb) { return cb.checked; }).length;
            var monthCb = block.querySelector('.month-cb');
            monthCb.checked       = ticked === inMonth.length && inMonth.length > 0;
            monthCb.indeterminate = ticked > 0 && ticked < inMonth.length;
        });

        var method    = chosenMethod();
        var movesCash = method && method.dataset.movesMoney === '1';

        if (warnEl) { warnEl.hidden = !method || movesCash; }

        // Nothing selected is nothing to pay, and a zero total is not a payment either.
        submitBtn.disabled = count === 0 || total <= 0 || !method;
        labelEl.textContent = (movesCash ? PAY_NOW : RECORD).replace('%s', count ? money(total) : '');
        hintEl.textContent  = movesCash ? HINT_PAY : HINT_REC;
        submitBtn.classList.toggle('btn-success', !!movesCash);
        submitBtn.classList.toggle('btn-primary', !movesCash);
    }

    form.addEventListener('change', function (e) {
        var t = e.target;
        if (t.classList.contains('month-cb')) {
            var block = t.closest('.month-block');
            [].slice.call(block.querySelectorAll('.assignment-cb')).forEach(function (cb) {
                cb.checked = t.checked;
            });
        }
        refresh();
    });
    form.addEventListener('input', function (e) {
        if (e.target.classList.contains('fee-input')) { refresh(); }
    });

    [].slice.call(document.querySelectorAll('[data-select]')).forEach(function (btn) {
        btn.addEventListener('click', function () {
            var on = this.dataset.select === 'all';
            boxes().forEach(function (cb) { cb.checked = on; });
            refresh();
        });
    });

    form.addEventListener('submit', function (e) {
        var method    = chosenMethod();
        var movesCash = method && method.dataset.movesMoney === '1';
        if (movesCash && !window.confirm(
            <?= json_encode(__('Send this money now? It goes to the coach’s bank account and cannot be undone from here.')) ?>
        )) {
            e.preventDefault();
            return;
        }
        // Only after the submit is under way, so this cannot block it.
        setTimeout(function () { submitBtn.disabled = true; }, 0);
    });

    refresh();
}());
</script>
