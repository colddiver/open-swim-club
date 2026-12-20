<?php
/**
 * The swimmers a meet the club enters has, with who entered them and what they owe the club: on
 * Entry Files' entries page and on the meet manager's overview.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var list<array{swimmer: \Cake\Datasource\EntityInterface, events: int, clubs: \Cake\Datasource\EntityInterface|null, theirs: list<\Cake\Datasource\EntityInterface>, lists: list<array{byClub: bool, sessions: list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}>}>}> $entered
 * @var \App\Service\MeetEntries\ClubEntryPayments $payments
 * @var bool $emailIsOn
 * @var string|null $headerActions Buttons for the card's header, as HTML.
 */
use App\Lib\LocalDate;
use App\Service\MeetEntries\ClubEntryPayments;
use App\Service\MeetEntries\EntryCorrections;
?>
<div class="card">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Entered so far') ?></span>
        <span class="ms-auto d-flex gap-2">
            <button type="button" class="btn btn-sm btn-outline-secondary js-events-all" hidden></button>
            <?= $headerActions ?? '' ?>
        </span>
    </div>
    <?php if ($entered): ?>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead>
                <tr>
                    <th scope="col"><?= __('Swimmer') ?></th>
                    <th scope="col"><?= __('Events') ?></th>
                    <th scope="col"><?= __('Entered by') ?></th>
                    <th scope="col"><?= __('Payment') ?></th>
                    <th scope="col"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($entered as $row): $s = $row['swimmer']; ?>
                <tr>
                    <td><?= h(trim($s->get('first_name') . ' ' . $s->get('last_name'))) ?></td>
                    <td><?= $this->element('meet_entries/events_toggle', ['id' => (string)$s->get('id'), 'count' => $row['events']]) ?></td>
                    <td class="small">
                        <?= h(implode(', ', array_filter([
                            $row['clubs'] !== null ? __('the club') : null,
                            $row['theirs'] ? __('themselves') : null,
                        ]))) ?>
                        <?php $corrected = $row['clubs'] !== null ? EntryCorrections::correctedAt($row['clubs']) : null; ?>
                        <?php if ($corrected !== null): ?>
                        <div class="text-muted"><?= h(__('corrected by the swimmer {0}', LocalDate::moment($corrected))) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="small">
                        <?php $r = $row['clubs']; ?>
                        <?php foreach ($row['theirs'] as $own): ?>
                        <div>
                            <?php if (ClubEntryPayments::isPaid($own)): ?>
                            <span class="badge text-bg-success"><?= __('Paid') ?></span>
                            <?= $this->Number->currency((float)$own->get('total_amount')) ?>
                            <?php elseif ($own->get('payment_status') === 'pending'): ?>
                            <span class="badge text-bg-warning"><?= __('Owes') ?></span>
                            <?= $this->Number->currency((float)$own->get('total_amount')) ?>
                            <?php elseif ($own->get('payment_status') === 'not_required'): ?>
                            <span class="text-muted"><?= __('Nothing to pay') ?></span>
                            <?php else: ?>
                            <span class="badge text-bg-secondary"><?= h((string)$own->get('payment_status') ?: '—') ?></span>
                            <?php endif; ?>
                        </div>
                        <?php endforeach; ?>
                        <?php if ($r === null): ?>
                        <?php elseif (ClubEntryPayments::isPaid($r)): ?>
                            <span class="badge text-bg-success"><?= __('Paid') ?></span>
                            <?= $this->Number->currency((float)$r->get('total_amount')) ?>
                        <?php elseif ($r->get('payment_status') === 'pending'): ?>
                            <span class="badge text-bg-warning"><?= __('Owes') ?></span>
                            <?= $this->Number->currency((float)$r->get('total_amount')) ?>
                            <?php if ($r->get('payment_requested_at') !== null): ?>
                            <span class="text-muted"><?= __('link sent {0}', h(LocalDate::moment($r->get('payment_requested_at')))) ?></span>
                            <?php endif; ?>
                            <div class="mt-1">
                                <?= $this->Form->postLink(
                                    $emailIsOn ? __('Email the link again') : __('Try emailing the link'),
                                    $this->Back->from('/admin/meet/entry-files/request-payment/' . $meet->id . '/' . $r->get('id')),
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
                        <?= $this->Html->link(__('Entries'), $this->Back->from('/admin/meet/entry-files/swimmer/' . $meet->id . '/' . $s->get('user_id')), ['class' => 'btn btn-sm btn-outline-secondary']) ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?= $this->element('meet_entries/events_row', ['id' => (string)$s->get('id'), 'columns' => 5, 'lists' => $row['lists']]) ?>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $this->element('meet_entries/events_script') ?>
    <?php else: ?>
    <div class="card-body small text-muted"><?= __('Nobody is entered yet.') ?></div>
    <?php endif; ?>
</div>
