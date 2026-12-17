<?php
/**
 * One member's entries, as the club makes them.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var \Cake\Datasource\EntityInterface $user
 * @var int|null $age
 * @var list<array{name: string, date: \Cake\I18n\Date|null, events: list<array{id: int, label: string, seed: int|null, chosen: bool, theirs: bool}>}> $sessions
 * @var int $hidden
 * @var \Cake\Datasource\EntityInterface|null $registration The club's registration, if it made one
 * @var array{host: array{0: float, 1: float}, percent: float, fixed: float} $fees
 * @var \App\Service\MeetEntries\ClubEntryPayments $payments
 * @var bool $emailIsOn
 * @var bool $started Events are ticked from a registration the member never finished
 */
use App\Lib\SwimTime;
use App\Service\MeetEntries\ClubEntryPayments;

$this->assign('title', $title ?? '');
$name = trim($user->get('first_name') . ' ' . $user->get('last_name'));
?>
<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'entry_files']) ?>

<h2 class="h4"><?= h($name) ?>
    <?php if ($age !== null): ?><span class="text-muted fs-6"><?= __('{0} years old for this meet', $age) ?></span><?php endif; ?>
</h2>
<p class="text-muted small">
    <?= __('Tick each event to enter and give the seed time (1:02.34, or 32.10; leave it blank or write NT for none). Events for another gender or age group are not shown.') ?>
    <?php if ($hidden > 0): ?>
        <?= __n('{0} event is hidden.', '{0} events are hidden.', $hidden, $hidden) ?>
    <?php endif; ?>
</p>

<?php if ($started): ?>
<div class="alert alert-info small">
    <?= __('This member started registering for this meet here but never finished or paid. The events they chose are ticked: save to enter them for the club, then ask them to pay or record that they did.') ?>
</div>
<?php endif; ?>

<?php if (!$sessions): ?>
<div class="alert alert-info"><?= __('This meet has no event this swimmer can enter. Read the host’s events file on Entry Files first.') ?></div>
<?php else: ?>
<?= $this->Form->create(null, ['url' => $this->request->getRequestTarget()]) ?>
<?php foreach ($sessions as $session): ?>
<div class="card mb-3">
    <div class="card-header fw-semibold">
        <?= h($session['name'] !== '' ? $session['name'] : __('Session')) ?>
        <?php if ($session['date'] !== null): ?>
            <span class="text-muted small ms-1"><?= h($session['date']->i18nFormat(\IntlDateFormatter::LONG)) ?></span>
        <?php endif; ?>
    </div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col" class="text-center"><?= __('Enter') ?></th>
                    <th scope="col"><?= __('Event') ?></th>
                    <th scope="col"><?= __('Seed time') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($session['events'] as $e): ?>
                <tr>
                    <?php if ($e['theirs']): ?>
                    <td class="text-center"><i class="bi bi-check2" aria-hidden="true"></i></td>
                    <td><?= h($e['label']) ?> <span class="badge text-bg-light border"><?= __('registered themselves') ?></span></td>
                    <td><?= h(SwimTime::format($e['seed']) ?? __('NT')) ?></td>
                    <?php else: ?>
                    <td class="text-center">
                        <?php // A bare checkbox: the control's form-check wrapper does not sit in a table cell. ?>
                        <?= $this->Form->checkbox("events.{$e['id']}.entered", [
                            'checked' => $e['chosen'],
                            'hiddenField' => false,
                            'class' => 'form-check-input',
                            'aria-label' => $e['label'],
                        ]) ?>
                    </td>
                    <td><?= h($e['label']) ?></td>
                    <td style="width: 9rem">
                        <?= $this->Form->control("events.{$e['id']}.seed", [
                            'label' => false,
                            'value' => SwimTime::format($e['seed']) ?? '',
                            'placeholder' => __('NT'),
                            'aria-label' => __('Seed time for {0}', $e['label']),
                        ]) ?>
                    </td>
                    <?php endif; ?>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>

