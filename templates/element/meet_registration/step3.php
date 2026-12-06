<?php
/**
 * Step 3 — Event Selection.
 *
 * One tab per session. Events are checkboxes with seed time inputs.
 * Rule counters and exclusion logic enforced client-side (warnings) and server-side (hard block).
 *
 * @var \App\View\AppView $this
 * @var object $meet
 * @var array  $sessions      MeetSession entities with nested MeetSessionEvents + MeetEventCombos
 * @var array  $ruleGroups    MeetRuleGroup entities with MeetRuleItems
 * @var array  $wizardData
 * @var string $wizardBase
 * @var int    $meetId
 * @var string $csrfToken
 */

$savedEvents  = $wizardData['step3']['session_event_ids'] ?? [];
$savedCombos  = $wizardData['step3']['combo_ids'] ?? [];

// Build rule maps for JS (supports event_category: null/all, individual, relay)
$maxMeet              = null;       // all events, meet scope
$maxMeetIndividual    = null;       // individual events only, meet scope
$maxMeetRelay         = null;       // relay events only, meet scope
$maxPerSession        = [];         // all events, per-session scope: sessionId => max
$maxPerSessionIndiv   = [];         // individual events, per-session scope
$maxPerSessionRelay   = [];         // relay events, per-session scope
$exclusionSets        = [];

foreach ($ruleGroups as $grp) {
    $seIds    = [];
    $category = $grp->event_category ?? null;  // null or 'all' = no filter

    foreach ($grp->meet_rule_items ?? [] as $item) {
        if ($item->item_type === 'session_event') {
            $seIds[] = (int)$item->item_id;
        }
    }

    if ($grp->max_allowed !== null) {
        $max = (int)$grp->max_allowed;
        if ($grp->scope === 'meet') {
            if ($category === 'individual') {
                $maxMeetIndividual = $max;
            } elseif ($category === 'relay') {
                $maxMeetRelay = $max;
            } else {
                $maxMeet = $max;
            }
        } elseif ($grp->scope === 'session' && $grp->session_id) {
            $sid = (int)$grp->session_id;
            if ($category === 'individual') {
                $maxPerSessionIndiv[$sid] = $max;
            } elseif ($category === 'relay') {
                $maxPerSessionRelay[$sid] = $max;
            } else {
                $maxPerSession[$sid] = $max;
            }
        }
    }

    // Exclusive rule (logic=NOT or logic=XOR with >1 item = can only pick one)
    if (in_array($grp->logic, ['NOT', 'XOR'], true) && count($seIds) > 1) {
        $exclusionSets[] = $seIds;
    }
}
?>
<p class="text-muted small mb-3">
    <?= __('Select the events you wish to enter for each session. You can leave the seed time blank (NT) if you have no previous time.') ?>
</p>

