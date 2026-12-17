<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 */

use App\Lib\ClockTime;
use App\Lib\LocalDate;

$this->assign('title', hd($season->name ?? ''));
?>
<?php if (empty($season->practices)): ?>
<div class="alert alert-warning d-flex align-items-center justify-content-between" role="alert">
    <span>
        <i class="bi bi-calendar-x me-2" aria-hidden="true"></i>
        <?= __('This season has no practices scheduled.') ?>
    </span>
    <?= $this->Html->link(
        '<i class="bi bi-calendar-plus me-1" aria-hidden="true"></i>' . __('Add Practices'),
        $this->Back->from('/admin/season/seasons/add-practices/' . $season->id . '/1'),
        ['class' => 'btn btn-warning btn-sm', 'escapeTitle' => false]
    ) ?>
</div>
<?php endif; ?>
<?php if (empty($season->events)): ?>
<div class="alert alert-info d-flex align-items-center justify-content-between" role="alert">
    <span>
        <i class="bi bi-calendar-event me-2" aria-hidden="true"></i>
        <?= __('This season has no recurring events.') ?>
    </span>
    <?= $this->Html->link(
        '<i class="bi bi-calendar2-plus me-1" aria-hidden="true"></i>' . __('Add Events'),
        $this->Back->from('/admin/season/seasons/add-events/' . $season->id . '/1'),
        ['class' => 'btn btn-info btn-sm', 'escapeTitle' => false]
    ) ?>
</div>
<?php endif; ?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/season/seasons'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-magic"></i> ' . __('Edit with Wizard'), $this->Back->from('/admin/season/seasons/edit-wizard/' . $season->id . '/1'), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Quick Edit'), $this->Back->from('/admin/season/seasons/edit/' . $season->id), ['class' => 'btn btn-outline-primary', 'escapeTitle' => false]) ?>
        <?php if (!empty($seasonWidget)): ?>
        <?= $this->Html->link('<i class="bi bi-layout-text-window-reverse"></i> ' . __('Manage Jumbotron'), '/admin/widgets/edit/' . $seasonWidget->id, ['class' => 'btn btn-outline-info', 'escapeTitle' => false]) ?>
        <?php else: ?>
        <?= $this->Form->postLink('<i class="bi bi-layout-text-window-reverse"></i> ' . __('Create Jumbotron'), $this->Back->along('/admin/season/seasons/create-widget/' . $season->id), ['class' => 'btn btn-outline-info', 'escapeTitle' => false, 'confirm' => __('Create and publish a jumbotron hero widget for this season?')]) ?>
        <?php endif; ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/season/seasons/delete/' . $season->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this season?')]) ?>
    </div>
</div>

