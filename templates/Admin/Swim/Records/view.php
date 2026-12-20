<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\RecordSet|null $set
 * @var array $records       [course => [eventKey => [minAge => SwimRecord]]]  current only
 * @var array $historyRecords [course => [eventKey => [minAge => SwimRecord[]]]] historical
 * @var array $regionDef
 * @var string $regionId
 * @var string $gender
 * @var string $genderLabel
 * @var array $courses  [courseCode => label]
 */
$this->assign('title', $title ?? '');

/** A record time, stored in centiseconds like every time in the application. */
$recTime = function (?int $cs): string {
    return \App\Lib\SwimTime::format($cs) ?? '—';
};
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <a href="/admin/swim/records" class="text-muted small text-decoration-none">
            <i class="bi bi-arrow-left me-1"></i><?= __('All Regions') ?>
        </a>
        <h4 class="mb-0 mt-1">
            <?= h($regionDef['name']) ?>
            <span class="badge text-bg-secondary ms-1"><?= h($genderLabel) ?></span>
        </h4>
        <?php if ($set?->last_fetched): ?>
        <div class="text-muted small">
            <?= __('Last updated') ?>: <?= h($set->last_fetched->i18nFormat([\IntlDateFormatter::LONG, \IntlDateFormatter::SHORT])) ?>
        </div>
        <?php endif; ?>
    </div>
    <form method="post" action="/admin/swim/records/fetch">
        <?= $this->Form->hidden('region_id', ['value' => $regionId]) ?>
        <?= $this->Form->hidden('gender', ['value' => $gender]) ?>
        <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>
        <button type="submit" class="btn btn-outline-primary">
            <i class="bi bi-arrow-clockwise me-1"></i><?= __('Refresh Records') ?>
        </button>
    </form>
</div>

<?php if (empty($records) && empty($historyRecords)): ?>
<div class="alert alert-secondary">
    <?= __('No records found. Click "Refresh Records" to fetch from MSO.') ?>
</div>
<?php return; ?>
<?php endif; ?>

<?php
$activeCourse = array_key_first($records ?: $historyRecords);
?>
<ul class="nav nav-tabs mb-3" id="course-tabs">
    <?php foreach ($courses as $code => $label): ?>
    <?php if (!isset($records[$code]) && !isset($historyRecords[$code])) continue; ?>
    <li class="nav-item">
        <a class="nav-link<?= $code === $activeCourse ? ' active' : '' ?>"
           data-bs-toggle="tab" href="#course-<?= $code ?>">
            <?= h($label) ?>
            <span class="badge text-bg-secondary ms-1"><?= count($records[$code] ?? []) ?></span>
        </a>
    </li>
    <?php endforeach; ?>
</ul>

