<?php
/**
 * Step 8: Review & Create / Review & Save
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var array $swimCourses
 * @var array $places
 * @var \Cake\ORM\ResultSet $swimEvents
 * @var \Cake\ORM\ResultSet $storeProducts
 * @var \Cake\ORM\ResultSet $meetRoles
 * @var int $step
 * @var string $wizardBase
 * @var array $configuredLocales
 * @var bool $isEditWizard  True when editing an existing meet (changes labels + hides widget section)
 * @var int|null $meetId    Set when editing
 */
$isEditWizard = $isEditWizard ?? false;
$s1 = $wizardData['step1'] ?? [];
$s2 = $wizardData['step2'] ?? [];
$s3 = $wizardData['step3'] ?? [];
$s4 = $wizardData['step4'] ?? [];   // Registration Rules
$s5 = $wizardData['step5'] ?? [];   // Volunteering
$s6 = $wizardData['step6'] ?? [];   // Store Products
$s7 = $wizardData['step7'] ?? [];   // Fees
$s8 = $wizardData['step8'] ?? [];   // Widget

$placesMap = is_array($places) ? $places : [];

// Build swim_event id → display label map
$eventsMap = [];
foreach ($swimEvents as $se) {
    $def = $se->swim_event_definition;
    $distance   = (int)$def->distance;
    $strokeName = $def->swim_stroke->name ?? '';
    $genderName = $se->swim_gender->name ?? $se->swim_gender_id;
    $relay      = !empty($def->is_relay) ? ' (' . __('Relay') . ')' : '';
    $eventsMap[$se->id] = $distance . ' m ' . $strokeName . $relay . ' — ' . $genderName;
}

// Build store products map
$productsMap = [];
foreach ($storeProducts as $p) {
    $productsMap[$p->id] = $p->name;
}

$ageRuleLabels = [
    'age_on_dec31'         => __('Age on December 31st'),
    'age_on_start_date'    => __('Age on start date'),
    'age_on_specific_date' => __('Age on specific date'),
];

$feeTypeLabels = [
    'base'        => __('Base (per swimmer)'),
    'per_event'   => __('Per Individual Event'),
    'per_relay'   => __('Per Relay Event'),
    'per_session' => __('Per Session'),
    'per_combo'   => __('Per Combo Entry'),
    'late'        => __('Late Registration'),
    'deck_entry'  => __('Deck Entry'),
    'spectator'   => __('Spectator'),
];

// Session → assigned event list
$sessionEvents = [];
foreach ($s3['assignments'] ?? [] as $a) {
    $si  = $a['session_index'] ?? null;
    $sei = $a['swim_event_id'] ?? null;
    if ($si !== null && $sei !== null) {
        $sessionEvents[$si][] = $a;
    }
}

$validSessions = [];
foreach ($s2['sessions'] ?? [] as $idx => $s) {
    $hasName = false;
    foreach ($s['_translations'] ?? [] as $t) {
        if (!empty($t['name'])) { $hasName = true; break; }
    }
    if ($hasName || !empty($s['date'])) {
        $validSessions[$idx] = $s;
    }
}

// Numbered session labels: "1-Prelims", "2-Finals"
$currentLocale = \Cake\I18n\I18n::getLocale();
$sessionLabels = [];
$sessionNum    = 1;
foreach ($validSessions as $idx => $s) {
    $name = $s['_translations'][$currentLocale]['name'] ?? null;
    if (empty($name)) {
        foreach ($s['_translations'] ?? [] as $t) {
            if (!empty($t['name'])) { $name = $t['name']; break; }
        }
    }
    $sessionLabels[$idx] = $sessionNum . '-' . ($name ?: __('Session {0}', $sessionNum));
    $sessionNum++;
}

// Build role name map for the Volunteering review section
$rolesMap = [];
foreach ($meetRoles as $role) {
    $rolesMap[$role->id] = $role->name;
}
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post']) ?>

<p class="text-muted small">
    <?= $isEditWizard
        ? __('Review the details below, then click "Save Changes" to apply your edits.')
        : __('Review the details below, then click "Create Meet" to finalize.') ?>
</p>

