<?php
/**
 * A committee and its history, season by season.
 *
 * Who sits on a committee and what it sets out to do are edited from the season manager's Roles
 * tab, one season at a time. This page is the long view: every season the committee has had
 * members or objectives, newest first, each linking back to that season's tab.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCommittee $committee
 * @var array<int, array{season: \App\Model\Entity\Season|null, members?: list<\App\Model\Entity\ClubCommitteeMember>, objectives?: list<\App\Model\Entity\ClubCommitteeObjective>}> $history
 * @var string|null $backUrl
 */
$this->assign('title', hd($committee->name ?? ''));
$self = '/admin/club/committees/view/' . $committee->id;
?>
<div class="d-flex align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $backUrl ?? '/admin/club/committees', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2 ms-auto">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/club/committees/edit/' . $committee->id . '?' . http_build_query(['back' => $self]), ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/club/committees/delete/' . $committee->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this committee?')]) ?>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header fw-semibold"><?= hd($committee->name ?? '') ?></div>
    <div class="card-body">
        <?php if (trim(strip_tags((string)$committee->description)) !== ''): ?>
        <div><?= html_entity_decode($committee->description ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></div>
        <?php else: ?>
        <span class="text-muted"><?= __('No description.') ?></span>
        <?php endif; ?>
    </div>
</div>

<h2 class="h5 mb-3"><?= __('History') ?></h2>

<?php if (empty($history)): ?>
<div class="card">
    <div class="card-body text-center text-muted py-4">
        <?= __('Nobody has been on this committee yet. Members and objectives are added from the Roles tab of a season.') ?>
    </div>
</div>
<?php endif; ?>

<?php foreach ($history as $seasonId => $entry):
    $season = $entry['season'];
    $members = $entry['members'] ?? [];
    $objectives = $entry['objectives'] ?? [];
?>
<div class="card mb-3">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= h($season->name ?? __('Season {0}', $seasonId)) ?></span>
        <?= $this->Html->link(
            '<i class="bi bi-person-badge me-1"></i>' . __('Open in the season manager'),
            '/admin/season/season-manager/roles/' . $seasonId . '#committees',
            ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'escape' => false],
        ) ?>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <div class="small fw-semibold text-muted mb-1"><?= __('Members') ?></div>
                <?php if (empty($members)): ?>
                <div class="small text-muted"><?= __('None recorded.') ?></div>
                <?php else: ?>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($members as $member): ?>
                    <li>
                        <?= $this->Html->link(h($member->user->full_name ?? '—'), '/admin/users/view/' . $member->user_id) ?>
                        <?php if ($member->is_chair): ?>
                        <span class="badge text-bg-primary ms-1"><?= __('Chair') ?></span>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
            <div class="col-md-6">
                <div class="small fw-semibold text-muted mb-1"><?= __('Objectives') ?></div>
                <?php if (empty($objectives)): ?>
                <div class="small text-muted"><?= __('None recorded.') ?></div>
                <?php else: ?>
                <ul class="list-unstyled mb-0">
                    <?php foreach ($objectives as $objective): ?>
                    <li>
                        <?= $this->Html->link(h($objective->title ?? '—'), '/admin/club/committee-objectives/view/' . $objective->id . '?' . http_build_query(['back' => $self])) ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
<?php endforeach; ?>
