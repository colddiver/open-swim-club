<?php
/**
 * Season info sidebar — shown on all registration wizard steps.
 *
 * @var \App\View\AppView $this
 * @var object  $season
 * @var array   $practiceSchedule   [{dow, day, start, end, place, count}]
 * @var int     $totalPracticeCount
 * @var array   $seasonCoaches      [{name, role}]
 */

$isFr = str_starts_with(\Cake\I18n\I18n::getLocale(), 'fr');
$fmt12 = function (string $hhmm) use ($isFr): string {
    if (!$hhmm) return '';
    [$h, $m] = array_pad(explode(':', $hhmm, 3), 2, '00');
    $h = (int)$h;
    if ($isFr) {
        // French convention: "6 h", "6 h 30", "21 h".
        return $m === '00' ? "{$h} h" : "{$h} h {$m}";
    }
    $ampm = $h >= 12 ? 'PM' : 'AM';
    $h12  = $h % 12 ?: 12;
    return $h12 . ':' . $m . ' ' . $ampm;
};
// Locale-aware long date ("June 22, 2026" / "22 juin 2026").
$longDate = fn($d) => $d ? $d->i18nFormat(\IntlDateFormatter::LONG) : '';
?>
<div class="card shadow-sm">
    <div class="card-header fw-semibold bg-white">
        <i class="bi bi-calendar3 me-1 text-primary"></i>
        <?= hd($season->name ?? '') ?>
    </div>
    <div class="card-body p-3">

        <!-- Dates -->
        <div class="mb-3">
            <div class="small text-muted fw-semibold text-uppercase mb-1"><?= __('Season') ?></div>
            <div class="small">
                <?php if ($season->start_date): ?>
                    <i class="bi bi-play-fill text-success me-1"></i>
                    <?= h($longDate($season->start_date)) ?>
                <?php endif; ?>
            </div>
            <?php if ($season->end_date): ?>
            <div class="small">
                <i class="bi bi-stop-fill text-secondary me-1"></i>
                <?= h($longDate($season->end_date)) ?>
            </div>
            <?php endif; ?>
        </div>

        <?php // The season description is deliberately not repeated here. It is
              // shown in full on step 1, and descriptions run long — carrying it
              // in the sidebar meant reading the whole thing again on every step,
              // which on a phone (where the sidebar stacks above the form) pushed
              // the actual question off the screen. ?>

        <!-- Practice schedule -->
        <?php if (!empty($practiceSchedule)): ?>
        <div class="mb-3">
            <div class="small text-muted fw-semibold text-uppercase mb-2">
                <?= __('Practice Schedule') ?>
                <?php if ($totalPracticeCount > 0): ?>
                <span class="badge text-bg-secondary fw-normal ms-1"><?= $totalPracticeCount ?> <?= __('total') ?></span>
                <?php endif; ?>
            </div>
            <div class="d-flex flex-column gap-2">
            <?php foreach ($practiceSchedule as $row): ?>
            <div class="border rounded p-2 bg-light">
                <div class="fw-semibold small"><?= h($row['day']) ?></div>
                <div class="small text-muted">
                    <i class="bi bi-clock me-1"></i>
                    <?= h($fmt12($row['start'])) ?> – <?= h($fmt12($row['end'])) ?>
                </div>
                <?php if ($row['place']): ?>
                <div class="small text-muted">
                    <i class="bi bi-geo-alt me-1"></i><?= h($row['place']) ?>
                </div>
                <?php endif; ?>
                <div class="small text-muted">
                    <i class="bi bi-hash me-1"></i>
                    <?= __n('{0} session', '{0} sessions', $row['count'], $row['count']) ?>
                </div>
            </div>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

        <!-- Coaches -->
        <?php if (!empty($seasonCoaches)): ?>
        <div>
            <div class="small text-muted fw-semibold text-uppercase mb-2"><?= __('Coaching Staff') ?></div>
            <div class="d-flex flex-column gap-1">
            <?php foreach ($seasonCoaches as $coach): ?>
            <div class="d-flex align-items-center gap-2">
                <i class="bi bi-person-fill text-secondary"></i>
                <div class="small">
                    <div class="fw-semibold"><?= h($coach['name']) ?></div>
                    <?php if ($coach['role']): ?>
                    <div class="text-muted"><?= h($coach['role']) ?></div>
                    <?php endif; ?>
                </div>
            </div>
            <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

    </div>
</div>
