<?php

use App\Model\Entity\SwimGender;

/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var \App\Model\Entity\MeetSession[] $sessions
 * @var \App\Model\Entity\MeetSession[] $sessionsWithRelays
 * @var \App\Model\Entity\MeetSwimmer[] $swimmers
 * @var float $relayFee What the host charges for a relay; 0 for nothing.
 * @var array<string, list<string>> $overLimit The limits a swimmer is past, by meet swimmer id.
 */
$this->assign('title', $title ?? '');

// Medley relay stroke labels (positions 1-4)
$medleyStrokes = [1 => __x('stroke', 'Back'), 2 => __('Breast'), 3 => __('Fly'), 4 => __('Free')];

// Build a flat swimmer list keyed by id for JS
$swimmerList = [];
foreach ($swimmers as $s) {
    $swimmerList[(string)$s->id] = [
        'id'     => (string)$s->id,
        'name'   => trim(($s->first_name ?? '') . ' ' . ($s->last_name ?? '')),
        'last'   => $s->last_name ?? '',
        'first'  => $s->first_name ?? '',
        'gender' => (string)$s->swim_gender_id,
        'club'   => $s->club_code ?? '',
    ];
}
?>

<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'relay_management']) ?>

<?php if (empty($sessionsWithRelays)): ?>
<div class="alert alert-info">
    <i class="bi bi-info-circle me-1"></i>
    <?= __('No relay events are configured for this meet. Add relay events in the meet wizard (Step 3) to manage relay teams here.') ?>
</div>
<?php return; ?>
<?php endif; ?>

<?php
$teams = 0;
$swimmerNames = [];
foreach ($sessionsWithRelays as $sess) {
    foreach ($sess->meet_session_events as $evt) {
        $teams += count($evt->meet_relay_teams ?? []);
        foreach ($evt->meet_relay_teams ?? [] as $team) {
            foreach ($team->meet_relay_team_members ?? [] as $member) {
                $person = $member->meet_swimmer;
                $swimmerNames[(string)$member->meet_swimmer_id] = trim($person?->first_name . ' ' . $person?->last_name);
            }
        }
    }
}
?>
<?php if ($relayFee > 0 && $meet->is_externally_hosted): ?>
<div class="alert alert-info small">
    <i class="bi bi-cash-coin me-1" aria-hidden="true"></i>
    <?= __('The host charges {0} per relay: {1} for the teams entered so far. Swimmers are not charged for it here. Decide whether to ask them for it or to record it as a club expense.', $this->Number->currency($relayFee), $this->Number->currency($relayFee * $teams)) ?>
</div>
<?php endif; ?>
<?php if ($overLimit): ?>
<div class="alert alert-warning small">
    <?= __('With these teams, some swimmers are past the meet’s limits:') ?>
    <ul class="mb-0">
        <?php foreach ($overLimit as $swimmerId => $limits): ?>
        <li><?= h(__('{0}: {1}', $swimmerNames[$swimmerId] ?? '—', implode(' ', $limits))) ?></li>
        <?php endforeach; ?>
    </ul>
</div>
<?php endif; ?>

<?php $multiSession = count($sessionsWithRelays) > 1; ?>

<?php if ($multiSession): ?>
<ul class="nav nav-tabs mb-4" id="relay-session-tabs">
    <?php $first = true; foreach ($sessionsWithRelays as $sess): ?>
    <li class="nav-item">
        <a class="nav-link<?= $first ? ' active' : '' ?>" data-bs-toggle="tab"
           href="#relay-sess-<?= $sess->id ?>">
            <?= hd($sess->name ?? '') ?>
            <?php if ($sess->date): ?>
            <span class="text-muted small ms-1"><?= h($sess->date->i18nFormat(IntlDateFormatter::MEDIUM)) ?></span>
            <?php endif; ?>
        </a>
    </li>
    <?php $first = false; endforeach; ?>
</ul>
<div class="tab-content">
<?php $first = true; foreach ($sessionsWithRelays as $sess): ?>
<div class="tab-pane fade<?= $first ? ' show active' : '' ?>" id="relay-sess-<?= $sess->id ?>">
    <?php include __DIR__ . '/_relay_session.php'; ?>
