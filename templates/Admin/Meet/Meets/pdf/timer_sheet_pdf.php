<?php

use App\Lib\ClockTime;

/**
 * Timer Sheet PDF — letter portrait, one lane per page.
 *
 * Table columns per entry: Heat | Swimmer | Split | Timer 1…N | Chief
 * Event banner + column headers are in <thead> so DomPDF repeats them on page breaks.
 * Heat and Swimmer cells are shown on the first split row only; continuation rows carry
 * border-top/bottom:none to visually merge them.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var array $laneData
 */

/** A seed time, stored in centiseconds like every time in the application. */
$tsMs = function (?int $cs): string {
    return \App\Lib\SwimTime::format($cs) ?? 'NT';
};

$tsDistance = function (string $label): int {
    return preg_match('/(\d+)\s*m/i', $label, $m) ? (int)$m[1] : 0;
};

$tsSplitPoints = function (int $distance, int $interval): array {
    if ($distance <= 0 || $interval <= 0) return [];
    $pts = [];
    for ($d = $interval; $d < $distance; $d += $interval) {
        $pts[] = $d;
    }
    return $pts;
};
?>
<style>
@page { size: letter portrait; margin: 10mm 10mm; }
body  { font-family: Arial, Helvetica, sans-serif; font-size: 9pt; color: #000; margin: 0; padding: 0; }
table { border-collapse: collapse; }

.lane-hdr  { font-size: 28pt; font-weight: bold; }
.meet-name { font-size: 10pt; color: #444; margin-top: 1mm; }

.time-table td.event-banner-cell {
    font-size: 8.5pt; font-weight: bold;
    padding: 1.2mm 2mm;
    border: 0.4mm solid #000;
    border-bottom: 0.2mm solid #888;
    background: #f5f5f5;
}

.time-table { width: 100%; margin-bottom: 0; }
.time-table th {
    font-size: 7.5pt;
    padding: 1.2mm 2mm;
    border: 0.4mm solid #000;
    text-align: center;
}
.time-table td {
    border: 0.4mm solid #000;
    padding: 0;
    vertical-align: top;
}
.time-table td.heat-cell {
    width: 14mm;
    text-align: center;
    font-weight: bold;
    font-size: 8.5pt;
    vertical-align: middle;
    padding: 1mm;
}
.time-table td.swimmer-cell {
    width: 44mm;
    font-size: 8pt;
    vertical-align: middle;
    padding: 1mm 2mm;
    line-height: 1.3;
}
.time-table td.split-cell {
    width: 14mm;
    text-align: center;
    font-weight: bold;
    font-size: 7.5pt;
    vertical-align: middle;
    padding: 1mm;
}
.time-table td.entry-cell {
    min-width: 18mm;
    height: 8mm;
    padding: 1mm;
}
.time-table tr.finish-row td.split-cell {
    font-style: italic;
}
hr.lane-divider { border: none; border-top: 0.3mm solid #aaa; margin: 2mm 0; }
/* Empty-heat row */
.time-table td.empty-heat-cell {
    font-size: 8pt; color: #888; font-style: italic;
    padding: 1.5mm 2mm; vertical-align: middle;
}
</style>

<?php
$laneKeys = array_keys($laneData);
foreach ($laneKeys as $lIdx => $lane):
    $entries = $laneData[$lane];
    $firstEntry = $entries[0] ?? [];
    $sd = $firstEntry['session'] ?? [];
    $sessionName  = $sd['session_name'] ?? '';
    $sessionDate  = $sd['session_date'] ?? '';
    $sessionStart = ClockTime::say($sd['session_start'] ?? '');
?>
<?php if ($lIdx > 0): ?><div style="page-break-before:always"></div><?php endif; ?>

<!-- Lane page header -->
<table style="width:100%;margin-bottom:4mm;padding-bottom:2mm;border-bottom:1mm solid #000">
    <tr>
        <td>
            <div class="lane-hdr"><?= h(mb_strtoupper(__('Lane'))) ?> <?= h($lane) ?></div>
            <div class="meet-name"><?= h($meet->name ?? '') ?></div>
        </td>
        <td style="text-align:right;vertical-align:bottom">
            <?php if ($sessionName): ?>
            <div style="font-size:9pt;font-weight:bold"><?= h($sessionName) ?></div>
            <?php endif; ?>
            <?php if ($sessionDate): ?>
            <div style="font-size:8pt;color:#555">
                <?= h((new \Cake\I18n\Date($sessionDate))->i18nFormat(\IntlDateFormatter::FULL)) ?>
                <?php if ($sessionStart): ?>&nbsp;·&nbsp; <?= h($sessionStart) ?><?php endif; ?>
            </div>
            <?php endif; ?>
        </td>
    </tr>
</table>

<?php
// Group entries by event, preserving order
$evtGroups = [];
foreach ($entries as $entry) {
    $key = $entry['event']['id'] ?? $entry['event']['event_number'];
    $evtGroups[$key][] = $entry;
}
?>

<?php foreach ($evtGroups as $evtEntries):
    $first        = $evtEntries[0];
    $evt          = $first['event'];
    $label        = $evt['label'] ?? '';
    $evtNum       = $evt['event_number'] ?? '';
    $isRelay      = $evt['is_relay'] ?? false;
    $timekeepers  = (int)($first['timekeepers'] ?? 2);
    $splitIntvl   = (int)($first['split_interval'] ?? 0);
    $distance     = $tsDistance($label);
    $splitPts     = ($splitIntvl > 0 && $distance > 0) ? $tsSplitPoints($distance, $splitIntvl) : [];
    $bellAt       = ($distance >= 400 && !empty($splitPts)) ? end($splitPts) : null;
    $totalCols    = 3 + $timekeepers + 1;
    $allRows      = array_merge(
        array_map(fn($sp) => ['label' => $sp . 'm', 'finish' => false], $splitPts),
        [['label' => $distance > 0 ? $distance . 'm' : __('Finish'), 'finish' => true]]
    );
    $rowCount     = count($allRows);
    $heatCount    = count($evtEntries);
?>
<table class="time-table" style="margin-top:4mm">
    <thead>
        <tr>
            <td colspan="<?= $totalCols ?>" class="event-banner-cell">
                <?= __('Evt') ?> <?= h($evtNum) ?> — <?= h($label) ?><?= $isRelay ? ' (' . __('Relay') . ')' : '' ?>
            </td>
        </tr>
        <tr>
            <th style="width:14mm"><?= __('Heat') ?></th>
            <th style="width:44mm;text-align:left"><?= $isRelay ? __('Team') : __('Swimmer') ?></th>
            <th style="width:14mm"><?= __('Split') ?></th>
            <?php for ($t = 1; $t <= $timekeepers; $t++): ?><th>&nbsp;</th><?php endfor; ?>
            <th><?= __('Chief') ?></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($evtEntries as $hIdx => $entry):
        $heat      = $entry['heat'];
        $laneRow   = $entry['lane_entry'];
        $empty     = $entry['empty'] ?? false;
        $isLastHeat = ($hIdx === $heatCount - 1);
        $heatNum   = $heat['heat_number'] ?? '';
        $startTime = ClockTime::say($heat['start_time'] ?? null);
        $heatLabel = __('Heat') . ' ' . h($heatNum);
        if ($startTime) {
            $heatLabel .= '<br><span style="font-size:7pt;font-weight:normal">' . h($startTime) . '</span>';
        }

        if ($empty):
    ?>
        <tr class="empty-heat-row<?= !$isLastHeat ? '' : '' ?>">
            <td class="heat-cell"><?= $heatLabel ?></td>
            <td colspan="<?= $totalCols - 1 ?>" class="empty-heat-cell">
                <em><?= __('(no swimmer)') ?></em>
            </td>
        </tr>
    <?php
        else:
            if ($isRelay) {
                $swimmerName = $laneRow['team_name'] ?? '—';
                $clubCode    = $laneRow['club_code'] ?? '—';
                $ageGroup    = null;
                $seedTime    = $tsMs($laneRow['seed_time'] ?? null);
            } else {
                $swimmerName = trim(($laneRow['first_name'] ?? '') . ' ' . ($laneRow['last_name'] ?? ''));
                if ($swimmerName === '') $swimmerName = '—';
                $clubCode    = $laneRow['club_code'] ?? '—';
                $ageGroup    = $laneRow['age_group'] ?? null;
                $seedTime    = $tsMs($laneRow['seed_time'] ?? null);
            }
            $subParts    = array_filter([
                !$isRelay && $ageGroup ? h($ageGroup) : null,
                h($clubCode),
                __('Seed:') . ' ' . h($seedTime),
            ]);
            $swimmerHtml  = '<strong>' . h($swimmerName) . '</strong>';
            $swimmerHtml .= '<br><span style="font-size:7pt;color:#444">' . implode(' &nbsp;·&nbsp; ', $subParts) . '</span>';

            foreach ($allRows as $rIdx => $row):
                $isBell  = $bellAt !== null && !$row['finish'] && $row['label'] === $bellAt . 'm';
                $trClass = $row['finish'] ? 'finish-row' : '';
    ?>
        <tr<?= $trClass ? ' class="' . $trClass . '"' : '' ?>>
            <td class="heat-cell"><?= $heatLabel ?></td>
            <td class="swimmer-cell"><?= $swimmerHtml ?></td>
            <td class="split-cell">
                <?= h($row['label']) ?>
                <?php if ($isBell): ?>
                <div style="font-size:6.5pt;font-weight:bold;color:#000;margin-top:0.5mm"><?= __('RING BELL') ?></div>
                <?php endif; ?>
            </td>
            <?php for ($t = 0; $t < $timekeepers; $t++): ?>
            <td class="entry-cell"></td>
            <?php endfor; ?>
            <td class="entry-cell"></td>
        </tr>
    <?php
            endforeach;
        endif;
    endforeach;
    ?>
    </tbody>
</table>

<?php endforeach; ?>

<?php endforeach; ?>