<form method="post" action="<?= h($wizardBase) ?>/3" id="event-form">
    <input type="hidden" name="_csrfToken" value="<?= h($csrfToken) ?>">

    <?php if (empty($sessions)): ?>
    <div class="alert alert-warning"><?= __('No sessions have been configured for this meet yet.') ?></div>
    <?php else: ?>

    <!-- Meet-level counters -->
    <?php if ($maxMeet !== null): ?>
    <div class="alert alert-info py-2 small mb-2" id="meet-counter-alert">
        <strong id="meet-counter">0</strong> / <?= $maxMeet ?> <?= __('events selected across all sessions') ?>
    </div>
    <?php endif; ?>
    <?php if ($maxMeetIndividual !== null): ?>
    <div class="alert alert-info py-2 small mb-2" id="meet-indiv-counter-alert">
        <span class="badge text-bg-info me-1"><?= __('Individual') ?></span>
        <strong id="meet-indiv-counter">0</strong> / <?= $maxMeetIndividual ?> <?= __('individual events across all sessions') ?>
    </div>
    <?php endif; ?>
    <?php if ($maxMeetRelay !== null): ?>
    <div class="alert alert-info py-2 small mb-2" id="meet-relay-counter-alert">
        <span class="badge text-bg-warning me-1"><?= __('Relay') ?></span>
        <strong id="meet-relay-counter">0</strong> / <?= $maxMeetRelay ?> <?= __('relay events across all sessions') ?>
    </div>
    <?php endif; ?>

    <!-- Exclusion warnings -->
    <div id="exclusion-warnings"></div>

    <!-- Tabs -->
    <ul class="nav nav-tabs mb-3" id="session-tabs" role="tablist">
        <?php foreach ($sessions as $si => $session): ?>
        <li class="nav-item" role="presentation">
            <button class="nav-link<?= $si === 0 ? ' active' : '' ?>"
                    id="tab-<?= $session->id ?>"
                    data-bs-toggle="tab"
                    data-bs-target="#panel-<?= $session->id ?>"
                    type="button" role="tab"
                    aria-controls="panel-<?= $session->id ?>"
                    aria-selected="<?= $si === 0 ? 'true' : 'false' ?>">
                <?= h($session->name ?? __('Session {0}', $si + 1)) ?>
                <?php if ($session->date): ?>
                <small class="ms-1 text-muted"><?= h($session->date->format('M j')) ?></small>
                <?php endif; ?>
            </button>
        </li>
        <?php endforeach; ?>
    </ul>

    <div class="tab-content">
        <?php foreach ($sessions as $si => $session): ?>
        <div class="tab-pane fade<?= $si === 0 ? ' show active' : '' ?>"
             id="panel-<?= $session->id ?>"
             role="tabpanel" aria-labelledby="tab-<?= $session->id ?>">

            <?php
            $sessMax       = $maxPerSession[$session->id]       ?? null;
            $sessMaxIndiv  = $maxPerSessionIndiv[$session->id]  ?? null;
            $sessMaxRelay  = $maxPerSessionRelay[$session->id]  ?? null;
            ?>
            <?php if ($sessMax !== null): ?>
            <div class="alert alert-secondary py-1 small mb-1">
                <span id="sess-counter-<?= $session->id ?>">0</span> / <?= $sessMax ?>
                <?= __('events selected in this session') ?>
            </div>
            <?php endif; ?>
            <?php if ($sessMaxIndiv !== null): ?>
            <div class="alert alert-secondary py-1 small mb-1">
                <span class="badge text-bg-info me-1"><?= __('Individual') ?></span>
                <span id="sess-indiv-counter-<?= $session->id ?>">0</span> / <?= $sessMaxIndiv ?>
                <?= __('individual events in this session') ?>
            </div>
            <?php endif; ?>
            <?php if ($sessMaxRelay !== null): ?>
            <div class="alert alert-secondary py-1 small mb-1">
                <span class="badge text-bg-warning me-1"><?= __('Relay') ?></span>
                <span id="sess-relay-counter-<?= $session->id ?>">0</span> / <?= $sessMaxRelay ?>
                <?= __('relay events in this session') ?>
            </div>
            <?php endif; ?>

            <?php if (!empty($session->meet_event_combos)): ?>
            <!-- Event Combos -->
            <h6 class="text-muted text-uppercase small fw-bold mt-2"><?= __('Event Combos') ?></h6>
            <?php foreach ($session->meet_event_combos as $combo): ?>
            <?php
                $comboItems = $combo->meet_event_combo_items ?? [];
                $comboLabel = hd($combo->name ?? "Combo #{$combo->id}");
                $comboFee   = $combo->fee ? $this->Number->currency($combo->fee) : null;
            ?>
            <div class="form-check mb-2 border rounded p-2 bg-light">
                <input class="form-check-input combo-check"
                       type="checkbox"
                       name="combos[<?= $session->id ?>][<?= $combo->id ?>]"
                       id="combo-<?= $combo->id ?>"
                       value="1"
                       data-session-id="<?= $session->id ?>"
                       data-combo-id="<?= $combo->id ?>"
                       <?= in_array($combo->id, $savedCombos, false) ? 'checked' : '' ?>>
                <label class="form-check-label" for="combo-<?= $combo->id ?>">
                    <strong><?= $comboLabel ?></strong>
                    <?php if ($comboFee): ?>
                    <span class="badge text-bg-secondary ms-1"><?= $comboFee ?></span>
                    <?php endif; ?>
                    <br>
                    <small class="text-muted">
                    <?php foreach ($comboItems as $ci): ?>
                        <?php
                        $se  = $ci->meet_session_event ?? null;
                        $evt = $se?->swim_event ?? null;
                        if ($evt): ?>
                        <?= hd($evt->label ?? "Event #{$se->id}") ?>&nbsp;
                        <?php endif; ?>
                    <?php endforeach; ?>
                    </small>
                </label>
            </div>
            <?php endforeach; ?>
            <hr>
            <?php endif; ?>

            <!-- Events -->
            <?php if (!empty($session->meet_session_events)): ?>
            <div class="d-flex align-items-center gap-2 mb-1 px-1 small text-muted fw-semibold">
                <span style="width:16px"></span><?php /* checkbox spacer */ ?>
                <span class="flex-grow-1"><?= __('Event') ?></span>
                <span class="flex-shrink-0 text-end" style="width:140px"><?= __('Seed time (e.g. 1:02.34 or NT)') ?></span>
            </div>
            <?php endif; ?>
            <?php foreach ($session->meet_session_events as $se): ?>
            <?php
                $event = $se->swim_event ?? null;
                if (!$event) { continue; }
                $def     = $event->swim_event_definition ?? null;
                $isRelay = !empty($def->is_relay);
                $label = hd($event->label ?? "Event #{$se->id}");
                $isSelected = in_array($se->id, $savedEvents, false);
                // Find saved seed time
                $seedTime = 'NT';
                if ($isSelected) {
                    $seedTime = $wizardData['step3']['seed_times'][$se->id] ?? 'NT';
                }
                // Exclusion targets use swim_event_id (matches item_id stored by rule builder)
                $swimEventId = (int)$se->swim_event_id;
                $exclusionTargets = [];
                foreach ($exclusionSets as $excSet) {
                    if (in_array($swimEventId, $excSet, true)) {
                        foreach ($excSet as $otherId) {
                            if ($otherId !== $swimEventId) {
                                $exclusionTargets[] = $otherId;
                            }
                        }
                    }
                }
            ?>
            <div class="d-flex align-items-center gap-2 mb-2 event-row"
                 data-se-id="<?= $se->id ?>"
                 data-swim-event-id="<?= $swimEventId ?>"
                 data-session-id="<?= $session->id ?>"
                 data-is-relay="<?= $isRelay ? '1' : '0' ?>"
                 data-exclusions="<?= h(json_encode($exclusionTargets)) ?>">

                <input class="form-check-input event-check flex-shrink-0 mt-0"
                       type="checkbox"
                       name="events[<?= $session->id ?>][<?= $se->id ?>]"
                       id="se-<?= $se->id ?>"
                       value="<?= $se->id ?>"
                       data-se-id="<?= $se->id ?>"
                       data-swim-event-id="<?= $swimEventId ?>"
                       data-session-id="<?= $session->id ?>"
                       data-is-relay="<?= $isRelay ? '1' : '0' ?>"
                       <?= $isSelected ? 'checked' : '' ?>>

                <label class="form-check-label flex-grow-1 d-flex align-items-center gap-1 flex-wrap" for="se-<?= $se->id ?>">
                    <?php if ($se->event_number): ?>
                    <span class="badge text-bg-secondary font-monospace">#<?= h($se->event_code) ?></span>
                    <?php endif; ?>
                    <?php if ($isRelay): ?>
                    <span class="badge text-bg-warning"><?= __('Relay') ?></span>
                    <?php else: ?>
                    <span class="badge text-bg-info"><?= __('Individual') ?></span>
                    <?php endif; ?>
                    <?= $label ?>
                </label>

                <div class="flex-shrink-0" style="width:140px" id="seed-wrap-<?= $se->id ?>">
                    <input type="text"
                           name="events[<?= $session->id ?>][<?= $se->id ?>]"
                           class="form-control form-control-sm seed-input font-monospace"
                           placeholder="NT"
                           value="<?= h($isSelected ? $seedTime : '') ?>"
                           aria-label="<?= h(__('Seed time for {0}', $label)) ?>"
                           autocomplete="off"
                           <?= $isSelected ? '' : 'disabled' ?>
                           style="display:<?= $isSelected ? '' : 'none' ?>">
                    <div class="invalid-feedback d-none seed-time-error" style="font-size:.7rem"></div>
                </div>

                <div id="excl-msg-<?= $swimEventId ?>" class="text-warning small d-none flex-shrink-0"
                     style="max-width:180px" aria-live="polite"></div>
            </div>
            <?php endforeach; ?>

            <?php if (!empty($session->event_notes)): ?>
            <div class="alert alert-light border mt-3 mb-0 small">
                <h4><i class="bi bi-info-circle me-1"></i><?= __('Notes') ?></h4>
                <?= $session->event_notes ?>
            </div>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>

    <?php endif; ?>

    <div class="d-flex gap-2 flex-wrap mt-4">
        <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> <?= __('Back') ?>
        </button>
        <button type="submit" name="_wizard_action" value="save_for_later" class="btn btn-outline-secondary">
            <i class="bi bi-floppy me-1"></i> <?= __('Save for Later') ?>
        </button>
        <button type="submit" name="_wizard_action" value="next" class="btn btn-primary ms-auto">
            <?= __('Continue') ?> <i class="bi bi-arrow-right ms-1"></i>
        </button>
    </div>
