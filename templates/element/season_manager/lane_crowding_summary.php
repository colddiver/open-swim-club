<?php
/**
 * Lane crowding over the season so far, one row per weekly slot.
 *
 * What the executive asked a hand-written query for: which practices run over, how often, and in
 * which lanes. Only practices with attendance recorded are counted, so an evening nobody took
 * attendance for does not read as an empty pool. How many a lane holds is each slot's own number
 * (season wizard) or its pool's usual one; a slot with neither is counted but never flagged, and
 * says so rather than passing for an uncrowded one.
 *
 * @var \App\View\AppView $this
 * @var list<array<string, mixed>> $slotCrowding  from LaneCrowding::slotSummary()
 */
$isoNames = [
    1 => __('Monday'), 2 => __('Tuesday'), 3 => __('Wednesday'),
    4 => __('Thursday'), 5 => __('Friday'), 6 => __('Saturday'), 7 => __('Sunday'),
];
$unset = array_filter($slotCrowding, fn($s) => $s['lane_capacity'] === null);
?>
<div class="card mb-3">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold">
            <i class="bi bi-people-fill me-1" aria-hidden="true"></i><?= __('Lane crowding') ?>
        </span>
    </div>
    <?php if ($slotCrowding === []): ?>
    <div class="card-body text-muted small">
        <?= __('No attendance has been recorded yet this season.') ?>
    </div>
    <?php else: ?>
    <div class="card-body p-0">
        <div class="table-responsive">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th class="ps-3"><?= __('Practice') ?></th>
                    <th class="text-center"><?= __('Practices') ?></th>
                    <th class="text-center"><?= __('Average') ?></th>
                    <th class="text-center"><?= __('Most') ?></th>
                    <th class="text-center"><?= __('Capacity') ?></th>
                    <th class="text-center"><?= __('A lane over capacity') ?></th>
                    <th class="pe-3"><?= __('Lanes over capacity') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($slotCrowding as $slot):
                $crowded = $slot['crowded'] > 0;
            ?>
                <tr class="<?= $crowded ? 'table-danger' : '' ?>">
                    <td class="ps-3">
                        <span class="fw-semibold"><?= h($isoNames[$slot['iso_dow']]) ?></span>
                        <?= h($slot['start']->i18nFormat(\IntlDateFormatter::SHORT)) ?>
                        <?php if ($slot['place']): ?>
                        <div class="text-muted small"><?= h($slot['place']) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-center"><?= $this->Number->format($slot['practices']) ?></td>
                    <td class="text-center"><?= $this->Number->format($slot['average'], ['places' => 1]) ?></td>
                    <td class="text-center<?= $slot['capacity'] !== null && $slot['most'] > $slot['capacity'] ? ' text-danger fw-semibold' : '' ?>">
                        <?= $this->Number->format($slot['most']) ?>
                    </td>
                    <td class="text-center text-muted">
                        <?php if ($slot['lane_capacity'] === null): ?>
                        <span class="badge text-bg-light border"><?= __('Not set') ?></span>
                        <?php else: ?>
                        <?= $slot['capacity'] !== null ? $this->Number->format($slot['capacity']) : '—' ?>
                        <div class="small"><?= h(__('{0} per lane', $slot['lane_capacity'])) ?></div>
                        <?php endif; ?>
                    </td>
                    <td class="text-center">
                        <?php if ($crowded): ?>
                        <span class="badge bg-danger"><?= h(__('{0} of {1}', $slot['crowded'], $slot['practices'])) ?></span>
                        <?php elseif ($slot['lane_capacity'] === null): ?>
                        <span class="text-muted">—</span>
                        <?php else: ?>
                        <span class="text-muted">0</span>
                        <?php endif; ?>
                    </td>
                    <td class="pe-3 small">
                        <?php if ($slot['lanes_over'] === []): ?>
                        <span class="text-muted">—</span>
                        <?php else: ?>
                        <?php foreach ($slot['lanes_over'] as $lane => $times): ?>
                        <span class="badge text-bg-light border me-1"><?= h(__('Lane {0} × {1}', $lane, $times)) ?></span>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    </div>
    <div class="card-footer small text-muted">
        <?= __('A lane is over capacity when more swimmers, guests included, were marked present in it than its swimmers per lane. Practices without recorded attendance are not counted.') ?>
        <?php if ($unset !== []): ?>
        <div class="text-warning-emphasis mt-1">
            <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i><?= __('Practices marked "Not set" have no swimmers per lane, so their lanes are counted but not checked. Set it for each time slot in the season wizard, or as the pool\'s usual number on the pool itself.') ?>
        </div>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
