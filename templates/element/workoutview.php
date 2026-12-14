<?php
/**
 * Workout view element — Bootstrap 5.
 *
 * @var \App\View\AppView $this
 * @var array $workoutData  decoded workout_json (keyed: warmup / mainset / cooldown)
 */

use App\Service\Workouts\WorkoutFormat;

$strokes    = [__('Free'),__('Back'),__('Breast'),__('Fly'),__('IM'),__('IM Order'),__('Reverse IM'),__('Reverse IM Order'),__('Choice'),__('Stroke'),__('Sculling')];
$strokeMods = ['',__('Kick'),__('Drill'),__('Pull'),__('Easy')];
$paces      = ['',__('Easy'),__('Moderate'),__('Fast'),__('Sprint'),__('Easy → Fast'),__('Fast → Easy')];
$sections   = ['warmup' => __('Warm Up'), 'mainset' => __('Main Set'), 'cooldown' => __('Cool Down')];

if (empty($workoutData)) {
    echo '<p class="text-muted">' . __('No workout details recorded.') . '</p>';
    return;
}

foreach ($sections as $sectionKey => $sectionLabel):
    $seriesList = $workoutData[$sectionKey] ?? [];
    if (empty($seriesList)) continue;

    $sectionDist = 0;
    foreach ($seriesList as $s) {
        foreach ($s['items'] ?? [] as $it) {
            $sectionDist += (int)($it['distance'] ?? 0) * WorkoutFormat::times((array)$s, (array)$it);
        }
    }
?>
<div class="card mb-3">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= $sectionLabel ?></span>
        <span class="badge text-bg-secondary ms-auto"><?= $sectionDist ?> m</span>
    </div>
    <div class="card-body p-0">
        <?php foreach ($seriesList as $series):
            $rep   = (int)($series['repetitions'] ?? 1);
            $items = $series['items'] ?? [];
            $hasBracket = count($items) > 1 && $rep > 1;
        ?>
        <div class="d-flex gap-2 px-3 py-2 border-bottom align-items-stretch">

            <!-- Rep label -->
            <div class="fw-semibold text-muted text-end pt-1" style="min-width:2.5rem">
                <?= $rep > 1 ? h($rep) . '×' : '' ?>
            </div>

            <!-- Visual bracket for multi-item series -->
            <?php if ($hasBracket): ?>
            <div style="border-left:2px solid #aaa;border-top:2px solid #aaa;border-bottom:2px solid #aaa;width:6px;flex-shrink:0;margin:2px 0"></div>
            <?php else: ?>
            <div style="width:8px;flex-shrink:0"></div>
            <?php endif; ?>

            <!-- Items -->
            <div class="flex-grow-1">
                <?php foreach ($items as $item):
                    $dist     = (int)($item['distance'] ?? 0);
                    $itemRep  = max(1, (int)($item['repetitions'] ?? 1));
                    $stroke   = $strokes[(int)($item['stroke'] ?? 0)] ?? __('Free');
                    $mod      = (int)($item['strokeMod'] ?? 0) ? ($strokeMods[(int)$item['strokeMod']] ?? '') : '';
                    $pace     = (int)($item['pace'] ?? 0)      ? ($paces[(int)$item['pace']] ?? '')      : '';

                    $timeStr = '';
                    $tmm = (int)($item['timeMin'] ?? 0);
                    $tss = (int)($item['timeSec'] ?? 0);
                    if ($tmm || $tss) {
                        $timeStr = $tmm ? sprintf('%d:%02d', $tmm, $tss) : sprintf('%ds', $tss);
                    }

                    $restStr = '';
                    $rmm = (int)($item['restMin'] ?? 0);
                    $rss = (int)($item['restSec'] ?? 0);
                    if ($rmm || $rss) {
                        $restStr = $rmm ? sprintf('%d:%02d', $rmm, $rss) : sprintf('%ds', $rss);
                    }

                    $instr = $item['instructions'] ?? '';
                ?>
                <div class="mb-1">
                    <strong><?= $itemRep > 1 ? h($itemRep) . '×' : '' ?><?= $dist ?> m</strong>
                    <?= h($stroke) ?>
                    <?= $mod  ? '<span class="text-muted">' . h($mod)  . '</span>' : '' ?>
                    <?= $pace ? '<span class="badge text-bg-light border text-dark fw-normal">' . h($pace) . '</span>' : '' ?>
                    <?= $timeStr ? '<span class="text-muted ms-1"><small>' . __('on') . '</small> ' . h($timeStr) . '</span>' : '' ?>
                    <?= $restStr ? '<span class="text-muted ms-1"><small>· ' . __('rest') . '</small> ' . h($restStr) . '</span>' : '' ?>
                    <?= $instr  ? '<span class="text-muted ms-1 small">(' . h($instr) . ')</span>' : '' ?>
                </div>
                <?php endforeach; ?>

                <?php
                $srmm = (int)($series['restMin'] ?? 0);
                $srss = (int)($series['restSec'] ?? 0);
                if ($srmm || $srss):
                    $srStr = $srmm ? sprintf('%d:%02d', $srmm, $srss) : sprintf('%ds', $srss);
                ?>
                <div class="text-muted small"><?= __('Series rest:') ?> <?= h($srStr) ?></div>
                <?php endif; ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>
