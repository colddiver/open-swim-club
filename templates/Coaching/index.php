<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \App\Model\Entity\ClubCoach $coach
 * @var \App\Model\Entity\SeasonPractice[] $practices
 * @var int[] $myPracticeIds
 * @var \App\Model\Entity\SeasonMembership[] $swimmers
 * @var \App\Model\Entity\ClubPracticeGroup[] $practiceGroups
 * @var string $lang
 */

use App\Lib\LocalDate;

$this->assign('title', __('Coaching Dashboard'));
$csrfToken = $this->request->getAttribute('csrfToken');

$today = new \Cake\I18n\Date('today');

// Split practices into upcoming / past
$upcoming = array_filter($practices, fn($p) => !$p->is_cancelled && $p->date >= $today);
$past     = array_filter($practices, fn($p) => $p->date < $today);
$myUpcoming = array_filter($upcoming, fn($p) => in_array($p->id, $myPracticeIds, true));

// Group practices by month for the two-column calendar view
$byMonthFuture = [];
$byMonthPast   = [];
foreach ($practices as $p) {
    $key = $p->date->format('Y-m');
    if ($p->date >= $today) {
        $byMonthFuture[$key][] = $p;
    } else {
        $byMonthPast[$key][] = $p;
    }
}
ksort($byMonthFuture);   // upcoming: oldest month first
krsort($byMonthPast);    // past: most recent month first
foreach ($byMonthPast as &$mp) {
    $mp = array_reverse($mp); // most recent practice first within each past month
}
unset($mp);
?>

<!-- ── Page header ───────────────────────────────────────────────────────── -->
<div class="d-flex justify-content-between align-items-start mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">
            <i class="bi bi-stopwatch me-2 text-primary"></i><?= __('Coaching Dashboard') ?>
        </h1>
        <p class="text-muted mb-0 small">
            <?= __('Season') ?>:
            <strong><?= h(LocalDate::parts($season->start_date, 'yMMMd')) ?> – <?= h(LocalDate::parts($season->end_date, 'yMMMd')) ?></strong>
            <?php if (!empty($coach->club_coach_role)): ?>
            &middot; <span class="badge bg-secondary fw-normal"><?= h($coach->club_coach_role->name ?? '') ?></span>
            <?php endif; ?>
        </p>
    </div>
    <div class="d-flex gap-2">
        <div class="text-center px-3">
            <div class="h4 fw-bold text-primary mb-0"><?= count($myPracticeIds) ?></div>
            <div class="text-muted small"><?= __('My Practices') ?></div>
        </div>
        <div class="text-center px-3">
            <div class="h4 fw-bold text-success mb-0"><?= count($swimmers) ?></div>
            <div class="text-muted small"><?= __('Swimmers') ?></div>
        </div>
    </div>
</div>

<!-- ── Tabs ──────────────────────────────────────────────────────────────── -->
<ul class="nav nav-tabs mb-4" id="coachingTabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-my-practices"
                type="button" role="tab">
            <i class="bi bi-person-check me-1"></i><?= __('My Practices') ?>
            <?php if (!empty($myUpcoming)): ?>
            <span class="badge bg-primary ms-1"><?= count($myUpcoming) ?></span>
            <?php endif; ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-calendar"
                type="button" role="tab">
            <i class="bi bi-calendar3 me-1"></i><?= __('Practice Calendar') ?>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-swimmers"
                type="button" role="tab">
            <i class="bi bi-people me-1"></i><?= __('Swimmers') ?>
        </button>
    </li>
</ul>

