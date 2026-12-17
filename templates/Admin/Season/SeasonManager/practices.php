<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \App\Model\Entity\SeasonPractice[]|\Cake\Collection\CollectionInterface $practices
 * @var string $today  Y-m-d
 * @var array $attendanceCounts  [practice_id => count]
 * @var array $laneCounts        [practice_id => ['total' => int, 'lanes' => [lane => int], 'no_lane' => int]]
 * @var array $slotCrowding      LaneCrowding::slotSummary()
 * @var array $seasonCoaches     [coach_id => name]
 * @var array $practiceGroups    [id => name]
 * @var array<int, \App\Model\Entity\SeasonPractice> $boardWaiting Board photographed, no workout yet, by id.
 * @var array $closureProposals  SeasonClosures::proposals()
 * @var string|null $closureCalendar
 * @var bool $readsNotices
 */

use App\Lib\LocalDate;

$this->assign('title', __('Practices') . ' — ' . hd($season->name));
$base = '/admin/season/season-manager';

// This screen does two jobs: assigning coaches to the weekly pattern, and
// editing the schedule the season wizard generated -- taking out the dates it
// could not know about, like the Christmas break. Grouping by weekday suits the
// first and actively hinders the second, so the same rows are offered flat and
// in date order too.
/*
 * Chronological is the default: the season is built by generating a schedule and then pruning it,
 * and that work is done in date order. `?view=chronological` still lands here, so older links and
 * bookmarks keep working -- only `grouped` is asked for explicitly now.
 */
$view      = $this->getRequest()->getQuery('view') === 'grouped' ? 'grouped' : 'chronological';
$returnUrl = $base . '/practices/' . $season->id . ($view === 'grouped' ? '?view=grouped' : '');

// ISO weekday labels 1=Mon … 7=Sun (display order).
$isoNames = [
    1 => __('Monday'), 2 => __('Tuesday'),  3 => __('Wednesday'),
    4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday'),
];

// MySQL DAYOFWEEK labels 1=Sun … 7=Sat (used by bulkAssignCoach).
$mysqlDowNames = [
    1 => __('Sunday'),  2 => __('Monday'),   3 => __('Tuesday'),
    4 => __('Wednesday'), 5 => __('Thursday'), 6 => __('Friday'), 7 => __('Saturday'),
];

// Build schedule grouped by ISO weekday → time slot key → practices[].
// Simultaneously build the bulk-assignment time-slot dropdown (day + start time).
$schedule          = [];   // [iso_dow => [time_key => practice[]]]
$activeTimeSlots   = [];   // ["mysql_dow|HH:mm" => "Monday 6:00 AM – 7:00 AM"]

foreach ($practices as $p) {
    $isoDow   = (int)$p->date->format('N');     // 1=Mon, 7=Sun
    $mysqlDow = $isoDow % 7 + 1;               // MySQL DAYOFWEEK: 1=Sun…7=Sat
    $timeKey  = $p->start_time->format('H:i')
              . '|' . $p->end_time->format('H:i')
              . '|' . ($p->place_id ?? 0);

    $schedule[$isoDow][$timeKey][] = $p;

    $slotKey = $mysqlDow . '|' . $p->start_time->format('H:i');
    if (!isset($activeTimeSlots[$slotKey])) {
        $activeTimeSlots[$slotKey] = $isoNames[$isoDow]
            . ' ' . $p->start_time->i18nFormat(\IntlDateFormatter::SHORT)
            . ' – ' . $p->end_time->i18nFormat(\IntlDateFormatter::SHORT);
    }
}
ksort($schedule);
ksort($activeTimeSlots);
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'practices']) ?>

<?= $this->element('season_manager/closures', compact('season', 'closureProposals', 'closureCalendar', 'readsNotices')) ?>

