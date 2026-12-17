<?php
/**
 * The season's membership packages.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \Cake\Collection\CollectionInterface $packages
 * @var array $counts  [package_id => members holding it]
 */

use App\Lib\LocalDate;

$this->assign('title', __('Packages') . ' — ' . hd($season->name));
$base      = '/admin/season/season-manager';
$returnUrl = $base . '/packages/' . $season->id;

$d = fn($v) => LocalDate::day($v);

// A pair of dates as one cell: "6 Sep 2026 – 18 Dec 2026", or a single bound
// when only one is set, or the season itself when neither is.
$span = function ($from, $to) use ($d) {
    $a = $d($from);
    $b = $d($to);
    if ($a && $b) {
        return h($a) . ' – ' . h($b);
    }
    if ($a) {
        return __('From {0}', h($a));
    }
    if ($b) {
        return __('Until {0}', h($b));
    }

    return '<span class="text-muted">' . __('Whole season') . '</span>';
};
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'packages']) ?>

<div class="d-flex justify-content-between align-items-center mb-2 flex-wrap gap-2">
    <p class="text-muted small mb-0">
        <?= __('“Offered” is when a package can be bought. “Covers” is the stretch of the season it pays for — it decides how many practices are included and what attendance is measured against.') ?>
    </p>
    <?= $this->Html->link(
        '<i class="bi bi-plus-lg"></i> ' . __('New Package'),
        '/admin/season/membership-packages/add?season_id=' . $season->id . '&redirect=' . urlencode($returnUrl),
        ['class' => 'btn btn-primary btn-sm', 'escapeTitle' => false]
    ) ?>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Package') ?></th>
                    <th><?= __('Fee') ?></th>
                    <th><?= __('Offered') ?></th>
                    <th><?= __('Covers') ?></th>
                    <th class="text-center"><?= __('Members') ?></th>
                    <th class="text-end"><?= __('Actions') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php if ($packages->isEmpty()): ?>
                <tr><td colspan="6" class="text-center text-muted py-4">
                    <?= __('This season has no packages yet.') ?>
                </td></tr>
            <?php endif; ?>
            <?php foreach ($packages as $pkg): ?>
            <tr>
                <td>
                    <span class="fw-semibold"><?= hd($pkg->name ?? '—') ?></span>
                    <?php if ($pkg->is_coach_package): ?>
                    <span class="badge text-bg-info ms-1"><?= __('Coach') ?></span>
                    <?php endif; ?>
                    <?php
                    [$audienceLabel, $audienceClass] = match (true) {
                        $pkg->is_for_new_swimmers === null  => [__('All members'), 'text-bg-light border'],
                        (bool)$pkg->is_for_new_swimmers     => [__('New members'), 'text-bg-success'],
                        default                             => [__('Returning members'), 'text-bg-primary'],
                    };
                    ?>
                    <span class="badge <?= $audienceClass ?> ms-1"><?= $audienceLabel ?></span>
                    <?php if ($pkg->weekly_practice_limit !== null || $pkg->total_practice_limit !== null): ?>
                    <div class="text-muted small">
                        <?php $fmt = fn($v) => rtrim(rtrim(number_format((float)$v, 2), '0'), '.'); ?>
                        <?php if ($pkg->weekly_practice_limit !== null): ?>
                            <?= __('{0} per week', h($fmt($pkg->weekly_practice_limit))) ?>
                        <?php endif; ?>
                        <?php if ($pkg->total_practice_limit !== null): ?>
                            <?= $pkg->weekly_practice_limit !== null ? ' · ' : '' ?>
                            <?= __('{0} in total', h($fmt($pkg->total_practice_limit))) ?>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </td>
                <td class="text-nowrap"><?= $pkg->fee !== null ? $this->Number->currency($pkg->fee) : '—' ?></td>
                <td class="text-nowrap small"><?= $span($pkg->available_start_date, $pkg->available_end_date) ?></td>
                <td class="text-nowrap small"><?= $span($pkg->validity_start_date, $pkg->validity_end_date) ?></td>
                <td class="text-center">
                    <?php $n = $counts[$pkg->id] ?? 0; ?>
                    <?php if ($n > 0): ?>
                    <span class="badge text-bg-secondary"><?= $n ?></span>
                    <?php else: ?>
                    <span class="text-muted">—</span>
                    <?php endif; ?>
                </td>
                <td class="text-end text-nowrap">
                    <?= $this->Html->link('<i class="bi bi-eye"></i>',
                        '/admin/season/membership-packages/view/' . $pkg->id . '?redirect=' . urlencode($returnUrl),
                        ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('View')]) ?>
                    <?= $this->Html->link('<i class="bi bi-pencil"></i>',
                        '/admin/season/membership-packages/edit/' . $pkg->id . '?redirect=' . urlencode($returnUrl),
                        ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Edit')]) ?>
                </td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
