<?php
/**
 * @var \App\View\AppView $this
 * @var array  $displayRecords       [strokeCode][distance][genderId][courseId] → entry
 * @var array  $officialDistances     [strokeCode] → int[]
 * @var array  $ageGroups            SwimAgeGroup[]
 * @var int|null $selectedAgeGroupId null = absolute records
 * @var string[] $strokeOrder
 * @var string[] $strokeLabels
 */
$this->assign('title', __('Club Records'));

$fmtTime = function (int $cs): string {
    $mins = intdiv($cs, 6000);
    $secs = ($cs % 6000) / 100.0;
    return $mins > 0 ? sprintf('%d:%05.2f', $mins, $secs) : sprintf('%.2f', $secs);
};

$fmtAgeGroup = function ($ag): string {
    return $ag->max_age !== null ? $ag->min_age . '–' . $ag->max_age : $ag->min_age . '+';
};

$cell = function (?array $entry) use ($fmtTime): string {
    if ($entry === null) return '';
    return '<strong class="font-monospace">' . h($fmtTime($entry['time'])) . '</strong>'
        . '<br><span class="text-muted" style="font-size:.78rem">'
        . h($entry['swimmer'])
        . '</span><br><span class="text-muted" style="font-size:.72rem">'
        . h($entry['meet'])
        . ($entry['year'] ? ' · ' . h($entry['year']) : '')
        . '</span>';
};
?>

<div class="d-flex justify-content-between align-items-start flex-wrap gap-3 mb-4">
    <div>
        <h4 class="mb-0 fw-semibold"><?= __('Club Records') ?></h4>
        <?php if ($selectedAgeGroupId !== null): ?>
            <?php foreach ($ageGroups as $ag): ?>
                <?php if ($ag->id === $selectedAgeGroupId): ?>
                <small class="text-muted"><?= __('Age group') ?>: <?= h($fmtAgeGroup($ag)) ?></small>
                <?php endif; ?>
            <?php endforeach; ?>
        <?php else: ?>
            <small class="text-muted"><?= __('All-time club bests') ?></small>
        <?php endif; ?>
    </div>

    <form method="get" action="/club-records" class="d-flex align-items-center gap-2">
        <label class="form-label mb-0 small fw-semibold text-nowrap"><?= __('Age group') ?></label>
        <select name="age_group_id" class="form-select form-select-sm" style="width:auto"
                onchange="this.form.submit()">
            <option value=""<?= $selectedAgeGroupId === null ? ' selected' : '' ?>><?= __('All time') ?></option>
            <?php foreach ($ageGroups as $ag): ?>
            <option value="<?= $ag->id ?>"<?= $selectedAgeGroupId === $ag->id ? ' selected' : '' ?>>
                <?= h($fmtAgeGroup($ag)) ?>
            </option>
            <?php endforeach; ?>
        </select>
    </form>
</div>

<?php foreach ($strokeOrder as $strokeCode): ?>
<div class="card shadow-sm mb-4">
    <div class="card-header fw-semibold">
        <?= h($strokeLabels[$strokeCode]) ?>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-sm table-bordered mb-0 records-table">
                <colgroup>
                    <col style="width:25%">
                    <col style="width:25%">
                    <col style="width:5rem">
                    <col style="width:25%">
                    <col style="width:25%">
                </colgroup>
                <thead class="table-light">
                    <tr>
                        <th class="text-center"><?= __('Women SC') ?></th>
                        <th class="text-center"><?= __('Women LC') ?></th>
                        <th class="text-center"><?= __('Dist.') ?></th>
                        <th class="text-center"><?= __('Men SC') ?></th>
                        <th class="text-center"><?= __('Men LC') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($officialDistances[$strokeCode] as $distance): ?>
                <tr>
                    <?php // Women SC, Women LC
                    foreach ([[2,1], [2,2]] as [$gId, $cId]):
                        $entry = $displayRecords[$strokeCode][$distance][$gId][$cId] ?? null;
                    ?>
                    <td class="text-center align-middle py-2"><?= $cell($entry) ?></td>
                    <?php endforeach; ?>
                    <td class="text-center fw-semibold align-middle"><?= $distance ?>m</td>
                    <?php // Men SC, Men LC
                    foreach ([[1,1], [1,2]] as [$gId, $cId]):
                        $entry = $displayRecords[$strokeCode][$distance][$gId][$cId] ?? null;
                    ?>
                    <td class="text-center align-middle py-2"><?= $cell($entry) ?></td>
                    <?php endforeach; ?>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endforeach; ?>

<style>
.records-table { table-layout: fixed; width: 100%; }
.records-table td, .records-table th { vertical-align: middle; overflow-wrap: break-word; }
</style>