<div class="row g-3">
    <!-- Basic Info -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Basic Information') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($season->name ?? '') ?></dd>
                    <dt class="col-sm-5"><?= __('Start Date') ?></dt>
                    <dd class="col-sm-7"><?= h($season->start_date) ?></dd>
                    <dt class="col-sm-5"><?= __('End Date') ?></dt>
                    <dd class="col-sm-7"><?= h($season->end_date) ?></dd>
                    <dt class="col-sm-5"><?= __('Registrations:') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($season->is_closed_for_registration): ?>
                            <span class="badge text-bg-warning"><?= __('Closed') ?></span>
                        <?php else: ?>
                            <span class="badge text-bg-success"><?= __('Open') ?></span>
                        <?php endif; ?>
                    </dd>
                </dl>
            </div>
        </div>
    </div>

    <!-- Fees -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold d-flex align-items-center">
                <span><?= __('Fee Schedules') ?></span>
                <?php // Fees are kept by the wizard, on its second step. ?>
                <?= $this->Html->link(
                    '<i class="bi bi-pencil me-1" aria-hidden="true"></i>' . __('Edit'),
                    $this->Back->from('/admin/season/seasons/edit-wizard/' . $season->id . '/2'),
                    ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'escapeTitle' => false]
                ) ?>
            </div>
            <?php
            $feesByType = ['club' => [], 'coach' => [], 'swimmer' => []];
            foreach ($season->fee_schedules ?? [] as $fs) {
                $applies = $fs->club_fee_type->applies_to ?? 'swimmer';
                $feesByType[$applies][] = $fs;
            }
            $typeLabels = ['club' => __('Club'), 'coach' => __('Coach'), 'swimmer' => __('Swimmer')];
            ?>
            <?php if (empty($season->fee_schedules)): ?>
            <div class="card-body">
                <p class="text-muted mb-0"><?= __('No fee schedules defined.') ?></p>
            </div>
            <?php else: ?>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Applies To') ?></th>
                            <th class="text-end"><?= __('Amount') ?></th>
                            <th><?= __('Valid From') ?></th>
                            <th><?= __('Valid Until') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($feesByType as $type => $schedules): ?>
                    <?php foreach ($schedules as $fs): ?>
                    <tr>
                        <td><span class="badge text-bg-secondary"><?= $typeLabels[$type] ?></span></td>
                        <td class="text-end fw-semibold"><?= $this->Number->currency($fs->amount) ?></td>
                        <td><?= $fs->valid_from ? h(LocalDate::day($fs->valid_from)) : '<span class="text-muted">—</span>' ?></td>
                        <td><?= $fs->valid_until ? h(LocalDate::day($fs->valid_until)) : '<span class="text-muted">—</span>' ?></td>
                    </tr>
                    <?php endforeach; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Description -->
    <?php if ($season->description): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->RichText->html($season->description) ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php
    $dayNames = [
        1 => __('Monday'),    2 => __('Tuesday'),   3 => __('Wednesday'),
        4 => __('Thursday'),  5 => __('Friday'),    6 => __('Saturday'),  7 => __('Sunday'),
    ];
    ?>

    <!-- Practice Schedule Summary -->
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold d-flex align-items-center">
                <span>
                    <?= __('Practice Schedule') ?>
                    <?php if (!empty($season->practices)): ?>
                    <span class="badge text-bg-secondary ms-1"><?= __('{0} total', count($season->practices)) ?></span>
                    <?php endif; ?>
                </span>
                <div class="d-flex gap-2 ms-auto">
                <a href="/admin/season/practices?season_id=<?= $season->id ?>" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-list-ul" aria-hidden="true"></i> <?= __('Manage Practices') ?>
                </a>
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button"
                            data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> <?= __('Add') ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a class="dropdown-item" href="<?= h($this->Back->from('/admin/season/practices/add?season_id=' . $season->id)) ?>">
                                <i class="bi bi-calendar2-check me-1" aria-hidden="true"></i>
                                <?= __('Add Single Practice') ?>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= h($this->Back->from('/admin/season/seasons/add-practices/' . $season->id . '/1')) ?>">
                                <i class="bi bi-calendar-range me-1" aria-hidden="true"></i>
                                <?= __('Add Recurring Practices') ?>
                            </a>
                        </li>
                    </ul>
                </div>
                </div>
            </div>
            <div class="card-body py-2">
            <?php if (empty($season->practices)): ?>
                <p class="text-muted mb-0"><?= __('No practices scheduled.') ?></p>
            <?php else: ?>
                <?php
                $schedule = [];
                foreach ($season->practices as $p) {
                    $dow          = (int)(new \DateTime($p->date->format('Y-m-d')))->format('N');
                    $start        = $p->start_time->format('H:i');
                    $end          = $p->end_time->format('H:i');
                    $placeId   = $p->place_id ?? '';
                    $placeName = $p->place->name ?? '—';
                    $key          = $dow . '|' . $start . '|' . $end . '|' . $placeId;
                    if (!isset($schedule[$key])) {
                        $schedule[$key] = ['dow' => $dow, 'start' => $start, 'end' => $end, 'place' => $placeName, 'count' => 0];
                    }
                    $schedule[$key]['count']++;
                }
                usort($schedule, fn($a, $b) => $a['dow'] <=> $b['dow'] ?: strcmp($a['start'], $b['start']));
                ?>
                <table class="table table-sm mb-0">
                    <caption class="visually-hidden"><?= __('Practice schedule summary') ?></caption>
                    <thead><tr>
                        <th><?= __('Day') ?></th>
                        <th><?= __('Time') ?></th>
                        <th><?= __('Place') ?></th>
                        <th class="text-end"><?= __('# Practices') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($schedule as $row): ?>
                    <tr>
                        <td><?= h($dayNames[$row['dow']] ?? $row['dow']) ?></td>
                        <td><?= h(ClockTime::say($row['start'])) ?> – <?= h(ClockTime::say($row['end'])) ?></td>
                        <td><?= h($row['place']) ?></td>
                        <td class="text-end"><?= $row['count'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Events Schedule Summary -->
    <div class="col-12">
        <?php
        // Group events by name + day-of-week + time; collect event types
        $eventsSchedule = [];
        $eventTypeCounts = []; // type_id => ['name' => ..., 'count' => ...]
        foreach ($season->events as $e) {
            $dow      = (int)(new \DateTime($e->date->format('Y-m-d')))->format('N');
            $start    = $e->start_time->format('H:i');
            $end      = $e->end_time->format('H:i');
            $name     = $e->name ?? '';
            $typeId   = $e->club_event_type_id ?? 0;
            $typeName = $e->club_event_type->name ?? __('Uncategorised');
            $key      = $typeId . '|' . $name . '|' . $dow . '|' . $start . '|' . $end;
            if (!isset($eventsSchedule[$key])) {
                $eventsSchedule[$key] = [
                    'id'        => $e->id,
                    'name'      => $name,
                    'dow'       => $dow,
                    'start'     => $start,
                    'end'       => $end,
                    'type_id'   => $typeId,
                    'type_name' => $typeName,
                    'count'     => 0,
                ];
            }
            $eventsSchedule[$key]['count']++;
            if (!isset($eventTypeCounts[$typeId])) {
                $eventTypeCounts[$typeId] = ['name' => $typeName, 'count' => 0];
            }
            $eventTypeCounts[$typeId]['count']++;
        }
        usort($eventsSchedule, fn($a, $b) =>
            strcmp($a['type_name'], $b['type_name']) ?: $a['dow'] <=> $b['dow'] ?: strcmp($a['name'], $b['name'])
        );
        ?>
        <div class="card">
            <div class="card-header fw-semibold d-flex align-items-center">
                <span>
                    <?= __('Events') ?>
                    <?php if (!empty($season->events)): ?>
                    <span class="badge text-bg-secondary ms-1"><?= __('{0} total', count($season->events)) ?></span>
                    <?php endif; ?>
                </span>
                <div class="d-flex gap-2 ms-auto">
                <a href="/admin/club/events?season_id=<?= $season->id ?>" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-list-ul" aria-hidden="true"></i> <?= __('Manage Events') ?>
                </a>
                <div class="dropdown">
                    <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button"
                            data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-plus-lg" aria-hidden="true"></i> <?= __('Add') ?>
                    </button>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li>
                            <a class="dropdown-item" href="<?= h($this->Back->from('/admin/club/events/add?season_id=' . $season->id)) ?>">
                                <i class="bi bi-calendar2-check me-1" aria-hidden="true"></i>
                                <?= __('Add Single Event') ?>
                            </a>
                        </li>
                        <li>
                            <a class="dropdown-item" href="<?= h($this->Back->from('/admin/season/seasons/add-events/' . $season->id . '/1')) ?>">
                                <i class="bi bi-calendar-range me-1" aria-hidden="true"></i>
                                <?= __('Add Recurring Events') ?>
                            </a>
                        </li>
                    </ul>
                </div>
                </div>
            </div>
            <div class="card-body py-2">
            <?php if (empty($season->events)): ?>
                <p class="text-muted mb-0"><?= __('No events scheduled.') ?></p>
            <?php else: ?>
                <!-- Event type filter pills -->
                <div class="d-flex flex-wrap gap-2 mb-3" id="event-type-filters" role="group" aria-label="<?= __('Filter by event type') ?>">
                    <button type="button" class="btn btn-sm btn-secondary active" data-type-filter="all">
                        <?= __('All') ?>
                        <span class="badge text-bg-light text-dark ms-1"><?= count($season->events) ?></span>
                    </button>
                    <?php foreach ($eventTypeCounts as $typeId => $typeInfo): ?>
                    <button type="button" class="btn btn-sm btn-outline-secondary" data-type-filter="<?= h($typeId) ?>">
                        <?= h($typeInfo['name']) ?>
                        <span class="badge text-bg-secondary ms-1"><?= $typeInfo['count'] ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
                <!-- Events grouped table -->
                <table class="table table-sm mb-0" id="events-schedule-table">
                    <caption class="visually-hidden"><?= __('Events schedule summary') ?></caption>
                    <thead><tr>
                        <th><?= __('Event') ?></th>
                        <th><?= __('Type') ?></th>
                        <th><?= __('Day') ?></th>
                        <th><?= __('Time') ?></th>
                        <th class="text-end"><?= __('# Events') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($eventsSchedule as $row): ?>
                    <tr data-type-id="<?= h($row['type_id']) ?>">
                        <td><?= h($row['name']) ?></td>
                        <td><span class="badge text-bg-secondary"><?= h($row['type_name']) ?></span></td>
                        <td><?= h($dayNames[$row['dow']] ?? $row['dow']) ?></td>
                        <td><?= h(ClockTime::say($row['start'])) ?> – <?= h(ClockTime::say($row['end'])) ?></td>
                        <td class="text-end"><?= $row['count'] ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <script>
                (function () {
                    var filters = document.getElementById('event-type-filters');
                    var rows    = document.querySelectorAll('#events-schedule-table tbody tr');
                    filters.addEventListener('click', function (e) {
                        var btn = e.target.closest('button[data-type-filter]');
                        if (!btn) return;
                        filters.querySelectorAll('button').forEach(function (b) {
                            b.classList.remove('active', 'btn-secondary');
                            b.classList.add('btn-outline-secondary');
                        });
                        btn.classList.add('active', 'btn-secondary');
                        btn.classList.remove('btn-outline-secondary');
                        var filter = btn.getAttribute('data-type-filter');
                        rows.forEach(function (row) {
                            row.hidden = filter !== 'all' && row.getAttribute('data-type-id') !== filter;
                        });
                    });
                }());
                </script>
            <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Related: Executives -->
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold d-flex align-items-center">
                <span>
                    <?= __('Executives') ?>
                    <?php if (!empty($season->club_executives)): ?>
                    <span class="badge text-bg-secondary ms-1"><?= count($season->club_executives) ?></span>
                    <?php endif; ?>
                </span>
                <?= $this->Html->link(
                    '<i class="bi bi-plus-lg me-1" aria-hidden="true"></i>' . __('Add Executive'),
                    $this->Back->from('/admin/club/executives/add?season_id=' . $season->id),
                    ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'escapeTitle' => false]
                ) ?>
            </div>
            <div class="card-body p-0">
            <?php if (empty($season->club_executives)): ?>
                <p class="text-muted p-3 mb-0"><?= __('No executives assigned.') ?></p>
            <?php else: ?>
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Name') ?></th>
                            <th><?= __('Role') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($season->club_executives as $exec): ?>
                    <tr>
                        <td><?= $this->Html->link(
                            h(trim(($exec->user->first_name ?? '') . ' ' . ($exec->user->last_name ?? '')) ?: '—'),
                            '/admin/users/view/' . h($exec->user_id)
                        , ['escapeTitle' => false]) ?></td>
                        <td><?= h($exec->club_executive_role->name ?? '—') ?></td>
                        <td class="text-end text-nowrap">
                            <?= $this->Html->link(
                                '<i class="bi bi-pencil" aria-hidden="true"></i>',
                                $this->Back->from('/admin/club/executives/edit/' . $exec->id),
                                ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit')]
                            ) ?>
                            <?= $this->Form->postLink(
                                '<i class="bi bi-trash" aria-hidden="true"></i>',
                                $this->Back->from('/admin/club/executives/delete/' . $exec->id),
                                ['class' => 'btn btn-sm btn-outline-danger ms-1', 'escapeTitle' => false,
                                 'confirm' => __('Remove this executive?'), 'title' => __('Delete')]
                            ) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Related: Coaches -->
    <div class="col-md-6">
        <?= $this->List->relatedPanel('Coaches', [
            'user.full_name' => ['label' => __('Coach'), 'hd' => true, 'sortable' => false],
            'fee'             => ['label' => __('Fee'), 'format' => 'currency'],
        ], $season->coaches, [
            'adminPrefix' => true,
            'addNew'      => $this->Back->from('/admin/club/coaches/add?season_id=' . $season->id),
            'controller'  => 'ClubCoaches',
            'actionUrls'  => [
                'view' => $this->Back->from('/admin/club/coaches/view/{id}'),
                'edit' => $this->Back->from('/admin/club/coaches/edit/{id}'),
                'delete' => $this->Back->from('/admin/club/coaches/delete/{id}'),
            ],
        ]) ?>
    </div>

    <!-- Related: Membership Packages -->
    <?php
    $pkgCounts = [];
    foreach ($season->memberships ?? [] as $m) {
        $pkgId = $m->season_membership_package_id ?? null;
        if ($pkgId !== null) {
            $pkgCounts[$pkgId] = ($pkgCounts[$pkgId] ?? 0) + 1;
        }
    }
    ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold d-flex align-items-center">
                <span>
                    <?= __('Membership Packages') ?>
                    <?php if (!empty($season->membership_packages)): ?>
                    <span class="badge text-bg-secondary ms-1"><?= count($season->membership_packages) ?></span>
                    <?php endif; ?>
                </span>
                <?= $this->Html->link(
                    '<i class="bi bi-plus-lg me-1" aria-hidden="true"></i>' . __('Add Package'),
                    $this->Back->from('/admin/season/membership-packages/add?season_id=' . $season->id),
                    ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'escapeTitle' => false]
                ) ?>
            </div>
            <div class="card-body p-0">
            <?php if (empty($season->membership_packages)): ?>
                <p class="text-muted p-3 mb-0"><?= __('No membership packages defined.') ?></p>
            <?php else: ?>
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Package') ?></th>
                            <th><?= __('Type') ?></th>
                            <th class="text-end"><?= __('Fee') ?></th>
                            <th class="text-end"><?= __('Registrations') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($season->membership_packages as $pkg): ?>
                    <tr>
                        <td><?= $this->Html->link(hd($pkg->name ?? '—'), $this->Back->from('/admin/season/membership-packages/view/' . $pkg->id), ['escapeTitle' => false]) ?></td>
                        <td>
                            <?php if ($pkg->is_coach_package): ?>
                                <span class="badge text-bg-info"><?= __('Coach') ?></span>
                            <?php elseif ($pkg->is_for_new_swimmers === true): ?>
                                <span class="badge text-bg-secondary"><?= __('New Swimmers') ?></span>
                            <?php elseif ($pkg->is_for_new_swimmers === false): ?>
                                <span class="badge text-bg-secondary"><?= __('Returning') ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-light text-dark"><?= __('All') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end"><?= $pkg->fee !== null ? $this->Number->currency($pkg->fee) : '<span class="text-muted">—</span>' ?></td>
                        <td class="text-end">
                            <?php $regCount = $pkgCounts[$pkg->id] ?? 0; ?>
                            <?php if ($regCount > 0): ?>
                                <span class="badge text-bg-success"><?= $regCount ?></span>
                            <?php else: ?>
                                <span class="text-muted">0</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?= $this->Html->link(
                                '<i class="bi bi-pencil" aria-hidden="true"></i>',
                                $this->Back->from('/admin/season/membership-packages/edit/' . $pkg->id),
                                ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit')]
                            ) ?>
                            <?= $this->Form->postLink(
                                '<i class="bi bi-trash" aria-hidden="true"></i>',
                                $this->Back->from('/admin/season/membership-packages/delete/' . $pkg->id),
                                ['class' => 'btn btn-sm btn-outline-danger ms-1', 'escapeTitle' => false,
                                 'confirm' => __('Delete this package?'), 'title' => __('Delete')]
                            ) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Related: Memberships -->
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold d-flex align-items-center">
                <span>
                    <?= __('Memberships') ?>
                    <?php if (!empty($season->memberships)): ?>
                    <?php $completeCount = count(array_filter((array)$season->memberships, fn($m) => $m->is_complete ?? false)); ?>
                    <span class="badge text-bg-secondary ms-1"><?= __('{0} total', count($season->memberships)) ?></span>
                    <span class="badge text-bg-success ms-1"><?= __('{0} complete', $completeCount) ?></span>
                    <?php endif; ?>
                </span>
                <?= $this->Html->link(
                    '<i class="bi bi-plus-lg me-1" aria-hidden="true"></i>' . __('Add Membership'),
                    $this->Back->from('/admin/season/memberships/add?season_id=' . $season->id),
                    ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'escapeTitle' => false]
                ) ?>
            </div>
            <div class="card-body p-0">
            <?php if (empty($season->memberships)): ?>
                <p class="text-muted p-3 mb-0"><?= __('No memberships yet.') ?></p>
            <?php else: ?>
                <?php
                $memberships = (array)$season->memberships;
                usort($memberships, function ($a, $b) {
                    $aPaid = (bool)($a->is_paid ?? false);
                    $bPaid = (bool)($b->is_paid ?? false);
                    if ($aPaid !== $bPaid) {
                        return $aPaid <=> $bPaid; // unpaid (false=0) before paid (true=1)
                    }
                    return strcmp($a->user->last_name ?? '', $b->user->last_name ?? '');
                });
                ?>
                <div class="table-responsive">
                <table class="table table-sm table-hover mb-0" id="memberships-table">
                    <caption class="visually-hidden"><?= __('Season memberships') ?></caption>
                    <thead class="table-light">
                        <tr>
                            <th class="sortable" data-col="0" style="cursor:pointer"><?= __('Member') ?> <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th class="sortable" data-col="1" style="cursor:pointer"><?= __('Age Group') ?> <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th class="sortable text-center" data-col="2" style="cursor:pointer"><?= __('Waiver') ?> <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th class="sortable text-center" data-col="3" style="cursor:pointer"><?= __('Paid') ?> <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th class="sortable text-center" data-col="4" style="cursor:pointer"><?= __('Gov. Body') ?> <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th class="sortable text-center" data-col="5" style="cursor:pointer"><?= __('Complete') ?> <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th class="sortable text-center" data-col="6" style="cursor:pointer"><?= __('Cancelled') ?> <i class="bi bi-arrow-down-up text-muted small"></i></th>
                            <th class="text-end"><?= __('Actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($memberships as $m): ?>
                    <tr>
                        <td><?= $this->Html->link(
                            h(trim(($m->user->first_name ?? '') . ' ' . ($m->user->last_name ?? '')) ?: '—'),
                            '/admin/users/view/' . h($m->user_id)
                        , ['escapeTitle' => false]) ?></td>
                        <td><?= h($m->swim_age_group->label ?? '—') ?></td>
                        <td class="text-center" data-sort="<?= $m->is_waiver_accepted ? '1' : '0' ?>">
                            <?php if ($m->is_waiver_accepted): ?>
                                <span class="badge text-bg-success"><?= __('Yes') ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-secondary"><?= __('No') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center" data-sort="<?= $m->is_paid ? '1' : '0' ?>">
                            <?php if ($m->is_paid): ?>
                                <span class="badge text-bg-success"><?= __('Yes') ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-warning"><?= __('No') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center" data-sort="<?= $m->is_registered_with_governing_body ? '1' : '0' ?>">
                            <?php if ($m->is_registered_with_governing_body): ?>
                                <span class="badge text-bg-success"><?= __('Yes') ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-secondary"><?= __('No') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center" data-sort="<?= $m->is_complete ? '1' : '0' ?>">
                            <?php if ($m->is_complete): ?>
                                <span class="badge text-bg-success"><?= __('Yes') ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-warning"><?= __('No') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-center" data-sort="<?= $m->is_cancelled ? '1' : '0' ?>">
                            <?php if ($m->is_cancelled): ?>
                                <span class="badge text-bg-danger"><?= __('Yes') ?></span>
                            <?php else: ?>
                                <span class="badge text-bg-secondary"><?= __('No') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?= $this->Html->link(
                                '<i class="bi bi-eye" aria-hidden="true"></i>',
                                $this->Back->from('/admin/season/memberships/view/' . $m->id),
                                ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false, 'title' => __('View')]
                            ) ?>
                            <?= $this->Html->link(
                                '<i class="bi bi-pencil" aria-hidden="true"></i>',
                                $this->Back->from('/admin/season/memberships/edit/' . $m->id),
                                ['class' => 'btn btn-sm btn-outline-secondary ms-1', 'escapeTitle' => false, 'title' => __('Edit')]
                            ) ?>
                            <?= $this->Form->postLink(
                                '<i class="bi bi-trash" aria-hidden="true"></i>',
                                $this->Back->from('/admin/season/memberships/delete/' . $m->id),
                                ['class' => 'btn btn-sm btn-outline-danger ms-1', 'escapeTitle' => false,
                                 'confirm' => __('Delete this membership?'), 'title' => __('Delete')]
                            ) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
                <script>
                (function () {
                    var table  = document.getElementById('memberships-table');
                    var tbody  = table.querySelector('tbody');
                    var sortDir = {};
                    table.querySelectorAll('th.sortable').forEach(function (th) {
                        th.addEventListener('click', function () {
                            var col = parseInt(th.getAttribute('data-col'));
                            var asc = !sortDir[col];
                            sortDir = {};
                            sortDir[col] = asc;
                            var rows = Array.from(tbody.querySelectorAll('tr'));
                            rows.sort(function (a, b) {
                                var aCell = a.cells[col], bCell = b.cells[col];
                                var aVal = (aCell ? (aCell.getAttribute('data-sort') || aCell.textContent.trim()) : '');
                                var bVal = (bCell ? (bCell.getAttribute('data-sort') || bCell.textContent.trim()) : '');
                                var aNum = parseFloat(aVal), bNum = parseFloat(bVal);
                                var cmp = (!isNaN(aNum) && !isNaN(bNum)) ? (aNum - bNum) : aVal.localeCompare(bVal);
                                return asc ? cmp : -cmp;
                            });
                            rows.forEach(function (r) { tbody.appendChild(r); });
                            table.querySelectorAll('th.sortable i').forEach(function (i) {
                                i.className = 'bi bi-arrow-down-up text-muted small';
                            });
                            var icon = th.querySelector('i');
                            if (icon) icon.className = 'bi bi-arrow-' + (asc ? 'up' : 'down') + ' text-primary small';
                        });
                    });
                }());
                </script>
            <?php endif; ?>
            </div>
        </div>
    </div>
</div>