<div class="tab-content">
<?php foreach ($courses as $code => $label): ?>
<?php if (!isset($records[$code]) && !isset($historyRecords[$code])) continue; ?>
<div class="tab-pane fade<?= $code === $activeCourse ? ' show active' : '' ?>" id="course-<?= $code ?>">

    <?php
    // Collect all age group labels across all current events
    $allAgeGroups = [];
    foreach ($records[$code] ?? [] as $eventKey => $byAge) {
        foreach ($byAge as $minAge => $r) {
            $allAgeGroups[$minAge] = $r->age_group_label;
        }
    }
    ksort($allAgeGroups);
    ?>

    <!-- Current records matrix -->
    <?php if (!empty($records[$code])): ?>
    <div class="table-responsive mb-4">
    <table class="table table-sm table-bordered">
        <thead class="table-light">
            <tr>
                <th><?= __('Event') ?></th>
                <?php foreach ($allAgeGroups as $ag): ?>
                <th class="text-center" style="min-width:90px"><?= h($ag) ?></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($records[$code] as $eventKey => $byAge): ?>
        <?php $hasHistory = !empty($historyRecords[$code][$eventKey]); ?>
        <tr>
            <td class="fw-semibold text-nowrap">
                <?= h($eventKey) ?>
                <?php if ($hasHistory): ?>
                <button class="btn btn-link btn-sm p-0 ms-1 text-muted"
                        data-bs-toggle="collapse"
                        data-bs-target="#hist-<?= $code ?>-<?= preg_replace('/\W/', '-', $eventKey) ?>"
                        title="<?= __('Show history') ?>">
                    <i class="bi bi-clock-history" style="font-size:0.8rem"></i>
                </button>
                <?php endif; ?>
            </td>
            <?php foreach ($allAgeGroups as $minAge => $ag): ?>
            <?php $r = $byAge[$minAge] ?? null; ?>
            <td class="text-center small">
                <?php if ($r): ?>
                <div class="fw-bold font-monospace"><?= $recTime($r->time) ?></div>
                <div class="text-muted" style="font-size:0.7rem"><?= h($r->holder_name) ?></div>
                <?php if ($r->holder_club): ?>
                <div class="text-muted" style="font-size:0.7rem"><?= h($r->holder_club) ?></div>
                <?php endif; ?>
                <?php if ($r->record_date): ?>
                <div class="text-muted" style="font-size:0.65rem"><?= h($r->record_date->i18nFormat(\IntlDateFormatter::MEDIUM)) ?></div>
                <?php elseif ($r->record_year): ?>
                <div class="text-muted" style="font-size:0.65rem"><?= h($r->record_year) ?></div>
                <?php endif; ?>
                <?php else: ?>
                <span class="text-muted">—</span>
                <?php endif; ?>
            </td>
            <?php endforeach; ?>
        </tr>
        <?php if ($hasHistory): ?>
        <tr class="collapse" id="hist-<?= $code ?>-<?= preg_replace('/\W/', '-', $eventKey) ?>">
            <td colspan="<?= 1 + count($allAgeGroups) ?>" class="p-0">
                <table class="table table-sm mb-0" style="background:#fafafa;font-size:0.78rem">
                    <thead>
                        <tr class="table-light">
                            <th colspan="2" class="ps-3 text-muted fst-italic">
                                <i class="bi bi-clock-history me-1"></i><?= __('Record history — {0}', h($eventKey)) ?>
                            </th>
                            <?php foreach ($allAgeGroups as $ag): ?>
                            <th class="text-center text-muted"><?= h($ag) ?></th>
                            <?php endforeach; ?>
                        </tr>
                    </thead>
                    <tbody>
                    <?php
                    // Collect all historical entries, transpose to rows keyed by holder+time+date
                    // Build a combined list: for each age group, get the historical entries
                    // We want to display them as rows, one per "rank" position
                    $maxHistRows = max(array_map('count', $historyRecords[$code][$eventKey]));
                    for ($hi = 0; $hi < $maxHistRows; $hi++):
                    ?>
                    <tr>
                        <td colspan="2"></td>
                        <?php foreach ($allAgeGroups as $minAge => $ag): ?>
                        <?php $hr = $historyRecords[$code][$eventKey][$minAge][$hi] ?? null; ?>
                        <td class="text-center">
                            <?php if ($hr): ?>
                            <div class="font-monospace"><?= $recTime($hr->time) ?></div>
                            <div class="text-muted" style="font-size:0.68rem"><?= h($hr->holder_name) ?></div>
                            <?php if ($hr->holder_club): ?>
                            <div class="text-muted" style="font-size:0.68rem"><?= h($hr->holder_club) ?></div>
                            <?php endif; ?>
                            <?php if ($hr->record_date): ?>
                            <div class="text-muted" style="font-size:0.65rem"><?= h($hr->record_date->i18nFormat(\IntlDateFormatter::MEDIUM)) ?></div>
                            <?php elseif ($hr->record_year): ?>
                            <div class="text-muted" style="font-size:0.65rem"><?= h($hr->record_year) ?></div>
                            <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <?php endforeach; ?>
                    </tr>
                    <?php endfor; ?>
                    </tbody>
                </table>
            </td>
        </tr>
        <?php endif; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>

</div>
<?php endforeach; ?>
</div>
