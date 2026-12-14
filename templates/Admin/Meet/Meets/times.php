<?php
/**
 * Times — timekeeper sheet configuration + time entry.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var \App\Model\Entity\MeetSession[] $sessions  Each has heat_sheet_json + timekeeper_json
 */
$this->assign('title', $title ?? '');

/** A seed time, stored in centiseconds like every time in the application. */
function fmtMsInput(?int $cs): string {
    return \App\Lib\SwimTime::format($cs) ?? '';
}

// Determine pool course length per session (for default split interval)
function defaultSplitInterval(\App\Model\Entity\MeetSession $s): int {
    $code = strtolower($s->swim_course?->acronym ?? $s->swim_course?->name ?? '');
    // Long course (50m) → 100m default; everything else (SC 25m/25y) → 50
    return (str_contains($code, '50') || str_contains($code, 'lc') || str_contains($code, 'long')) ? 100 : 50;
}
?>

<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'times']) ?>

<?php if (empty($sessions)): ?>
<div class="alert alert-secondary"><?= __('No sessions found for this meet.') ?></div>
<?php return; ?>
<?php endif; ?>

<?php $multiSession = count($sessions) > 1; ?>

<?php if ($multiSession): ?>
<ul class="nav nav-tabs mb-4 no-print" id="times-session-tabs">
    <?php $first = true; foreach ($sessions as $sess): ?>
    <li class="nav-item">
        <a class="nav-link<?= $first ? ' active' : '' ?>" data-bs-toggle="tab"
           href="#times-sess-<?= $sess->id ?>">
            <?= hd($sess->name ?? '') ?>
            <?php if ($sess->date): ?>
            <span class="text-muted small ms-1"><?= h($sess->date->format('M j')) ?></span>
            <?php endif; ?>
        </a>
    </li>
    <?php $first = false; endforeach; ?>
</ul>
<div class="tab-content">
<?php $first = true; foreach ($sessions as $sess): ?>
<div class="tab-pane fade<?= $first ? ' show active' : '' ?>" id="times-sess-<?= $sess->id ?>">
    <?php include __DIR__ . '/_times_session.php'; ?>
</div>
<?php $first = false; endforeach; ?>
</div>

<?php else:
    $sess = $sessions[0];
    include __DIR__ . '/_times_session.php';
endif; ?>

<script>
const TIMES_CSRF = '<?= $this->request->getAttribute('csrfToken') ?>';

/* Official time computation */
function computeOfficial(row) {
    const dqInput = row.querySelector('.t-dq');
    const dqCode  = dqInput ? dqInput.value.trim().toUpperCase() : '';
    const offEl   = row.querySelector('.t-official');
    if (!offEl) return;

    // DQ/disqualification overrides any computed time
    if (dqCode) {
        offEl.value    = dqCode;
        offEl.dataset.ms  = '';
        offEl.dataset.dq  = dqCode;
        offEl.classList.remove('text-success');
        offEl.classList.add('text-danger');
        return;
    }

    offEl.dataset.dq = '';
    offEl.classList.remove('text-danger');
    offEl.classList.add('text-success');

    const autoInput = row.querySelector('.t-auto');
    const manuals   = [...row.querySelectorAll('.t-manual')].map(i => parseTimeMs(i.value)).filter(v => v !== null);

    // a) automatic timing
    if (autoInput) {
        const autoMs = parseTimeMs(autoInput.value);
        if (autoMs !== null) { offEl.value = formatMs(autoMs); offEl.dataset.ms = autoMs; return; }
    }

    // b/c/d) manual times
    if (manuals.length === 0) { offEl.value = ''; offEl.dataset.ms = ''; return; }
    if (manuals.length === 1) { offEl.value = formatMs(manuals[0]); offEl.dataset.ms = manuals[0]; return; }
    if (manuals.length === 2) {
        const avg = Math.round((manuals[0] + manuals[1]) / 2);
        offEl.value = formatMs(avg); offEl.dataset.ms = avg; return;
    }
    // 3+ → median
    manuals.sort((a, b) => a - b);
    const med = manuals[Math.floor(manuals.length / 2)];
    offEl.value = formatMs(med); offEl.dataset.ms = med;
}