</div>
<?php $first = false; endforeach; ?>
</div>

<?php else:
    $sess = reset($sessionsWithRelays);
    include __DIR__ . '/_relay_session.php';
endif; ?>

<script>
const SWIMMERS = <?= json_encode($swimmerList, JSON_HEX_TAG | JSON_HEX_APOS) ?>;
const CSRFTOKEN = '<?= $this->request->getAttribute('csrfToken') ?>';

/* ── Typeahead initialisation ──────────────────────────────────────────── */
function initTypeahead(wrapper) {
    if (wrapper.dataset.taInit) return;
    wrapper.dataset.taInit = '1';

    const hidden = wrapper.querySelector('.relay-member-id');
    const input  = wrapper.querySelector('.relay-member-search');
    const drop   = wrapper.querySelector('.relay-typeahead-drop');
    const gender  = wrapper.dataset.gender || '';
    const isMixed = wrapper.dataset.mixed === '1';
    const teamId  = wrapper.dataset.teamId ? parseInt(wrapper.dataset.teamId) : null;
    const pos     = wrapper.dataset.pos    ? parseInt(wrapper.dataset.pos)    : null;

    // Track the last confirmed selection so we can revert on blur-without-select
    let savedId   = hidden.value;
    let savedText = input.value;

    function swimmerLabel(sw) {
        return sw.last + ', ' + sw.first + (sw.club ? ' (' + sw.club + ')' : '');
    }

    function renderDrop(q) {
        drop.innerHTML = '';
        if (q === null) { drop.style.display = 'none'; return; }
        const lq = q.toLowerCase();
        let shown = 0;
        for (const [id, sw] of Object.entries(SWIMMERS)) {
            // Gender filter: skip if event is gendered and swimmer doesn't match
            if (!isMixed && gender && sw.gender && sw.gender !== gender) continue;
            const matchName = sw.name.toLowerCase().includes(lq);
            const matchClub = sw.club.toLowerCase().includes(lq);
            if (!matchName && !matchClub) continue;
            if (shown >= 20) {
                const more = document.createElement('div');
                more.className = 'list-group-item list-group-item-secondary small text-muted text-center py-1';
                more.textContent = <?= json_encode(__('Refine search to see more…')) ?>;
                drop.appendChild(more);
                break;
            }
            const btn = document.createElement('button');
            btn.type = 'button';
            btn.className = 'list-group-item list-group-item-action py-1 px-2 small';
            const nameHtml = '<span class="fw-semibold">' + escHtml(sw.last) + ', ' + escHtml(sw.first) + '</span>';
            const clubHtml = sw.club ? ' <span class="badge text-bg-secondary">' + escHtml(sw.club) + '</span>' : '';
            btn.innerHTML  = nameHtml + clubHtml;
            // mousedown fires before blur — prevents input from losing focus prematurely
            btn.addEventListener('mousedown', e => e.preventDefault());
            btn.addEventListener('click', () => selectSwimmer(id, sw));
            drop.appendChild(btn);
            shown++;
        }
        drop.style.display = (shown === 0 && !drop.querySelector('.list-group-item')) ? 'none' : '';
    }

    async function selectSwimmer(swimmerId, sw) {
        const label = swimmerLabel(sw);
        hidden.value = swimmerId;
        input.value  = label;
        savedId      = swimmerId;
        savedText    = label;
        drop.style.display = 'none';

        // Immediately persist for existing team slots
        if (teamId && pos) {
            const ok = await setRelayMember(teamId, pos, swimmerId);
            if (!ok) {
                hidden.value = savedId = '';
                input.value  = savedText = '';
            } else {
                updateMixedCount(wrapper.parentElement.closest('[data-team-id]'));
            }
        }
    }

    async function clearSlot() {
        hidden.value = savedId = '';
        input.value  = savedText = '';
        if (teamId && pos) {
            await setRelayMember(teamId, pos, '');
            updateMixedCount(wrapper.parentElement.closest('[data-team-id]'));
        }
    }

    input.addEventListener('focus', () => {
        input.select();
        renderDrop(input.value.trim());
    });

    input.addEventListener('input', () => {
        renderDrop(input.value.trim());
    });

    input.addEventListener('blur', () => {
        setTimeout(() => {
            drop.style.display = 'none';
            const trimmed = input.value.trim();
            if (!trimmed) {
                clearSlot();
            } else {
                // Restore to last valid selection (user typed partial text but didn't pick)
                input.value = savedText;
            }
        }, 180);
    });

    input.addEventListener('keydown', e => {
        if (e.key === 'Escape') {
            drop.style.display = 'none';
            input.value = savedText;
            input.blur();
        }
    });
}

