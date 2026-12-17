<?php

use App\Lib\SwimTime;
use App\Model\Entity\MeetSessionEvent;

/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var \App\Model\Entity\MeetSession[] $sessions  Ordered sessions, keyed by id
 * @var \App\Model\Entity\MeetSwimmerRegistration[] $registrations
 * @var array<string, array{age: int|null, age_group: string}> $swimmerAgeData
 */
$this->assign('title', $title ?? '');

/** A seed time, stored in centiseconds like every time in the application. */
$fmtSeed = static fn(?int $cs): string => SwimTime::format($cs) ?? 'NT';

$evtName = static function (MeetSessionEvent $evt): string {
    $def    = $evt->swim_event?->swim_event_definition;
    $dist   = $def?->distance !== null ? ((int)$def->distance) . 'm' : '';
    $stroke = $def?->swim_stroke?->name ?? '';
    $gender = $evt->swim_event?->swim_gender?->name ?? '';
    $parts  = array_filter([$dist, $stroke]);
    $label  = implode(' ', $parts);
    if ($evt->swim_event?->swim_gender?->isForEverybody()) {
        $label .= ' (' . $gender . ')';
    }
    return $label ?: __('Event');
};

$multiSession = count($sessions) > 1;
?>

<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'psych_sheet']) ?>

<div class="d-flex justify-content-end mb-3 no-print">
    <button class="btn btn-sm btn-outline-secondary" onclick="window.print()">
        <i class="bi bi-printer me-1"></i><?= __('Print') ?>
    </button>
</div>

<?php if (empty($registrations)): ?>
<div class="alert alert-secondary"><?= __('No registrations found for this meet.') ?></div>
<?php else: ?>

<div class="row g-3">
<?php foreach ($registrations as $reg):
    $swimmer  = $reg->meet_swimmer;
    $events   = $reg->meet_registration_events ?? [];
    $fullName = ($swimmer->first_name ?? '') . ' ' . ($swimmer->last_name ?? '');
    $gender   = $swimmer->swim_gender?->name ?? '—';
    $club     = $swimmer->club_code ?? '—';
    $ageData  = $swimmerAgeData[$reg->id] ?? ['age' => null, 'age_group' => '—'];
    $ageGroup = $ageData['age_group'];
    $age      = $ageData['age'];

    // Group events by session_id (preserving sort order already applied in controller)
    $eventsBySession = [];
    foreach ($events as $regEvt) {
        $sessId = $regEvt->meet_session_event?->meet_session_id ?? 0;
        $eventsBySession[$sessId][] = $regEvt;
    }
?>
<div class="col-md-6 col-xl-4">
    <div class="card h-100">

        <!-- Swimmer header -->
        <div class="card-header py-2 d-flex align-items-start gap-2">
            <div>
                <div class="fw-bold"><?= h($fullName) ?></div>
                <div class="text-muted small mt-1">
                    <span class="me-2">
                        <i class="bi bi-people me-1"></i><?= h($ageGroup) ?>
                        <?php if ($age !== null): ?>
                        <span class="text-muted">(<?= $age ?>)</span>
                        <?php endif; ?>
                    </span>
                    <span class="me-2">
                        <i class="bi bi-gender-ambiguous me-1"></i><?= h($gender) ?>
                    </span>
                    <span>
                        <i class="bi bi-building me-1"></i><?= h($club) ?>
                    </span>
                </div>
            </div>
            <span class="badge text-bg-secondary text-nowrap ms-auto"><?= __n('{0} event', '{0} events', count($events), count($events)) ?></span>
        </div>

        <!-- Event list grouped by session -->
        <?php if (empty($events)): ?>
        <div class="card-body py-2">
            <span class="text-muted small"><?= __('No events registered.') ?></span>
        </div>
        <?php else: ?>
        <div class="card-body p-0">

        <?php foreach ($eventsBySession as $sessId => $sessEvents):
            $sess = $sessions[$sessId] ?? null;
        ?>

            <?php if ($multiSession && $sess): ?>
            <!-- Session header within this swimmer's card -->
            <div class="px-3 py-1 bg-light border-bottom border-top d-flex align-items-center gap-2" style="font-size:.78rem">
                <i class="bi bi-calendar3 text-primary"></i>
                <span class="fw-semibold text-muted text-uppercase small"><?= hd($sess->name ?? '') ?></span>
                <?php if ($sess->date): ?>
                <span class="text-muted"><?= h($sess->date->i18nFormat(IntlDateFormatter::MEDIUM)) ?></span>
                <?php endif; ?>
                <?php if ($sess->start_time): ?>
                <span class="text-muted"><?= h($sess->start_time->i18nFormat(\IntlDateFormatter::SHORT)) ?></span>
                <?php endif; ?>
            </div>
            <?php endif; ?>

            <table class="table table-sm mb-0" style="font-size:.85rem">
                <?php if ($sessId === array_key_first($eventsBySession)): ?>
                <thead class="table-light">
                    <tr>
                        <th class="text-center ps-3" style="width:3.5rem"><?= __('Evt #') ?></th>
                        <th><?= __('Event') ?></th>
                        <th class="text-end pe-3"><?= __('Seed') ?></th>
                    </tr>
                </thead>
                <?php endif; ?>
                <tbody>
                    <?php foreach ($sessEvents as $regEvt):
                        $sEvt    = $regEvt->meet_session_event;
                        $isRelay = !empty($sEvt?->swim_event?->swim_event_definition?->is_relay);
                    ?>
                    <tr>
                        <td class="text-center ps-3 text-muted"><?= h($sEvt?->event_code ?? '—') ?></td>
                        <td>
                            <?= $sEvt ? h($evtName($sEvt)) : '<span class="text-muted">—</span>' ?>
                            <?php if ($sEvt): ?>
                            <span class="badge <?= $isRelay ? 'text-bg-warning' : 'text-bg-info' ?> ms-1" style="font-size:.7rem">
                                <?= $isRelay ? __('Relay') : __('Ind') ?>
                            </span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end pe-3 font-monospace"><?= $fmtSeed($regEvt->seed_time) ?></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>

        <?php endforeach; ?>
        </div>
        <?php endif; ?>

    </div>
</div>
<?php endforeach; ?>
</div>

<?php endif; ?>

<style>
.no-print { }
@media print {
    .no-print, .nav-tabs,
    .app-header, .app-sidebar, .app-footer, .app-content-header { display: none !important; }
    .app-wrapper, .app-main, .app-content { display: block !important; margin: 0 !important; padding: 0 !important; }
    .card { break-inside: avoid; }
    .row { display: block; }
    .col-md-6, .col-xl-4 { display: inline-block; width: 48%; vertical-align: top; margin-bottom: 1rem; }
    table { font-size: 9pt !important; }
}
</style>