<!-- Step 1: Basic Info -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Basic Information') ?></span>
        <a href="<?= h($wizardBase) ?>/1" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <div class="card-body py-2">
        <dl class="row mb-0 small">
            <?php foreach ($configuredLocales as $rl): ?>
            <dt class="col-sm-4"><?= __('Name') ?> (<?= strtoupper(h($rl)) ?>)</dt>
            <dd class="col-sm-8"><?= h($s1['_translations'][$rl]['name'] ?? '—') ?></dd>
            <?php endforeach; ?>

            <dt class="col-sm-4"><?= __('Start') ?></dt>
            <dd class="col-sm-8"><?= h(str_replace('T', ' ', $s1['start_datetime'] ?? '') ?: '—') ?></dd>

            <dt class="col-sm-4"><?= __('End') ?></dt>
            <dd class="col-sm-8"><?= h(str_replace('T', ' ', $s1['end_datetime'] ?? '') ?: '—') ?></dd>

            <?php if (!empty($s1['registration_deadline'])): ?>
            <dt class="col-sm-4"><?= __('Registration Deadline') ?></dt>
            <dd class="col-sm-8"><?= h(str_replace('T', ' ', $s1['registration_deadline'])) ?></dd>
            <?php endif; ?>

            <?php if (!empty($s1['registration_change_deadline'])): ?>
            <dt class="col-sm-4"><?= __('Change Deadline') ?></dt>
            <dd class="col-sm-8"><?= h(str_replace('T', ' ', $s1['registration_change_deadline'])) ?></dd>
            <?php endif; ?>

            <?php if (!empty($s1['manager_name'])): ?>
            <dt class="col-sm-4"><?= __('Manager') ?></dt>
            <dd class="col-sm-8"><?= h($s1['manager_name']) ?><?= !empty($s1['manager_email']) ? ' &lt;' . h($s1['manager_email']) . '&gt;' : '' ?></dd>
            <?php endif; ?>

            <dt class="col-sm-4"><?= __('Age Rule') ?></dt>
            <dd class="col-sm-8">
                <?= h($ageRuleLabels[$s1['age_rule'] ?? 'age_on_dec31'] ?? $s1['age_rule']) ?>
                <?php if (($s1['age_rule'] ?? '') === 'age_on_specific_date' && !empty($s1['age_rule_date'])): ?>
                (<?= h($s1['age_rule_date']) ?>)
                <?php endif; ?>
            </dd>

            <?php if (!empty($s1['per_meet_sanction_fee'])): ?>
            <dt class="col-sm-4"><?= __('Sanction Fee') ?></dt>
            <dd class="col-sm-8">$<?= h(number_format((float)$s1['per_meet_sanction_fee'], 2)) ?></dd>
            <?php endif; ?>

            <?php if (!empty($s1['per_swimmer_fee'])): ?>
            <dt class="col-sm-4"><?= __('Per-Swimmer Fee') ?></dt>
            <dd class="col-sm-8">$<?= h(number_format((float)$s1['per_swimmer_fee'], 2)) ?></dd>
            <?php endif; ?>

            <dt class="col-sm-4"><?= __('Published') ?></dt>
            <dd class="col-sm-8">
                <?php if (!empty($s1['is_published'])): ?>
                <span class="badge text-bg-success"><?= __('Yes') ?></span>
                <?php else: ?>
                <span class="badge text-bg-secondary"><?= __('No') ?></span>
                <?php endif; ?>
            </dd>
        </dl>
    </div>
</div>