<div class="card mb-3">
    <div class="card-header fw-semibold"><?= __('Payment') ?></div>
    <div class="card-body">
    <?php if ($registration !== null && ClubEntryPayments::isPaid($registration)): ?>
        <p class="mb-0">
            <i class="bi bi-check-circle text-success me-1" aria-hidden="true"></i>
            <?= ClubEntryPayments::paidByCard($registration)
                ? __('Paid by card: {0}.', $this->Number->currency((float)$registration->get('total_amount')))
                : __('Paid to the club: {0}.', $this->Number->currency((float)$registration->get('total_amount'))) ?>
            <span class="text-muted small"><?= __('Changing the events does not change the payment; a refund is made from Payments.') ?></span>
        </p>
    <?php else: ?>
        <?php
        $status = $registration?->get('payment_status');
        $mode = $status === 'pending' ? 'request' : ($registration !== null && $status === 'not_required' ? 'none' : 'request');
        $amount = $status === 'pending' ? (float)$registration->get('total_amount') : null;
        ?>
        <p class="small text-muted">
            <?= __('The club pays the host for every swimmer in its entry file, whether or not they pay the club. Has this swimmer paid?') ?>
        </p>
        <div class="row g-2">
            <div class="col-sm-4">
                <?= $this->Form->control('amount', [
                    'label' => __('Amount the swimmer owes the club'),
                    'value' => $amount !== null ? number_format($amount, 2, '.', '') : '',
                    'inputmode' => 'decimal',
                    'id' => 'entry-amount',
                ]) ?>
                <p class="form-text mt-n2">
                    <?= __('The host’s fees for the events ticked, plus the club’s charge for this meet. Change it as you need.') ?>
                </p>
            </div>
            <div class="col-sm-8">
                <?= $this->Form->control('payment', [
                    'type' => 'radio',
                    'label' => false,
                    'value' => $mode,
                    'options' => [
                        'request' => $emailIsOn
                            ? __('Not paid yet: email them a link to pay by card')
                            : __('Not paid yet: give me a link to send them (payment emails are turned off)'),
                        'paid' => __('Already paid to the club (cash, cheque or transfer)'),
                        'none' => __('Nothing to pay'),
                    ],
                ]) ?>
                <div id="paid-by">
                    <?= $this->Form->control('method', [
                        'label' => __('Paid by'),
                        'options' => ['cash' => __('Cash'), 'cheque' => __('Cheque'), 'etransfer' => __('Interac e-Transfer')],
                    ]) ?>
                </div>
            </div>
        </div>
        <?php if ($registration !== null && $status === 'pending' && $payments->payUrl($registration) !== null): ?>
        <p class="small mb-0">
            <?= __('Their payment link:') ?> <code class="user-select-all"><?= h($payments->payUrl($registration)) ?></code>
        </p>
        <?php endif; ?>
    <?php endif; ?>
    </div>
</div>

<?= $this->Form->button(__('Save the entries'), ['class' => 'btn btn-primary']) ?>
<?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/meet/entry-files/entries/' . $meet->id), ['class' => 'btn btn-link']) ?>
<?= $this->Form->end() ?>
<script>
// Keeps the amount in step with the events ticked, until somebody types an amount of their own.
(function () {
    var fees = <?= json_encode($fees) ?>;
    var field = document.getElementById('entry-amount');
    if (!field) { return; }
    var typed = field.value !== '';
    field.addEventListener('input', function () { typed = true; });
    function update() {
        if (typed) { return; }
        var ticked = document.querySelectorAll('input[type=checkbox][name$="[entered]"]:checked').length;
        var host = ticked > 0 ? fees.host[0] + fees.host[1] * ticked : 0;
        var total = host > 0 ? host * (1 + fees.percent / 100) + fees.fixed : 0;
        field.value = total > 0 ? total.toFixed(2) : '';
    }
    document.querySelectorAll('input[type=checkbox][name$="[entered]"]').forEach(function (box) {
        box.addEventListener('change', update);
    });
    update();

    // "Paid by" only matters for money already collected.
    var paidBy = document.getElementById('paid-by');
    function showPaidBy() {
        var chosen = document.querySelector('input[name=payment]:checked');
        if (paidBy) { paidBy.hidden = !chosen || chosen.value !== 'paid'; }
    }
    document.querySelectorAll('input[name=payment]').forEach(function (radio) {
        radio.addEventListener('change', showPaidBy);
    });
    showPaidBy();
})();
</script>
<?php endif; ?>