<?php if (!empty($seasonCoaches)): ?>
<?php /* ── Bulk assignment ── */ ?>
<div class="card mb-3">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><i class="bi bi-lightning-fill me-1"></i><?= __('Bulk Coach Assignment') ?></span>
        <button class="btn btn-sm btn-outline-secondary ms-auto" type="button"
                data-bs-toggle="collapse" data-bs-target="#bulkPanel">
            <?= __('Toggle') ?>
        </button>
    </div>
    <div class="collapse" id="bulkPanel">
        <div class="card-body">
            <div class="row g-4">

                <?php /* ── Assign by day & time ── */ ?>
                <div class="col-md-6">
                    <h6 class="fw-semibold text-muted mb-2 text-uppercase small"><?= __('Assign by Day & Time') ?></h6>
                    <?= $this->Form->create(null, ['url' => $base . '/bulk-assign-coach/' . $season->id . '?redirect=' . urlencode($returnUrl)]) ?>
                    <div class="row g-2 align-items-end">
                        <div class="col">
                            <?= $this->Form->control('coach_id', ['options' => $seasonCoaches, 'empty' => __('-- Coach --'), 'label' => __('Coach')]) ?>
                        </div>
                        <div class="col">
                            <?= $this->Form->control('weekday', ['options' => $activeTimeSlots, 'empty' => __('-- Day & Time --'), 'label' => __('Day & Time')]) ?>
                        </div>
                        <div class="col-12">
                            <input type="hidden" name="mode" value="weekday">
                            <button type="submit" class="btn btn-primary w-100"><?= __('Assign to All') ?></button>
                        </div>
                    </div>
                    <?= $this->Form->end() ?>
                </div>

                <?php /* ── Assign by practice group ── */ ?>
                <?php // Hidden when the club has defined no practice groups: the
                      // dropdown would be empty and submitting it only produces
                      // "Invalid bulk assignment parameters". The link to manage
                      // groups is kept, so the way to make it usable is visible. ?>
                <?php if (!empty($practiceGroups)): ?>
                <div class="col-md-6">
                    <div class="d-flex align-items-center justify-content-between mb-2">
                        <h6 class="fw-semibold text-muted mb-0 text-uppercase small"><?= __('Assign by Practice Group') ?></h6>
                        <?= $this->Html->link('<i class="bi bi-pencil me-1"></i>' . __('Manage Groups'), '/admin/club/practice-groups', ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]) ?>
                    </div>
                    <?= $this->Form->create(null, ['url' => $base . '/bulk-assign-coach/' . $season->id . '?redirect=' . urlencode($returnUrl)]) ?>
                    <div class="row g-2 align-items-end">
                        <div class="col">
                            <?= $this->Form->control('coach_id', ['options' => $seasonCoaches, 'empty' => __('-- Coach --'), 'label' => __('Coach')]) ?>
                        </div>
                        <div class="col">
                            <?= $this->Form->control('practice_group_id', ['options' => $practiceGroups, 'empty' => __('-- Group --'), 'label' => __('Practice Group')]) ?>
                        </div>
                        <div class="col-12">
                            <input type="hidden" name="mode" value="practice_group">
                            <button type="submit" class="btn btn-primary w-100"><?= __('Assign to All') ?></button>
                        </div>
                    </div>
                    <?= $this->Form->end() ?>

                    <hr class="my-3">
                    <h6 class="fw-semibold text-muted mb-2 text-uppercase small"><?= __('Quick-Add Practice Group') ?></h6>
                    <?= $this->Form->create(null, ['url' => '/admin/club/practice-groups/add', 'id' => 'quick-add-group-form']) ?>
                    <input type="hidden" name="redirect_to" value="<?= h($this->request->getRequestTarget()) ?>">
                    <div class="row g-2 align-items-end">
                        <div class="col">
                            <?= $this->Form->control('name', ['label' => __('Group Name'), 'placeholder' => __('e.g. Competitive')]) ?>
                        </div>
                <?php else: ?>
                <div class="col-md-6 d-flex align-items-center">
                    <p class="text-muted small mb-0">
                        <?= __('No practice groups are defined, so coaches cannot be assigned by group yet.') ?>
                        <?= $this->Html->link(__('Manage groups'), '/admin/club/practice-groups') ?>
                    </p>
                </div>
                <?php endif; ?>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-outline-primary"><i class="bi bi-plus-lg"></i> <?= __('Add') ?></button>
                        </div>
                    </div>
                    <?= $this->Form->end() ?>
                </div>

            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php // Same gap as events: the recurring-practice wizard is only linked from
      // the seasons screen this one replaced. ?>
<div class="d-flex justify-content-end gap-2 mb-2">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-repeat"></i> ' . __('Add Recurring Practices'),
        '/admin/season/seasons/add-practices/' . $season->id . '/1?redirect=' . urlencode($returnUrl),
        ['class' => 'btn btn-outline-primary btn-sm', 'escapeTitle' => false]
    ) ?>
    <?= $this->Html->link(
        '<i class="bi bi-plus-lg"></i> ' . __('Add Practice'),
        '/admin/season/practices/add?redirect=' . urlencode($returnUrl),
        ['class' => 'btn btn-primary btn-sm', 'escapeTitle' => false]
    ) ?>
</div>

<?= $this->element('season_manager/lane_crowding_summary', compact('slotCrowding')) ?>

