<?php
/**
 * A swimmer's practice times, newest first, each beside their personal best and the records.
 *
 * Shared by the member's own profile, an administrator's view of it, and the coaching page for a
 * swimmer. Practice times are not official — none of them is ever a personal best or a record —
 * so this is where they are seen against those, and nowhere else counts them.
 *
 * @var \App\View\AppView $this
 * @var list<array<string, mixed>> $practiceTimes See PracticeTimeComparison::forSwimmer().
 */
use App\Lib\SwimTime;
use App\Service\PracticeTimeRecorder;

$strokes = [
    'FR' => __('Freestyle'),
    'BK' => __('Backstroke'),
    'BR' => __('Breaststroke'),
    'FL' => __('Butterfly'),
    'IM' => __('Individual Medley'),
];
$courses = [25 => __('short course'), 50 => __('long course')];
$variations = PracticeTimeRecorder::variationLabels();

/** The time it is set beside, and how far off it this one was: faster in green. */
$versus = function (?array $other): string {
    if ($other === null) {
        return '<span class="text-muted">—</span>';
    }
    $diff = (int)$other['difference'];

    return '<span class="font-monospace">' . h(SwimTime::format((int)$other['time'])) . '</span> '
        . '<span class="small ' . ($diff <= 0 ? 'text-success' : 'text-body-secondary') . '">'
        . h(SwimTime::formatDifference($diff)) . '</span>';
};
?>
<?php if (empty($practiceTimes)): ?>
    <p class="text-muted small mb-0 p-2"><?= __('No practice times yet.') ?></p>
<?php else: ?>
<div class="table-responsive">
<table class="table table-sm table-hover mb-0 align-middle">
    <thead class="table-light">
        <tr>
            <th><?= __('Date') ?></th>
            <th><?= __('Event') ?></th>
            <th class="text-end"><?= __('Time') ?></th>
            <th><?= __('Personal best') ?></th>
            <th><?= __('Club record') ?></th>
            <th><?= __('Records') ?></th>
        </tr>
    </thead>
    <tbody>
    <?php foreach ($practiceTimes as $t): ?>
        <?php
        // Cake's Date is not a DateTimeInterface, and cast to text it follows the locale (26/02/2026
        // in French), which no parser reads back. Only a raw value from the database is text.
        $date = $t['date'] instanceof \Cake\Chronos\ChronosDate || $t['date'] instanceof \DateTimeInterface
            ? new \Cake\I18n\Date($t['date']->format('Y-m-d'))
            : new \Cake\I18n\Date((string)$t['date']);
        $event = __('{0} m {1}', $t['distance'], $strokes[$t['stroke']] ?? $t['stroke']);
        ?>
        <tr>
            <td class="text-nowrap">
                <?= $this->Html->link(
                    h($date->i18nFormat(\IntlDateFormatter::MEDIUM)),
                    ['controller' => 'SeasonPractices', 'action' => 'view', $t['practice_id'], 'prefix' => false, 'plugin' => false],
                    ['escapeTitle' => false],
                ) ?>
            </td>
            <td>
                <?= h($event) ?>
                <?php if ($t['variation'] !== null): ?>
                <span class="badge text-bg-secondary fw-normal"><?= h($variations[$t['variation']] ?? $t['variation']) ?></span>
                <?php endif; ?>
                <?php if ($t['course'] !== null): ?>
                <span class="text-muted small"><?= h($courses[$t['course']] ?? '') ?></span>
                <?php endif; ?>
                <?php if (!empty($t['note'])): ?>
                <div class="small fst-italic text-body-secondary"><?= h($t['note']) ?></div>
                <?php endif; ?>
            </td>
            <td class="text-end font-monospace fw-semibold"><?= h(SwimTime::format((int)$t['time'])) ?></td>
            <?php if (!$t['comparable']): ?>
            <td colspan="3" class="small fst-italic text-body-secondary">
                <?= $t['variation'] !== null
                    ? __('Not compared: not the full stroke')
                    : __('No course recorded, so not compared') ?>
            </td>
            <?php else: ?>
            <td><?= $versus($t['personal_best']) ?></td>
            <td><?= $versus($t['club_record']) ?></td>
            <td>
                <?php if (empty($t['records'])): ?>
                <span class="text-muted">—</span>
                <?php else: ?>
                <?php foreach ($t['records'] as $record): ?>
                <div class="text-nowrap"><span class="small text-muted"><?= h($record['region']) ?></span> <?= $versus($record) ?></div>
                <?php endforeach; ?>
                <?php endif; ?>
            </td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php endif; ?>
