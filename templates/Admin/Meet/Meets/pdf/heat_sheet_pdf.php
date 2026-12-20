<?php

use App\Lib\ClockTime;

/**
 * Heat Sheet PDF — 2-column letter, DomPDF engine.
 *
 * Two-column layout is achieved by pre-computing approximate event heights
 * and splitting events into fixed-size page/column slots. Each page is a
 * short two-cell table that fits on one page — no internal pagination needed.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var array $sessions
 */

/** A seed time, stored in centiseconds like every time in the application. */
$hsMs = function (?int $cs): string {
    return \App\Lib\SwimTime::format($cs) ?? 'NT';
};

/**
 * Estimate event height in mm (conservative — err on the side of too tall).
 * Row height at 7pt with 0.8mm padding ≈ 4mm. Event title ≈ 5mm. Gap ≈ 2mm.
 */
$hsEvtHeight = function (array $evt): float {
    $rowMm = 4.0;
    $h = 5.0 + 2.0; // event title + gap
    foreach ($evt['heats'] as $heat) {
        $nLanes = count($evt['lane_nums']);
        $h += (3 + $nLanes) * $rowMm; // heat-hdr + col-hdr + lanes
    }
    return $h;
};

/**
 * Split all events for a session into pages, each page having two columns.
 * Returns array of pages, each page is [col1_events[], col2_events[]].
 */
$hsPageSplit = function (array $events, float $colHeightMm) use ($hsEvtHeight): array {
    $pages  = [];
    $page   = [[], []];
    $filled = [0.0, 0.0];
    $col    = 0;

    foreach ($events as $evt) {
        $h = $hsEvtHeight($evt);
        // If event doesn't fit in current column, try next column or new page
        if ($filled[$col] + $h > $colHeightMm) {
            if ($col === 0) {
                $col = 1;
            } else {
                $pages[] = $page;
                $page    = [[], []];
                $filled  = [0.0, 0.0];
                $col     = 0;
            }
        }
        $page[$col][]  = $evt;
        $filled[$col] += $h;
    }
    if (!empty($page[0]) || !empty($page[1])) {
        $pages[] = $page;
    }
    return $pages;
};

/**
 * Render a single event as HTML.
 */
$hsEvtHtml = function (array $evtData) use ($hsMs): string {
    $isRelay  = $evtData['is_relay'];
    $evtLanes = $evtData['lane_nums'];
    $heats    = $evtData['heats'];
    $relay    = $isRelay ? ' (' . __('Relay') . ')' : '';

    $html  = '<div style="margin-bottom:2mm">';
    $html .= '<div style="font-weight:bold;font-size:8pt;background:#d0d0d0;padding:0.8mm 1.5mm">'
           . __('Event') . ' ' . h($evtData['event_number']) . ' — ' . h($evtData['label']) . h($relay)
           . '</div>';

    foreach ($heats as $heat) {
        $time    = $heat['start_time'] ? h(ClockTime::say($heat['start_time'])) : '&nbsp;';

        $html .= '<table style="width:100%;border-collapse:collapse;font-size:7pt;margin-top:0.4mm">';

        // Heat header row
        $html .= '<tr style="background:#efefef">'
               . '<td style="width:11mm;padding:0.5mm 1.5mm;border:0.2mm solid #ccc;font-weight:bold;text-align:center">&nbsp;</td>'
               . '<td style="padding:0.5mm 1.5mm;border:0.2mm solid #ccc;font-weight:bold">' . __('Heat') . ' ' . h($heat['heat_number']) . '</td>'
               . '<td style="width:13mm;padding:0.5mm 1.5mm;border:0.2mm solid #ccc">&nbsp;</td>'
               . '<td style="width:17mm;padding:0.5mm 1.5mm;border:0.2mm solid #ccc;text-align:right">' . $time . '</td>'
               . '</tr>';

        // Column header row
        $swimmer = $isRelay ? __('Team') : __('Swimmer');
        $html .= '<tr style="background:#e8e8e8">'
               . '<th style="width:11mm;padding:0.4mm 1.5mm;border:0.2mm solid #bbb;text-align:center">' . __('Lane') . '</th>'
               . '<th style="padding:0.4mm 1.5mm;border:0.2mm solid #bbb;text-align:left">' . h($swimmer) . '</th>'
               . '<th style="width:13mm;padding:0.4mm 1.5mm;border:0.2mm solid #bbb;text-align:left">' . __('Club') . '</th>'
               . '<th style="width:17mm;padding:0.4mm 1.5mm;border:0.2mm solid #bbb;text-align:right">' . __('Seed') . '</th>'
               . '</tr>';

        // Lane rows
        foreach ($evtLanes as $ln) {
            $laneRow = null;
            foreach ($heat['lanes'] as $row) {
                if ($row['lane'] === $ln) { $laneRow = $row; break; }
            }
            $empty = !$laneRow || ($laneRow['empty'] ?? false);

            if ($empty) {
                $html .= '<tr>'
                       . '<td style="width:11mm;padding:0.4mm 1.5mm;border:0.2mm solid #d0d0d0;text-align:center;font-weight:bold">' . h($ln) . '</td>'
                       . '<td colspan="3" style="padding:0.4mm 1.5mm;border:0.2mm solid #d0d0d0;color:#bbb">—</td>'
                       . '</tr>';
            } elseif ($isRelay) {
                $html .= '<tr>'
                       . '<td style="width:11mm;padding:0.4mm 1.5mm;border:0.2mm solid #d0d0d0;text-align:center;font-weight:bold">' . h($ln) . '</td>'
                       . '<td style="padding:0.4mm 1.5mm;border:0.2mm solid #d0d0d0">' . h($laneRow['team_name'] ?? '—') . '</td>'
                       . '<td style="width:13mm;padding:0.4mm 1.5mm;border:0.2mm solid #d0d0d0;color:#555">' . h($laneRow['club_code'] ?? '—') . '</td>'
                       . '<td style="width:17mm;padding:0.4mm 1.5mm;border:0.2mm solid #d0d0d0;text-align:right;font-family:monospace">' . $hsMs($laneRow['seed_time'] ?? null) . '</td>'
                       . '</tr>';
            } else {
                $name = h(trim(($laneRow['first_name'] ?? '') . ' ' . ($laneRow['last_name'] ?? '')));
                $age  = !empty($laneRow['age_group'])
                      ? ' <span style="color:#777;font-size:6pt">(' . h($laneRow['age_group']) . ')</span>'
                      : '';
                $html .= '<tr>'
                       . '<td style="width:11mm;padding:0.4mm 1.5mm;border:0.2mm solid #d0d0d0;text-align:center;font-weight:bold">' . h($ln) . '</td>'
                       . '<td style="padding:0.4mm 1.5mm;border:0.2mm solid #d0d0d0">' . $name . $age . '</td>'
                       . '<td style="width:13mm;padding:0.4mm 1.5mm;border:0.2mm solid #d0d0d0;color:#555">' . h($laneRow['club_code'] ?? '—') . '</td>'
                       . '<td style="width:17mm;padding:0.4mm 1.5mm;border:0.2mm solid #d0d0d0;text-align:right;font-family:monospace">' . $hsMs($laneRow['seed_time'] ?? null) . '</td>'
                       . '</tr>';
            }
        }
        $html .= '</table>';
    }

    $html .= '</div>';
    return $html;
};

