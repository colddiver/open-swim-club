<?php
/**
 * Times — timekeeper sheet configuration + time entry.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var \App\Model\Entity\MeetSession[] $sessions  Each has heat_sheet_json + timekeeper_json
 * @var array<string, array{id: int, time: int|null, code: string|null, splits: array<int, int>}> $savedTimes
 *   By "event of the program:swimmer"
 */
$this->assign('title', $title ?? '');

/** A seed time, stored in centiseconds like every time in the application. */
$fmtMsInput = fn(?int $cs): string => \App\Lib\SwimTime::format($cs) ?? '';

// Determine pool course length per session (for default split interval)
$defaultSplitInterval = function (\App\Model\Entity\MeetSession $s): int {
    $code = strtolower($s->swim_course?->acronym ?? $s->swim_course?->name ?? '');
    // Long course (50m) → 100m default; everything else (SC 25m/25y) → 50
    return (str_contains($code, '50') || str_contains($code, 'lc') || str_contains($code, 'long')) ? 100 : 50;
};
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
            <span class="text-muted small ms-1"><?= h($sess->date->i18nFormat(IntlDateFormatter::MEDIUM)) ?></span>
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

/* The time several watches agree on: the middle one, or the average of the middle two. */
function agreedMs(values) {
    const ms = values.map(parseTimeMs).filter(v => v !== null).sort((a, b) => a - b);
    const mid = Math.floor(ms.length / 2);
    if (!ms.length) return null;
    return ms.length % 2 ? ms[mid] : Math.round((ms[mid - 1] + ms[mid]) / 2);
}

/* What is typed in a swimmer's row, and what it comes to. */
function readRow(row) {
    const text    = sel => [...row.querySelectorAll(sel)].map(i => i.value.trim()).filter(Boolean);
    const code    = (text('.t-dq')[0] || '').toUpperCase();
    const auto    = text('.t-auto')[0] || null;
    const manuals = text('.t-manual');
    let ms = auto === null ? null : parseTimeMs(auto);
    if (ms === null) ms = agreedMs(manuals);
    return {code, auto, manuals, ms, typed: auto !== null || manuals.length > 0};
}

/* The official time: the code, else the watches; with neither, the one already saved. */
function computeOfficial(row) {
    const offEl = row.querySelector('.t-official');
    if (!offEl) return;
    const now   = readRow(row);
    const saved = offEl.dataset.saved || '';
    offEl.value = now.code || (now.typed ? formatMs(now.ms) : saved);
    const isCode = offEl.value !== '' && parseTimeMs(offEl.value) === null;
    offEl.classList.toggle('text-danger', isCode);
    offEl.classList.toggle('text-success', !isCode);
}

/* A swimmer's main row, from any box of it or of its splits. */
function swimRows(panels, tr) {
    return [...panels.querySelectorAll('tr[data-swimmer-id]')].filter(r =>
        r.dataset.swimmerId === tr.dataset.swimmerId && r.dataset.sessionEventId === tr.dataset.sessionEventId);
}

function timesChanged(input) {
    const tr   = input.closest('tr');
    const main = swimRows(tr.closest('.lane-panel'), tr).find(r => r.querySelector('.t-official')) || tr;
    main.dataset.changed = '1';
    main.classList.remove('table-danger');
    computeOfficial(main);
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

/* Save what was changed in a session, in every lane, shown or not */
async function saveSessionTimes(button, meetId, sessionId) {
    const entries = [];
    const changed = {};
    let refused = 0;
    document.querySelectorAll(`.lane-panel[id^="lane-panel-${sessionId}-"] tr[data-changed]`).forEach(row => {
        const now   = readRow(row);
        const offEl = row.querySelector('.t-official');
        const splits = {};
        let splitTyped = false;
        swimRows(row.closest('.lane-panel'), row).forEach(tr => {
            const boxes = [...tr.querySelectorAll('.t-split')];
            const texts = boxes.map(i => i.value.trim()).filter(Boolean);
            if (!texts.length) return;
            splitTyped = true;
            const ms = agreedMs(texts);
            if (ms !== null) splits[boxes[0].dataset.dist] = ms;
        });
        if (!now.code && !now.typed && !splitTyped) { // typed and taken out again
            delete row.dataset.changed;
            return;
        }
        if (offEl.value === '') { // not a time that can be read
            row.classList.add('table-danger');
            refused++;
            return;
        }
        changed[`${row.dataset.sessionEventId}:${row.dataset.swimmerId}`] = row;
        entries.push({
            meet_session_event_id: row.dataset.sessionEventId,
            swimmer_id:            row.dataset.swimmerId,
            // With only a split typed, the time saved before is sent again.
            times:                 now.typed || now.code ? now.manuals : [offEl.value],
            auto_time:             now.auto,
            invalid_reason_code:   now.code || null,
            splits,
        });
    });

    if (!entries.length && !refused) { alert(<?= json_encode(__('No times entered.')) ?>); return; }

    let saved = [];
    oscBusy.button(button, true);
    try {
        if (entries.length) {
            const resp = await fetch(`/admin/meet/meets/save-time-entries/${meetId}`, {
                method: 'POST',
                headers: {'X-CSRF-Token': TIMES_CSRF, 'Content-Type': 'application/json', 'Accept': 'application/json'},
                body: JSON.stringify({entries}),
            });
            saved = (await resp.json()).saved;
            if (!Array.isArray(saved)) throw new Error('not saved');
        }
    } catch (e) {
        alert(<?= json_encode(__('Could not save times. Please try again.')) ?>);
        return;
    } finally {
        oscBusy.button(button, false);
    }

    saved.forEach(key => {
        const row = changed[key];
        if (!row) return;
        row.querySelector('.t-official').dataset.saved = row.querySelector('.t-official').value;
        delete row.dataset.changed;
        delete changed[key];
    });
    Object.values(changed).forEach(row => { row.classList.add('table-danger'); refused++; });
    let message = <?= json_encode(__('Saved {0} time entries.')) ?>.replace('{0}', saved.length);
    if (refused) {
        message += '\n' + <?= json_encode(__('Not saved: {0}. The rows are marked in red; write a time as 1:02.34 or 59.80.')) ?>.replace('{0}', refused);
    }
    alert(message);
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
