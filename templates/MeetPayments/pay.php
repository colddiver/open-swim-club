<?php
/**
 * Paying for the entries the club made for a member, through the emailed link.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var \Cake\Datasource\EntityInterface $swimmer
 * @var int $events
 * @var string $state     owed | paid | withdrawn | nothing
 * @var float $amount
 * @var string $intentUrl
 * @var string $returnUrl
 * @var string|null $publishableKey the sandbox key, for a test meet
 */
$this->assign('title', $title ?? '');
$meetName = hd($meet->name ?? '');
$name = trim($swimmer->get('first_name') . ' ' . $swimmer->get('last_name'));
?>
<div class="container py-5" style="max-width:640px">
    <h1 class="h3 fw-bold mb-1"><?= h($meetName) ?></h1>
    <?php if ($meet->start_datetime): ?>
    <p class="text-muted"><?= h($meet->start_datetime->i18nFormat([\IntlDateFormatter::FULL, \IntlDateFormatter::NONE])) ?></p>
    <?php endif; ?>

    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-5"><?= __('Swimmer') ?></dt>
                <dd class="col-sm-7"><?= h($name) ?></dd>
                <dt class="col-sm-5"><?= __('Entered by the club in') ?></dt>
                <dd class="col-sm-7"><?= __n('{0} event', '{0} events', $events, $events) ?></dd>
            </dl>
        </div>
    </div>

    <?php if ($state === 'paid'): ?>
    <div class="alert alert-success">
        <i class="bi bi-check-circle me-1" aria-hidden="true"></i>
        <?= __('Paid: {0}. Thank you!', $this->Number->currency($amount)) ?>
    </div>
    <?php elseif ($state === 'withdrawn'): ?>
    <div class="alert alert-secondary"><?= __('This entry was withdrawn: there is nothing to pay.') ?></div>
    <?php elseif ($state === 'nothing'): ?>
    <div class="alert alert-secondary"><?= __('There is nothing to pay for this entry.') ?></div>
    <?php else: ?>
    <p><?= __('The club has entered {0} in this meet and pays the host’s fees. This is what it asks of you for the entry.', h($name)) ?></p>
    <?= $this->element('stripe_pay', [
        'lines' => [[
            'name' => __n('Meet entry, {0} event', 'Meet entry, {0} events', $events, $events),
            'size' => '',
            'qty' => 1,
            'line_total' => $amount,
        ]],
        'subtotal' => $amount,
        'paymentIntentUrl' => $intentUrl,
        'returnUrl' => $returnUrl,
        'publishableKey' => $publishableKey ?? null,
        'backUrl' => '/',
    ]) ?>
    <?php endif; ?>
</div>
