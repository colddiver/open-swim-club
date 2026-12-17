<?php
/**
 * The people who registered and cannot sign in.
 *
 * Self-registration leaves an account inactive until the member clicks the link in their email.
 * When that mail goes to spam or never arrives, the member is stranded silently: they have an
 * account, they cannot use it, and nobody is told. The account simply sits there.
 *
 * So it is said on every screen where somebody would be in a position to act — the admin dashboard,
 * the users list, and a season's overview — rather than on one of them and only for whoever thought
 * to look. The same card, from one place, so the three cannot come to disagree.
 *
 * Site-wide rather than scoped to a season even on the season screen, and that is not an oversight:
 * an account that cannot sign in cannot have registered for a season either, so scoping it there
 * would reliably show nothing.
 *
 * @var \App\View\AppView $this
 * @var list<\App\Model\Entity\User> $waiting Those stranded, longest wait first.
 * @var bool $overflow Whether more are waiting than are shown.
 */

use App\Lib\LocalDate;

$waiting = $waiting ?? [];
$overflow = $overflow ?? false;
// As on the stalled-registrations card: Delete is a superuser's, and goes to its confirmation.
$canDelete = \App\Auth\Staff::isSuperuser($this->request->getAttribute('identity'));
?>
<?php if ($waiting): ?>
<div class="card mb-4 border-warning">
    <?php
    /*
     * The button is pushed to the edge by `ms-auto`, not by `justify-content-between`.
     *
     * AdminLTE gives every `.card-header` a clearfix `::after`, and in a flex header that
     * pseudo-element counts as a flex item of its own -- an empty third one, after the title and
     * the button. Space-between then shares the free space out in two gaps instead of one and
     * leaves the button adrift near the middle of the header, which is what this card looked
     * like. An auto margin puts the button at the right edge and the invisible item stays out of
     * the way behind it.
     */
    ?>
    <div class="card-header d-flex align-items-center">
        <span class="card-title">
            <i class="bi bi-exclamation-triangle text-warning me-2" aria-hidden="true"></i>
            <?= __n(
                'One person registered and cannot sign in',
                '{0} people registered and cannot sign in',
                count($waiting),
                count($waiting),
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
            <?= __('They confirm their address by clicking a link in the email we send. Until they do, the account cannot be used. Send the email again if it never arrived, or switch the account on yourself from their record if you know who they are.') ?>
        </p>
        <p class="text-muted small">
            <?= __('Many of these are bots, and the address they typed may belong to someone who never signed up. Send the email again only to someone you recognise. The list covers the last {0} days.', \App\Service\UnconfirmedAccounts::WITHIN_DAYS) ?>
            <?= $this->Html->link(
                __('How to tell them apart'),
                ['prefix' => false, 'plugin' => null, 'controller' => 'Help', 'action' => 'view', 'sign-ups-and-bots'],
            ) ?>
        </p>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <caption class="visually-hidden"><?= __('Accounts waiting for their address to be confirmed') ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?= __('Who') ?></th>
                        <th scope="col"><?= __('Registered') ?></th>
                        <th scope="col" class="text-end"><?= __('Actions') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($waiting as $member): ?>
                    <tr>
                        <td>
                            <?php $name = trim((string)($member->full_name ?? '')); ?>
                            <?php // The username when there is no name, as on the other card: it is often what gives a bot away. ?>
                            <span class="d-block fw-semibold"><?= h($name !== '' ? $name : $member->username) ?></span>
                            <span class="d-block small text-muted"><?= h($member->email) ?></span>
                        </td>
                        <td class="small text-muted">
                            <?= h(LocalDate::day($member->created)) ?>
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
                            <?= $this->Form->postLink(
                                __('Send the email again'),
                                ['prefix' => 'Admin', 'controller' => 'Users', 'action' => 'resendInvite', $member->id],
                                ['class' => 'btn btn-sm btn-outline-primary'],
                            ) ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($overflow): ?>
            <p class="small text-muted mt-2 mb-0">
                <?= __('Others are waiting too; the longest-waiting are shown.') ?>
            </p>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>
