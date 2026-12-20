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
 * @var bool   $hasRelays     Whether the meet has relays, which are the club's to enter
 * @var string $csrfToken
 */

$savedEvents  = $wizardData['step3']['session_event_ids'] ?? [];
$savedCombos  = $wizardData['step3']['combo_ids'] ?? [];

// What each event of the program is called, for the rules that name some.
$eventLabels = [];
foreach ($sessions as $session) {
    foreach ($session->meet_session_events ?? [] as $se) {
        if ($se->swim_event) {
            $eventLabels[(int)$se->swim_event_id] = $se->swim_event->label ?? "Event #{$se->id}";
        }
    }
}

// The rules as the server reads them (MeetRuleEngineService), which has the last word on submit:
// a rule's events are swim events, and a session rule that does not say which session is left out.
$rules = [];
foreach ($ruleGroups as $grp) {
    $session = $grp->scope === 'session' ? $grp->session_id : null;
    $isLimit = in_array($grp->rule_type, ['max_events', 'max_combos'], true) && $grp->max_allowed !== null;
    if ($grp->event_category === 'relay') {
        continue; // Relays are not chosen here.
    }
    if (($grp->scope === 'session' && $session === null) || (!$isLimit && $grp->rule_type !== 'exclusive')) {
        continue;
    }
    $named = [];
    foreach ($grp->meet_rule_items ?? [] as $item) {
        if ($item->item_type === 'session_event') {
            $named[] = (int)$item->item_id;
        }
    }
    $rules[] = [
        'id' => (int)$grp->id,
        'type' => $grp->rule_type,
        'session' => $session === null ? null : (int)$session,
        'category' => in_array($grp->event_category, ['individual', 'relay'], true) ? $grp->event_category : null,
        'events' => $named,
        'max' => $isLimit ? (int)$grp->max_allowed : null,
    ];
}

// One line for each limit, saying what it counts: the whole meet's above the tabs, a session's in its own.
$limits = function (?int $sessionId) use ($rules, $eventLabels): string {
    $html = '';
    foreach ($rules as $rule) {
        if ($rule['max'] === null || $rule['session'] !== $sessionId) {
            continue;
        }
        $whole = $sessionId === null;
        if ($rule['type'] === 'max_combos') {
            $what = $whole ? __('combos selected across all sessions') : __('combos selected in this session');
        } elseif ($rule['events']) {
            $names = implode(', ', array_intersect_key($eventLabels, array_flip($rule['events'])));
            $what = __('of these events: {0}', hd($names));
        } else {
            $what = match ($rule['category']) {
                'individual' => $whole
                    ? __('individual events across all sessions')
                    : __('individual events in this session'),
                'relay' => $whole ? __('relay events across all sessions') : __('relay events in this session'),
                default => $whole ? __('events selected across all sessions') : __('events selected in this session'),
            };
        }
        $badge = match ($rule['type'] === 'max_combos' ? null : $rule['category']) {
            'individual' => '<span class="badge text-bg-info me-1">' . __('Individual') . '</span>',
            'relay' => '<span class="badge text-bg-warning me-1">' . __('Relay') . '</span>',
            default => '',
        };
        $class = $whole ? 'alert-info py-2 mb-2' : 'alert-secondary py-1 mb-1';
        $html .= '<div class="alert ' . $class . ' small">' . $badge
            . '<strong id="rule-counter-' . $rule['id'] . '">0</strong> / ' . $rule['max'] . ' ' . $what . '</div>';
    }

    return $html;
};
?>
<p class="text-muted small mb-3">
    <?= __('Select the events you wish to enter for each session. You can leave the seed time blank (NT) if you have no previous time.') ?>
</p>