<!-- Step 2: Sessions -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Sessions ({0})', count($validSessions)) ?></span>
        <a href="<?= h($wizardBase) ?>/2" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <?php if (empty($validSessions)): ?>
    <div class="card-body py-2 text-muted small"><?= __('No sessions added.') ?></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th><?= __('Name') ?></th>
                    <th><?= __('Course') ?></th>
                    <th><?= __('Date') ?></th>
                    <th><?= __('Start') ?></th>
                    <th><?= __('End') ?></th>
                    <th><?= __('W/U') ?></th>
                    <th><?= __('Place') ?></th>
                    <th><?= __('Events') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($validSessions as $idx => $s): ?>
            <tr>
                <td><?= $idx + 1 ?></td>
                <?php
                $sName = '';
                foreach ($s['_translations'] ?? [] as $t) {
                    if (!empty($t['name'])) { $sName = $t['name']; break; }
                }
                ?>
                <td><?= h($sName ?: '—') ?></td>
                <td><?= h($swimCourses[($s['swim_course_id'] ?? '') ?: ($wizardData['step1']['swim_course_id'] ?? '')] ?? '—') ?></td>
                <td><?= h($s['date'] ?: '—') ?></td>
                <td><?= h($s['start_time'] ?: '—') ?></td>
                <td><?= h($s['end_time'] ?: '—') ?></td>
                <td><?= h(($s['warm_up_start_time'] ?: '') . ($s['warm_up_end_time'] ? '–' . $s['warm_up_end_time'] : '')) ?: '—' ?></td>
                <td><?= h($placesMap[$s['place_id'] ?? ''] ?? '—') ?></td>
                <td><?= count($sessionEvents[$idx] ?? []) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<!-- Step 3: Events -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Event Assignments ({0})', count($s3['assignments'] ?? [])) ?></span>
        <a href="<?= h($wizardBase) ?>/3" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <?php if (empty($sessionEvents)): ?>
    <div class="card-body py-2 text-muted small"><?= __('No events assigned.') ?></div>
    <?php else: ?>
    <div class="card-body py-2">
        <?php foreach ($validSessions as $idx => $s): ?>
        <?php if (!empty($sessionEvents[$idx])): ?>
        <p class="small fw-semibold mb-1"><?= h($sessionLabels[$idx]) ?></p>
        <ul class="list-unstyled mb-2 small ps-2">
            <?php foreach ($sessionEvents[$idx] as $a): ?>
            <li>
                <?php if (!empty($a['event_number'])): ?>
                <span class="badge text-bg-secondary me-1">#<?= h($a['event_number']) ?></span>
                <?php endif; ?>
                <?= h($eventsMap[$a['swim_event_id']] ?? __('Event #{0}', $a['swim_event_id'])) ?>
                <?php if (!empty($a['is_open'])): ?>
                <span class="badge text-bg-info ms-1"><?= __('Open') ?></span>
                <?php endif; ?>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<!-- Step 3 (Combos) -->
<?php
$allCombos = [];
foreach ($s3['combos'] ?? [] as $c) {
    $hasName = false;
    foreach ($c['_translations'] ?? [] as $t) {
        if (!empty($t['name'])) { $hasName = true; break; }
    }
    if ($hasName) {
        $allCombos[] = $c;
    }
}
?>
<?php if (!empty($allCombos)): ?>
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Combos ({0})', count($allCombos)) ?></span>
        <a href="<?= h($wizardBase) ?>/3" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <div class="card-body py-2">
        <?php foreach ($allCombos as $c):
            $name = '';
            foreach ($configuredLocales as $rl) {
                if (!empty($c['_translations'][$rl]['name'])) { $name = $c['_translations'][$rl]['name']; break; }
            }
            $eventCount = count(array_filter($c['swim_event_ids'] ?? []));
        ?>
        <div class="d-flex align-items-center gap-2 small mb-1">
            <i class="bi bi-collection text-primary"></i>
            <strong><?= h($name) ?></strong>
            <span class="text-muted">(<?= __n('{0} event', '{0} events', $eventCount, $eventCount) ?>)</span>
            <?php if (!empty($c['fee'])): ?>
            <span class="badge text-bg-secondary">$<?= h(number_format((float)$c['fee'], 2)) ?></span>
            <?php endif; ?>
        </div>
        <?php endforeach; ?>
    </div>
</div>
<?php endif; ?>

<!-- Step 4: Registration Rules -->
<?php $savedRules = array_values($s4['rules'] ?? []); ?>
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Registration Rules ({0})', count($savedRules)) ?></span>
        <a href="<?= h($wizardBase) ?>/4" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <?php if (empty($savedRules)): ?>
    <div class="card-body py-2 text-muted small"><?= __('No registration rules defined.') ?></div>
    <?php else: ?>
    <div class="card-body py-2">
        <ul class="list-unstyled mb-0 small">
        <?php
        $ruleTypeLabels = [
            'max_events' => __('Max Events'),
            'max_combos' => __('Max Combos'),
            'min_events' => __('Min Events'),
            'exclusive'  => __('Exclusive'),
        ];
        foreach ($savedRules as $rule):
            $scopeLabel = ($rule['scope'] ?? '') === 'session'
                ? ($sessionLabels[$rule['session_idx'] ?? -1] ?? __('Session'))
                : __('Entire Meet');
        ?>
        <li class="mb-1">
            <strong><?= h($ruleTypeLabels[$rule['rule_type'] ?? ''] ?? $rule['rule_type'] ?? '') ?></strong>
            &mdash; <?= h($scopeLabel) ?>
            <?php if (!empty($rule['max_allowed'])): ?>
            &mdash; <?= __('max: {0}', (int)$rule['max_allowed']) ?>
            <?php endif; ?>
            <?php if (!empty($rule['min_required'])): ?>
            &mdash; <?= __('min: {0}', (int)$rule['min_required']) ?>
            <?php endif; ?>
            <?php if (!empty($rule['description'])): ?>
            <span class="text-muted">(<?= h($rule['description']) ?>)</span>
            <?php endif; ?>
        </li>
        <?php endforeach; ?>
        </ul>
    </div>
    <?php endif; ?>
