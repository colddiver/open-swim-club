<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var array $results  strokeCode → distance → genderName → SwimTimeEntry[]
 * @var array $strokeOrder  strokeCode → label
 */

use App\Lib\SwimTime;

$this->assign('title', hd($meet->name) . ' — ' . __('Results'));

$fmtAgeGroup = function ($ag): string {
    if (!$ag) return '—';
    if ($ag->max_age !== null) return $ag->min_age . '–' . $ag->max_age;
    return $ag->min_age . '+';
};
?>

<div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
    <div>
        <h5 class="mb-0 fw-semibold"><?= hd($meet->name) ?></h5>
        <?php if ($meet->start_datetime): ?>
        <small class="text-muted"><?= h($meet->start_datetime->i18nFormat([\IntlDateFormatter::LONG, \IntlDateFormatter::NONE])) ?></small>
        <?php endif; ?>
    </div>
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left me-1"></i>' . __('Back to Meets'),
        ['action' => 'index'],
        ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]
    ) ?>
</div>

<?php if (empty($results)): ?>
<div class="card">
    <div class="card-body text-center text-muted py-5">
        <i class="bi bi-clock-history fs-1 d-block mb-2 text-secondary"></i>
        <?= __('No results on file for this meet yet.') ?>
    </div>
</div>
<?php else: ?>

<?php foreach ($results as $strokeCode => $distanceGroups): ?>
<div class="card shadow-sm mb-4">
    <div class="card-header fw-semibold">
        <?= h($strokeOrder[$strokeCode] ?? $strokeCode) ?>
    </div>
    <div class="card-body p-0">
        <?php foreach ($distanceGroups as $distance => $genderGroups): ?>
            <?php foreach ($genderGroups as $genderName => $entries): ?>
            <div class="border-bottom py-2 px-3">
                <p class="fw-semibold small text-uppercase text-muted mb-1">
                    <?= h($distance) ?>m — <?= h($genderName) ?>
                </p>
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <?php // Context-qualified: a finishing position, not the venue
                                  // sense the catalogue also translates as "Endroit". ?>
                            <th class="text-center" style="width:3rem"><?= __x('ranking', 'Place') ?></th>
                            <th><?= __('Swimmer') ?></th>
                            <?php // A race time, not a clock time: the catalogue's
                                  // unqualified "Time" is "Heure", the hour of day. ?>
                            <th class="text-end font-monospace"><?= __x('swim', 'Time') ?></th>
                            <th style="width:2.5rem"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($entries as $entry): ?>
                        <?php
                        $hasSplits = !empty($entry->swim_time_entry_splits);
                        $rowId = 'splits-' . $entry->id;
                        $swimmer = $entry->swim_time_entry_swimmers[0] ?? null;
                        $name = $swimmer?->user?->full_name ?? '—';
                        $legs = [];
                        if ($entry->swim_event?->swim_event_definition?->is_relay) {
                            $name = $entry->meet_relay_team?->team_name ?: __('Team');
                            foreach ($entry->swim_time_entry_swimmers as $leg) {
                                $legs[] = $leg->user?->full_name;
                            }
                        }
                        ?>
                        <tr>
                            <td class="text-center text-muted small"><?= $entry->place ? h($entry->place) : '—' ?></td>
                            <td>
                                <?= h($name) ?>
                                <?php if (array_filter($legs)): ?>
                                <div class="text-muted small"><?= h(implode(', ', array_filter($legs))) ?></div>
                                <?php endif; ?>
                                <?php if ($entry->swim_age_group): ?>
                                <span class="text-muted small">(<?= h($fmtAgeGroup($entry->swim_age_group)) ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end font-monospace">
                                <?= $entry->time ? h(SwimTime::format((int)$entry->time)) : '—' ?>
                                <?php if ($entry->is_personal_best): ?>
                                    <span class="badge text-bg-warning text-dark ms-1" title="<?= __('Personal Best') ?>">PB</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-center">
                                <?php if ($hasSplits): ?>
                                <button class="btn btn-sm btn-link p-0 text-muted"
                                        type="button"
                                        data-bs-toggle="collapse"
                                        data-bs-target="#<?= $rowId ?>"
                                        aria-expanded="false"
                                        title="<?= __('Show splits') ?>">
                                    <i class="bi bi-chevron-down split-icon"></i>
                                </button>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php if ($hasSplits): ?>
                        <tr class="collapse" id="<?= $rowId ?>">
                            <td colspan="4" class="p-0 bg-light">
                                <table class="table table-sm mb-0 ms-4" style="width:auto">
                                    <thead>
                                        <tr class="text-muted small">
                                            <th><?= __('Distance') ?></th>
                                            <th class="text-end font-monospace"><?= __('Lap') ?></th>
                                            <th class="text-end font-monospace"><?= __('Cumulative') ?></th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                    <?php foreach ($entry->swim_time_entry_splits as $split): ?>
                                        <tr class="small">
                                            <td><?= h((int)$split->distance) ?>m</td>
                                            <td class="text-end font-monospace"><?= h(SwimTime::format((int)$split->lap_time)) ?></td>
                                            <td class="text-end font-monospace"><?= h(SwimTime::format((int)$split->cumulative_time)) ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </td>
                        </tr>
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php endforeach; ?>
        <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>

<script>
document.querySelectorAll('[data-bs-toggle="collapse"]').forEach(function(btn) {
    var target = document.querySelector(btn.dataset.bsTarget);
    if (!target) return;
    target.addEventListener('show.bs.collapse', function() {
        btn.querySelector('.split-icon').classList.replace('bi-chevron-down', 'bi-chevron-up');
    });
    target.addEventListener('hide.bs.collapse', function() {
        btn.querySelector('.split-icon').classList.replace('bi-chevron-up', 'bi-chevron-down');
    });
});
</script>

<?php endif; ?>
