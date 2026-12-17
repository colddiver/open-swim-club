<?php

use App\Lib\ClockTime;

/**
 * Times session partial — included by times.php.
 * Expects $sess (MeetSession entity with heat_sheet_json + timekeeper_json) in scope.
 */
$meetId = $meet->id;
$heatData    = !empty($sess->heat_sheet_json) ? (json_decode($sess->heat_sheet_json, true) ?? []) : [];
$tkConfig    = !empty($sess->timekeeper_json)  ? (json_decode($sess->timekeeper_json,  true) ?? []) : [];
$hasHeatSheet = !empty($heatData['events']);
$timekeepersPerLane = (int)($tkConfig['timekeepers_per_lane'] ?? 3);
$hasAutoTiming      = !empty($tkConfig['has_automatic_timing']);
$splitsConfig       = $tkConfig['splits'] ?? [];
$defaultInterval    = $defaultSplitInterval($sess);

// Collect session events from heat data for the split config form
$sessionEvents = [];
if (!empty($heatData['events'])) {
    foreach ($heatData['events'] as $evtData) {
        if (!empty($evtData['is_relay'])) continue; // skip relay events for split config
        $sessionEvents[$evtData['id']] = $evtData;
    }
}
?>

<!-- ── Timekeeper Config Form ──────────────────────────────────────────── -->
<div class="card border-0 shadow-sm mb-4 no-print">
    <div class="card-header fw-semibold">
        <i class="bi bi-gear me-1"></i><?= __('Timekeeper Sheet Configuration') ?>
    </div>
    <div class="card-body">
        <?= $this->Form->create(null, ['url' => '/admin/meet/meets/times/' . $meetId, 'method' => 'post']) ?>
        <input type="hidden" name="session_id" value="<?= $sess->id ?>">

        <div class="row g-3 mb-3">
            <div class="col-sm-4 col-md-3">
                <label class="form-label fw-semibold"><?= __('Timekeepers per lane') ?></label>
                <input aria-label="<?= h(__('Timekeepers per lane')) ?>" type="number" name="timekeepers_per_lane" class="form-control"
                       min="1" max="5" value="<?= $timekeepersPerLane ?>">
            </div>
            <div class="col-sm-4 col-md-3 d-flex align-items-end">
                <div class="form-check">
                    <input class="form-check-input" type="checkbox" name="has_automatic_timing"
                           id="auto-timing-<?= $sess->id ?>" value="1"
                           <?= $hasAutoTiming ? 'checked' : '' ?>>
                    <label class="form-check-label" for="auto-timing-<?= $sess->id ?>">
                        <?= __('Touchpad / automatic timing available') ?>
                    </label>
                </div>
            </div>
        </div>

        <?php if (!empty($sessionEvents)): ?>
        <div class="mb-3">
            <label class="form-label fw-semibold"><?= __('Split Times') ?></label>
            <div class="form-text mb-2">
                <?= __('Select events where timekeepers will record split times. Specify the distance interval (in metres) at which splits will be taken.') ?>
            </div>
            <table class="table table-sm table-bordered" style="max-width:520px">
                <thead class="table-light">
                    <tr>
                        <th><?= __('Event') ?></th>
                        <th class="text-center"><?= __('Record Splits') ?></th>
                        <th style="width:130px"><?= __('Interval (m)') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($sessionEvents as $seId => $evtData): ?>
                <tr>
                    <td>
                        <span class="text-muted me-1">#<?= h($evtData['event_number']) ?></span>
                        <?= h($evtData['label']) ?>
                    </td>
                    <td class="text-center">
                        <input class="form-check-input" type="checkbox"
                               name="splits[<?= $seId ?>][enabled]" value="1"
                               <?= !empty($splitsConfig[$seId]['enabled']) ? 'checked' : '' ?>>
                    </td>
                    <td>
                        <input type="number" name="splits[<?= $seId ?>][interval]"
                               class="form-control form-control-sm" min="1" max="1500"
                               value="<?= (int)($splitsConfig[$seId]['interval'] ?? $defaultInterval) ?>">
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <button type="submit" class="btn btn-primary">
            <i class="bi bi-save me-1"></i><?= __('Save Configuration') ?>
        </button>
        <?= $this->Form->end() ?>
    </div>
