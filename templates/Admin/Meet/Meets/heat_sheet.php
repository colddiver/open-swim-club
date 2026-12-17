<?php

use App\Lib\SwimTime;

/**
 * Heat Sheet — session-aware, normalized array data, JSON storage.
 *
 * $sessions is an array of normalized session data (either live or from DB JSON).
 * Each element:
 *   session_id, session_name, session_date, session_start, lane_nums, events[], meta{}
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var bool $isPool
 * @var array $config
 * @var bool $generated
 * @var bool $fromSaved
 * @var array $sessions
 * @var int[] $staleSessionIds
 * @var \App\Model\Entity\MeetSessionEvent[] $meetEvents
 */
$this->assign('title', $title ?? '');

/** A seed time, stored in centiseconds like every time in the application. */
$fmtMs = static fn(?int $cs): string => SwimTime::format($cs) ?? 'NT';
?>

<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'heat_sheet']) ?>

<?php if (!$isPool): ?>
<div class="alert alert-info d-flex gap-2 align-items-start">
    <i class="bi bi-info-circle-fill fs-5 mt-1"></i>
    <div>
        <strong><?= __('Heat sheets are only available for Pool meets.') ?></strong><br>
        <span class="text-muted small">
            <?= __('This meet is configured as {0}. Open Water heat sheets will be supported in a future update.',
                h($meet->place_type?->name ?? __('a non-pool type'))) ?>
        </span>
    </div>
</div>
<?php return; ?>
<?php endif; ?>

<!-- Staleness warnings -->
<?php foreach ($staleSessionIds as $staleId): ?>
<div class="alert alert-warning d-flex gap-2 align-items-start no-print mb-3">
    <i class="bi bi-exclamation-triangle-fill fs-5 mt-1"></i>
    <div>
        <?= __('Registrations have changed since the last heat sheet was generated for one or more sessions. Regenerate to reflect current entries.') ?>
    </div>
</div>
<?php break; // one consolidated warning is enough ?>
<?php endforeach; ?>

<!-- Configuration / Regenerate form -->
<div class="card mb-4 no-print">
    <div class="card-header fw-semibold d-flex align-items-center">
        <span><i class="bi bi-gear me-1"></i><?= $fromSaved ? __('Regenerate Heat Sheet') : __('Heat Sheet Configuration') ?></span>
        <?php if ($fromSaved && !empty($sessions)): ?>
        <span class="text-muted small ms-auto">
            <i class="bi bi-check-circle-fill text-success me-1"></i>
            <?= __('Saved {0}', h((new \Cake\I18n\DateTime($sessions[0]['meta']['generated_at'] ?? 'now'))->i18nFormat([\IntlDateFormatter::MEDIUM, \IntlDateFormatter::SHORT]))) ?>
        </span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?= $this->Form->create(null, ['url' => '/admin/meet/meets/heat-sheet/' . $meet->id, 'method' => 'post']) ?>
        <div class="row g-3">
            <div class="col-sm-6 col-md-4">
                <label class="form-label fw-semibold" for="optimization"><?= __('Optimization') ?></label>
                <select id="optimization" name="optimization" class="form-select">
                    <option value="time"      <?= $config['optimization'] === 'time'      ? 'selected' : '' ?>><?= __('By Time (seed all together)') ?></option>
                    <option value="age_group" <?= $config['optimization'] === 'age_group' ? 'selected' : '' ?>><?= __('By Age Group, then Time') ?></option>
                </select>
                <div class="form-text"><?= __('Lane count is determined per session.') ?></div>
            </div>
            <div class="col-sm-6 col-md-2">
                <label class="form-label fw-semibold" for="break_between_heats"><?= __('Break between heats') ?></label>
                <div class="input-group">
                    <input id="break_between_heats" type="number" name="break_between_heats" class="form-control" min="0" max="600"
                           value="<?= h($config['break_between_heats']) ?>">
                    <span class="input-group-text">s</span>
                </div>
            </div>
            <div class="col-sm-6 col-md-2">
                <label class="form-label fw-semibold" for="break_between_events"><?= __('Break between events') ?></label>
                <div class="input-group">
                    <input id="break_between_events" type="number" name="break_between_events" class="form-control" min="0" max="1800"
                           value="<?= h($config['break_between_events']) ?>">
                    <span class="input-group-text">s</span>
                </div>
            </div>
            <div class="col-sm-6 col-md-2">
                <label class="form-label fw-semibold" for="nt_buffer_percent"><?= __('NT buffer') ?></label>
                <div class="input-group">
                    <input id="nt_buffer_percent" type="number" name="nt_buffer_percent" class="form-control" min="0" max="200"
                           value="<?= h($config['nt_buffer_percent']) ?>">
                    <span class="input-group-text">%</span>
                </div>
            </div>
        </div>

        <?php if (!empty($meetEvents)): ?>
        <div class="mt-4">
            <label class="form-label fw-semibold"><?= __('Expected time for all-NT heats') ?></label>
            <div class="form-text mb-2"><?= __('Used only when every swimmer in a heat has NT.') ?></div>
            <table class="table table-sm table-bordered mb-0" style="max-width:520px">
                <thead class="table-light">
                    <tr><th><?= __('Event') ?></th><th style="width:160px"><?= __('Expected time') ?></th></tr>
                </thead>
                <tbody>
                <?php foreach ($meetEvents as $mEvt):
                    $evtId   = $mEvt->id;
                    $ntSaved = $config['nt_event_times'][$evtId] ?? null;
                    $ntMin   = $ntSaved !== null ? (int)floor($ntSaved / 60) : '';
                    $ntSec   = $ntSaved !== null ? $ntSaved % 60            : '';
                    $def     = $mEvt->swim_event?->swim_event_definition;
                    $dist    = $def?->distance !== null ? ((int)$def->distance) . 'm' : '';
                    $stroke  = $def?->swim_stroke?->name ?? '';
                    $isRelay = !empty($def?->is_relay);
                    $evtLabel = trim($mEvt->event_code . ' – ' . implode(' ', array_filter([$dist, $stroke])));
                ?>
                <tr>
                    <td class="align-middle">
                        <?= h($evtLabel) ?>
                        <span class="badge <?= $isRelay ? 'text-bg-warning' : 'text-bg-info' ?> ms-1"><?= $isRelay ? __('Relay') : __('Individual') ?></span>
                    </td>
                    <td>
                        <div class="input-group input-group-sm">
                            <input type="number" name="nt_event_times[<?= $evtId ?>][min]"
                                   class="form-control" min="0" max="99" placeholder="m" value="<?= h($ntMin) ?>">
                            <span class="input-group-text">:</span>
                            <input type="number" name="nt_event_times[<?= $evtId ?>][sec]"
                                   class="form-control" min="0" max="59" placeholder="ss" value="<?= h($ntSec) ?>">
                        </div>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

        <div class="mt-3 d-flex gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-fire me-1"></i>
                <?= $fromSaved ? __('Regenerate & Save') : __('Generate & Save') ?>
            </button>
            <?php if ($generated): ?>
            <button type="button" class="btn btn-outline-secondary" onclick="window.print()">
                <i class="bi bi-printer me-1"></i><?= __('Print') ?>
            </button>
            <?= $this->Html->link(
                '<i class="bi bi-file-earmark-pdf me-1"></i>' . __('Download PDF'),
                '/admin/meet/meets/heat-sheet-pdf/' . $meet->id,
                ['class' => 'btn btn-outline-danger', 'escapeTitle' => false]
            ) ?>
            <?php endif; ?>
        </div>
        <?= $this->Form->end() ?>
    </div>
