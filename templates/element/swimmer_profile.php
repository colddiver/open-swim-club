<?php
/**
 * Reusable swimmer profile element.
 * Used by /profile (Stats & Times tab, via AJAX) and /coaching/swimmer/{id}.
 *
 * @var \App\View\AppView $this
 *
 * @var array|null  $practiceStats    null = omit section
 *                  keys: total_attended, avg_per_week, typical_days[], typical_lane
 * @var array       $swimmerStats     keys: total_meets, total_entries, swimming_since,
 *                                         scm_entries, lcm_entries, fav_stroke
 * @var array       $orderedEvents    ['FR' => [50,100,...], ...]
 * @var array       $strokeOrder      ['FR' => 'Freestyle', ...]
 * @var array       $bests            [stroke][distance][course_id]
 *                                    => [best_time, pb_date, recent_time, recent_date, count];
 *                                    the dates are \Cake\I18n\Date
 * @var string      $lang             'en'|'fr'
 */

$practiceStats = $practiceStats ?? null;

$fmtTime = function (int $cs): string {
    $mins = intdiv($cs, 6000);
    $secs = ($cs % 6000) / 100.0;
    return $mins > 0 ? sprintf('%d:%05.2f', $mins, $secs) : sprintf('%.2f', $secs);
};

$dayLabels = [
    'Sunday'    => __('Sun'), 'Monday'   => __('Mon'), 'Tuesday' => __('Tue'),
    'Wednesday' => __('Wed'), 'Thursday' => __('Thu'), 'Friday'  => __('Fri'),
    'Saturday'  => __('Sat'),
];
?>

<?php /* ── Practice Attendance ───────────────────────────────────────────── */ ?>
<?php if ($practiceStats !== null): ?>
<div class="card shadow-sm mb-4">
    <div class="card-header fw-semibold">
        <i class="bi bi-person-walking me-1"></i><?= __('Practice Attendance') ?>
        <?php if (!empty($practiceStats['total_attended'])): ?>
        <span class="badge bg-secondary fw-normal ms-2"><?= $practiceStats['total_attended'] ?> <?= __('practices') ?></span>
        <?php endif; ?>
    </div>
    <?php if ($practiceStats['total_attended'] === 0): ?>
    <div class="card-body">
        <p class="text-muted small mb-0"><?= __('No attendance recorded this season.') ?></p>
    </div>
    <?php else: ?>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-6 col-sm-3">
                <div class="text-center p-3 bg-light rounded">
                    <div class="fs-3 fw-bold text-primary"><?= $practiceStats['total_attended'] ?></div>
                    <div class="small text-muted"><?= __('Attended') ?></div>
                </div>
            </div>
            <div class="col-6 col-sm-3">
                <div class="text-center p-3 bg-light rounded">
                    <div class="fs-3 fw-bold text-primary"><?= $practiceStats['avg_per_week'] ?></div>
                    <div class="small text-muted"><?= __('Avg / week') ?></div>
                </div>
            </div>
            <?php if (!empty($practiceStats['typical_days'])): ?>
            <div class="col-6 col-sm-3">
                <div class="text-center p-3 bg-light rounded">
                    <div class="fw-bold text-primary">
                        <?= implode(', ', array_map(fn($d) => $dayLabels[$d] ?? $d, $practiceStats['typical_days'])) ?>
                    </div>
                    <div class="small text-muted"><?= __('Typical days') ?></div>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($practiceStats['typical_lane'] !== null): ?>
            <div class="col-6 col-sm-3">
                <div class="text-center p-3 bg-light rounded">
                    <div class="fs-3 fw-bold text-primary"><?= $practiceStats['typical_lane'] ?></div>
                    <div class="small text-muted"><?= __('Usual lane') ?></div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<?php /* ── Swim Stats ──────────────────────────────────────────────────────── */ ?>
<div class="card shadow-sm mb-4">
    <div class="card-header fw-semibold">
        <i class="bi bi-bar-chart me-1"></i><?= __('Swimmer Stats') ?>
    </div>
    <?php if ($swimmerStats['total_entries'] === 0): ?>
    <div class="card-body">
        <p class="text-muted small mb-0"><?= __('No swim times on file yet.') ?></p>
    </div>
    <?php else: ?>
    <div class="card-body p-0">
        <div class="row g-3 p-3">
            <div class="col-6 col-sm-4">
                <div class="text-center p-3 bg-light rounded">
                    <div class="fs-3 fw-bold text-primary"><?= $swimmerStats['total_meets'] ?></div>
                    <div class="small text-muted"><?= __('Meets') ?></div>
                </div>
            </div>
            <div class="col-6 col-sm-4">
                <div class="text-center p-3 bg-light rounded">
                    <div class="fs-3 fw-bold text-primary"><?= $swimmerStats['total_entries'] ?></div>
                    <div class="small text-muted"><?= __('Events Swum') ?></div>
                </div>
            </div>
            <?php if ($swimmerStats['swimming_since']): ?>
            <div class="col-6 col-sm-4">
                <div class="text-center p-3 bg-light rounded">
                    <div class="fs-3 fw-bold text-primary"><?= h($swimmerStats['swimming_since']) ?></div>
                    <div class="small text-muted"><?= __('Swimming Since') ?></div>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($swimmerStats['scm_entries'] > 0): ?>
            <div class="col-6 col-sm-4">
                <div class="text-center p-3 bg-light rounded">
                    <div class="fs-3 fw-bold text-secondary"><?= $swimmerStats['scm_entries'] ?></div>
                    <div class="small text-muted"><?= __('SCM Entries') ?></div>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($swimmerStats['lcm_entries'] > 0): ?>
            <div class="col-6 col-sm-4">
                <div class="text-center p-3 bg-light rounded">
                    <div class="fs-3 fw-bold text-secondary"><?= $swimmerStats['lcm_entries'] ?></div>
                    <div class="small text-muted"><?= __('LCM Entries') ?></div>
                </div>
            </div>
            <?php endif; ?>
            <?php if ($swimmerStats['fav_stroke']): ?>
            <div class="col-6 col-sm-4">
                <div class="text-center p-3 bg-light rounded">
                    <div class="fs-5 fw-bold text-primary"><?= h($swimmerStats['fav_stroke']) ?></div>
                    <div class="small text-muted"><?= __('Favourite Stroke') ?></div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>
