<?php
/**
 * User account merge — three stages driven by $stage: pickA / pickB / review.
 *
 * @var \App\View\AppView $this
 * @var string $stage
 * @var \App\Model\Entity\User|null $userA
 * @var \App\Model\Entity\User[] $suggested
 * @var \App\Model\Entity\User[] $candidates
 * @var string $q
 * @var \App\Model\Entity\User $survivor
 * @var \App\Model\Entity\User $loser
 * @var array $fields
 * @var array<string,int> $survivorSummary
 * @var array<string,int> $loserSummary
 * @var array<string,string> $contentLabels
 */

use App\Lib\LocalDate;

$this->assign('title', __('Merge Accounts'));

/** Compact one-line identity for a user row. */
$identityLine = function ($u): string {
    $name = trim(($u->first_name ?? '') . ' ' . ($u->last_name ?? '')) ?: ($u->username ?? '');
    $bits = array_filter([
        $u->email ?? null,
        $u->phone ?? null,
        $u->date_of_birth?->format('Y-m-d'),
    ]);
    return h($name) . ($bits ? ' <span class="text-muted small">· ' . h(implode(' · ', $bits)) . '</span>' : '');
};
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back to Users'), '/admin/users', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<h1 class="h4 mb-3"><i class="bi bi-people me-1"></i> <?= __('Merge Duplicate Accounts') ?></h1>

<?php if ($stage === 'review'): ?>
<?php
    $survivorName = trim(($survivor->first_name ?? '') . ' ' . ($survivor->last_name ?? '')) ?: $survivor->username;
    $loserName    = trim(($loser->first_name ?? '') . ' ' . ($loser->last_name ?? '')) ?: $loser->username;
?>
<div class="alert alert-warning d-flex align-items-start gap-2">
    <i class="bi bi-exclamation-triangle-fill fs-5"></i>
    <div>
        <strong><?= __('This cannot be undone.') ?></strong>
        <?= __('The older account is kept; the newer duplicate is deleted after all its related content is re-associated. Choose which value to keep for each field below.') ?>
    </div>
</div>

<?= $this->Form->create(null, ['url' => '/admin/users/merge', 'type' => 'post']) ?>
<?= $this->Form->hidden('survivor_id', ['value' => $survivor->id]) ?>
<?= $this->Form->hidden('loser_id', ['value' => $loser->id]) ?>

<div class="row g-3 mb-3">
    <div class="col-md-6">
        <div class="card border-success h-100">
            <div class="card-header bg-success-subtle d-flex align-items-center">
                <span class="fw-semibold"><i class="bi bi-shield-check me-1"></i> <?= __('Kept account') ?></span>
                <span class="badge text-bg-success ms-auto"><?= __('Older') ?></span>
            </div>
            <div class="card-body">
                <div class="fw-semibold"><?= h($survivorName) ?></div>
                <div class="small text-muted"><?= h($survivor->email ?? '—') ?> · <?= h($survivor->username) ?></div>
                <div class="small text-muted"><?= __('Created') ?>: <?= h(LocalDate::day($survivor->created) ?: '—') ?></div>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card border-danger h-100">
            <div class="card-header bg-danger-subtle d-flex align-items-center">
                <span class="fw-semibold"><i class="bi bi-trash me-1"></i> <?= __('Removed account') ?></span>
                <span class="badge text-bg-danger ms-auto"><?= __('Newer') ?></span>
            </div>
            <div class="card-body">
                <div class="fw-semibold text-decoration-line-through"><?= h($loserName) ?></div>
                <div class="small text-muted"><?= h($loser->email ?? '—') ?> · <?= h($loser->username) ?></div>
                <div class="small text-muted"><?= __('Created') ?>: <?= h(LocalDate::day($loser->created) ?: '—') ?></div>
            </div>
        </div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header fw-semibold"><?= __('Field values') ?> <span class="text-muted small fw-normal"><?= __('(differences are highlighted; the more recent value is pre-selected)') ?></span></div>
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th style="width:18%"><?= __('Field') ?></th>
                    <th><?= __('Keep (older)') ?></th>
                    <th><?= __('From removed (newer)') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($fields as $f): ?>
                <tr<?= $f['differ'] ? ' class="table-warning"' : '' ?>>
                    <td class="fw-semibold"><?= h($f['label']) ?></td>
                    <td>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="field[<?= h($f['key']) ?>]" value="survivor"
                                   id="f-<?= h($f['key']) ?>-s" <?= $f['default'] === 'survivor' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="f-<?= h($f['key']) ?>-s">
                                <?= $f['survivorDisplay'] !== null && $f['survivorDisplay'] !== '' ? h($f['survivorDisplay']) : '<span class="text-muted">' . __('(empty)') . '</span>' ?>
                            </label>
                        </div>
                    </td>
                    <td>
                        <?php if ($f['differ']): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="field[<?= h($f['key']) ?>]" value="loser"
                                   id="f-<?= h($f['key']) ?>-l" <?= $f['default'] === 'loser' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="f-<?= h($f['key']) ?>-l">
                                <?= $f['loserDisplay'] !== null && $f['loserDisplay'] !== '' ? h($f['loserDisplay']) : '<span class="text-muted">' . __('(empty)') . '</span>' ?>
                            </label>
                        </div>
                        <?php else: ?>
                        <span class="text-muted small"><?= __('same') ?></span>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header fw-semibold"><?= __('Related content to be re-associated') ?></div>
    <div class="card-body">
        <?php $allKeys = array_unique(array_merge(array_keys($survivorSummary), array_keys($loserSummary))); ?>
        <?php if (empty($allKeys)): ?>
        <p class="text-muted mb-0"><?= __('Neither account owns tracked content — only audit references will be updated.') ?></p>
        <?php else: ?>
        <table class="table table-sm w-auto mb-0">
            <thead class="table-light"><tr>
                <th><?= __('Content') ?></th>
                <th class="text-end"><?= __('Kept') ?></th>
                <th class="text-end"><?= __('Removed') ?></th>
                <th class="text-end"><?= __('After merge') ?></th>
            </tr></thead>
            <tbody>
                <?php foreach ($allKeys as $k): $s = $survivorSummary[$k] ?? 0; $l = $loserSummary[$k] ?? 0; ?>
                <tr>
                    <td><?= h($contentLabels[$k] ?? $k) ?></td>
                    <td class="text-end"><?= $s ?></td>
                    <td class="text-end"><?= $l ?></td>
                    <td class="text-end fw-semibold"><?= $s + $l ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>

