<?php
/**
 * The swimmers a meet the club enters has, with who entered them and what they owe the club: on
 * Entry Files' entries page and on the meet's own page.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var list<array{swimmer: \Cake\Datasource\EntityInterface, events: int, byClub: bool, byThemselves: bool, clubs: \Cake\Datasource\EntityInterface|null}> $entered
 * @var \App\Service\MeetEntries\ClubEntryPayments $payments
 * @var bool $emailIsOn
 * @var string|null $headerActions Buttons for the card's header, as HTML.
 */
use App\Service\MeetEntries\ClubEntryPayments;
?>
<div class="card">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Entered so far') ?></span>
        <?php if (!empty($headerActions)): ?>
        <span class="ms-auto d-flex gap-2"><?= $headerActions ?></span>
        <?php endif; ?>
    </div>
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
                                    ['prefix' => 'Admin/Meet', 'controller' => 'EntryFiles', 'action' => 'requestPayment', $meet->id, $r->get('id')],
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
                        <?= $this->Html->link(__('Entries'), ['prefix' => 'Admin/Meet', 'controller' => 'EntryFiles', 'action' => 'swimmer', $meet->id, $s->get('user_id')], ['class' => 'btn btn-sm btn-outline-secondary']) ?>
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
