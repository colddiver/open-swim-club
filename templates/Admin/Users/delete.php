<?php
/**
 * Confirmation before deleting an account.
 *
 * Deliberately a screen and not a browser dialog: what happens to a deleted
 * member's history is neither simple nor entirely tidy, and the person clicking
 * the button is the only one who can judge whether that is acceptable for this
 * particular account.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var array<string,int> $summary        Rows this account owns, per table.
 * @var array<string,string> $contentLabels
 */
$this->assign('title', __('Delete {0}', $user->full_name ?: $user->username));

// What the database does on its own, which is not what "delete everything"
// suggests: three tables cascade, swim times are detached and kept, and the
// rest is left pointing at an id that will not resolve.
$cascades = ['social_accounts', 'meet_participants'];
?>
<div class="row justify-content-center">
    <div class="col-lg-8">

        <div class="card border-danger shadow-sm">
            <div class="card-header bg-danger text-white fw-semibold">
                <i class="bi bi-exclamation-octagon me-1" aria-hidden="true"></i>
                <?= __('Delete this account?') ?>
            </div>
            <div class="card-body">

                <p class="mb-3">
                    <?= __('You are about to permanently delete {0} ({1}).',
                        '<strong>' . hd($user->full_name ?: $user->username) . '</strong>',
                        hd($user->email)) ?>
                    <?= __('This cannot be undone.') ?>
                </p>

                <?php if (!empty($summary)): ?>
                <p class="mb-2"><?= __('This account holds:') ?></p>
                <ul class="list-group list-group-flush mb-3">
                    <?php foreach ($summary as $table => $count): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-center py-2">
                        <span><?= h($contentLabels[$table] ?? $table) ?></span>
                        <span class="d-flex align-items-center gap-2">
                            <span class="badge text-bg-secondary"><?= (int)$count ?></span>
                            <?php if (in_array($table, $cascades, true)): ?>
                                <span class="badge text-bg-danger"><?= __('deleted') ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-warning"><?= __('left without an owner') ?></span>
                            <?php endif; ?>
                        </span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php else: ?>
                <p class="text-muted"><?= __('This account owns no tracked records.') ?></p>
                <?php endif; ?>

                <div class="alert alert-warning">
                    <p class="mb-2">
                        <strong><?= __('Deleting a member does not erase their history.') ?></strong>
                    </p>
                    <p class="mb-2 small">
                        <?= __('Their sign-in details, linked social accounts and meet participations go. Any swim times they appear in are kept and detached, so club records stay correct. Everything else above — registrations, payments, orders, roles, attendance — stays in the database still referring to an account that no longer exists, and will show as blank wherever it is listed.') ?>
                    </p>
                    <p class="mb-0 small">
                        <?= __('If this is a duplicate account, {0} instead: it moves the history onto the account you keep and then removes this one cleanly.',
                            $this->Html->link(__('merge it'), '/admin/users/merge?a=' . $user->id, ['class' => 'alert-link'])) ?>
                        <?= __('If you simply want to stop someone signing in, switch off "Can sign in" on their account instead.') ?>
                    </p>
                </div>

                <div class="d-flex justify-content-between">
                    <?= $this->Html->link(
                        '<i class="bi bi-arrow-left me-1"></i>' . __('Cancel'),
                        $this->Back->to('/admin/users/view/' . $user->id),
                        ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]
                    ) ?>
                    <?= $this->Form->postLink(
                        '<i class="bi bi-trash me-1"></i>' . __('Yes, delete this account'),
                        $this->Back->along('/admin/users/delete/' . $user->id),
                        [
                            'class'   => 'btn btn-danger',
                            'escapeTitle' => false,
                            'confirm' => __('Last chance — permanently delete {0}?', $user->full_name ?: $user->username),
                        ]
                    ) ?>
                </div>

            </div>
        </div>
    </div>
</div>