<form method="post" action="<?= h($wizardBase) ?>/3" id="event-form">
    <input type="hidden" name="_csrfToken" value="<?= h($csrfToken) ?>">

    <?php if (empty($sessions)): ?>
    <div class="alert alert-warning"><?= __('No sessions have been configured for this meet yet.') ?></div>
    <?php else: ?>

    <?php if ($hasRelays ?? false): ?>
    <p class="small text-muted mb-2">
        <i class="bi bi-people me-1" aria-hidden="true"></i>
        <?= __('This meet has relays. You do not enter them here: the teams are made up from the swimmers registered.') ?>
    </p>
    <?php endif; ?>

    <?= $limits(null) ?>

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
                <small class="ms-1 text-muted"><?= h($session->date->i18nFormat(IntlDateFormatter::MEDIUM)) ?></small>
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

            <?= $limits((int)$session->id) ?>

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
                $swimEventId = (int)$se->swim_event_id;
            ?>
            <div class="d-flex align-items-center gap-2 mb-2 event-row"
                 data-se-id="<?= $se->id ?>"
                 data-swim-event-id="<?= $swimEventId ?>"
                 data-session-id="<?= $session->id ?>"
                 data-is-relay="<?= $isRelay ? '1' : '0' ?>">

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

                <div id="excl-msg-<?= $se->id ?>" class="text-warning small d-none flex-shrink-0"
                     style="max-width:180px" aria-live="polite"></div>
            </div>
            <?php endforeach; ?>

            <?php if (!empty($session->event_notes)): ?>
            <div class="alert alert-light border mt-3 mb-0 small">
                <h4><i class="bi bi-info-circle me-1"></i><?= __('Notes') ?></h4>
                <?= $this->RichText->html($session->event_notes) ?>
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
    var RULES = <?= json_encode($rules) ?>;

    // The boxes a rule is about; with no events named, all those of its session and kind.
    function boxesOf(rule) {
        var sel = rule.type === 'max_combos' ? '.combo-check' : '.event-check';
        return Array.from(document.querySelectorAll(sel)).filter(function (cb) {
            if (rule.session !== null && parseInt(cb.dataset.sessionId) !== rule.session) { return false; }
            if (rule.type === 'max_combos') { return true; }
            if (rule.events.length && rule.events.indexOf(parseInt(cb.dataset.swimEventId)) === -1) { return false; }
            return !rule.category || (cb.dataset.isRelay === '1') === (rule.category === 'relay');
        });
    }

    function updateCounters() {
        RULES.forEach(function (rule) {
            var el = document.getElementById('rule-counter-' + rule.id);
            if (!el) { return; }
            var count = boxesOf(rule).filter(function (cb) { return cb.checked; }).length;
            el.textContent = count;
            var alertEl = el.closest('.alert');
            alertEl.classList.toggle('alert-danger',    count > rule.max);
            alertEl.classList.toggle('alert-info',      count <= rule.max && rule.session === null);
            alertEl.classList.toggle('alert-secondary', count <= rule.max && rule.session !== null);
        });
    }

    // With one event of a "pick one" rule chosen, the others cannot be. The same event in another
    // session is the same choice, and a box already ticked can always be unticked.
    function applyExclusions() {
        var excluded = new Set();
        RULES.forEach(function (rule) {
            if (rule.type !== 'exclusive') { return; }
            var boxes  = boxesOf(rule);
            boxes.forEach(function (cb) {
                var clash = boxes.some(function (other) {
                    return other.checked && other.dataset.swimEventId !== cb.dataset.swimEventId;
                });
                if (clash) { excluded.add(cb); }
            });
        });
        document.querySelectorAll('.event-check').forEach(function (cb) {
            var msg = document.getElementById('excl-msg-' + cb.dataset.seId);
            cb.disabled = excluded.has(cb) && !cb.checked;
            if (msg) {
                msg.textContent = excluded.has(cb) ? <?= json_encode(__('Excluded')) ?> : '';
                msg.classList.toggle('d-none', !excluded.has(cb));
            }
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
                    errEl.textContent = <?= json_encode(__('Use: ss.hh or m:ss.hh')) ?>;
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
        var seId = parseInt(cb.dataset.seId);

        // Seed time input toggle
        cb.addEventListener('change', function () {
            var wrap  = document.getElementById('seed-wrap-' + seId);
            var input = wrap ? wrap.querySelector('.seed-input') : null;
            if (input) {
                input.style.display = this.checked ? '' : 'none';
                input.disabled      = !this.checked;
                if (!this.checked) { input.value = ''; }
            }
            applyExclusions();
            updateCounters();
        });
    });
    document.querySelectorAll('.combo-check').forEach(function (cb) {
        cb.addEventListener('change', updateCounters);
    });

    // What was chosen before
    applyExclusions();
    updateCounters();
}());
</script>
