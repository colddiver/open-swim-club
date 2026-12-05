<?php
/**
 * @var \App\View\AppView $this
 * @var array<int, array<string, mixed>> $roles
 * @var array<int, array{id:int,name:string,members:int}> $groups
 * @var string $accountKind
 */
$this->assign('title', __('Roles and Permissions'));

$account = array_values(array_filter($roles, fn($r) => $r['kind'] === $accountKind));
$earned  = array_values(array_filter($roles, fn($r) => $r['kind'] !== $accountKind));

/** One role, its rules, and the people who hold it today. */
$card = function (array $role): string {
    ob_start(); ?>
    <div class="card mb-3">
        <div class="card-header d-flex align-items-center">
            <span class="fw-semibold"><?= h($role['label']) ?></span>
            <span class="badge text-bg-secondary ms-auto">
                <?= __('{0} people', count($role['holders'])) ?>
            </span>
        </div>
        <div class="card-body">
            <dl class="row mb-0 small">
                <dt class="col-sm-3"><?= __('What it allows') ?></dt>
                <dd class="col-sm-9"><?= h($role['grants']) ?></dd>

                <dt class="col-sm-3"><?= __('Where it comes from') ?></dt>
                <dd class="col-sm-9"><?= h($role['from']) ?></dd>

                <dt class="col-sm-3"><?= __('To grant or remove it') ?></dt>
                <dd class="col-sm-9 mb-0"><?= h($role['change']) ?></dd>
            </dl>
        </div>
        <?php if ($role['holders']): ?>
        <div class="card-footer bg-white">
            <div class="d-flex flex-wrap gap-2">
                <?php foreach ($role['holders'] as $holder): ?>
                    <span class="badge text-bg-light border fw-normal">
                        <?= h($holder['name']) ?>
                        <?php if (!empty($holder['detail'])): ?>
                            <span class="text-muted">· <?= h($holder['detail']) ?></span>
                        <?php endif; ?>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
        <?php else: ?>
        <div class="card-footer bg-white small text-muted"><?= __('Nobody holds this at the moment.') ?></div>
        <?php endif; ?>
    </div>
    <?php return (string)ob_get_clean();
};
?>

<div class="row">
    <div class="col-lg-9">

        <div class="alert alert-info">
            <p class="mb-2">
                <?= __('There is no screen on this site where permissions are handed out. There are two quite different ways somebody comes to have them, and knowing which one you are dealing with is most of the battle.') ?>
            </p>
            <p class="mb-0">
                <?= __('An {0} is written on the account: somebody set it, and somebody can unset it. An {1} is not stored anywhere — it is worked out from club data each time it is needed, so it cannot be given or taken away on the person. You change the thing that causes it.', '<strong>' . h(__('account role')) . '</strong>', '<strong>' . h(__('earned role')) . '</strong>') ?>
            </p>
        </div>

        <h2 class="h5 mt-4"><?= __('Account roles') ?></h2>
        <p class="text-muted small">
            <?= __('Set on the person, on their own edit screen. Everyone starts as an ordinary user, which is not listed here because it allows nothing beyond being signed in.') ?>
        </p>
        <?php foreach ($account as $role): ?>
            <?= $card($role) ?>
        <?php endforeach; ?>

        <h2 class="h5 mt-4"><?= __('Earned roles') ?></h2>
        <p class="text-muted small">
            <?= __('Worked out from club data. Nobody is given these — they follow from a coaching assignment, a committee seat or a registration, and they go away on their own when that ends.') ?>
        </p>
        <?php foreach ($earned as $role): ?>
            <?= $card($role) ?>
        <?php endforeach; ?>

        <h2 class="h5 mt-4"><?= __('Groups') ?></h2>
        <div class="card">
            <div class="card-body">
                <div class="alert alert-warning small mb-3">
                    <strong><?= __('Groups do not affect permissions at present.') ?></strong>
                    <?= __('They came with the login system and duplicate the account role. Nothing on this site checks them — being in the group called Admin does not make anybody an administrator, and most of the people in it are not one. They are kept because finer-grained roles, a treasurer or a store manager for instance, are the natural thing to build on them.') ?>
                </div>
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Group') ?></th>
                            <th class="text-end" style="width:10rem"><?= __('People in it') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($groups as $group): ?>
                        <tr>
                            <td><?= h($group['name']) ?></td>
                            <td class="text-end"><?= $this->Number->format($group['members']) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    </div>
</div>
