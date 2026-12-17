<?php
/**
 * Season practices — filterable list with attendance & assigned coaches.
 *
 * @var \App\View\AppView $this
 * @var iterable $practices
 * @var array<int,int> $attendance   practice id => attendee count
 * @var array<int,string> $seasons   id => name (filter dropdown)
 * @var string|null $seasonId
 * @var string|null $dow
 * @var string|null $timeFrom
 * @var string|null $timeTo
 */

use App\Lib\LocalDate;

$this->assign('title', __('Practices'));

$days = [
    1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'),
    4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday'),
];

// Current filter state as a query string, reused for edit/delete redirects.
$filterQuery = array_filter([
    'season_id' => $seasonId,
    'dow'       => $dow,
    'time_from' => $timeFrom,
    'time_to'   => $timeTo,
], fn($v) => $v !== null && $v !== '');
$returnUrl = '/admin/season/practices' . (!empty($filterQuery) ? '?' . http_build_query($filterQuery) : '');
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 mb-0"><?= __('Practices') ?></h1>
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Practice'), '/admin/season/practices/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>

<form method="get" action="/admin/season/practices" class="card mb-3">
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
            <?= $this->Html->link('<i class="bi bi-x-circle"></i> ' . __('Clear filters'), '/admin/season/practices', ['class' => 'btn btn-link btn-sm p-0', 'escapeTitle' => false]) ?>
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
                    <th><?= __('Place') ?></th>
                    <?php if (!$seasonId): ?><th><?= __('Season') ?></th><?php endif; ?>
                    <th class="text-center"><?= __('Attendance') ?></th>
                    <th><?= __('Coaches') ?></th>
                    <th class="text-center"><?= __('Status') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php $rowCount = 0; foreach ($practices as $p): $rowCount++; ?>
                <?php
                    $pCancelled = !empty($p->is_cancelled);
                    $pIrregular = !empty($p->is_not_regular_datetime);
                    // Cancelled → red row; irregular schedule (not cancelled) → yellow row.
                    $rowClass = $pCancelled ? ' class="table-danger"'
                              : ($pIrregular ? ' class="table-warning"' : '');
                    $dateCls  = $pCancelled ? ' text-danger text-decoration-line-through' : '';
                ?>
                <tr<?= $rowClass ?>>
                    <td class="<?= trim($dateCls) ?>"><?= h(LocalDate::day($p->date)) ?></td>
                    <td><?= h($p->date ? ($days[(int)$p->date->format('N')] ?? '') : '') ?></td>
                    <td class="<?= trim($dateCls) ?>"><?= h(LocalDate::time($p->start_time)) ?>&ndash;<?= h(LocalDate::time($p->end_time)) ?></td>
                    <td><?= h($p->place->name ?? '—') ?></td>
                    <?php if (!$seasonId): ?><td><?= h($p->season->name ?? '—') ?></td><?php endif; ?>
                    <td class="text-center"><span class="badge bg-secondary"><?= (int)($attendance[$p->id] ?? 0) ?></span></td>
                    <td class="small">
                        <?php
                        $coachNames = [];
                        foreach ($p->club_coaches ?? [] as $c) {
                            if (!empty($c->user)) {
                                $coachNames[] = trim($c->user->first_name . ' ' . $c->user->last_name);
                            }
                        }
                        echo $coachNames ? h(implode(', ', $coachNames)) : '<span class="text-muted">' . __('None') . '</span>';
                        ?>
                    </td>
                    <td class="text-center text-nowrap">
                        <?php if ($pCancelled): ?>
                        <span class="badge text-bg-danger"><i class="bi bi-x-octagon-fill me-1"></i><?= __('Cancelled') ?></span>
                        <?php elseif ($pIrregular): ?>
                        <span class="badge text-bg-warning"><i class="bi bi-exclamation-triangle-fill me-1"></i><?= __('Irregular') ?></span>
                        <?php else: ?>
                        <span class="text-muted">—</span>
                        <?php endif; ?>
                    </td>
                    <td class="text-end text-nowrap">
                        <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/season/practices/edit/' . $p->id . '?redirect=' . urlencode($returnUrl), ['class' => 'btn btn-sm btn-outline-primary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                        <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/season/practices/delete/' . $p->id . '?redirect=' . urlencode($returnUrl), ['class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'title' => __('Delete'), 'confirm' => __('Delete this practice?')]) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
                <?php if ($rowCount === 0): ?>
                <tr><td colspan="9" class="text-center text-muted py-3"><?= __('No practices match the current filters.') ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div></div>

<div class="mt-3">
    <?= $this->element('paging') ?>
</div>