<?php if (!empty($boardWaiting)): ?>
<div class="alert alert-info d-flex flex-wrap align-items-center gap-2 py-2">
    <span>
        <i class="bi bi-camera me-1" aria-hidden="true"></i>
        <?= __n(
            'One practice has a photo of the board and no workout:',
            '{0} practices have a photo of the board and no workout:',
            count($boardWaiting),
            count($boardWaiting)
        ) ?>
    </span>
    <?php foreach ($boardWaiting as $waiting): ?>
    <?= $this->Html->link(
        LocalDate::parts($waiting->date, 'MMMEd'),
        ['prefix' => false, 'controller' => 'SeasonPractices', 'action' => 'view', $waiting->id],
        ['class' => 'badge text-bg-light border text-decoration-none']
    ) ?>
    <?php endforeach; ?>
</div>
<?php endif; ?>

<ul class="nav nav-tabs mb-3">
    <li class="nav-item">
        <a class="nav-link<?= $view === 'chronological' ? ' active' : '' ?>"
           href="<?= h($base . '/practices/' . $season->id) ?>">
            <i class="bi bi-list-ol me-1" aria-hidden="true"></i><?= __('Chronological') ?>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link<?= $view === 'grouped' ? ' active' : '' ?>"
           href="<?= h($base . '/practices/' . $season->id . '?view=grouped') ?>">
            <i class="bi bi-calendar-week me-1" aria-hidden="true"></i><?= __('By day of week') ?>
        </a>
    </li>
</ul>

<?php if (empty($schedule)): ?>
<div class="card"><div class="card-body text-center text-muted py-4"><?= __('No practices scheduled.') ?></div></div>
<?php endif; ?>

<?php if ($view === 'chronological'): ?>
<?php /* Flat, in date order — the view for pruning the generated schedule. */ ?>
<div class="card mb-3">
    <div class="card-body p-0">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Date') ?></th>
                    <th><?= __('Time') ?></th>
                    <th><?= __('Coaches') ?></th>
                    <th class="text-center"><?= __('Attendance') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php $lastMonth = null; ?>
            <?php foreach ($practices as $practice): ?>
                <?php $month = $practice->date->i18nFormat('MMMM y'); ?>
                <?php if ($month !== $lastMonth): $lastMonth = $month; ?>
                <tr class="table-light">
                    <td colspan="5" class="py-1 px-3 fw-semibold"><?= h(ucfirst($month)) ?></td>
                </tr>
                <?php endif; ?>
                <?= $this->element('season_manager/practice_row', compact(
                    'practice', 'season', 'today', 'base',
                    'attendanceCounts', 'laneCounts', 'seasonCoaches', 'boardWaiting'
                ) + ['showSlot' => true, 'returnUrl' => $returnUrl]) ?>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php else: ?>

<?php foreach ($schedule as $isoDow => $timeSlots): ?>
<div class="card mb-3">
    <div class="card-header fw-semibold py-2">
        <?= $isoNames[$isoDow] ?>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm align-middle mb-0">
            <tbody>
            <?php foreach ($timeSlots as $timeKey => $slotPractices):
                $first          = $slotPractices[0];
                $futureNoCoach  = 0;
                foreach ($slotPractices as $sp) {
                    if (!$sp->is_cancelled && $sp->date->format('Y-m-d') >= $today && empty($sp->club_coaches)) {
                        $futureNoCoach++;
                    }
                }
            ?>
            <?php /* ── Time-slot sub-header ── */ ?>
            <tr class="table-light">
                <td colspan="4" class="py-1 px-3">
                    <span class="fw-semibold">
                        <?= h($first->start_time->i18nFormat(\IntlDateFormatter::SHORT)) ?> – <?= h($first->end_time->i18nFormat(\IntlDateFormatter::SHORT)) ?>
                    </span>
                    <span class="text-muted ms-2 small"><?= h($first->place->name ?? '—') ?></span>
                    <?php foreach ($first->club_practice_groups ?? [] as $g): ?>
                    <span class="badge text-bg-light border ms-1"><?= h($g->name) ?></span>
                    <?php endforeach; ?>
                    <?php if ($futureNoCoach > 0): ?>
                    <span class="badge bg-warning text-dark ms-2">
                        <i class="bi bi-exclamation-triangle-fill me-1"></i><?= __('{0} without a coach', $futureNoCoach) ?>
                    </span>
                    <?php endif; ?>
                </td>
            </tr>

            <?php foreach ($slotPractices as $practice): ?>
            <?= $this->element('season_manager/practice_row', compact(
                'practice', 'season', 'today', 'base',
                'attendanceCounts', 'laneCounts', 'seasonCoaches', 'boardWaiting'
            ) + ['showSlot' => false, 'returnUrl' => $returnUrl]) ?>
            <?php endforeach; // slotPractices ?>
            <?php endforeach; // timeSlots ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; // schedule days ?>
<?php endif; // view ?>
