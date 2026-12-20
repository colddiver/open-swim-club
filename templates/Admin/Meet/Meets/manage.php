<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var int $totalRegs
 * @var int $confirmedRegs
 * @var int $paidRegs
 * @var int $pendingRegs
 * @var \App\Model\Entity\StoreGroupOrder[] $groupOrders
 * @var int $volunteerCount
 * @var array $clubStats
 * @var array $genderMap
 * @var array $ageGenderStats
 * @var array $genderTotals
 * @var list<array<string, mixed>>|null $entered AdminEntries::entered(), for a meet another club hosts
 * @var array{count: int, total: float, names: list<string>} $owing
 * @var \App\Service\MeetEntries\ClubEntryPayments $payments
 * @var bool $emailIsOn
 */
$this->assign('title', $title ?? '');
?>

<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'manage']) ?>

<div class="row g-3">

    <!-- Registrations card -->
    <div class="col-sm-6 col-xl-3">
        <a href="/admin/meet/meets/registrations/<?= $meet->id ?>" class="text-decoration-none text-reset">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="fs-1 text-primary"><i class="bi bi-person-lines-fill"></i></div>
                    <div>
                        <div class="fs-4 fw-bold"><?= $totalRegs ?></div>
                        <div class="text-muted small"><?= __('Total Registrations') ?></div>
                        <div class="mt-1">
                            <span class="badge text-bg-success"><?= __('{0} confirmed', $confirmedRegs) ?></span>
                            <?php if ($pendingRegs > 0): ?>
                            <span class="badge text-bg-warning ms-1"><?= __('{0} pending', $pendingRegs) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="card-footer bg-transparent text-primary small fw-semibold">
                    <?= __('View Registrations') ?> <i class="bi bi-arrow-right ms-1"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Payments card -->
    <div class="col-sm-6 col-xl-3">
        <a href="/admin/meet/meets/registrations/<?= $meet->id ?>" class="text-decoration-none text-reset">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="fs-1 text-success"><i class="bi bi-credit-card"></i></div>
                    <div>
                        <div class="fs-4 fw-bold"><?= $paidRegs ?></div>
                        <div class="text-muted small"><?= __('Paid Registrations') ?></div>
                        <?php if ($totalRegs > 0): ?>
                        <div class="progress mt-2" style="height:6px;width:80px">
                            <div class="progress-bar bg-success" style="width:<?= round($paidRegs / $totalRegs * 100) ?>%"></div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="card-footer bg-transparent text-success small fw-semibold">
                    <?= __('View Payments') ?> <i class="bi bi-arrow-right ms-1"></i>
                </div>
            </div>
        </a>
    </div>

    <?php if (!$meet->is_externally_hosted): // Only a meet the club hosts has a store, volunteers and other clubs. ?>
    <!-- Store orders card -->
    <div class="col-sm-6 col-xl-3">
        <a href="/admin/meet/meets/store-orders/<?= $meet->id ?>" class="text-decoration-none text-reset">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="fs-1 text-warning"><i class="bi bi-bag"></i></div>
                    <div>
                        <div class="fs-4 fw-bold"><?= count($groupOrders) ?></div>
                        <div class="text-muted small"><?= __('Group Orders') ?></div>
                        <?php foreach ($groupOrders as $go): ?>
                        <small class="d-block text-muted">
                            <?= h($go->store_order_status?->name ?? '') ?>
                            <?php if ($go->deadline): ?>
                            · <?= __('Due') ?> <?= h($go->deadline->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::NONE])) ?>
                            <?php endif; ?>
                        </small>
                        <?php endforeach; ?>
                    </div>
                </div>
                <div class="card-footer bg-transparent text-warning small fw-semibold">
                    <?= __('View Store Orders') ?> <i class="bi bi-arrow-right ms-1"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Volunteers card -->
    <div class="col-sm-6 col-xl-3">
        <a href="/admin/meet/meets/volunteers/<?= $meet->id ?>" class="text-decoration-none text-reset">
            <div class="card h-100 border-0 shadow-sm">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="fs-1 text-info"><i class="bi bi-people"></i></div>
                    <div>
                        <div class="fs-4 fw-bold"><?= $volunteerCount ?></div>
                        <div class="text-muted small"><?= __('Volunteers') ?></div>
                    </div>
                </div>
                <div class="card-footer bg-transparent text-info small fw-semibold">
                    <?= __('View Volunteers') ?> <i class="bi bi-arrow-right ms-1"></i>
                </div>
            </div>
        </a>
    </div>

    <!-- Clubs card -->
    <div class="col-sm-6 col-xl-3">
        <div class="card h-100 border-0 shadow-sm">
            <div class="card-body d-flex align-items-start gap-3">
                <div class="fs-1 text-secondary"><i class="bi bi-shield-fill"></i></div>
                <div class="flex-grow-1">
                    <div class="fs-4 fw-bold"><?= count($clubStats) ?></div>
                    <div class="text-muted small mb-2"><?= __('Clubs Registered') ?></div>
                    <?php foreach ($clubStats as $club): ?>
                    <div class="d-flex justify-content-between align-items-center small">
                        <span class="fw-semibold"><?= h($club['club_code'] ?: '—') ?></span>
                        <?php if (!empty($club['club_name']) && $club['club_name'] !== $club['club_code']): ?>
                        <span class="text-muted text-truncate mx-2" style="max-width:90px"><?= h($club['club_name']) ?></span>
                        <?php endif; ?>
                        <span class="badge text-bg-secondary ms-auto"><?= $club['swimmer_count'] ?></span>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <?php endif; ?>

    <!-- Age Groups & Gender card -->
    <?php if (!empty($ageGenderStats)): ?>
    <div class="col-md-6">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body">
                <div class="d-flex align-items-start gap-3">
                    <div class="fs-1 text-purple" style="color:#7c3aed"><i class="bi bi-bar-chart-steps"></i></div>
                    <div class="flex-grow-1">
                        <div class="fw-semibold mb-1"><?= __('Age Groups & Gender') ?></div>
                        <?php
                        $genderIds = array_unique(array_merge(...array_values(array_map('array_keys', $ageGenderStats))));
                        sort($genderIds);
                        ?>
                        <!-- Gender totals summary -->
                        <div class="mb-2">
                            <?php foreach ($genderIds as $gid): ?>
                            <span class="badge text-bg-secondary me-1">
                                <?= h($genderMap[$gid] ?? $gid) ?>: <?= $genderTotals[$gid] ?? 0 ?>
                            </span>
                            <?php endforeach; ?>
                        </div>
                        <!-- Breakdown table -->
                        <table class="table table-sm table-borderless mb-0" style="font-size:0.8rem">
                            <thead class="table-light">
                                <tr>
                                    <th><?= __('Age Group') ?></th>
                                    <?php foreach ($genderIds as $gid): ?>
                                    <th class="text-center"><?= h($genderMap[$gid] ?? $gid) ?></th>
                                    <?php endforeach; ?>
                                    <th class="text-center text-muted"><?= __('Total') ?></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($ageGenderStats as $ageLabel => $counts): ?>
                                <?php $rowTotal = array_sum($counts); ?>
                                <tr>
                                    <td><?= h($ageLabel) ?></td>
                                    <?php foreach ($genderIds as $gid): ?>
                                    <td class="text-center"><?= $counts[$gid] ?? '—' ?></td>
                                    <?php endforeach; ?>
                                    <td class="text-center text-muted"><?= $rowTotal ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($entered !== null): ?>
    <?php /* Another club hosts it and the club enters it: members register online once it is published,
             the club enters the others itself, and Entry Files makes the file the host receives. */ ?>
    <div class="col-12">
        <?php
        $deadline = $meet->registration_deadline;
        if (!$meet->is_published) {
            $online = __('Members cannot register online until the meet is published.');
        } elseif ($deadline !== null && $deadline->isPast()) {
            $online = __('Online registration closed on {0}.', $deadline->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]));
        } elseif ($deadline !== null) {
            $online = __('Members can register online until {0}.', $deadline->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]));
        } else {
            $online = __('Members can register online. The meet has no registration deadline: set one with Edit.');
        }
        $entryFiles = ['prefix' => 'Admin/Meet', 'controller' => 'EntryFiles'];
        $headerActions = $this->Html->link(
            '<i class="bi bi-person-plus me-1" aria-hidden="true"></i>' . h(__('Enter a swimmer yourself')),
            $entryFiles + ['action' => 'entries', $meet->id],
            ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false],
        ) . $this->Html->link(
            '<i class="bi bi-file-earmark-arrow-down me-1" aria-hidden="true"></i>' . h(__('Entry file')),
            $entryFiles + ['action' => 'index', $meet->id],
            ['class' => 'btn btn-sm btn-primary', 'escapeTitle' => false],
        );
        ?>
        <p class="mb-2"><i class="bi bi-globe me-1 text-muted" aria-hidden="true"></i><?= h($online) ?></p>
        <?php if ($owing['count'] > 0): ?>
        <div class="alert alert-warning py-2">
            <?= __n(
                '{0} swimmer the club entered has not paid yet ({1} in all).',
                '{0} swimmers the club entered have not paid yet ({1} in all).',
                $owing['count'],
                $owing['count'],
                $this->Number->currency($owing['total']),
            ) ?>
        </div>
        <?php endif; ?>
        <?= $this->element('meet_entries/entered', compact('meet', 'entered', 'payments', 'emailIsOn', 'headerActions')) ?>
    </div>
    <?php endif; ?>

</div>
