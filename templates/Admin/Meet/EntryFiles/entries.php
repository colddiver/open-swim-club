<?php
/**
 * The meet's swimmers, and members the club enters itself.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var list<array{swimmer: \Cake\Datasource\EntityInterface, events: int, byClub: bool, byThemselves: bool, clubs: \Cake\Datasource\EntityInterface|null}> $entered
 * @var array{count: int, total: float, names: list<string>} $owing
 * @var \App\Service\MeetEntries\ClubEntryPayments $payments
 * @var bool $emailIsOn
 * @var string $search
 * @var list<array{userId: string, name: string, birth: \Cake\I18n\Date|null}> $members
 */
use App\Service\MeetEntries\ClubEntryPayments;

$this->assign('title', $title ?? '');
?>
<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'entry_files']) ?>

<p class="text-muted">
    <?= __('Enter a member event by event, with seed times. The entries are the club’s: nothing is charged to the member on the site, and an event a member entered themselves stays theirs.') ?>
    <?= $this->Html->link(__('Back to Entry Files'), ['action' => 'index', $meet->id]) ?>
</p>

<div class="card mb-3">
    <div class="card-header fw-semibold"><?= __('Enter a member') ?></div>
    <div class="card-body">
        <?= $this->Form->create(null, ['type' => 'get', 'url' => ['action' => 'entries', $meet->id]]) ?>
        <div class="row g-2 align-items-end">
            <div class="col-sm-8">
                <?= $this->Form->control('q', [
                    'label' => __('Member’s name'),
                    'value' => $search,
                    'autofocus' => true,
                ]) ?>
            </div>
            <div class="col-sm-4">
                <?= $this->Form->button(__('Find'), ['class' => 'btn btn-outline-primary mb-3']) ?>
            </div>
        </div>
        <?= $this->Form->end() ?>
        <?php if ($search !== ''): ?>
            <?php if ($members): ?>
            <div class="list-group">
                <?php foreach ($members as $m): ?>
                <?= $this->Html->link(
                    h($m['name']) . ($m['birth'] ? ' <span class="text-muted small">' . h($m['birth']->format('Y')) . '</span>' : ''),
                    ['action' => 'swimmer', $meet->id, $m['userId']],
                    ['class' => 'list-group-item list-group-item-action', 'escape' => false],
                ) ?>
                <?php endforeach; ?>
            </div>
            <?php else: ?>
            <p class="small text-muted mb-0"><?= __('No member of the meet’s season has that name.') ?></p>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header fw-semibold"><?= __('The club’s charge for this meet') ?></div>
    <div class="card-body">
        <p class="small text-muted">
            <?= __('What a swimmer the club enters owes starts as the host’s fees for their events plus this charge, which mostly covers what the card processor keeps (about 2.9% + $0.30 a payment). You can still change the amount for each swimmer.') ?>
        </p>
        <?= $this->Form->create(null, ['url' => ['action' => 'charge', $meet->id]]) ?>
        <div class="row g-2 align-items-end">
            <div class="col-sm-4">
                <?= $this->Form->control('club_charge_percent', [
                    'label' => __('Percentage of the host’s fees'),
                    'value' => $meet->club_charge_percent !== null ? (string)(float)$meet->club_charge_percent : '',
                    'inputmode' => 'decimal',
                ]) ?>
            </div>
            <div class="col-sm-4">
                <?= $this->Form->control('club_charge_fixed', [
                    'label' => __('Fixed amount per swimmer'),
                    'value' => $meet->club_charge_fixed !== null ? number_format((float)$meet->club_charge_fixed, 2, '.', '') : '',
                    'inputmode' => 'decimal',
                ]) ?>
            </div>
            <div class="col-sm-4">
                <?= $this->Form->button(__('Save the charge'), ['class' => 'btn btn-outline-primary mb-3']) ?>
            </div>
        </div>
        <?= $this->Form->end() ?>
    </div>
</div>

<?php if ($owing['count'] > 0): ?>
<div class="alert alert-warning">
    <?= __n(
        '{0} swimmer the club entered has not paid yet ({1} in all).',
        '{0} swimmers the club entered have not paid yet ({1} in all).',
        $owing['count'],
        $owing['count'],
        $this->Number->currency($owing['total']),
    ) ?>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header fw-semibold"><?= __('Entered so far') ?></div>
    <?php if ($entered): ?>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= __('Swimmer') ?></th>
                    <th scope="col" class="text-end"><?= __('Events') ?></th>
                    <th scope="col"><?= __('Entered by') ?></th>
                    <th scope="col"><?= __('Payment to the club') ?></th>
                    <th scope="col"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($entered as $row): $s = $row['swimmer']; ?>
                <tr>
                    <td><?= h(trim($s->get('first_name') . ' ' . $s->get('last_name'))) ?></td>
                    <td class="text-end"><?= $row['events'] ?></td>
                    <td class="small">
                        <?= h(implode(', ', array_filter([
                            $row['byClub'] ? __('the club') : null,
                            $row['byThemselves'] ? __('themselves') : null,
                        ]))) ?>
                    </td>
                    <td class="small">
                        <?php $r = $row['clubs']; ?>
                        <?php if ($r === null): ?>
                            <span class="text-muted">—</span>
                        <?php elseif (ClubEntryPayments::isPaid($r)): ?>
                            <span class="badge text-bg-success"><?= __('Paid') ?></span>
                            <?= $this->Number->currency((float)$r->get('total_amount')) ?>
                        <?php elseif ($r->get('payment_status') === 'pending'): ?>
                            <span class="badge text-bg-warning"><?= __('Owes') ?></span>
                            <?= $this->Number->currency((float)$r->get('total_amount')) ?>
                            <?php if ($r->get('payment_requested_at') !== null): ?>
                            <span class="text-muted"><?= __('link sent {0}', h($r->get('payment_requested_at')->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]))) ?></span>
                            <?php endif; ?>
                            <div class="mt-1">
                                <?= $this->Form->postLink(
                                    $emailIsOn ? __('Email the link again') : __('Try emailing the link'),
                                    ['action' => 'requestPayment', $meet->id, $r->get('id')],
                                    ['class' => 'btn btn-sm btn-outline-secondary py-0'],
                                ) ?>
                                <code class="user-select-all small ms-1"><?= h($payments->payUrl($r)) ?></code>
                            </div>
                        <?php else: ?>
                            <span class="text-muted"><?= __('Nothing to pay') ?></span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end">
                        <?php if ($s->get('user_id') !== null): ?>
                        <?= $this->Html->link(__('Entries'), ['action' => 'swimmer', $meet->id, $s->get('user_id')], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php else: ?>
    <div class="card-body small text-muted"><?= __('Nobody is entered yet.') ?></div>
    <?php endif; ?>
</div>