<div class="tab-content" id="coachingTabsContent">

    <!-- ── Calendar Tab ─────────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tab-calendar" role="tabpanel">

        <div class="mb-3 d-flex gap-3 flex-wrap align-items-center small">
            <span class="d-flex align-items-center gap-1">
                <span class="badge bg-success">&nbsp;</span> <?= __('Has coach(es)') ?>
            </span>
            <span class="d-flex align-items-center gap-1">
                <span class="badge bg-danger">&nbsp;</span> <?= __('No coach assigned — click to take it') ?>
            </span>
            <span class="d-flex align-items-center gap-1">
                <span class="badge bg-primary">&nbsp;</span> <?= __('I am assigned') ?>
            </span>
            <span class="d-flex align-items-center gap-1">
                <span class="badge bg-secondary">&nbsp;</span> <?= __('Cancelled') ?>
            </span>
        </div>

        <?php if (empty($practices)): ?>
        <div class="alert alert-info"><?= __('No practices scheduled for this season.') ?></div>
        <?php else: ?>

        <?php
        /**
         * Renders a month-grouped practice list.
         * $coach is null for a superuser who does not coach this season: they get
         * the same view without the assign-myself controls.
         * $groups: ['Y-m' => [practice, ...]]
         * $isPastCol: true = past column (dimmed, no assign buttons)
         */
        $renderPracticeMonth = function (
            array $groups, bool $isPastCol,
            array $myPracticeIds, ?object $coach,
            string $lang, string $csrfToken, object $urlHelper
        ) use (&$renderPracticeMonth): void {
            foreach ($groups as $monthKey => $monthPractices) {
                $monthDate = \Cake\I18n\Date::createFromFormat('Y-m', $monthKey);
                echo '<div class="card mb-3">';
                echo '<div class="card-header fw-semibold py-2 small">';
                echo '<i class="bi bi-calendar me-1"></i>';
                echo ucfirst($monthDate->i18nFormat('MMMM y'));
                echo '</div>';
                echo '<div class="card-body p-0">';
                echo '<div class="list-group list-group-flush">';

                foreach ($monthPractices as $p) {
                    $today        = new \Cake\I18n\Date('today');
                    $isMyPractice = in_array($p->id, $myPracticeIds, true);
                    $hasCoach     = !empty($p->club_coaches);
                    $isCancelled  = !empty($p->is_cancelled);
                    $isPast       = $p->date < $today;
                    $isModified   = !empty($p->is_not_regular_datetime);

                    if ($isCancelled) {
                        $rowClass = 'list-group-item-secondary';
                    } elseif ($isMyPractice) {
                        $rowClass = 'list-group-item-primary';
                    } elseif ($hasCoach) {
                        $rowClass = 'list-group-item-success';
                    } else {
                        $rowClass = $isPast ? '' : 'list-group-item-danger';
                    }

                    echo '<div class="list-group-item ' . $rowClass . ' py-2">';
                    echo '<div class="d-flex align-items-start gap-2">';

                    // Date badge
                    echo '<div class="text-center flex-shrink-0" style="min-width:44px">';
                    echo '<div class="fw-bold' . ($isPast ? ' text-muted' : '') . '">' . $p->date->format('d') . '</div>';
                    $dayStr = $lang === 'fr'
                        ? mb_strtoupper($p->date->i18nFormat('EEE'))
                        : $p->date->i18nFormat('EEE');
                    echo '<div class="small text-muted">' . $dayStr . '</div>';
                    echo '</div>';

                    // Practice info
                    echo '<div class="flex-grow-1 min-w-0">';
                    echo '<div class="d-flex align-items-center gap-1 flex-wrap">';
                    echo '<span class="fw-semibold small' . ($isCancelled ? ' text-decoration-line-through' : '') . '">' . h($p->name) . '</span>';
                    if ($isModified && !$isCancelled) echo '<span class="badge bg-warning text-dark" style="font-size:.65rem">!</span>';
                    foreach ($p->club_practice_groups as $pg) {
                        echo '<span class="badge fw-normal" style="background:' . h($pg->color ?? '#6c757d') . ';font-size:.65rem">' . h($pg->name ?? '') . '</span>';
                    }
                    echo '</div>';

                    // Coaches line
                    if (!$isCancelled) {
                        if (empty($p->club_coaches)) {
                            echo '<div class="small text-danger"><i class="bi bi-exclamation-triangle me-1"></i>' . __('No coach') . '</div>';
                        } else {
                            $names = [];
                            foreach ($p->club_coaches as $c) {
                                $n = trim(($c->user->first_name ?? '') . ' ' . ($c->user->last_name ?? ''));
                                $names[] = ($coach && $c->id === $coach->id)
                                    ? '<strong class="text-primary">' . h($n) . '</strong>'
                                    : h($n);
                            }
                            echo '<div class="small text-muted"><i class="bi bi-stopwatch me-1"></i>' . implode(', ', $names) . '</div>';
                        }
                    }
                    echo '</div>'; // flex-grow-1

                    // Action buttons
                    if (!$isCancelled) {
                        echo '<div class="flex-shrink-0 d-flex flex-column gap-1 align-items-end">';
                        $workoutClass = $p->club_workout ? 'btn-outline-secondary' : 'btn-outline-primary';
                        $workoutIcon  = $p->club_workout ? 'journal-check' : 'journal-plus';
                        $workoutTitle = $p->club_workout ? __('Edit Workout') : __('Add Workout');
                        $workoutUrl   = $urlHelper->build(['controller' => 'Coaching', 'action' => 'workout', $p->id]);
                        echo '<a href="' . $workoutUrl . '" class="btn btn-sm ' . $workoutClass . '" title="' . h($workoutTitle) . '">';
                        echo '<i class="bi bi-' . $workoutIcon . '"></i>';
                        echo '</a>';

                        if (!$isPast && $coach) {
                            if ($isMyPractice) {
                                $unassignUrl = $urlHelper->build(['controller' => 'Coaching', 'action' => 'unassign', $p->id]);
                                echo '<form method="post" action="' . $unassignUrl . '" onsubmit="return confirm(\'' . h(__('Remove yourself from this practice?')) . '\')">';
                                echo '<input type="hidden" name="_csrfToken" value="' . h($csrfToken) . '">';
                                echo '<button type="submit" class="btn btn-sm btn-outline-danger" title="' . h(__('Remove myself')) . '"><i class="bi bi-x-lg"></i></button>';
                                echo '</form>';
                            } else {
                                $assignUrl = $urlHelper->build(['controller' => 'Coaching', 'action' => 'assign', $p->id]);
                                $btnClass  = $hasCoach ? 'btn-outline-primary' : 'btn-primary';
                                echo '<form method="post" action="' . $assignUrl . '">';
                                echo '<input type="hidden" name="_csrfToken" value="' . h($csrfToken) . '">';
                                echo '<button type="submit" class="btn btn-sm ' . $btnClass . '" title="' . h(__('Assign myself')) . '"><i class="bi bi-plus-lg"></i></button>';
                                echo '</form>';
                            }
                        }
                        echo '</div>'; // buttons
                    }

                    echo '</div>'; // d-flex
                    echo '</div>'; // list-group-item
                }

                echo '</div></div></div>'; // list-group, card-body, card
            }
        };
        ?>

        <div class="row g-3 align-items-start">
            <!-- ── Upcoming (left) ── -->
            <div class="col-lg-6">
                <h6 class="fw-semibold text-primary mb-2">
                    <i class="bi bi-arrow-right-circle me-1"></i><?= __('Upcoming') ?>
                    <span class="badge bg-primary fw-normal ms-1"><?= count(array_merge(...array_values($byMonthFuture ?: [[]]))) ?></span>
                </h6>
                <?php if (empty($byMonthFuture)): ?>
                <p class="text-muted small"><?= __('No upcoming practices.') ?></p>
                <?php else: ?>
                <?php $renderPracticeMonth($byMonthFuture, false, $myPracticeIds, $coach, $lang, $csrfToken, $this->Url); ?>
                <?php endif; ?>
            </div>

            <!-- ── Past (right) ── -->
            <div class="col-lg-6">
                <h6 class="fw-semibold text-muted mb-2">
                    <i class="bi bi-clock-history me-1"></i><?= __('Past') ?>
                    <span class="badge bg-secondary fw-normal ms-1"><?= count(array_merge(...array_values($byMonthPast ?: [[]]))) ?></span>
                </h6>
                <?php if (empty($byMonthPast)): ?>
                <p class="text-muted small"><?= __('No past practices yet.') ?></p>
                <?php else: ?>
                <?php $renderPracticeMonth($byMonthPast, true, $myPracticeIds, $coach, $lang, $csrfToken, $this->Url); ?>
                <?php endif; ?>
            </div>
        </div>

        <?php endif; ?>
    </div>

    <!-- ── My Practices Tab ─────────────────────────────────────────────── -->
    <div class="tab-pane fade show active" id="tab-my-practices" role="tabpanel">

        <?php if (empty($myPracticeIds)): ?>
        <div class="alert alert-info">
            <i class="bi bi-info-circle me-2"></i>
            <?= __('You are not currently assigned to any practices. Use the Practice Calendar tab to assign yourself.') ?>
        </div>
        <?php else: ?>

        <?php
        $myAll     = array_filter($practices, fn($p) => in_array($p->id, $myPracticeIds, true));
        $myFuture  = array_filter($myAll, fn($p) => $p->date >= $today);
        $myHistory = array_filter($myAll, fn($p) => $p->date < $today);
        ?>

        <div class="card mb-4">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><i class="bi bi-calendar-check me-1"></i><?= __('Upcoming Practices') ?></span>
                <span class="badge bg-primary ms-auto"><?= count($myFuture) ?></span>
            </div>
            <div class="card-body p-0">
                <?php if (empty($myFuture)): ?>
                <p class="text-muted p-3 mb-0"><?= __('No upcoming assigned practices.') ?></p>
                <?php else: ?>
                <table class="table table-sm table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Date') ?></th>
                            <th><?= __('Time') ?></th>
                            <th><?= __('Groups') ?></th>
                            <th><?= __('Other Coaches') ?></th>
                            <th style="width:90px"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($myFuture as $p): ?>
                    <tr class="<?= $p->is_cancelled ? 'table-secondary' : '' ?>">
                        <td class="fw-semibold text-nowrap">
                            <?= $p->date->i18nFormat($lang === 'fr' ? 'EEE d MMM' : 'EEE, MMM d') ?>
                        </td>
                        <td class="text-muted small text-nowrap">
                            <?= LocalDate::time($p->start_time) ?> – <?= LocalDate::time($p->end_time) ?>
                        </td>
                        <td>
                            <?php foreach ($p->club_practice_groups as $pg): ?>
                            <span class="badge fw-normal" style="background:<?= h($pg->color ?? '#6c757d') ?>">
                                <?= h($pg->name ?? '') ?>
                            </span>
                            <?php endforeach; ?>
                        </td>
                        <td class="small text-muted">
                            <?php
                            $others = array_filter($p->club_coaches, fn($c) => $c->id !== $coach->id);
                            echo implode(', ', array_map(
                                fn($c) => h(trim(($c->user->first_name ?? '') . ' ' . ($c->user->last_name ?? ''))),
                                $others
                            )) ?: '—';
                            ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if (!$p->is_cancelled): ?>
                            <a href="<?= $this->Url->build(['controller' => 'Coaching', 'action' => 'workout', $p->id]) ?>"
                               class="btn btn-xs <?= $p->club_workout ? 'btn-outline-secondary' : 'btn-outline-primary' ?> py-0 px-2"
                               title="<?= $p->club_workout ? __('Edit Workout') : __('Add Workout') ?>">
                                <i class="bi bi-journal<?= $p->club_workout ? '-check' : '-plus' ?>"></i>
                            </a>
                            <form method="post" class="d-inline"
                                  action="<?= $this->Url->build(['controller' => 'Coaching', 'action' => 'unassign', $p->id]) ?>"
                                  onsubmit="return confirm(<?= h(json_encode(__('Remove yourself from this practice?'))) ?>)">
                                <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                                <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2"
                                        title="<?= __('Remove myself') ?>">
                                    <i class="bi bi-x-lg"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!empty($myHistory)): ?>
        <details>
            <summary class="text-muted small mb-2" style="cursor:pointer">
                <?= __('Past practices ({0})', count($myHistory)) ?>
            </summary>
            <div class="card">
                <div class="card-body p-0">
                    <table class="table table-sm mb-0">
                        <thead class="table-light">
                            <tr>
                                <th><?= __('Date') ?></th>
                                <th><?= __('Time') ?></th>
                                <th><?= __('Groups') ?></th>
                                <th class="text-center"><?= __('Attendance') ?></th>
                                <th style="width:60px"></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach (array_reverse(array_values($myHistory)) as $p): ?>
                        <tr>
                            <td class="text-nowrap"><?= $p->date->i18nFormat($lang === 'fr' ? 'EEE d MMM y' : 'EEE, MMM d, y') ?></td>
                            <td class="text-muted small text-nowrap">
                                <?= LocalDate::time($p->start_time) ?> – <?= LocalDate::time($p->end_time) ?>
                            </td>
                            <td>
                                <?php foreach ($p->club_practice_groups as $pg): ?>
                                <span class="badge fw-normal" style="background:<?= h($pg->color ?? '#6c757d') ?>">
                                    <?= h($pg->name ?? '') ?>
                                </span>
                                <?php endforeach; ?>
                            </td>
                            <td class="text-center">
                                <a href="<?= $this->Url->build(['controller' => 'SeasonPractices', 'action' => 'view', $p->id]) ?>"
                                   class="text-decoration-none">
                                    <?= h($p->attendance ?? '—') ?>
                                </a>
                            </td>
                            <td class="text-end text-nowrap">
                                <a href="<?= $this->Url->build(['controller' => 'Coaching', 'action' => 'workout', $p->id]) ?>"
                                   class="btn btn-xs <?= $p->club_workout ? 'btn-outline-secondary' : 'btn-outline-primary' ?> py-0 px-2"
                                   title="<?= $p->club_workout ? __('Edit Workout') : __('Add Workout') ?>">
                                    <i class="bi bi-journal<?= $p->club_workout ? '-check' : '-plus' ?>"></i>
                                </a>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </details>
        <?php endif; ?>

        <?php endif; ?>
    </div>

    <!-- ── Swimmers Tab ───────────────────────────────────────────────────── -->
    <div class="tab-pane fade" id="tab-swimmers" role="tabpanel">

        <?php if (empty($swimmers)): ?>
        <div class="alert alert-info"><?= __('No swimmers registered for this season.') ?></div>
        <?php else: ?>

        <?php
        // Group swimmers by practice group
        $byGroup = [];
        foreach ($swimmers as $sm) {
            $gKey = $sm->club_practice_group_id
                ? 'g_' . $sm->club_practice_group_id
                : 'none';
            $byGroup[$gKey][] = $sm;
        }

        // Build a lookup for group entities
        $groupLookup = [];
        foreach ($practiceGroups as $pg) {
            $groupLookup['g_' . $pg->id] = $pg;
        }
        // Also collect groups directly from swimmers (in case some aren't in $practiceGroups)
        foreach ($swimmers as $sm) {
            if ($sm->club_practice_group && !isset($groupLookup['g_' . $sm->club_practice_group_id])) {
                $groupLookup['g_' . $sm->club_practice_group_id] = $sm->club_practice_group;
            }
        }
        ?>

        <div class="mb-3">
            <input type="text" id="swimmer-search" class="form-control form-control-sm" style="max-width:300px"
                   placeholder="<?= h(__('Search swimmers…')) ?>">
        </div>

        <?php foreach ($byGroup as $gKey => $groupSwimmers): ?>
        <?php $pg = $groupLookup[$gKey] ?? null;
              $pgColor = $pg->color ?? '#6c757d'; ?>
        <div class="card mb-4">
            <div class="card-header d-flex align-items-center gap-2">
                <?php if ($pg): ?>
                <span class="badge fw-semibold" style="background:<?= h($pgColor) ?>; font-size:.85em">
                    <?= h($pg->name ?? __('Group')) ?>
                </span>
                <?php else: ?>
                <span class="badge bg-secondary"><?= __('No Practice Group') ?></span>
                <?php endif; ?>
                <span class="text-muted small"><?= __n('{0} swimmer', '{0} swimmers', count($groupSwimmers), count($groupSwimmers)) ?></span>
            </div>
            <div class="card-body p-2">

                <?php
                // Sub-group by typical lane
                $byLane = [];
                foreach ($groupSwimmers as $sm) {
                    $lane = $swimmerStats[$sm->user_id]['typical_lane'] ?? null;
                    $lKey = $lane !== null ? (int)$lane : 'none';
                    $byLane[$lKey][] = $sm;
                }
                // Sort lane keys numerically, 'none' last
                uksort($byLane, fn($a, $b) =>
                    ($a === 'none' ? PHP_INT_MAX : $a) <=> ($b === 'none' ? PHP_INT_MAX : $b)
                );
                ?>

                <?php foreach ($byLane as $laneKey => $laneSwimmers): ?>
                <div class="mb-3">
                    <div class="d-flex align-items-center gap-2 mb-2 px-1">
                        <?php if ($laneKey !== 'none'): ?>
                        <span class="badge text-bg-secondary">
                            <i class="bi bi-water me-1"></i><?= __('Lane') ?> <?= h($laneKey) ?>
                        </span>
                        <?php else: ?>
                        <span class="badge text-bg-light text-muted border">
                            <?= __('No lane data') ?>
                        </span>
                        <?php endif; ?>
                        <span class="text-muted small"><?= count($laneSwimmers) ?></span>
                    </div>
                    <div class="row g-2">
                    <?php foreach ($laneSwimmers as $sm):
                        $fullName = trim(($sm->user->first_name ?? '') . ' ' . ($sm->user->last_name ?? ''));
                        $initials = mb_strtoupper(mb_substr($sm->user->first_name ?? '?', 0, 1) . mb_substr($sm->user->last_name ?? '', 0, 1));
                        $photoUrl = $sm->user->photo_url ?? null;
                        $stats    = $swimmerStats[$sm->user_id] ?? null;
                    ?>
                    <div class="col-6 col-md-4 col-lg-3 swimmer-row">
                        <a href="<?= $this->Url->build(['controller' => 'Coaching', 'action' => 'swimmer', $sm->user_id]) ?>"
                           class="text-decoration-none">
                            <div class="d-flex align-items-center gap-2 p-2 rounded border bg-white swimmer-card">
                                <?php if ($photoUrl): ?>
                                <img src="<?= h($photoUrl) ?>" alt="<?= h($fullName) ?>"
                                     class="rounded-circle flex-shrink-0"
                                     style="width:44px;height:44px;object-fit:cover">
                                <?php else: ?>
                                <div class="rounded-circle flex-shrink-0 d-flex align-items-center justify-content-center fw-bold text-white"
                                     style="width:44px;height:44px;background:<?= h($pgColor) ?>;font-size:.85rem">
                                    <?= h($initials) ?>
                                </div>
                                <?php endif; ?>

                                <div class="min-w-0 flex-grow-1 overflow-hidden">
                                    <div class="fw-semibold text-dark swimmer-name text-truncate" style="font-size:.875rem">
                                        <?= h($fullName) ?>
                                    </div>
                                    <?php if ($stats && !empty($stats['typical_days'])): ?>
                                    <div class="text-muted" style="font-size:.72rem">
                                        <i class="bi bi-calendar3 me-1"></i><?= h(implode(' · ', $stats['typical_days'])) ?>
                                    </div>
                                    <?php elseif (!$stats || empty($stats['typical_days'])): ?>
                                    <div class="text-muted" style="font-size:.72rem"><?= __('No attendance yet') ?></div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </a>
                    </div>
                    <?php endforeach; ?>
                    </div>
                </div>
                <?php endforeach; ?>

            </div>
        </div>
        <?php endforeach; ?>

        <?php endif; ?>
    </div>

</div><!-- /tab-content -->

<script>
(function () {
    var search = document.getElementById('swimmer-search');
    if (!search) return;
    search.addEventListener('input', function () {
        var q = this.value.toLowerCase().trim();
        document.querySelectorAll('.swimmer-row').forEach(function (row) {
            var name = (row.querySelector('.swimmer-name') || {}).textContent || '';
            row.style.display = (!q || name.toLowerCase().includes(q)) ? '' : 'none';
        });
    });
}());
</script>
