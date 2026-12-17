<?php
/**
 * Volunteer Registration Step 2: Roles and Availabilities
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \App\Model\Entity\Meet $meet
 * @var \App\Model\Entity\MeetSession[] $sessions
 * @var \App\Model\Entity\MeetRole[] $roles
 * @var array<int,array<int,array{required:int,filled:int}>> $slotData  [sessionId][roleId]
 * @var int $step
 * @var string $wizardBase
 */

use App\Lib\LocalDate;

$d           = $wizardData['step2'] ?? [];
$assignments = $d['assignments'] ?? [];   // [sessionId] => roleId ('' = nothing selected)
$comments    = $d['comments'] ?? '';

// Pre-compute per-session totals for the tab badges
$sessionTotals = [];
foreach ($slotData as $sid => $roleSlots) {
    $totalFilled   = 0;
    $totalRequired = 0;
    foreach ($roleSlots as $s) {
        $totalFilled   += $s['filled'];
        $totalRequired += $s['required'];
    }
    $sessionTotals[$sid] = ['filled' => $totalFilled, 'required' => $totalRequired];
}
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post']) ?>

<p class="text-muted small mb-3">
    <?= __('For each session, select the one role you can fill. Click a selected role again to deselect it.') ?>
</p>

<?php if (empty($sessions)): ?>
<div class="alert alert-secondary"><?= __('No sessions scheduled yet.') ?></div>
<?php else: ?>

<!-- Session tabs -->
<ul class="nav nav-tabs mb-3" role="tablist">
<?php foreach ($sessions as $i => $sess):
    $sid      = $sess->id;
    $totals   = $sessionTotals[$sid] ?? ['filled' => 0, 'required' => 0];
    $hasSelection = isset($assignments[$sid]) && $assignments[$sid] !== '';
?>
    <li class="nav-item" role="presentation">
        <button class="nav-link <?= $i === 0 ? 'active' : '' ?>"
                id="tab-sess-<?= $sid ?>"
                data-bs-toggle="tab"
                data-bs-target="#panel-sess-<?= $sid ?>"
                type="button" role="tab"
                aria-controls="panel-sess-<?= $sid ?>"
                aria-selected="<?= $i === 0 ? 'true' : 'false' ?>">
            <?= h($sess->name ?? __('Session {0}', $i + 1)) ?>
            <?php if (!empty($sess->date)): ?>
            <span class="text-muted ms-1" style="font-size:.8em">
                <?= h(LocalDate::parts(\Cake\I18n\Date::parse($sess->date), 'MMMd')) ?>
            </span>
            <?php endif; ?>
            <?php if ($totals['required'] > 0): ?>
            <span class="badge text-bg-secondary ms-1 tab-slot-count"
                  id="tab-count-<?= $sid ?>"
                  style="font-size:.7rem">
                <?= $totals['filled'] ?>/<?= $totals['required'] ?>
            </span>
            <?php endif; ?>
            <span class="badge text-bg-success ms-1 tab-selected-badge"
                  id="tab-check-<?= $sid ?>"
                  style="<?= $hasSelection ? '' : 'display:none' ?>; font-size:.7rem">
                <i class="bi bi-check-lg"></i>
            </span>
        </button>
    </li>
<?php endforeach; ?>
</ul>

<div class="tab-content">
<?php foreach ($sessions as $i => $sess):
    $sid       = $sess->id;
    $sessSlots = $slotData[$sid] ?? [];
    $selected  = (string)($assignments[$sid] ?? '');
