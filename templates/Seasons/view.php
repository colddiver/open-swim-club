<?php
/**
 * /seasons/view/{seasonId} — per-season detail page.
 *
 * Two modes depending on whether the viewer has a membership:
 *   - Member view: $membership set, $totalSeasonPractices/$groupPractices/
 *     $attendedPractices/$attendanceRate/$groupName/$partners populated.
 *   - Roster view (admin/exec without a membership): $membership null,
 *     $rosterByGroup populated as [groupName => SeasonMembership[]].
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var ?\App\Model\Entity\SeasonMembership $membership
 * @var bool $maySeePartners Member view only: whether this reader really is a member of the season
 * @var ?int $totalSeasonPractices
 * @var ?int $groupPractices
 * @var ?int $attendedPractices
 * @var ?int $attendanceRate
 * @var ?string $groupName
 * @var \App\Model\Entity\SeasonMembership[] $partners
 * @var array<string, \App\Model\Entity\SeasonMembership[]> $rosterByGroup
 */
$this->assign('title', h($season->name ?? __('Season')));

$denom = ($membership ?? null) ? (($groupPractices ?? 0) ?: ($totalSeasonPractices ?? 0)) : 0;
?>

<div class="container py-4" style="max-width:900px">

    <nav aria-label="breadcrumb" class="small mb-2">
        <ol class="breadcrumb mb-0">
            <li class="breadcrumb-item"><a href="/profile"><?= __('Profile') ?></a></li>
            <li class="breadcrumb-item active" aria-current="page"><?= h($season->name ?? '') ?></li>
        </ol>
    </nav>

    <h1 class="h3 fw-bold mb-1"><?= h($season->name ?? '') ?></h1>
    <?php if ($season->start_date || $season->end_date): ?>
    <p class="text-muted mb-4">
        <i class="bi bi-calendar3 me-1"></i>
        <?= h($season->start_date?->i18nFormat(\IntlDateFormatter::LONG) ?? '') ?>
        <?php if ($season->end_date): ?>
        — <?= h($season->end_date->i18nFormat(\IntlDateFormatter::LONG)) ?>
        <?php endif; ?>
    </p>
    <?php endif; ?>

    <?php if (!$membership): ?>
    <div class="alert alert-secondary small d-flex gap-2 align-items-center">
        <i class="bi bi-info-circle-fill flex-shrink-0"></i>
        <div>
            <?= __('You were not a member of this season. Showing the roster — full administrative tools are available in the admin panel.') ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($membership): ?>
    <div class="row g-3 mb-4">
        <?php /* ── Membership card ──────────────────────────────────────── */ ?>
        <div class="col-md-6">
            <div class="card shadow-sm h-100">
                <div class="card-header fw-semibold"><?= __('Your membership') ?></div>
                <div class="card-body">
                    <dl class="row mb-0 small">
                        <dt class="col-5"><?= __('Package') ?></dt>
                        <dd class="col-7"><?= h($membership->season_membership_package->labelled_name ?? '—') ?></dd>

                        <?php if ($groupName): ?>
                        <dt class="col-5"><?= __('Practice group') ?></dt>
                        <dd class="col-7"><?= h($groupName) ?></dd>
                        <?php endif; ?>

                        <dt class="col-5"><?= __('Status') ?></dt>
                        <dd class="col-7">
                            <?php if ($membership->is_cancelled ?? false): ?>
                                <span class="badge text-bg-danger"><?= __('Cancelled') ?></span>
                            <?php elseif ($membership->is_complete ?? false): ?>
                                <span class="badge text-bg-success"><?= __('Complete') ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-warning text-dark"><?= __('Incomplete') ?></span>
                            <?php endif; ?>
                        </dd>

                        <dt class="col-5"><?= __('Paid') ?></dt>
                        <dd class="col-7">
                            <?php if ($membership->is_paid ?? false): ?>
                                <i class="bi bi-check-circle-fill text-success"></i>
                            <?php else: ?>
                                <i class="bi bi-x-circle text-muted"></i>
                            <?php endif; ?>
                        </dd>

                        <?php if (($membership->total_cost ?? null) !== null): ?>
                        <dt class="col-5"><?= __('Total') ?></dt>
                        <dd class="col-7"><?= $this->Number->currency($membership->total_cost) ?></dd>
                        <?php endif; ?>
                    </dl>
                </div>
            </div>
        </div>

        <?php /* ── Practice stats card ──────────────────────────────────── */ ?>
        <div class="col-md-6">
            <div class="card shadow-sm h-100">
                <div class="card-header fw-semibold"><?= __('Practice attendance') ?></div>
                <div class="card-body">
                    <?php if ($denom === 0): ?>
                    <p class="text-muted small mb-0"><?= __('No practices scheduled for this season yet.') ?></p>
                    <?php else: ?>
                    <div class="d-flex justify-content-between align-items-baseline mb-1">
                        <span class="fs-4 fw-semibold"><?= $attendedPractices ?> / <?= $denom ?></span>
                        <?php if ($attendanceRate !== null): ?>
                        <span class="text-muted small"><?= $attendanceRate ?>%</span>
                        <?php endif; ?>
                    </div>
                    <?php if ($attendanceRate !== null): ?>
                    <div class="progress" style="height:6px" role="progressbar" aria-valuenow="<?= $attendanceRate ?>" aria-valuemin="0" aria-valuemax="100">
                        <div class="progress-bar" style="width:<?= $attendanceRate ?>%"></div>
                    </div>
                    <?php endif; ?>
                    <div class="text-muted small mt-2">
                        <?php if ($groupPractices > 0): ?>
                            <?= __('Practices scheduled for your group') ?>: <?= $groupPractices ?>
                            <?php if ($totalSeasonPractices > $groupPractices): ?>
                                <span class="text-muted">(<?= __('total in season') ?>: <?= $totalSeasonPractices ?>)</span>
                            <?php endif; ?>
                        <?php else: ?>
                            <?= __('Total practices in season') ?>: <?= $totalSeasonPractices ?>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <?php endif; /* membership card + attendance card */ ?>

    <?php if ($membership && $maySeePartners): ?>
    <?php /* ── Swimming partners (member view) ────────────────────────── */ ?>
    <div class="card shadow-sm">
        <div class="card-header fw-semibold d-flex align-items-center">
            <span>
                <?= __('Swimming partners') ?>
                <?php if ($groupName): ?>
                <small class="text-muted fw-normal">— <?= h($groupName) ?></small>
                <?php endif; ?>
            </span>
            <span class="badge text-bg-secondary ms-auto"><?= count($partners) ?></span>
        </div>

        <?php if (empty($partners)): ?>
        <div class="card-body text-muted small">
            <?php if (!$groupName): ?>
                <?= __('You were not assigned to a practice group for this season.') ?>
            <?php else: ?>
                <?= __('No other members in your practice group this season.') ?>
            <?php endif; ?>
        </div>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-sm table-hover mb-0">
                <thead class="table-light">
                    <tr>
                        <th><?= __('Name') ?></th>
                        <th><?= __('Package') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($partners as $p): ?>
                    <tr>
                        <td><?= h(trim(($p->user->first_name ?? '') . ' ' . ($p->user->last_name ?? '')) ?: '—') ?></td>
                        <td><?= h($p->season_membership_package->labelled_name ?? '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; /* member-view: partners card */ ?>

    <?php if (!$membership): ?>
    <?php /* ── Roster view (admin / executive) ────────────────────────── */ ?>
    <?php
        $totalRoster = 0;
        foreach ($rosterByGroup ?? [] as $members) { $totalRoster += count($members); }
    ?>
    <div class="card shadow-sm">
        <div class="card-header fw-semibold d-flex align-items-center">
            <span><?= __('Members') ?></span>
            <span class="badge text-bg-secondary ms-auto"><?= $totalRoster ?></span>
        </div>

        <?php if (empty($rosterByGroup)): ?>
        <div class="card-body text-muted small"><?= __('No members for this season.') ?></div>
        <?php else: ?>
        <div class="accordion accordion-flush" id="rosterAccordion">
            <?php $i = 0; foreach ($rosterByGroup as $groupLabel => $members): $i++; ?>
            <div class="accordion-item">
                <h2 class="accordion-header">
                    <button class="accordion-button <?= $i === 1 ? '' : 'collapsed' ?>" type="button"
                            data-bs-toggle="collapse" data-bs-target="#roster-grp-<?= $i ?>"
                            aria-expanded="<?= $i === 1 ? 'true' : 'false' ?>" aria-controls="roster-grp-<?= $i ?>">
                        <span class="fw-semibold me-2"><?= h($groupLabel) ?></span>
                        <span class="badge text-bg-secondary"><?= count($members) ?></span>
                    </button>
                </h2>
                <div id="roster-grp-<?= $i ?>" class="accordion-collapse collapse <?= $i === 1 ? 'show' : '' ?>"
                     data-bs-parent="#rosterAccordion">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead class="table-light">
                                <tr>
                                    <th><?= __('Name') ?></th>
                                    <th><?= __('Package') ?></th>
                                    <th><?= __('Paid') ?></th>
                                    <th><?= __('Status') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($members as $m): ?>
                                <tr>
                                    <td><?= h(trim(($m->user->first_name ?? '') . ' ' . ($m->user->last_name ?? '')) ?: '—') ?></td>
                                    <td><?= h($m->season_membership_package->labelled_name ?? '—') ?></td>
                                    <td>
                                        <?php if ($m->is_paid ?? false): ?>
                                            <i class="bi bi-check-circle-fill text-success"></i>
                                        <?php else: ?>
                                            <i class="bi bi-x-circle text-muted"></i>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php if ($m->is_complete ?? false): ?>
                                            <span class="badge text-bg-success"><?= __('Complete') ?></span>
                                        <?php else: ?>
                                            <span class="badge text-bg-warning text-dark"><?= __('Incomplete') ?></span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; /* roster view */ ?>

</div>