</div>

<?php /* ── Personal Bests ──────────────────────────────────────────────────── */ ?>
<?php
$hasAny = false;
foreach ($orderedEvents as $code => $distances) {
    foreach ($distances as $dist) {
        if (isset($bests[$code][$dist])) { $hasAny = true; break 2; }
    }
}
?>
<div class="card shadow-sm mb-4">
    <div class="card-header fw-semibold">
        <i class="bi bi-trophy me-1"></i><?= __('Personal Best Times') ?>
    </div>
    <?php if (!$hasAny): ?>
    <div class="card-body">
        <p class="text-muted small mb-0"><?= __('No swim times on file yet.') ?></p>
    </div>
    <?php else: ?>
    <div class="table-responsive">
    <table class="table table-sm table-hover mb-0">
        <thead class="table-light">
            <tr>
                <th rowspan="2" class="align-middle"><?= __('Event') ?></th>
                <th colspan="2" class="text-center border-start"><?= __('SCM (25m)') ?></th>
                <th colspan="2" class="text-center border-start"><?= __('LCM (50m)') ?></th>
            </tr>
            <tr>
                <th class="text-center border-start small text-muted fw-normal"><?= __('PB') ?></th>
                <th class="text-center small text-muted fw-normal"><?= __('Latest') ?></th>
                <th class="text-center border-start small text-muted fw-normal"><?= __('PB') ?></th>
                <th class="text-center small text-muted fw-normal"><?= __('Latest') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($orderedEvents as $code => $distances): ?>
            <tr class="table-secondary">
                <td colspan="5" class="fw-semibold small text-uppercase py-1 px-2">
                    <?= h($strokeOrder[$code] ?? $code) ?>
                </td>
            </tr>
            <?php foreach ($distances as $dist): ?>
            <?php
                $scm = $bests[$code][$dist][1] ?? null;
                $lcm = $bests[$code][$dist][2] ?? null;
                if (!$scm && !$lcm) continue;
            ?>
            <tr>
                <td class="ps-3"><?= h($dist) ?>m</td>
                <?php foreach ([1 => $scm, 2 => $lcm] as $courseId => $data): ?>
                <td class="text-center border-start">
                    <?php if ($data): ?>
                    <div class="font-monospace fw-semibold"><?= h($fmtTime($data['best_time'])) ?></div>
                    <div class="text-muted" style="font-size:.72rem; line-height:1.3">
                        <?php if ($data['count'] > 1): ?>
                        <?= $data['count'] ?> <?= __('swims') ?>
                        <?php if ($data['pb_date']): ?> &middot; <?= h($data['pb_date']->i18nFormat(\IntlDateFormatter::MEDIUM)) ?><?php endif; ?>
                        <?php elseif ($data['pb_date']): ?>
                        <?= h($data['pb_date']->i18nFormat(\IntlDateFormatter::MEDIUM)) ?>
                        <?php endif; ?>
                    </div>
                    <?php else: ?>
                    <span class="text-muted">—</span>
                    <?php endif; ?>
                </td>
                <td class="text-center">
                    <?php if ($data): ?>
                    <?php if ($data['recent_time'] !== null && $data['recent_time'] !== $data['best_time']): ?>
                    <div class="font-monospace <?= $data['recent_time'] < $data['best_time'] ? 'text-success' : 'text-muted' ?>">
                        <?= h($fmtTime($data['recent_time'])) ?>
                    </div>
                    <?php if ($data['recent_date']): ?>
                    <div class="text-muted" style="font-size:.72rem"><?= h($data['recent_date']->i18nFormat(\IntlDateFormatter::MEDIUM)) ?></div>
                    <?php endif; ?>
                    <?php else: ?>
                    <span class="text-muted small">= PB</span>
                    <?php endif; ?>
                    <?php else: ?>
                    <span class="text-muted">—</span>
                    <?php endif; ?>
                </td>
                <?php endforeach; ?>
            </tr>
            <?php endforeach; ?>
        <?php endforeach; ?>
        </tbody>
    </table>
    </div>
    <?php endif; ?>
</div>
