<?php
/**
 * Rendered without layout — used as an AJAX HTML fragment for profile sections.
 *
 * @var string $section   'club-roles' | 'store-orders' | 'events' | 'awards' | 'swimmer-profile' | 'meet-history' | 'practice-times'
 * @var array  $practiceTimes  (practice-times only) see PracticeTimeComparison::forSwimmer()
 * @var array  $swimmerStats  (swimmer-profile only)
 * @var array  $orderedEvents  stroke => [distances]  (swimmer-profile only)
 * @var array  $strokeOrder    stroke code => label   (swimmer-profile only)
 * @var array  $bests          stroke => distance => course_id => centisecs  (swimmer-profile only)
 */

use App\Lib\LocalDate;
use App\Lib\SwimTime;

?>
<?php if ($section === 'club-roles'): ?>

    <?php if (empty($executives) && empty($coaches) && empty($committeeMembers)): ?>
        <div class="card-body text-muted small"><?= __('No club roles on file.') ?></div>
    <?php else: ?>

        <div class="card-body">
        <?php if (!empty($executives)): ?>
        <p class="fw-semibold mb-1 small text-uppercase text-muted"><?= __('Executive') ?></p>
        <table class="table table-sm mb-3">
            <thead class="table-light"><tr><th><?= __('Season') ?></th><th><?= __('Role') ?></th></tr></thead>
            <tbody>
                <?php foreach ($executives as $e): ?>
                <tr>
                    <td><?= hd($e->season->name ?? '—') ?></td>
                    <td><?= hd($e->club_executive_role->name ?? '—') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <?php if (!empty($coaches)): ?>
        <p class="fw-semibold mb-1 small text-uppercase text-muted"><?= __('Coaching') ?></p>
        <table class="table table-sm mb-3">
            <thead class="table-light"><tr><th><?= __('Season') ?></th><th><?= __('Fee') ?></th></tr></thead>
            <tbody>
                <?php foreach ($coaches as $c): ?>
                <tr>
                    <td><?= hd($c->season->name ?? '—') ?></td>
                    <td><?= $c->fee ? $this->Number->currency($c->fee) : '—' ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <?php if (!empty($committeeMembers)): ?>
        <p class="fw-semibold mb-1 small text-uppercase text-muted"><?= __('Committees') ?></p>
        <table class="table table-sm mb-0">
            <thead class="table-light"><tr><th><?= __('Season') ?></th><th><?= __('Committee') ?></th><th><?= __('Chair') ?></th></tr></thead>
            <tbody>
                <?php foreach ($committeeMembers as $cm): ?>
                <tr>
                    <td><?= hd($cm->season->name ?? '—') ?></td>
                    <td><?= hd($cm->club_committee->name ?? '—') ?></td>
                    <td><?= ($cm->is_chair ?? false) ? '<i class="bi bi-star-fill text-warning"></i>' : '' ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
        </div>

    <?php endif; ?>

<?php elseif ($section === 'store-orders'): ?>

    <?php if (empty($orderItems)): ?>
        <div class="card-body text-muted small"><?= __('No purchases on file.') ?></div>
    <?php else: ?>
        <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Product') ?></th>
                    <th><?= __('Qty') ?></th>
                    <th><?= __('Unit Price') ?></th>
                    <th><?= __('Date') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($orderItems as $item): ?>
                <tr>
                    <td><?= hd($item->store_product_variant->store_product->name ?? '—') ?></td>
                    <td><?= h($item->quantity ?? 1) ?></td>
                    <td><?= $item->unit_price ? $this->Number->currency($item->unit_price) : '—' ?></td>
                    <td><?= h(LocalDate::day($item->created) ?: '—') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

<?php elseif ($section === 'events'): ?>

    <?php if (empty($eventParticipants)): ?>
        <div class="card-body text-muted small"><?= __('No event participation on file.') ?></div>
    <?php else: ?>
        <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Event') ?></th>
                    <th><?= __('Needed ride') ?></th>
                    <th><?= __('Provided ride') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($eventParticipants as $ep): ?>
                <tr>
                    <td><?= hd($ep->club_event->name ?? '—') ?></td>
                    <td><?= ($ep->is_needing_transportation ?? false) ? '<i class="bi bi-check-circle-fill text-success"></i>' : '' ?></td>
                    <td><?= ($ep->is_providing_transportation ?? false) ? '<i class="bi bi-check-circle-fill text-success"></i>' : '' ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

<?php elseif ($section === 'awards'): ?>

    <?php if (empty($awardRecipients)): ?>
        <div class="card-body text-muted small"><?= __('No awards on file.') ?></div>
    <?php else: ?>
        <div class="table-responsive">
        <table class="table table-sm table-hover mb-0">
            <thead class="table-light">
                <tr><th><?= __('Season') ?></th><th><?= __('Award') ?></th></tr>
            </thead>
            <tbody>
                <?php foreach ($awardRecipients as $ar): ?>
                <tr>
                    <td><?= hd($ar->season->name ?? '—') ?></td>
                    <td><?= hd($ar->club_award->name ?? '—') ?></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        </div>
    <?php endif; ?>