</div>

<?php if (!$generated): ?>
<div class="alert alert-secondary no-print">
    <i class="bi bi-info-circle me-1"></i>
    <?= __('Configure the options above and click Generate to produce the heat sheet.') ?>
</div>
<?php elseif (empty($sessions)): ?>
<div class="alert alert-warning no-print">
    <?= __('No events with registered swimmers were found. Make sure sessions have a pool place with lane counts.') ?>
</div>
<?php else: ?>

<?php $multiSession = count($sessions) > 1; ?>

<?php if ($multiSession): ?>
<!-- Session tabs -->
<ul class="nav nav-tabs mb-4 no-print" id="hs-session-tabs">
    <?php foreach ($sessions as $idx => $sd): ?>
    <li class="nav-item">
        <a class="nav-link<?= $idx === 0 ? ' active' : '' ?>" data-bs-toggle="tab"
           href="#hs-sess-<?= h($sd['session_id']) ?>">
            <?= h($sd['session_name']) ?>
            <?php if ($sd['session_date']): ?>
            <span class="text-muted small ms-1">
                <?= h((new \Cake\I18n\Date($sd['session_date']))->i18nFormat(IntlDateFormatter::MEDIUM)) ?>
            </span>
            <?php endif; ?>
            <span class="badge text-bg-secondary ms-1">
                <?= ($sd['meta']['individual_heat_count'] ?? 0) + ($sd['meta']['relay_heat_count'] ?? 0) ?>
                <?= __('heats') ?>
            </span>
        </a>
    </li>
    <?php endforeach; ?>
</ul>
<div class="tab-content" id="hs-session-tab-content">
<?php foreach ($sessions as $idx => $sd): ?>
<div class="tab-pane fade<?= $idx === 0 ? ' show active' : '' ?>" id="hs-sess-<?= h($sd['session_id']) ?>">
    <?php include __DIR__ . '/_heat_sheet_session.php'; ?>
</div>
<?php endforeach; ?>
</div>

<?php else: ?>
<!-- Single session: no tab wrapper needed -->
<?php $sd = $sessions[0]; include __DIR__ . '/_heat_sheet_session.php'; ?>
<?php endif; ?>

<?php endif; ?>

<style>
.no-print { }
@media print {
    .no-print, .nav-tabs,
    .app-header, .app-sidebar, .app-footer, .app-content-header { display: none !important; }
    .app-wrapper, .app-main, .app-content { display: block !important; margin: 0 !important; padding: 0 !important; }
    .tab-pane { display: block !important; opacity: 1 !important; }
    .card { break-inside: avoid; }
    .mb-5 { break-before: page; }
    .mb-5:first-child { break-before: avoid; }
    table { font-size: 10pt !important; }
}
</style>
