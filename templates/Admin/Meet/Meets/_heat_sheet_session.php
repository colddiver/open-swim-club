<?php

use App\Lib\ClockTime;

/**
 * Heat sheet session partial — included by heat_sheet.php.
 * Expects $sd (normalized session array) to be in scope.
 */
$laneNums = $sd['lane_nums'];
$events   = $sd['events'];
?>
<div class="mb-5">
    <div class="border-bottom border-2 pb-2 mb-4">
        <h4 class="fw-bold mb-0">
            <?= h($sd['session_name']) ?>
            <?php if ($sd['session_date']): ?>
            <small class="text-muted fw-normal fs-6 ms-2">
                <?= h((new \Cake\I18n\Date($sd['session_date']))->i18nFormat(\IntlDateFormatter::FULL)) ?>
            </small>
            <?php endif; ?>
        </h4>
        <div class="text-muted small mt-1">
            <?php if ($sd['session_start']): ?>
            <span class="me-3"><i class="bi bi-clock me-1"></i><?= __('Start:') ?> <?= h(ClockTime::say($sd['session_start'])) ?></span>
            <?php endif; ?>
            <span>
                <i class="bi bi-grid me-1"></i>
                <?= __('Lanes in use:') ?>
                <strong><?= h(implode(', ', $laneNums)) ?></strong>
                (<?= __n('{0} lane', '{0} lanes', count($laneNums), count($laneNums)) ?>)
            </span>
            <?php if (!empty($sd['meta']['individual_heat_count']) || !empty($sd['meta']['relay_heat_count'])): ?>
            <span class="ms-3 text-muted">
                <?php
                $individual = (int)($sd['meta']['individual_heat_count'] ?? 0);
                $relay = (int)($sd['meta']['relay_heat_count'] ?? 0);
                ?>
                <?= $relay > 0
                    ? __('{0} individual and {1} relay heats', $individual, $relay)
                    : __n('{0} heat', '{0} heats', $individual, $individual) ?>
            </span>
            <?php endif; ?>
        </div>
    </div>

    <?php foreach ($events as $evtData):
        $isRelay = $evtData['is_relay'];
        $isMixed = $evtData['is_mixed'];
        $heats   = $evtData['heats'];
        $evtLanes = $evtData['lane_nums'];
        $totalSwimmers = array_sum(array_map(fn($h) => count(array_filter($h['lanes'], fn($l) => !($l['empty'] ?? false))), $heats));
    ?>
    <div class="mb-5">
        <h5 class="fw-semibold mb-3">
            <span class="text-muted me-1"><?= __('Event') ?> <?= h($evtData['event_number']) ?></span>
            <?= h($evtData['label']) ?>
            <?php if ($isRelay): ?>
            <span class="badge text-bg-warning ms-1"><?= __('Relay') ?></span>
            <?php endif; ?>
            <span class="badge text-bg-secondary ms-2 fs-6 fw-normal">
                <?= __n('{0} heat', '{0} heats', count($heats), count($heats)) ?>,
                <?= $isRelay
                    ? __n('{0} team', '{0} teams', $totalSwimmers, $totalSwimmers)
                    : __n('{0} swimmer', '{0} swimmers', $totalSwimmers, $totalSwimmers) ?>
            </span>
        </h5>

        <?php foreach ($heats as $heat): ?>
        <div class="card mb-3">
            <div class="card-header py-2 d-flex align-items-center">
                <span class="fw-semibold">
                    <?= __('Heat {0}', $heat['heat_number']) ?>
                </span>
                <?php if ($heat['start_time']): ?>
                <span class="text-muted small ms-auto">
                    <i class="bi bi-clock me-1"></i><?= __('~{0}', h(ClockTime::say($heat['start_time']))) ?>
                </span>
                <?php endif; ?>
            </div>
            <div class="card-body p-0">
                <?php if ($isRelay): ?>
                <!-- Relay heat -->
                <table class="table table-sm mb-0" style="font-size:.85rem">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width:4rem"><?= __('Lane') ?></th>
                            <th><?= __('Team') ?></th>
                            <th><?= __('Club') ?></th>
                            <th><?= __('Members') ?></th>
                            <th class="text-end"><?= __('Seed Time') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($evtLanes as $ln):
                        $laneRow = null;
                        foreach ($heat['lanes'] as $row) {
                            if ($row['lane'] === $ln) { $laneRow = $row; break; }
                        }
                    ?>
                    <tr<?= $laneRow ? '' : ' class="text-muted"' ?>>
                        <td class="text-center fw-bold"><?= h($ln) ?></td>
                        <?php if ($laneRow && !($laneRow['empty'] ?? false)): ?>
                        <td class="fw-semibold"><?= h($laneRow['team_name'] ?? __('Team')) ?></td>
                        <td class="text-muted"><?= h($laneRow['club_code'] ?? '—') ?></td>
                        <td class="small">
                            <?php foreach ($laneRow['team_members'] ?? [] as $m): ?>
                            <div><?= h($m['position']) ?>. <?= h($m['name'] ?? '') ?></div>
                            <?php endforeach; ?>
                        </td>
                        <td class="text-end font-monospace"><?= $fmtMs($laneRow['seed_time'] ?? null) ?></td>
                        <?php else: ?>
                        <td colspan="4"><span class="text-muted">—</span></td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>

                <?php else: ?>
                <!-- Individual heat -->
                <table class="table table-sm mb-0" style="font-size:.85rem">
                    <thead class="table-light">
                        <tr>
                            <th class="text-center" style="width:4rem"><?= __('Lane') ?></th>
                            <th><?= __('Swimmer') ?></th>
                            <th><?= __('Club') ?></th>
                            <th class="text-center"><?= __('Age Group') ?></th>
                            <?php if ($isMixed): ?>
                            <th class="text-center"><?= __('Gender') ?></th>
                            <?php endif; ?>
                            <th class="text-end"><?= __('Seed Time') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($evtLanes as $ln):
                        $laneRow = null;
                        foreach ($heat['lanes'] as $row) {
                            if ($row['lane'] === $ln) { $laneRow = $row; break; }
                        }
                        $isEmpty = !$laneRow || ($laneRow['empty'] ?? false);
                    ?>
                    <tr<?= $isEmpty ? ' class="text-muted"' : '' ?>>
                        <td class="text-center fw-bold"><?= h($ln) ?></td>
                        <?php if (!$isEmpty): ?>
                        <td class="fw-semibold">
                            <?= h(($laneRow['first_name'] ?? '') . ' ' . ($laneRow['last_name'] ?? '')) ?>
                        </td>
                        <td class="text-muted"><?= h($laneRow['club_code'] ?? '—') ?></td>
                        <td class="text-center">
                            <span class="badge text-bg-light text-dark border">
                                <?= h($laneRow['age_group'] ?? '—') ?>
                            </span>
                        </td>
                        <?php if ($isMixed): ?>
                        <td class="text-center text-muted"><?= h($laneRow['gender'] ?? '—') ?></td>
                        <?php endif; ?>
                        <td class="text-end font-monospace"><?= $fmtMs($laneRow['seed_time'] ?? null) ?></td>
                        <?php else: ?>
                        <td colspan="<?= $isMixed ? 5 : 4 ?>"><span class="text-muted">—</span></td>
                        <?php endif; ?>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
</div>