// Initialise all pre-rendered slots on page load
document.addEventListener('DOMContentLoaded', () => {
    document.querySelectorAll('.relay-slot-wrapper').forEach(initTypeahead);
    document.querySelectorAll('[data-team-id]').forEach(updateMixedCount);
});

// Init slots inside a collapse when it opens (add-team form)
document.addEventListener('shown.bs.collapse', e => {
    e.target.querySelectorAll('.relay-slot-wrapper').forEach(initTypeahead);
});

/* ── Relay team creation ───────────────────────────────────────────────── */
async function saveRelayTeam(form) {
    // Build team-level fields
    const data = new FormData(form);
    const body = new URLSearchParams();
    ['meet_session_event_id', 'team_name', 'club_code', 'seed_time'].forEach(k => {
        if (data.has(k)) body.set(k, data.get(k) || '');
    });

    const resp = await fetch('/admin/meet/meets/save-relay-team', {
        method: 'POST',
        headers: {'X-CSRF-Token': CSRFTOKEN, 'Content-Type': 'application/x-www-form-urlencoded'},
        body,
    });
    const json = await resp.json();
    if (!json.success) {
        alert(json.error || <?= json_encode(__('Could not save team.')) ?>);
        return;
    }

    // Save any pre-filled slot assignments
    const teamId = json.team_id;
    const slotWrappers = form.querySelectorAll('.relay-slot-wrapper');
    const promises = [];
    slotWrappers.forEach(wrapper => {
        const swimmerId = wrapper.querySelector('.relay-member-id').value.trim();
        const pos = parseInt(wrapper.dataset.pos || 0);
        if (pos && swimmerId) {
            promises.push(setRelayMember(teamId, pos, swimmerId));
        }
    });
    await Promise.all(promises);

    location.reload();
}

/* ── Relay team deletion ───────────────────────────────────────────────── */
async function deleteRelayTeam(teamId) {
    if (!confirm(<?= json_encode(__('Delete this relay team?')) ?>)) return;
    const resp = await fetch('/admin/meet/meets/delete-relay-team', {
        method: 'POST',
        headers: {'X-CSRF-Token': CSRFTOKEN, 'Content-Type': 'application/x-www-form-urlencoded'},
        body: `team_id=${teamId}`,
    });
    const json = await resp.json();
    if (json.success) location.reload();
    else alert(json.error || <?= json_encode(__('Could not delete team.')) ?>);
}

/* ── Relay member slot assignment ──────────────────────────────────────── */
async function setRelayMember(teamId, position, swimmerId) {
    const resp = await fetch('/admin/meet/meets/set-relay-member', {
        method: 'POST',
        headers: {'X-CSRF-Token': CSRFTOKEN, 'Content-Type': 'application/x-www-form-urlencoded'},
        body: `team_id=${teamId}&position=${position}&meet_swimmer_id=${encodeURIComponent(swimmerId)}`,
    });
    const json = await resp.json();
    if (!json.success) {
        alert(json.error || <?= json_encode(__('Could not assign swimmer.')) ?>);
        return false;
    }
    return true;
}

/* ── Mixed-gender counter ──────────────────────────────────────────────── */
function updateMixedCount(teamEl) {
    if (!teamEl) return;
    const hiddens = teamEl.querySelectorAll('.relay-member-id');
    let m = 0, f = 0;
    hiddens.forEach(h => {
        if (!h.value) return;
        const swimmer = SWIMMERS[h.value];
        if (!swimmer) return;
        const g = swimmer.gender;
        if (g === '<?= SwimGender::MALE ?>') m++;
        else f++;
    });
    const counter = teamEl.querySelector('.mixed-count');
    if (counter) counter.textContent = m + 'M / ' + f + 'F';
}
</script>
