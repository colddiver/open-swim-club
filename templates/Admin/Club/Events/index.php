<?php
/**
 * Club events — filterable list with participant counts.
 *
 * @var \App\View\AppView $this
 * @var iterable $events
 * @var array<int,int> $participants  event id => participant count
 * @var array<int,string> $seasons    id => name (filter dropdown)
 * @var string|null $seasonId
 * @var string|null $dow
 * @var string|null $timeFrom
 * @var string|null $timeTo
 */

use App\Lib\LocalDate;

$this->assign('title', __('Events'));

$days = [
    1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'),
    4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday'),
];

$filterQuery = array_filter([
    'season_id' => $seasonId,
    'dow'       => $dow,
    'time_from' => $timeFrom,
    'time_to'   => $timeTo,
], fn($v) => $v !== null && $v !== '');
$returnUrl = '/admin/club/events' . (!empty($filterQuery) ? '?' . http_build_query($filterQuery) : '');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0"><?= __('Events') ?></h1>
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Event'), '/admin/club/events/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>

<form method="get" action="/admin/club/events" class="card mb-3">
    <div class="card-body">
        <div class="row g-2 align-items-end">
            <div class="col-md-4">
                <label class="form-label small mb-1" for="f-season"><?= __('Season') ?></label>
                <select name="season_id" id="f-season" class="form-select form-select-sm">
                    <option value=""><?= __('All seasons') ?></option>
                    <?php foreach ($seasons as $sid => $sname): ?>
                    <option value="<?= (int)$sid ?>" <?= (string)$seasonId === (string)$sid ? 'selected' : '' ?>><?= h($sname) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-3">
                <label class="form-label small mb-1" for="f-dow"><?= __('Day') ?></label>
                <select name="dow" id="f-dow" class="form-select form-select-sm">
                    <option value=""><?= __('Any day') ?></option>
                    <?php foreach ($days as $n => $label): ?>
                    <option value="<?= $n ?>" <?= (string)$dow === (string)$n ? 'selected' : '' ?>><?= h($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1" for="f-from"><?= __('Time from') ?></label>
                <input type="time" name="time_from" id="f-from" value="<?= h($timeFrom ?? '') ?>" class="form-control form-control-sm">
            </div>
            <div class="col-md-2">
                <label class="form-label small mb-1" for="f-to"><?= __('Time until') ?></label>
                <input type="time" name="time_to" id="f-to" value="<?= h($timeTo ?? '') ?>" class="form-control form-control-sm">
            </div>
            <div class="col-md-1 d-grid">
                <button type="submit" class="btn btn-sm btn-secondary"><?= __('Filter') ?></button>
            </div>
        </div>
        <?php if (!empty($filterQuery)): ?>
        <div class="mt-2">
            <?= $this->Html->link('<i class="bi bi-x-circle"></i> ' . __('Clear filters'), '/admin/club/events', ['class' => 'btn btn-link btn-sm p-0', 'escapeTitle' => false]) ?>
        </div>
        <?php endif; ?>
    </div>
</form>

<div class="card"><div class="card-body p-0">
    <div class="table-responsive">
        <table class="table table-sm table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th><?= __('Date') ?></th>
                    <th><?= __('Day') ?></th>
                    <th><?= __('Time') ?></th>
                    <th><?= __('Name') ?></th>
                    <th><?= __('Type') ?></th>
                    <th><?= __('Location') ?></th>
                    <?php if (!$seasonId): ?><th><?= __('Season') ?></th><?php endif; ?>
                    <th class="text-center"><?= __('Participants') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php $rowCount = 0; foreach ($events as $e): $rowCount++; ?>
                <tr>
                    <td><?= h(LocalDate::day($e->date)) ?></td>
                    <td><?= h($e->date ? ($days[(int)$e->date->format('N')] ?? '') : '') ?></td>
                    <td><?= h(LocalDate::time($e->start_time)) ?>&ndash;<?= h(LocalDate::time($e->end_time)) ?></td>
                    <td><?= h($e->name ?? '—') ?></td>
                    <td><?= h($e->club_event_type->name ?? '—') ?></td>
                    <td class="small"><?= h($e->place->name ?? ($e->legacy_location ?: '—')) ?></td>
                    <?php if (!$seasonId): ?><td><?= h($e->season->name ?? '—') ?></td><?php endif; ?>
                    <td class="text-center"><span class="badge bg-secondary"><?= (int)($participants[$e->id] ?? 0) ?></span></td>
                    <td class="text-end text-nowrap">
                        <?= $this->Html->link('<i class="bi bi-eye"></i>', '/admin/club/events/view/' . $e->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View')]) ?>
                        <?= $this->Html->link('<i class="bi bi-envelope"></i>', ['prefix' => 'Admin/Email', 'controller' => 'Campaigns', 'action' => 'add', '?' => ['club_event_id' => $e->id]], ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Email about this event')]) ?>
                        <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/club/events/edit/' . $e->id, ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                        <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/club/events/delete/' . $e->id . '?redirect=' . urlencode($returnUrl), ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'title' => __('Delete'), 'confirm' => __('Delete this event?')]) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if ($rowCount === 0): ?>
                <tr><td colspan="<?= $seasonId ? 8 : 9 ?>" class="text-center text-muted py-3"><?= __('No events match the current filters.') ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div></div>

<div class="mt-3">
    <?= $this->element('paging') ?>
</div>