function parseTimeMs(val) {
    if (!val || val.trim() === '') return null;
    const m = val.trim().match(/^(?:(\d+):)?(\d+)\.(\d{1,2})$/);
    if (!m) return null;
    const min = parseInt(m[1] || 0), sec = parseInt(m[2]), hun = parseInt(String(m[3]).padEnd(2,'0'));
    return (min * 60 + sec) * 1000 + hun * 10;
}

function formatMs(ms) {
    if (ms == null) return '';
    const min = Math.floor(ms / 60000);
    const sec = Math.floor((ms % 60000) / 1000);
    const hun = Math.floor((ms % 1000) / 10);
    return min > 0 ? `${min}:${String(sec).padStart(2,'0')}.${String(hun).padStart(2,'0')}` : `${sec}.${String(hun).padStart(2,'0')}`;
}

/* Save all entered times for a session */
async function saveSessionTimes(meetId, sessionId) {
    const sheet = document.getElementById(`times-sheet-${sessionId}`);
    if (!sheet) return;

    const rows = sheet.querySelectorAll('tr[data-swimmer-id]');
    const entries = [];
    rows.forEach(row => {
        const swimmerId = row.dataset.swimmerId;
        const seId      = row.dataset.sessionEventId;
        if (!swimmerId || !seId) return;

        const dqInput  = row.querySelector('.t-dq');
        const dqCode   = dqInput ? dqInput.value.trim().toUpperCase() : '';
        const manuals  = [...row.querySelectorAll('.t-manual')].map(i => i.value.trim()).filter(Boolean);
        const autoVal  = row.querySelector('.t-auto')?.value?.trim() || null;
        const offEl    = row.querySelector('.t-official');
        const officialMs = offEl ? (parseInt(offEl.dataset.ms) || null) : null;

        // Skip rows with neither a valid time nor a DQ code
        if (!officialMs && !dqCode) return;

        const splits = {};
        row.querySelectorAll('.t-split').forEach(inp => {
            const dist = inp.dataset.dist;
            const ms   = parseTimeMs(inp.value);
            if (dist && ms) splits[dist] = ms;
        });

        entries.push({
            meet_session_event_id: seId,
            swimmer_id:            swimmerId,
            times:                 manuals,
            auto_time:             autoVal,
            official_ms:           officialMs,
            invalid_reason_code:   dqCode || null,
            splits,
        });
    });

    if (entries.length === 0) { alert('<?= addslashes(__('No times entered.')) ?>'); return; }

    const resp = await fetch(`/admin/meet/meets/save-time-entries/${meetId}`, {
        method: 'POST',
        headers: {'X-CSRF-Token': TIMES_CSRF, 'Content-Type': 'application/json'},
        body: JSON.stringify({entries}),
    });
    const json = await resp.json();
    if (json.success) {
        alert(`<?= addslashes(__('Saved {0} time entries.')) ?>`.replace('{0}', json.saved));
    } else {
        alert('<?= addslashes(__('Could not save times. Please try again.')) ?>');
    }
}
</script>

<style>
.no-print { }
.t-manual, .t-auto, .t-official, .t-split {
    font-family: monospace;
    font-size: 1rem;
    min-width: 7rem;
    text-align: center;
}
.times-event-table th, .times-event-table td { vertical-align: middle; }
@media print {
    .no-print, .nav-tabs, .btn,
    .app-header, .app-sidebar, .app-footer, .app-content-header { display: none !important; }
    .app-wrapper, .app-main, .app-content { display: block !important; margin: 0 !important; padding: 0 !important; }
    .tab-pane { display: block !important; opacity: 1 !important; }
    input[type=text], input[type=number] {
        border: 1px solid #999 !important;
        background: white !important;
        font-size: 14pt !important;
        height: 2.2cm !important;
        width: 3.5cm !important;
    }
    .event-header { font-size: 12pt; font-weight: bold; margin-top: 1cm; }
    .heat-header  { font-size: 11pt; }
    .swimmer-name { font-size: 12pt; }
    table { page-break-inside: avoid; }
}
</style>