?>
<div class="tab-pane fade <?= $i === 0 ? 'show active' : '' ?>"
     id="panel-sess-<?= $sid ?>"
     role="tabpanel"
     aria-labelledby="tab-sess-<?= $sid ?>">

    <?php if (!empty($sess->start_time)): ?>
    <p class="text-muted small mb-2">
        <i class="bi bi-clock me-1"></i><?= h($sess->start_time) ?>
        <?php if (!empty($sess->end_time)): ?>— <?= h($sess->end_time) ?><?php endif; ?>
    </p>
    <?php endif; ?>

    <?php
    $hasTechMeeting = !empty($sess->tech_meeting_datetime) || !empty($sess->tech_meeting_place_id);
    $hasInstructions = !empty(trim(strip_tags($sess->additional_instructions ?? '')));
    if ($hasTechMeeting || $hasInstructions):
    ?>
    <div class="card mb-3 border-info-subtle">
        <div class="card-header bg-info bg-opacity-10 py-2 d-flex align-items-center gap-2">
            <i class="bi bi-camera-video text-info"></i>
            <span class="fw-semibold small"><?= __('Technical Meeting') ?></span>
        </div>
        <div class="card-body py-2">
            <?php if ($hasTechMeeting): ?>
            <ul class="list-unstyled mb-0 small">
                <?php if (!empty($sess->tech_meeting_datetime)): ?>
                <li class="mb-1">
                    <i class="bi bi-calendar-event me-2 text-muted"></i>
                    <?= h($sess->tech_meeting_datetime->i18nFormat([\IntlDateFormatter::FULL, \IntlDateFormatter::SHORT])) ?>
                </li>
                <?php endif; ?>
                <?php if (!empty($sess->tech_meeting_place_id) && !empty($sess->tech_meeting_place)): ?>
                <li class="mb-1">
                    <i class="bi bi-geo-alt me-2 text-muted"></i>
                    <?= h($sess->tech_meeting_place->name) ?>
                </li>
                <?php endif; ?>
            </ul>
            <?php endif; ?>
            <?php if ($hasInstructions): ?>
            <div class="mt-2 border-top pt-2">
                <?= $this->RichText->html($sess->additional_instructions) ?>
            </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <?php if (empty($sessSlots)): ?>
    <p class="text-muted small"><?= __('No roles configured for this session.') ?></p>
    <?php else: ?>
    <table class="table table-sm table-hover align-middle">
        <thead class="table-light">
            <tr>
                <th style="width:2.5rem"></th>
                <th><?= __('Role') ?></th>
                <th class="text-end pe-3"><?= __('Slots') ?></th>
                <th style="width:9rem"></th>
            </tr>
        </thead>
        <tbody>
        <?php foreach ($roles as $role):
            $rid        = $role->id;
            if (!isset($sessSlots[$rid])) continue;
            $req        = $sessSlots[$rid]['required'];
            $filled     = $sessSlots[$rid]['filled'];
            $avail      = max(0, $req - $filled);
            $pct        = $req > 0 ? min(100, (int)round($filled / $req * 100)) : 0;
            $full       = $avail === 0;
            $isSelected = $selected === (string)$rid;
            $barClass   = $pct >= 100 ? 'bg-success' : ($pct >= 60 ? 'bg-warning' : 'bg-danger');
        ?>
        <tr class="<?= $isSelected ? 'table-primary' : '' ?>" id="row-<?= $sid ?>-<?= $rid ?>">
            <td class="text-center">
                <input type="radio"
                       class="form-check-input vol-role-radio"
                       name="assignments[<?= $sid ?>]"
                       value="<?= $rid ?>"
                       id="role-<?= $sid ?>-<?= $rid ?>"
                       data-session="<?= $sid ?>"
                       data-role="<?= $rid ?>"
                       <?= $isSelected ? 'checked' : '' ?>
                       <?= $full && !$isSelected ? 'disabled' : '' ?>>
            </td>
            <td>
                <label class="mb-0 <?= $full && !$isSelected ? 'text-muted' : '' ?>" for="role-<?= $sid ?>-<?= $rid ?>">
                    <?= h($role->name) ?>
                    <?php if ($role->is_core_official): ?>
                    <span class="badge text-bg-secondary ms-1" style="font-size:.7rem"><?= __('Official') ?></span>
                    <?php endif; ?>
                </label>
            </td>
            <td class="text-end pe-3 text-nowrap" id="slot-count-<?= $sid ?>-<?= $rid ?>">
                <span class="<?= $full && !$isSelected ? 'text-success fw-semibold' : 'text-muted' ?> small">
                    <?= $filled ?> / <?= $req ?>
                </span>
            </td>
            <td id="slot-bar-<?= $sid ?>-<?= $rid ?>">
                <div class="progress" style="height:6px">
                    <div class="progress-bar <?= $barClass ?>" style="width:<?= $pct ?>%"></div>
                </div>
                <?php if ($full && !$isSelected): ?>
                <span class="text-success" style="font-size:.7rem"><?= __('Full') ?></span>
                <?php else: ?>
                <span class="<?= $isSelected ? 'fw-semibold text-primary' : 'text-muted' ?>" style="font-size:.7rem">
                    <?= __('{0} open', $isSelected ? $avail - 1 : $avail) ?>
                </span>
                <?php endif; ?>
            </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
    </table>
    <?php endif; ?>

</div>
<?php endforeach; ?>
</div>

<?php endif; ?>

<div class="mb-3 mt-2">
    <?= $this->Form->control('comments', [
        'type' => 'textarea',
        'label' => __('Comments / Special Requests'),
        'value' => $comments,
        'id' => 'comments',
        'rows' => '3',
    ]) ?>
</div>

<div class="d-flex gap-2 mt-3">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
    </button>
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
        <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
    </button>
</div>
<?= $this->Form->end() ?>

