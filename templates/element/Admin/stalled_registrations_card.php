<?php
/**
 * The people who confirmed their address and then never finished signing up.
 *
 * Registration is two steps and only the first announces itself. Somebody picks a password, clicks
 * the link in their email, lands on the form that asks for name, date of birth, phone and address —
 * and if they close the tab there, nothing tells anyone. The account can sign in, has no name, and
 * every request sends it back to the same form. They are not stuck on an error; they stopped.
 *
 * Shown on the same screens as the unconfirmed-accounts card and beside it, because the two are
 * neighbouring halves of one question — who started signing up and did not arrive — and somebody
 * looking at one is in a position to act on the other.
 *
 * The two lists never overlap: this one is scoped to accounts that can sign in, and the other to
 * accounts that cannot. Nobody is chased twice for two different reasons.
 *
 * @var \App\View\AppView $this
 * @var list<\App\Model\Entity\User> $stalled Those who stopped, longest-stalled first.
 * @var bool $stalledOverflow Whether more are stalled than are shown.
 */
$stalled = $stalled ?? [];
$stalledOverflow = $stalledOverflow ?? false;
// Delete is a superuser's (config/permissions.php); the button goes to the screen that says what
// deleting this account costs, so nobody else is offered a door that would refuse them.
$canDelete = (bool)$this->request->getAttribute('identity')?->get('is_superuser');
?>
<?php if ($stalled): ?>
<div class="card mb-4 border-warning">
    <div class="card-header d-flex align-items-center">
        <span class="card-title">
            <i class="bi bi-hourglass-split text-warning me-2" aria-hidden="true"></i>
            <?= __n(
                'One person started signing up and never finished',
                '{0} people started signing up and never finished',
                count($stalled),
                count($stalled),
            ) ?>
        </span>
        <?= $this->Html->link(
            __('All accounts'),
            ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'index'],
            ['class' => 'btn btn-sm btn-outline-secondary ms-auto'],
        ) ?>
    </div>
    <div class="card-body">
        <p class="text-muted small">
            <?= __('They confirmed their email address, so their account works — but they stopped on the form that asks for their name, date of birth, phone and address, and until it is filled in they cannot register for a season. Send them the way back, or open their record and fill it in yourself if you know who they are.') ?>
        </p>
        <p class="text-muted small">
            <?= __('Many of these are bots, not people: they can confirm an address too. Remind someone you recognise; leave a stranger alone. Each person can be reminded twice, and the list covers the last {0} days.', \App\Service\StalledRegistrations::WITHIN_DAYS) ?>
            <?= $this->Html->link(
                __('How to tell them apart'),
                ['prefix' => false, 'plugin' => null, 'controller' => 'Help', 'action' => 'view', 'sign-ups-and-bots'],
            ) ?>
        </p>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <caption class="visually-hidden"><?= __('Accounts that never finished the sign-up form') ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= __('Who') ?></th>
                        <th scope="col"><?= __('Registered') ?></th>
                        <th scope="col"><?= __('Last reminder') ?></th>
                        <th scope="col" class="text-end"><?= __('Actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($stalled as $member): ?>
                    <?php
                    $name = trim((string)($member->full_name ?? ''));
                    $extra = (array)$member->get('additional_data');
                    $nudgedAt = $extra['profile_nudge_sent_at'] ?? null;
                    ?>
                    <tr>
                        <td>
                            <?php if ($name !== ''): ?>
                                <span class="d-block fw-semibold"><?= h($name) ?></span>
                            <?php else: ?>
                                <?php // No name is the normal case here — not giving one is why they are on this list. ?>
                                <span class="d-block fw-semibold"><?= h($member->username) ?></span>
                            <?php endif; ?>
                            <span class="d-block small text-muted"><?= h($member->email) ?></span>
                        </td>
                        <td class="small text-muted">
                            <?= h($member->created?->i18nFormat(\IntlDateFormatter::MEDIUM)) ?>
                        </td>
                        <td class="small text-muted">
                            <?php if ($nudgedAt !== null): ?>
                                <?= h((new \Cake\I18n\DateTime($nudgedAt))->i18nFormat(\IntlDateFormatter::MEDIUM)) ?>
                            <?php else: ?>
                                <span class="text-muted">—</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?= $this->Html->link(
                                __x('verb', 'Open'),
                                ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'view', $member->id],
                                ['class' => 'btn btn-sm btn-outline-secondary me-1'],
                            ) ?>
                            <?php if ($canDelete): ?>
                                <?= $this->Html->link(
                                    __('Delete'),
                                    ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'delete', $member->id],
                                    ['class' => 'btn btn-sm btn-outline-danger me-1'],
                                ) ?>
                            <?php endif; ?>
                            <?php if ($member->profileNudgesSent() >= \App\Model\Entity\User::PROFILE_NUDGE_LIMIT): ?>
                                <span class="small text-muted"><?= __('Reminded twice') ?></span>
                            <?php else: ?>
                                <?= $this->Form->postLink(
                                    $nudgedAt !== null ? __('Remind again') : __('Send a reminder'),
                                    ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'sendProfileNudge', $member->id],
                                    ['class' => 'btn btn-sm btn-outline-primary'],
                                ) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($stalledOverflow): ?>
            <p class="small text-muted mt-2 mb-0">
                <?= __('Others are stalled too; the longest-stalled are shown.') ?>
            </p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