<div class="d-flex gap-2">
    <button type="submit" class="btn btn-danger"
            onclick="return confirm(<?= h(json_encode(__('Merge “{0}” into “{1}”? This permanently deletes the newer account.', $loserName, $survivorName))) ?>);">
        <i class="bi bi-people-fill me-1"></i> <?= __('Merge Accounts') ?>
    </button>
    <?= $this->Html->link(__('Choose a different account'), '/admin/users/merge?a=' . $survivor->id, ['class' => 'btn btn-outline-secondary']) ?>
    <?= $this->Html->link(__('Cancel'), '/admin/users', ['class' => 'btn btn-link']) ?>
</div>
<?= $this->Form->end() ?>

<?php else: ?>
<?php /* ── pickA / pickB stages ─────────────────────────────────────────── */ ?>

<?php if ($stage === 'pickB' && $userA): ?>
<div class="card border-primary mb-3">
    <div class="card-header bg-primary-subtle fw-semibold"><i class="bi bi-1-circle me-1"></i> <?= __('First account') ?></div>
    <div class="card-body d-flex align-items-center">
        <div><?= $identityLine($userA) ?></div>
        <?= $this->Html->link(__('Change'), '/admin/users/merge', ['class' => 'btn btn-sm btn-outline-secondary ms-auto']) ?>
    </div>
</div>
<h2 class="h6 text-muted mb-2"><i class="bi bi-2-circle me-1"></i> <?= __('Select the duplicate account to merge into it') ?></h2>
<?php else: ?>
<p class="text-muted"><?= __('Pick the first account, then the duplicate to merge into it. The older account is always kept.') ?></p>
<?php endif; ?>

<?php if ($stage === 'pickB' && !empty($suggested)): ?>
<div class="card mb-3">
    <div class="card-header fw-semibold"><i class="bi bi-magic me-1"></i> <?= __('Likely duplicates') ?>
        <span class="text-muted small fw-normal"><?= __('(shared birthdate, phone, or name)') ?></span>
    </div>
    <div class="list-group list-group-flush">
        <?php foreach ($suggested as $c): ?>
        <div class="list-group-item d-flex justify-content-between align-items-center">
            <div><?= $identityLine($c) ?></div>
            <?= $this->Html->link('<i class="bi bi-arrow-left-right"></i> ' . __('Compare'),
                '/admin/users/merge?a=' . $userA->id . '&b=' . $c->id,
                ['class' => 'btn btn-sm btn-primary', 'escapeTitle' => false]) ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<form method="get" action="/admin/users/merge" class="card mb-3">
    <?php if (!empty($userA)): ?><input type="hidden" name="a" value="<?= h($userA->id) ?>"><?php endif; ?>
    <div class="card-body">
        <label class="form-label small mb-1" for="merge-q"><?= __('Search by name, email, or username') ?></label>
        <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input type="text" name="q" id="merge-q" class="form-control" value="<?= h($q ?? '') ?>" autocomplete="off" placeholder="<?= h(__('Start typing a name…')) ?>">
            <button type="submit" class="btn btn-secondary"><?= __('Search') ?></button>
        </div>
    </div>
</form>

<?php if (($q ?? '') !== ''): ?>
<div class="card">
    <div class="card-header fw-semibold"><?= __('Search results') ?></div>
    <?php if (empty($candidates)): ?>
    <div class="card-body text-muted"><?= __('No matching accounts found.') ?></div>
    <?php else: ?>
    <div class="list-group list-group-flush">
        <?php foreach ($candidates as $c): ?>
        <div class="list-group-item d-flex justify-content-between align-items-center">
            <div><?= $identityLine($c) ?></div>
            <?php if ($stage === 'pickB' && $userA): ?>
            <?= $this->Html->link('<i class="bi bi-arrow-left-right"></i> ' . __('Compare'),
                '/admin/users/merge?a=' . $userA->id . '&b=' . $c->id,
                ['class' => 'btn btn-sm btn-primary', 'escapeTitle' => false]) ?>
            <?php else: ?>
            <?= $this->Html->link(__('Select') . ' <i class="bi bi-arrow-right"></i>',
                '/admin/users/merge?a=' . $c->id,
                ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false]) ?>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>
<?php endif; ?>