<script>
(function () {
    // Server-side slot data: {sessionId: {roleId: {filled, required}}}
    const slotData = <?= json_encode(
        array_map(
            fn($sessSlots) => array_map(fn($s) => ['filled' => $s['filled'], 'required' => $s['required']], $sessSlots),
            $slotData
        )
    ) ?>;

    // Current selection per session (mirrors what will be submitted)
    const selected = {};
    <?php foreach ($sessions as $sess): ?>
    selected[<?= $sess->id ?>] = <?= json_encode((string)($assignments[$sess->id] ?? '')) ?>;
    <?php endforeach; ?>

    // ── Slot row renderer ────────────────────────────────────────────────────
    function renderSlot(sid, rid) {
        const data = slotData[sid]?.[rid];
        if (!data) return;

        const isSelected = selected[sid] === String(rid);
        const filled     = data.filled + (isSelected ? 1 : 0);
        const req        = data.required;
        const avail      = Math.max(0, req - filled);
        const pct        = req > 0 ? Math.min(100, Math.round(filled / req * 100)) : 0;
        const trulyFull  = data.filled >= data.required;   // based on DB count, not display
        const showFull   = trulyFull && !isSelected;

        const countEl = document.getElementById('slot-count-' + sid + '-' + rid);
        const barEl   = document.getElementById('slot-bar-'   + sid + '-' + rid);
        const rowEl   = document.getElementById('row-'        + sid + '-' + rid);
        const radio   = document.getElementById('role-'       + sid + '-' + rid);
        const label   = radio?.nextElementSibling;
        if (!countEl || !barEl || !rowEl) return;

        countEl.innerHTML = `<span class="${showFull ? 'text-success fw-semibold' : 'text-muted'} small">${filled} / ${req}</span>`;

        const barClass = pct >= 100 ? 'bg-success' : (pct >= 60 ? 'bg-warning' : 'bg-danger');
        let barHtml = `<div class="progress" style="height:6px"><div class="progress-bar ${barClass}" style="width:${pct}%"></div></div>`;
        if (showFull) {
            barHtml += `<span class="text-success" style="font-size:.7rem">${<?= json_encode(h(__('Full'))) ?>}</span>`;
        } else {
            const openClass = isSelected ? 'fw-semibold text-primary' : 'text-muted';
            barHtml += `<span class="${openClass}" style="font-size:.7rem">${avail} ${<?= json_encode(h(__('open'))) ?>}</span>`;
        }
        barEl.innerHTML = barHtml;

        rowEl.classList.toggle('table-primary', isSelected);
        if (radio) {
            radio.disabled = trulyFull && !isSelected;
        }
        if (label) label.classList.toggle('text-muted', showFull);
    }

    // ── Tab badge renderer ───────────────────────────────────────────────────
    function renderTabBadge(sid) {
        const sessData  = slotData[sid] ?? {};
        const hasSel    = selected[sid] !== '';
        let totalFilled = 0, totalRequired = 0;

        for (const [rid, s] of Object.entries(sessData)) {
            const isSelected = selected[sid] === String(rid);
            totalFilled   += s.filled + (isSelected ? 1 : 0);
            totalRequired += s.required;
        }

        const countBadge = document.getElementById('tab-count-' + sid);
        const checkBadge = document.getElementById('tab-check-' + sid);
        if (countBadge) countBadge.textContent = totalFilled + '/' + totalRequired;
        if (checkBadge) checkBadge.style.display = hasSel ? '' : 'none';
    }

    // ── Full session re-render ───────────────────────────────────────────────
    function renderSession(sid) {
        const sessData = slotData[sid] ?? {};
        for (const rid of Object.keys(sessData)) {
            renderSlot(sid, Number(rid));
        }
        renderTabBadge(sid);
    }

    // ── Click-to-deselect: mousedown fires before the browser changes state ──
    document.querySelectorAll('.vol-role-radio').forEach(radio => {
        radio.addEventListener('mousedown', function () {
            if (this.checked) {
                // Already selected — schedule a deselect after the click resolves
                const sid = Number(this.dataset.session);
                const rid = this.dataset.role;
                setTimeout(() => {
                    this.checked = false;
                    selected[sid] = '';
                    renderSession(sid);
                }, 0);
            }
        });

        radio.addEventListener('change', function () {
            if (this.checked) {
                const sid = Number(this.dataset.session);
                selected[sid] = this.dataset.role;
                renderSession(sid);
            }
        });
    });

    // Initial tab badge render (fills in the checkmark for pre-saved selections)
    <?php foreach ($sessions as $sess): ?>
    renderTabBadge(<?= $sess->id ?>);
    <?php endforeach; ?>
})();
</script>