</div>

<?php if (!$hasHeatSheet): ?>
<div class="alert alert-warning">
    <i class="bi bi-exclamation-triangle me-1"></i>
    <?= __('No saved heat sheet found for this session. Generate and save a heat sheet first, then return here to configure timekeeper sheets.') ?>
</div>
<?php return; ?>
<?php endif; ?>

<!-- ── Lane selector (per-lane sheets) ─────────────────────────────────── -->
<div class="d-flex align-items-center gap-3 mb-3 no-print">
    <span class="fw-semibold"><?= __('View sheet for lane:') ?></span>
    <?php foreach ($heatData['lane_nums'] ?? [] as $laneNum): ?>
    <button class="btn btn-sm btn-outline-secondary lane-tab-btn"
            data-lane="<?= $laneNum ?>"
            data-session="<?= $sess->id ?>"
            onclick="showLane(<?= $sess->id ?>, <?= $laneNum ?>)">
        <?= __('Lane {0}', $laneNum) ?>
    </button>
    <?php endforeach; ?>
    <a href="/admin/meet/meets/timer-sheet-pdf/<?= $meetId ?>?session_id=<?= $sess->id ?>"
       class="btn btn-sm btn-outline-danger ms-auto no-print">
        <i class="bi bi-file-earmark-pdf me-1"></i><?= __('PDF Timer Sheets') ?>
    </a>
    <button class="btn btn-sm btn-outline-secondary no-print"
            onclick="window.print()">
        <i class="bi bi-printer me-1"></i><?= __('Print') ?>
    </button>
    <button class="btn btn-sm btn-success no-print"
            onclick="saveSessionTimes(this, <?= $meetId ?>, <?= $sess->id ?>)">
        <i class="bi bi-floppy me-1"></i><?= __('Save Times') ?>
    </button>
</div>