</form>

<script>
(function () {
    var MAX_MEET            = <?= json_encode($maxMeet) ?>;
    var MAX_MEET_INDIV      = <?= json_encode($maxMeetIndividual) ?>;
    var MAX_MEET_RELAY      = <?= json_encode($maxMeetRelay) ?>;
    var MAX_SESSION         = <?= json_encode($maxPerSession) ?>;
    var MAX_SESSION_INDIV   = <?= json_encode($maxPerSessionIndiv) ?>;
    var MAX_SESSION_RELAY   = <?= json_encode($maxPerSessionRelay) ?>;
    var EXCL_SETS           = <?= json_encode($exclusionSets) ?>;

    var exclWarningsEl  = document.getElementById('exclusion-warnings');

    function countSelected(sessionId, isRelay) {
        var sel = '.event-check:checked';
        if (sessionId !== undefined) sel += '[data-session-id="' + sessionId + '"]';
        if (isRelay === true)  sel += '[data-is-relay="1"]';
        if (isRelay === false) sel += '[data-is-relay="0"]';
        return document.querySelectorAll(sel).length;
    }

    function updateCounter(elId, count, max) {
        var el = document.getElementById(elId);
        if (!el) return;
        el.textContent = count;
        var alertEl = el.closest('.alert');
        if (alertEl && max !== null) {
            alertEl.classList.toggle('alert-danger',    count > max);
            alertEl.classList.toggle('alert-info',      count <= max);
            alertEl.classList.toggle('alert-secondary', false);
        }
    }

    function updateSessionCounter(elId, count, max) {
        var el = document.getElementById(elId);
        if (!el) return;
        el.textContent = count;
        var alertEl = el.closest('.alert');
        if (alertEl && max !== null) {
            alertEl.classList.toggle('alert-danger',    count > max);
            alertEl.classList.toggle('alert-secondary', count <= max);
        }
    }

    function updateCounters() {
        // Meet-wide counters
        updateCounter('meet-counter',       countSelected(), MAX_MEET);
        updateCounter('meet-indiv-counter', countSelected(undefined, false), MAX_MEET_INDIV);
        updateCounter('meet-relay-counter', countSelected(undefined, true),  MAX_MEET_RELAY);

        // Per-session counters
        var allSids = new Set(
            Object.keys(MAX_SESSION)
            .concat(Object.keys(MAX_SESSION_INDIV))
            .concat(Object.keys(MAX_SESSION_RELAY))
        );
        allSids.forEach(function (sid) {
            var numSid = parseInt(sid);
            updateSessionCounter('sess-counter-'       + sid, countSelected(numSid),         MAX_SESSION[sid]       || null);
            updateSessionCounter('sess-indiv-counter-' + sid, countSelected(numSid, false),   MAX_SESSION_INDIV[sid] || null);
            updateSessionCounter('sess-relay-counter-' + sid, countSelected(numSid, true),    MAX_SESSION_RELAY[sid] || null);
        });
    }

    function applyExclusions(changedSwimEventId, checked) {
        EXCL_SETS.forEach(function (set) {
            if (set.indexOf(changedSwimEventId) === -1) { return; }
            set.forEach(function (swimEventId) {
                if (swimEventId === changedSwimEventId) { return; }
                var cb  = document.querySelector('.event-check[data-swim-event-id="' + swimEventId + '"]');
                var msg = document.getElementById('excl-msg-' + swimEventId);
                if (!cb || !msg) { return; }

                if (checked) {
                    cb.disabled = true;
                    msg.textContent = '<?= addslashes(__('Excluded')) ?>';
                    msg.classList.remove('d-none');
                } else {
                    // Re-check if any other selected event in the set still excludes this one
                    var stillExcluded = set.some(function (otherId) {
                        if (otherId === swimEventId) { return false; }
                        var otherCb = document.querySelector('.event-check[data-swim-event-id="' + otherId + '"]');
                        return otherCb && otherCb.checked;
                    });
                    if (!stillExcluded) {
                        cb.disabled = false;
                        msg.classList.add('d-none');
                    }
                }
            });
        });
    }

    // ── Seed time validation ─────────────────────────────────────────────────
    // Accepted formats: ss.hh | m:ss.hh | mm:ss.hh  (hh = hundredths)
    var RE_WITH_MIN = /^(\d+):(\d{2})\.(\d{2})$/;
    var RE_SEC_ONLY = /^(\d{1,2})\.(\d{2})$/;

    function validateSeedTime(val) {
        val = val.trim().toUpperCase();
        if (val === '' || val === 'NT') { return { ok: true, norm: 'NT' }; }
        var m;
        m = val.match(RE_WITH_MIN);
        if (m) {
            var mins = parseInt(m[1], 10), secs = parseInt(m[2], 10), hh = parseInt(m[3], 10);
            if (secs >= 60) { return { ok: false }; }
            // Normalise: strip leading zero from minutes, keep zero-padded ss and hh
            return { ok: true, norm: mins + ':' + m[2] + '.' + m[3] };
        }
        m = val.match(RE_SEC_ONLY);
        if (m) {
            var secs = parseInt(m[1], 10);
            if (secs >= 60) { return { ok: false }; }
            return { ok: true, norm: m[1] + '.' + m[2] };
        }
        return { ok: false };
    }

    function attachSeedValidation(input) {
        var errEl = input.parentElement ? input.parentElement.querySelector('.seed-time-error') : null;

        function check() {
            var result = validateSeedTime(input.value);
            if (!result.ok) {
                input.classList.add('is-invalid');
                if (errEl) {
                    errEl.textContent = '<?= addslashes(__('Use: ss.hh or m:ss.hh')) ?>';
                    errEl.classList.remove('d-none');
                    errEl.classList.add('d-block');
                }
            } else {
                input.classList.remove('is-invalid');
                if (result.norm) { input.value = result.norm; }
                if (errEl) {
                    errEl.classList.add('d-none');
                    errEl.classList.remove('d-block');
                }
            }
        }

        input.addEventListener('blur', check);
        input.addEventListener('change', check);
    }

    document.querySelectorAll('.seed-input').forEach(attachSeedValidation);

    // Block form submit if any seed time is invalid
    var form = document.getElementById('event-form');
    if (form) {
        form.addEventListener('submit', function (e) {
            var invalid = false;
            document.querySelectorAll('.seed-input:not([disabled])').forEach(function (input) {
                if (!validateSeedTime(input.value).ok) { invalid = true; }
            });
            if (invalid) {
                e.preventDefault();
                document.querySelectorAll('.seed-input:not([disabled])').forEach(function (input) {
                    if (!validateSeedTime(input.value).ok) {
                        input.classList.add('is-invalid');
                    }
                });
            }
        });
    }

    document.querySelectorAll('.event-check').forEach(function (cb) {
        var seId         = parseInt(cb.dataset.seId);
        var swimEventId  = parseInt(cb.dataset.swimEventId);

        // Seed time input toggle
        cb.addEventListener('change', function () {
            var wrap  = document.getElementById('seed-wrap-' + seId);
            var input = wrap ? wrap.querySelector('.seed-input') : null;
            if (input) {
                input.style.display = this.checked ? '' : 'none';
                input.disabled      = !this.checked;
                if (!this.checked) { input.value = ''; }
            }
            applyExclusions(swimEventId, this.checked);
            updateCounters();
        });

        // Apply existing selections on load
        if (cb.checked) {
            applyExclusions(swimEventId, true);
        }
    });

    updateCounters();
}());
</script>