// Letter portrait: 279mm tall, minus 24mm margins = 255mm usable.
// Subtract ~18mm for session header block on first page of session.
// We use 230mm as a conservative column height to leave room for page top/bottom.
$COL_HEIGHT_MM = 230.0;
?>
<style>
@page { size: letter portrait; margin: 12mm 8mm; }
body  { font-family: Arial, Helvetica, sans-serif; font-size: 7.5pt; color: #000; margin: 0; padding: 0; }
</style>

<!-- Meet header -->
<div style="text-align:center;font-size:13pt;font-weight:bold;margin-bottom:1mm">
    <?= h($meet->name ?? '') ?>
</div>
<div style="text-align:center;font-size:7.5pt;color:#555;margin-bottom:3mm;padding-bottom:2mm;border-bottom:0.5mm solid #000">
    <?= __('Heat Sheet') ?>
    <?php
    $startDate = $meet->start_datetime ?? null;
    if ($startDate instanceof \Cake\I18n\DateTime) {
        echo ' &nbsp;·&nbsp; ' . $startDate->i18nFormat([\IntlDateFormatter::LONG, \IntlDateFormatter::NONE]);
    } elseif (is_string($startDate) && $startDate !== '') {
        try { echo ' &nbsp;·&nbsp; ' . (new \Cake\I18n\DateTime($startDate))->i18nFormat([\IntlDateFormatter::LONG, \IntlDateFormatter::NONE]); } catch (\Exception $e) {}
    }
    ?>
    &nbsp;·&nbsp; <?= __('Generated:') ?> <?= h((new \Cake\I18n\DateTime())->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT])) ?>
</div>

<?php foreach ($sessions as $sIdx => $sd):
    $events = $sd['events'];
    $pages  = $hsPageSplit($events, $COL_HEIGHT_MM);
?>

<?php if ($sIdx > 0): ?><div style="page-break-before:always"></div><?php endif; ?>

<!-- Session header (stays with first page of this session) -->
<div style="font-size:10pt;font-weight:bold;margin:0 0 1mm 0;padding:1mm 0;border-bottom:0.5mm solid #333">
    <?= h($sd['session_name']) ?>
</div>
<div style="font-size:7pt;color:#555;margin-bottom:3mm">
    <?php if ($sd['session_date']): ?>
    <?= h((new \Cake\I18n\Date($sd['session_date']))->i18nFormat(\IntlDateFormatter::FULL)) ?>
    <?php endif; ?>
    <?php if ($sd['session_start']): ?>&nbsp;·&nbsp; <?= __('Start:') ?> <?= h(ClockTime::say($sd['session_start'])) ?><?php endif; ?>
    &nbsp;·&nbsp; <?= __('Lanes:') ?> <?= h(implode(', ', $sd['lane_nums'])) ?>
    &nbsp;·&nbsp; <?php $heatCount = ($sd['meta']['individual_heat_count'] ?? 0) + ($sd['meta']['relay_heat_count'] ?? 0); ?>
    <?= __n('{0} heat', '{0} heats', $heatCount, $heatCount) ?>
</div>

<?php foreach ($pages as $pageIdx => [$col1, $col2]):
    $isFirstPageOfSession = $pageIdx === 0;
?>
<?php if ($pageIdx > 0): ?><div style="page-break-before:always"></div><?php endif; ?>

<table style="width:100%;border-collapse:collapse;table-layout:fixed">
    <tr>
        <td style="width:49%;vertical-align:top;padding:0">
            <?php foreach ($col1 as $evt) echo $hsEvtHtml($evt); ?>
        </td>
        <td style="width:2%;padding:0">&nbsp;</td>
        <td style="width:49%;vertical-align:top;padding:0">
            <?php foreach ($col2 as $evt) echo $hsEvtHtml($evt); ?>
        </td>
    </tr>
</table>
<?php endforeach; ?>

<?php endforeach; ?>