<!-- Per-lane sheet panels (one visible at a time) -->
<?php foreach ($heatData['lane_nums'] ?? [] as $laneIdx => $laneNum): ?>
<div class="lane-panel" id="lane-panel-<?= $sess->id ?>-<?= $laneNum ?>"
     style="<?= $laneIdx > 0 ? 'display:none' : '' ?>">

    <div class="mb-2">
        <h5 class="fw-bold">
            <?= hd($sess->name ?? '') ?>
            <?php if ($sess->date): ?>
            <small class="text-muted fw-normal ms-2"><?= h($sess->date->i18nFormat(IntlDateFormatter::MEDIUM)) ?></small>
            <?php endif; ?>
            — <?= __('Lane {0}', $laneNum) ?>
        </h5>
    </div>

    <div class="times-sheet">
    <?php foreach ($heatData['events'] as $evtData):
        $seId       = $evtData['id'];
        $isRelay    = $evtData['is_relay'];
        $splitsCfg  = $splitsConfig[$seId] ?? [];
        $hasSplits  = !empty($splitsCfg['enabled']);
        $splitIntvl = (int)($splitsCfg['interval'] ?? $defaultInterval);
        // Calculate split distances for this event
        $evtDistTotal = 0;
        if ($hasSplits) {
            // Extract distance from label, e.g. "200m Freestyle" → 200
            preg_match('/^(\d+)m/', $evtData['label'] ?? '', $distMatch);
            $evtDistTotal = $distMatch ? (int)$distMatch[1] : 0;
        }
        $splitDistances = [];
        if ($hasSplits && $splitIntvl > 0 && $evtDistTotal > 0) {
            for ($d = $splitIntvl; $d < $evtDistTotal; $d += $splitIntvl) {
                $splitDistances[] = $d;
            }
        }
    ?>
    <!-- Event header -->
    <div class="event-header d-flex align-items-center gap-2 mt-4 mb-2 border-bottom pb-1">
        <span class="fw-bold">
            <?= __('Event') ?> <?= h($evtData['event_number']) ?> — <?= h($evtData['label']) ?>
        </span>
        <?php if ($isRelay): ?>
        <span class="badge text-bg-warning"><?= __('Relay') ?></span>
        <?php endif; ?>
    </div>

    <table class="table table-bordered mb-4 times-event-table" style="table-layout:fixed">
        <colgroup>
            <col style="width:70px">
            <col style="width:18%">
            <?php for ($t = 1; $t <= $timekeepersPerLane; $t++): ?><col><?php endfor; ?>
            <?php if ($hasAutoTiming): ?><col><?php endif; ?>
            <col>
            <col>
        </colgroup>
        <thead class="table-light">
            <tr>
                <th class="text-center"><?= __('Heat') ?></th>
                <th><?= __('Swimmer') ?></th>
                <?php for ($t = 1; $t <= $timekeepersPerLane; $t++): ?>
                <th class="text-center"><?= __('TK {0}', $t) ?></th>
                <?php endfor; ?>
                <?php if ($hasAutoTiming): ?>
                <th class="text-center"><?= __('Auto') ?></th>
                <?php endif; ?>
                <th class="text-center text-success fw-bold"><?= __('Official') ?></th>
                <th class="text-center text-danger no-print"><?= __('DQ Code') ?></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($evtData['heats'] as $heat):
            $laneRow = null;
            foreach ($heat['lanes'] as $row) {
                if ((int)$row['lane'] === (int)$laneNum) { $laneRow = $row; break; }
            }
            // A relay's time is the team's.
            $swimmerId   = $isRelay && isset($laneRow['team_id'])
                ? 'relay-' . (int)$laneRow['team_id']
                : ($laneRow['swimmer_id'] ?? null);
            $swimmerName = $isRelay
                ? ($laneRow['team_name'] ?? __('Team'))
                : trim(($laneRow['first_name'] ?? '') . ' ' . ($laneRow['last_name'] ?? ''));
            $isEmpty = $laneRow === null || ($laneRow['empty'] ?? false);
            $saved = $savedTimes[$seId . ':' . $swimmerId] ?? null;
            $savedText = $saved === null ? '' : ($saved['code'] ?? $fmtMsInput($saved['time']));
        ?>
            <tr class="swimmer-row<?= $isEmpty ? ' opacity-50' : '' ?>"
                <?= $swimmerId ? " data-swimmer-id=\"{$swimmerId}\" data-session-event-id=\"{$seId}\"" : '' ?>>
                <td class="text-center align-middle">
                    <div class="fw-bold fs-5"><?= $heat['heat_number'] ?></div>
                    <?php if ($heat['start_time']): ?>
                    <div class="text-muted small"><?= h(ClockTime::say($heat['start_time'])) ?></div>
                    <?php endif; ?>
                </td>
                <td class="swimmer-name">
                <?php if ($isEmpty): ?>
                    <span class="text-muted fst-italic small"><?= __('(empty)') ?></span>
                <?php elseif ($isRelay): ?>
                    <div class="fw-semibold"><?= h($swimmerName) ?></div>
                    <div class="text-muted small"><?= h($laneRow['club_code'] ?? '—') ?></div>
                    <?php foreach ($laneRow['team_members'] ?? [] as $m): ?>
                    <div class="small text-muted"><?= h($m['position'] . '. ' . ($m['name'] ?? '')) ?></div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="fw-semibold"><?= h($swimmerName) ?></div>
                    <?php if (!empty($laneRow['age_group'])): ?>
                    <div class="text-muted small"><?= h($laneRow['age_group']) ?></div>
                    <?php endif; ?>
                    <div class="small">
                        <?= h($laneRow['club_code'] ?? '—') ?>
                        <span class="text-muted ms-1">·</span>
                        <span class="text-muted ms-1 font-monospace">
                            <?= __('Seed:') ?> <?= $laneRow['seed_time'] ? $fmtMsInput($laneRow['seed_time']) : '—' ?>
                        </span>
                    </div>
                <?php endif; ?>
                </td>
                <?php for ($t = 1; $t <= $timekeepersPerLane; $t++): ?>
                <td>
                    <input type="text" class="t-manual form-control"
                           placeholder="—"
                           oninput="timesChanged(this)">
                </td>
                <?php endfor; ?>
                <?php if ($hasAutoTiming): ?>
                <td>
                    <input type="text" class="t-auto form-control"
                           placeholder="—"
                           oninput="timesChanged(this)">
                </td>
                <?php endif; ?>
                <td>
                    <input type="text" class="t-official form-control bg-light fw-bold <?= isset($saved['code']) ? 'text-danger' : 'text-success' ?>"
                           readonly placeholder="—"<?= $saved === null ? '' : ' data-saved="' . h($savedText) . '"' ?>
                           value="<?= h($savedText) ?>">
                </td>
                <td class="no-print">
                    <input type="text" class="t-dq form-control text-danger text-uppercase"
                           placeholder="DQ / NS / DNF" value="<?= h($saved['code'] ?? '') ?>"
                           oninput="timesChanged(this)">
                </td>
            </tr>

            <?php if ($hasSplits && !$isEmpty): ?>
            <?php foreach ($splitDistances as $splitDist): ?>
            <tr class="table-light" data-swimmer-id="<?= $swimmerId ?? '' ?>" data-session-event-id="<?= $seId ?>">
                <td></td>
                <td class="text-muted small"><?= __('Split @ {0}m', $splitDist) ?></td>
                <?php for ($t = 1; $t <= $timekeepersPerLane; $t++): ?>
                <td>
                    <input type="text" class="t-split form-control form-control-sm"
                           data-dist="<?= $splitDist ?>"
                           <?php $savedSplit = $t === 1 ? ($saved['splits'][$splitDist] ?? null) : null; ?>
                           <?= $savedSplit === null ? '' : 'data-saved="' . $fmtMsInput($savedSplit) . '" value="' . $fmtMsInput($savedSplit) . '"' ?>
                           placeholder="—"
                           oninput="timesChanged(this)">
                </td>
                <?php endfor; ?>
                <?php if ($hasAutoTiming): ?><td></td><?php endif; ?>
                <td></td>
                <td class="no-print"></td>
            </tr>
            <?php endforeach; ?>
            <?php endif; ?>

        <?php endforeach; // heats ?>
        </tbody>
    </table>
    <?php endforeach; // events ?>
    </div><!-- times-sheet -->

</div><!-- lane-panel -->
<?php endforeach; // lanes ?>

<script>
(function() {
    // Activate first lane button
    const firstBtn = document.querySelector('[data-session="<?= $sess->id ?>"].lane-tab-btn');
    if (firstBtn) firstBtn.classList.add('active');
})();

function showLane(sessionId, lane) {
    // Hide all panels for this session
    document.querySelectorAll('.lane-panel[id^="lane-panel-' + sessionId + '-"]').forEach(p => p.style.display = 'none');
    document.querySelectorAll('[data-session="' + sessionId + '"].lane-tab-btn').forEach(b => b.classList.remove('active'));
    // Show selected
    const panel = document.getElementById('lane-panel-' + sessionId + '-' + lane);
    if (panel) panel.style.display = '';
    const btn = document.querySelector('[data-session="' + sessionId + '"][data-lane="' + lane + '"]');
    if (btn) btn.classList.add('active');
}
</script>
