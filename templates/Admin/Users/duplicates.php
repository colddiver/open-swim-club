<?php
/**
 * @var \App\View\AppView $this
 * @var array<int, array<string, mixed>> $candidates
 * @var array<int, array<string, mixed>> $dismissedPairs
 */
$this->assign('title', __('Possible duplicate accounts'));

/** One account, as it appears on either side of a suggested pair. */
$side = function (array $u): string {
    $name = trim(($u['first_name'] ?? '') . ' ' . ($u['last_name'] ?? ''));
    ob_start(); ?>
    <div class="small">
        <div class="fw-semibold"><?= h($name ?: $u['username']) ?></div>
        <div class="text-muted"><?= h($u['email']) ?></div>
        <div class="text-muted">
            <?= $u['date_of_birth'] ? h((string)$u['date_of_birth']) : __('no date of birth') ?>
            <?php if (empty($u['active'])): ?>
                · <span class="text-danger"><?= __('inactive') ?></span>
            <?php endif; ?>
        </div>
    </div>
    <?php return (string)ob_get_clean();
};
?>
<ul class="nav nav-tabs mb-4" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#pane-suggested"
                type="button" role="tab">
            <?= __('Suggested') ?>
            <span class="badge text-bg-primary ms-1"><?= count($candidates) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#pane-dismissed"
                type="button" role="tab">
            <?= __('Not duplicates') ?>
            <span class="badge text-bg-secondary ms-1"><?= count($dismissedPairs) ?></span>
        </button>
    </li>
</ul>

<div class="tab-content">
    <div class="tab-pane fade show active" id="pane-suggested" role="tabpanel">

        <div class="alert alert-info small">
            <?= __('Two accounts are suggested here when they are called the same thing and something else agrees — a birthday, an address, a phone number. Sharing an email address on its own is not enough: four pairs of members here are couples using one mailbox, and they are deliberately not listed.') ?>
        </div>

        <?php if (!$candidates): ?>
            <div class="card"><div class="card-body text-center text-muted py-5">
                <i class="bi bi-check2-circle fs-1 d-block mb-2" aria-hidden="true"></i>
                <?= __('Nothing looks like a duplicate at the moment.') ?>
            </div></div>
        <?php endif; ?>

        <?php foreach ($candidates as $pair): ?>
        <div class="card mb-3">
            <div class="card-body">
                <div class="row align-items-center g-3">
                    <div class="col-md-4"><?= $side($pair['a']) ?></div>
                    <div class="col-md-4"><?= $side($pair['b']) ?></div>
                    <div class="col-md-4">
                        <div class="mb-2">
                            <?php foreach ($pair['reasons'] as $reason): ?>
                                <span class="badge text-bg-light border fw-normal"><?= h($reason) ?></span>
                            <?php endforeach; ?>
                        </div>
                        <div class="d-flex flex-wrap gap-2">
                            <?= $this->Html->link(
                                __('Compare and merge'),
                                '/admin/users/merge?a=' . urlencode((string)$pair['a']['id'])
                                    . '&b=' . urlencode((string)$pair['b']['id']),
                                ['class' => 'btn btn-sm btn-primary'],
                            ) ?>
                            <?= $this->Form->postLink(
                                __('Not duplicates'),
                                ['action' => 'dismissDuplicate'],
                                [
                                    'class' => 'btn btn-sm btn-outline-secondary',
                                    'data' => ['a' => $pair['a']['id'], 'b' => $pair['b']['id']],
                                    'confirm' => __('Stop suggesting these two?'),
                                ],
                            ) ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="tab-pane fade" id="pane-dismissed" role="tabpanel">
        <p class="text-muted small">
            <?= __('Pairs somebody has looked at and ruled out. They are kept so the same two are not offered again — put one back if it was a mistake.') ?>
        </p>

        <?php if (!$dismissedPairs): ?>
            <div class="card"><div class="card-body text-muted py-4 text-center">
                <?= __('Nothing has been ruled out yet.') ?>
            </div></div>
        <?php else: ?>
        <div class="card"><div class="card-body p-0">
            <table class="table table-sm mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th><?= __('Account') ?></th>
                        <th><?= __('Account') ?></th>
                        <th><?= __('Ruled out') ?></th>
                        <th style="width:9rem"></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($dismissedPairs as $row): ?>
                    <tr>
                        <td class="small">
                            <?= h(trim((string)$row['a_name'])) ?><br>
                            <span class="text-muted"><?= h($row['a_email']) ?></span>
                        </td>
                        <td class="small">
                            <?= h(trim((string)$row['b_name'])) ?><br>
                            <span class="text-muted"><?= h($row['b_email']) ?></span>
                        </td>
                        <td class="small text-muted">
                            <?= $row['created']
                                ? h($this->Time->format($row['created'], \IntlDateFormatter::MEDIUM))
                                : '' ?>
                        </td>
                        <td class="text-end">
                            <?= $this->Form->postLink(
                                __('Suggest it again'),
                                ['action' => 'restoreDuplicate'],
                                [
                                    'class' => 'btn btn-sm btn-outline-secondary',
                                    'data' => ['id' => $row['id']],
                                ],
                            ) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div></div>
        <?php endif; ?>
    </div>
</div>
