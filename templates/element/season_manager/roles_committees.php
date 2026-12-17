<?php
/**
 * The committees section of the season manager's Roles tab.
 *
 * A committee is permanent -- the social committee is the same committee this year as last -- so
 * the committees themselves are edited through /admin/club/committees. What belongs to the season
 * is who sits on each one and what it set out to do, and that is what this section shows.
 *
 * Members are added inline, like executives. Objectives have a translated title and a rich-text
 * description, so they open the existing form with the committee and season already chosen, and
 * it brings you back here.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \Cake\Collection\CollectionInterface $committees
 * @var array<int, list<\App\Model\Entity\ClubCommitteeMember>> $committeeMembers    by committee id
 * @var array<int, list<\App\Model\Entity\ClubCommitteeObjective>> $committeeObjectives by committee id
 * @var array $users
 */
$base = '/admin/season/season-manager';
$back = $base . '/roles/' . $season->id . '#committees';
$committeeOptions = [];
foreach ($committees as $committee) {
    $committeeOptions[$committee->id] = $committee->name;
}
?>
<div class="row g-3">
    <div class="col-lg-8">
        <?php if ($committees->isEmpty()): ?>
        <div class="card">
            <div class="card-body text-center text-muted py-4">
                <?= __('No committees yet. Create one, then add its members for this season.') ?>
            </div>
        </div>
        <?php endif; ?>

        <?php foreach ($committees as $committee):
            $members = $committeeMembers[$committee->id] ?? [];
            $objectives = $committeeObjectives[$committee->id] ?? [];
        ?>
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center">
                <?php // The name opens the committee's history across every season. ?>
                <?= $this->Html->link(
                    h($committee->name),
                    '/admin/club/committees/view/' . $committee->id . '?' . http_build_query(['back' => $back]),
                    ['class' => 'fw-semibold', 'escapeTitle' => false, 'title' => __('History across all seasons')],
                ) ?>
                <?= $this->Html->link(
                    '<i class="bi bi-pencil"></i>',
                    '/admin/club/committees/edit/' . $committee->id . '?' . http_build_query(['back' => $back]),
                    ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'escapeTitle' => false, 'title' => __('Edit committee')],
                ) ?>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Member') ?></th>
                            <th><?= __('Email') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if (empty($members)): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3"><?= __('Nobody on this committee this season.') ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($members as $member): ?>
                        <tr>
                            <td class="fw-semibold">
                                <?= h($member->user->full_name ?? '—') ?>
                                <?php if ($member->is_chair): ?>
                                <span class="badge text-bg-primary ms-1"><?= __('Chair') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="small text-muted"><?= h($member->user->email ?? '') ?></td>
                            <td class="text-end text-nowrap">
                                <?= $this->Html->link(
                                    '<i class="bi bi-pencil"></i>',
                                    '/admin/club/committee-members/edit/' . $member->id . '?' . http_build_query(['back' => $back]),
                                    ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false],
                                ) ?>
                                <?= $this->Form->postLink(
                                    '<i class="bi bi-trash"></i>',
                                    $base . '/delete-committee-member/' . $season->id . '/' . $member->id,
                                    ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Remove this member from the committee for this season?')],
                                ) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <div class="card-footer">
                <div class="d-flex align-items-center mb-1">
                    <span class="small fw-semibold text-muted"><?= __('Objectives this season') ?></span>
                    <?= $this->Html->link(
                        '<i class="bi bi-plus-lg"></i> ' . __('Add Objective'),
                        '/admin/club/committee-objectives/add?' . http_build_query([
                            'club_committee_id' => $committee->id,
                            'season_id' => $season->id,
                            'back' => $back,
                        ]),
                        ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escapeTitle' => false],
                    ) ?>
                </div>
                <?php if (empty($objectives)): ?>
                <div class="small text-muted"><?= __('None recorded.') ?></div>
                <?php else: ?>
                <ul class="list-unstyled mb-0 small">
                    <?php foreach ($objectives as $objective): ?>
                    <li class="d-flex align-items-center py-1">
                        <span><?= h($objective->title) ?></span>
                        <?= $this->Html->link(
                            '<i class="bi bi-pencil"></i>',
                            '/admin/club/committee-objectives/edit/' . $objective->id . '?' . http_build_query(['back' => $back]),
                            ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'escapeTitle' => false],
                        ) ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="col-lg-4">
        <?php if (!$committees->isEmpty()): ?>
        <div class="card mb-3">
            <div class="card-header fw-semibold"><?= __('Add Committee Member') ?></div>
            <div class="card-body">
                <?= $this->Form->create(null, ['url' => $base . '/add-committee-member/' . $season->id]) ?>
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'label' => __('User'), 'required' => true]) ?>
                <?= $this->Form->control('club_committee_id', ['options' => $committeeOptions, 'empty' => __('-- Select Committee --'), 'label' => __('Committee'), 'required' => true]) ?>
                <?= $this->Form->control('is_chair', ['type' => 'checkbox', 'label' => __('Committee Chair')]) ?>
                <button type="submit" class="btn btn-primary w-100 mt-1"><?= __('Add') ?></button>
                <?= $this->Form->end() ?>
            </div>
        </div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Committees') ?></span>
                <?= $this->Html->link(
                    '<i class="bi bi-plus-lg"></i> ' . __('Add Committee'),
                    '/admin/club/committees/add?' . http_build_query(['back' => $back]),
                    ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escapeTitle' => false],
                ) ?>
            </div>
            <div class="card-body small text-muted">
                <?= __('A committee carries on from one season to the next. Its members and objectives are recorded for each season.') ?>
            </div>
        </div>
    </div>
</div>