</div>

<!-- Step 5: Volunteering -->
<?php
$reqCount = 0;
foreach ($s5['requirements'] ?? [] as $sessionReqs) {
    foreach ($sessionReqs as $r) {
        if (!empty($r['enabled']) && (int)($r['count'] ?? 0) > 0) {
            $reqCount++;
        }
    }
}
?>
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Volunteering') ?></span>
        <a href="<?= h($wizardBase) ?>/5" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <?php if ($reqCount === 0): ?>
    <div class="card-body py-2 text-muted small"><?= __('No role requirements configured.') ?></div>
    <?php else: ?>
    <div class="card-body py-2 small">
        <?php foreach ($s5['requirements'] ?? [] as $sessionIdx => $roleMap): ?>
        <?php if (!isset($sessionLabels[$sessionIdx])) continue; ?>
        <p class="fw-semibold mb-1"><?= h($sessionLabels[$sessionIdx]) ?></p>
        <ul class="list-unstyled ps-2 mb-2">
            <?php foreach ($roleMap as $roleId => $r): ?>
            <?php if (empty($r['enabled']) || (int)($r['count'] ?? 0) < 1) continue; ?>
            <li>
                <i class="bi bi-person me-1 text-muted"></i>
                <?= h($rolesMap[$roleId] ?? __('Role #{0}', $roleId)) ?>
                <span class="badge text-bg-secondary ms-1"><?= (int)$r['count'] ?></span>
            </li>
            <?php endforeach; ?>
        </ul>
        <?php endforeach; ?>
    </div>
    <?php endif; ?>
</div>

<?php if (empty($s1['is_externally_hosted'])): // The club sells nothing at another club's meet. ?>
<!-- Step 6: Store Products -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Store Products') ?></span>
        <a href="<?= h($wizardBase) ?>/6" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <?php
        $regularIds = $s6['regular_product_ids'] ?? [];
        $groupIds   = $s6['group_product_ids']   ?? [];
        $deadline   = $s6['deadline']            ?? '';
    ?>
    <?php if (empty($regularIds) && empty($groupIds)): ?>
    <div class="card-body py-2 text-muted small"><?= __('No store products selected.') ?></div>
    <?php else: ?>
    <div class="card-body py-2 small">
        <?php if (!empty($regularIds)): ?>
        <div class="fw-semibold mb-1"><i class="bi bi-cart me-1"></i><?= __('Regular Orders') ?></div>
        <ul class="list-unstyled mb-2">
            <?php foreach ($regularIds as $pid): ?>
            <li class="ms-3"><?= h($productsMap[$pid] ?? __('Product #{0}', $pid)) ?></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <?php if (!empty($groupIds)): ?>
        <div class="fw-semibold mb-1"><i class="bi bi-people me-1"></i><?= __('Group Order') ?>
            <?php if ($deadline): ?>
            <span class="text-muted fw-normal ms-1">(<?= __('deadline:') ?> <?= h($deadline) ?>)</span>
            <?php endif; ?>
        </div>
        <ul class="list-unstyled mb-0">
            <?php foreach ($groupIds as $pid): ?>
            <li class="ms-3"><?= h($productsMap[$pid] ?? __('Product #{0}', $pid)) ?></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
    </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<!-- Step 7: Fees -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Fees') ?></span>
        <a href="<?= h($wizardBase) ?>/7" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <?php $validFees = array_filter($s7['fees'] ?? [], fn($f) => !empty($f['fee_type'])); ?>
    <?php if (empty($validFees)): ?>
    <div class="card-body py-2 text-muted small"><?= __('No fees configured.') ?></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 small">
            <thead class="table-light">
                <tr>
                    <th><?= __('Type') ?></th>
                    <th><?= __('Amount') ?></th>
                    <th><?= __('Label') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($validFees as $f): ?>
            <tr>
                <td><?= h($feeTypeLabels[$f['fee_type']] ?? $f['fee_type']) ?></td>
                <td><?= !empty($f['amount']) ? '$' . h(number_format((float)$f['amount'], 2)) : '—' ?></td>
                <td><?= h($f['label'] ?? '—') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<?php
