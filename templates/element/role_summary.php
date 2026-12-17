<?php
/**
 * What one person can do on this site, and why.
 *
 * Rendered in two places from the same data. On a member's own profile it is read-only -- it
 * answers "why can I not see that?", which is the only question they have. In the admin area it
 * also says which screen controls each role, because the answer is almost never the user's own
 * edit page: a coach stops being a coach by being taken off the coaching staff, not by anything
 * done to their account.
 *
 * @var \App\View\AppView $this
 * @var array<int, array<string, mixed>> $held
 * @var bool $manage Whether to explain how each role is changed.
 */
$manage = $manage ?? false;
?>
<div class="card mb-3">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold">
            <i class="bi bi-shield-lock me-1" aria-hidden="true"></i><?= __('Permissions') ?>
        </span>
        <?php if ($manage): ?>
            <?= $this->Html->link(
                __('How access works'),
                '/admin/permissions',
                ['class' => 'btn btn-sm btn-outline-secondary ms-auto'],
            ) ?>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$held): ?>
            <p class="text-muted small mb-0">
                <?= $manage
                    ? __('This person has no permissions beyond being signed in.')
                    : __('You are signed in, and that is all. The members-only parts of the site open once your registration for the current season is paid.') ?>
            </p>
        <?php else: ?>
            <dl class="row mb-0 small">
                <?php foreach ($held as $role): ?>
                    <dt class="col-sm-4">
                        <span class="badge text-bg-primary fw-normal"><?= h($role['label']) ?></span>
                    </dt>
                    <dd class="col-sm-8">
                        <?= h($role['grants']) ?>
                        <?php if (!empty($role['detail'])): ?>
                            <span class="text-muted">· <?= h($role['detail']) ?></span>
                        <?php endif; ?>
                        <?php if ($manage): ?>
                            <br><span class="text-muted"><?= h($role['change']) ?></span>
                        <?php endif; ?>
                    </dd>
                <?php endforeach; ?>
            </dl>
        <?php endif; ?>
    </div>
</div>