<?php elseif ($section === 'practice-times'): ?>
<?= $this->element('practice_times/list', ['practiceTimes' => $practiceTimes]) ?>

<?php elseif ($section === 'swimmer-profile'): ?>
<?= $this->element('swimmer_profile', compact(
    'swimmerStats', 'orderedEvents', 'strokeOrder', 'bests', 'practiceStats'
)) ?>

<?php elseif ($section === 'meet-history'): ?>

<?php
// Supplied by the controller from swim_strokes, keyed by stroke code. Falls back
// to the code itself, which is at least unambiguous.
$strokeLabels = $strokeLabels ?? [];
// Supplied by the controller from swim_courses.distance ("25m" / "50m"), so the
// badge reads the same in both languages. Defaulted here because this template
// serves several sections and only the meet history sets it.
$courseLabels = $courseLabels ?? [];
?>
<?php
    $totalMeets  = count($meetHistory);
    $totalEvents = array_sum(array_map(fn($m) => count($m['entries']), $meetHistory));
?>
<script>
(function () {
    var el = document.getElementById('meet-history-counts');
    if (el) {
        el.innerHTML =
            '<span class="badge text-bg-secondary">' + <?= json_encode(h(__n('{0} meet', '{0} meets', $totalMeets, $totalMeets))) ?> + '</span>' +
            '<span class="badge text-bg-secondary">' + <?= json_encode(h(__n('{0} event', '{0} events', $totalEvents, $totalEvents))) ?> + '</span>';
    }
})();
</script>
<?php if (empty($meetHistory)): ?>
    <p class="text-muted small mb-0 p-2"><?= __('No meet history on file yet.') ?></p>
<?php else: ?>
<div class="accordion accordion-flush" id="meet-history-accordion">
<?php $i = 0; foreach ($meetHistory as $meet): $i++; ?>
<?php
    $colId  = 'mh-col-' . $meet['meet_id'];
    $course = $courseLabels[$meet['course']] ?? '';
    $evtCount = count($meet['entries']);
?>
<div class="accordion-item">
    <h2 class="accordion-header">
        <button class="accordion-button collapsed py-2 px-3" type="button"
                data-bs-toggle="collapse" data-bs-target="#<?= $colId ?>"
                aria-expanded="false" aria-controls="<?= $colId ?>">
            <div class="d-flex align-items-center w-100 me-3 overflow-hidden">
                <?php if ($course): ?>
                    <span class="badge text-bg-secondary me-2 flex-shrink-0" style="font-size:.7rem"><?= $course ?></span>
                <?php endif; ?>
                <span class="fw-semibold me-2 text-truncate"><?= h($meet['name']) ?></span>
                <?php if ($meet['date']): ?>
                    <span class="text-muted small flex-shrink-0"><?= h($meet['date']) ?></span>
                <?php endif; ?>
                <?php if (empty($meet['counts_for_club_records'])): ?>
                    <?php // Swum for another club: the time is yours, the club record is not. ?>
                    <span class="badge text-bg-light border text-muted ms-2 flex-shrink-0 fw-normal"
                          style="font-size:.7rem"
                          title="<?= h(__('Counts towards your personal bests, but not towards club records.')) ?>">
                        <i class="bi bi-info-circle"></i>
                        <?= $meet['club_code']
                            ? h(__('Swum for {0}', $meet['club_code']))
                            : h(__('Not a club record')) ?>
                    </span>
                <?php endif; ?>
                <span class="ms-auto d-flex align-items-center gap-2 flex-shrink-0 ps-3">
                    <span class="text-muted small"><?= __n('{0} event', '{0} events', $evtCount, $evtCount) ?></span>
                    <a href="/meets/results/<?= $meet['meet_id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-2"
                       onclick="event.stopPropagation()" target="_blank" rel="noopener"
                       title="<?= h(__('View meet results')) ?>">
                        <i class="bi bi-box-arrow-up-right" style="font-size:.75rem"></i>
                    </a>
                </span>
            </div>
        </button>
    </h2>
    <div id="<?= $colId ?>" class="accordion-collapse collapse">
        <div class="accordion-body p-0">
            <table class="table table-sm mb-0">
                <thead class="table-light">
                    <tr>
                        <th><?= __('Event') ?></th>
                        <th class="text-end font-monospace"><?= __x('swim', 'Time') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($meet['entries'] as $e): ?>
                <tr>
                    <td><?= h(($strokeLabels[$e['stroke']] ?? $e['stroke']) . ' ' . $e['distance'] . 'm') ?></td>
                    <td class="text-end font-monospace"><?= h(SwimTime::format($e['time'])) ?></td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
<?php endforeach; ?>
</div>
<?php endif; ?>

<?php endif; ?>