// Build a default widget name from the first non-empty translation
$defaultWidgetName = '';
foreach ($configuredLocales as $rl) {
    if (!empty($s1['_translations'][$rl]['name'])) {
        $defaultWidgetName = $s1['_translations'][$rl]['name'];
        break;
    }
}
$createWidget   = !empty($s8['create_widget']);
$widgetName     = $s8['widget_name']      ?? $defaultWidgetName;
$widgetIsActive = isset($s8['widget_is_active']) ? !empty($s8['widget_is_active']) : true;
?>

<?php if (!$isEditWizard): ?>
<!-- Jumbotron Widget Option -->
<div class="card mb-3 border-info">
    <div class="card-header fw-semibold text-info-emphasis bg-info-subtle d-flex align-items-center gap-2">
        <i class="bi bi-layout-text-window-reverse"></i>
        <?= __('Jumbotron Widget (optional)') ?>
    </div>
    <div class="card-body">
        <div class="form-check mb-3">
            <input class="form-check-input" type="checkbox" name="create_widget" id="create-widget" value="1"
                   <?= $createWidget ? 'checked' : '' ?>>
            <label class="form-check-label fw-semibold" for="create-widget">
                <?= __('Create and publish a jumbotron widget for this meet') ?>
            </label>
            <div class="form-text">
                <?= __('Generates a hero section on your public site with the meet name, dates, and registration buttons. The widget reads live from the meet record — no need to update it separately if you edit the meet.') ?>
            </div>
        </div>
        <div id="widget-options" <?= $createWidget ? '' : 'style="display:none"' ?>>
            <div class="row g-3">
                <div class="col-md-8">
                    <label class="form-label small" for="widget-name"><?= __('Widget Name') ?></label>
                    <input type="text" name="widget_name" id="widget-name" class="form-control form-control-sm"
                           value="<?= h($widgetName) ?>" placeholder="<?= h($defaultWidgetName) ?>">
                    <div class="form-text"><?= __('Internal admin name — not shown publicly.') ?></div>
                </div>
                <div class="col-md-4 d-flex align-items-end pb-1">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="widget_is_active" id="widget-is-active" value="1"
                               <?= $widgetIsActive ? 'checked' : '' ?>>
                        <label class="form-check-label small" for="widget-is-active">
                            <?= __('Activate immediately') ?>
                        </label>
                    </div>
                </div>
            </div>
            <p class="small text-muted mt-3 mb-0">
                <i class="bi bi-info-circle me-1"></i>
                <?= __('The jumbotron will include:') ?>
                <strong><?= __('meet name') ?></strong>,
                <strong><?= __('dates') ?></strong>,
                <strong><?= __('registration deadline') ?></strong>,
                <?= __('a') ?> <strong><?= __('Register as Swimmer') ?></strong> <?= __('button, and a') ?>
                <strong><?= __('Volunteer') ?></strong> <?= __('button.') ?>
                <?= __('You can edit the HTML in') ?>
                <?= $this->Html->link(__('Admin > Widgets'), '/admin/widgets', ['class' => 'alert-link']) ?>
                <?= __('after creation.') ?>
            </p>
        </div>
    </div>
</div>

<script>
(function () {
    var cb      = document.getElementById('create-widget');
    var options = document.getElementById('widget-options');
    if (cb) cb.addEventListener('change', function () {
        options.style.display = this.checked ? '' : 'none';
    });
})();
</script>
<?php endif; // !$isEditWizard ?>

<div class="d-flex gap-2 mt-4">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
    </button>
    <?php if ($isEditWizard): ?>
    <button type="submit" name="_wizard_action" value="save" class="btn btn-success">
        <i class="bi bi-floppy me-1"></i> <?= __('Save Changes') ?>
    </button>
    <?php else: ?>
    <button type="submit" name="_wizard_action" value="create" class="btn btn-success">
        <i class="bi bi-check-lg"></i> <?= __('Create Meet') ?>
    </button>
    <?php endif; ?>
</div>
<?= $this->Form->end() ?>
