<?php
/**
 * Swimmer Registration Step 2: Event Selection
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \App\Model\Entity\Meet $meet
 * @var \Cake\ORM\ResultSet $sessionEvents
 * @var int $step
 * @var string $wizardBase
 */
$d = $wizardData['step2'] ?? [];

// Build lookup of previously selected entries: [meet_session_event_id => seed_time_raw]
$previousEntries = [];
foreach ($d['entries'] ?? [] as $entry) {
    $id = $entry['meet_session_event_id'] ?? null;
    if ($id) {
        $previousEntries[$id] = $entry['seed_time'] ?? '';
    }
}

// Group session events by session
$bySession = [];
foreach ($sessionEvents as $se) {
    $sessionId = $se->meet_session_id;
    $bySession[$sessionId]['session'] = $se->meet_session;
    $bySession[$sessionId]['events'][] = $se;
}
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post']) ?>

<p class="text-muted small"><?= __('Select the events you wish to enter. Enter your seed time in MM:SS.hh format, or leave blank / type NT for no time.') ?></p>

<?php if (empty($bySession)): ?>
<div class="alert alert-info"><?= __('No events have been scheduled for this meet yet.') ?></div>
<?php else: ?>

<?php $entryCounter = 0; ?>
<?php foreach ($bySession as $sessionId => $group): ?>
<?php $session = $group['session']; ?>
<div class="mb-4">
    <h6 class="fw-semibold border-bottom pb-1">
        <?= h($session->name ?? '') ?>
        <?php if (!empty($session->date)): ?>
        <span class="text-muted small fw-normal">(<?= h($session->date) ?>)</span>
        <?php endif; ?>
    </h6>
    <div class="row g-2">
    <?php foreach ($group['events'] as $se): ?>
    <?php
        $isChecked = isset($previousEntries[$se->id]);
        $seedRaw   = $previousEntries[$se->id] ?? '';
        $event     = $se->meet_event;
        $stroke    = $event->stroke ?? null;
        $label     = $event->distance . 'm ' . ($stroke->name ?? '') . (!empty($event->gender_id) ? ' (' . ($event->gender->name ?? $event->gender_id) . ')' : '');
    ?>
    <div class="col-12 col-md-6">
        <div class="border rounded p-2 d-flex align-items-start gap-2 event-entry-row<?= $isChecked ? ' bg-light-subtle' : '' ?>" id="erow-<?= $se->id ?>">
            <input type="checkbox" class="form-check-input mt-1 event-entry-check"
                   id="echk-<?= $se->id ?>"
                   onchange="toggleEntry(this, <?= $se->id ?>, <?= $entryCounter ?>)"
                   <?= $isChecked ? 'checked' : '' ?>>
            <div class="flex-grow-1">
                <label class="form-check-label small fw-semibold d-block" for="echk-<?= $se->id ?>">
                    <?php if (!empty($se->event_number)): ?>
                    <span class="badge text-bg-secondary me-1">#<?= h($se->event_number) ?></span>
                    <?php endif; ?>
                    <?= h($label) ?>
                    <?php if (!empty($se->is_open)): ?><span class="badge text-bg-info ms-1"><?= __('Open') ?></span><?php endif; ?>
                </label>

                <input type="hidden" name="entries[<?= $entryCounter ?>][meet_session_event_id]"
                       value="<?= $se->id ?>" <?= $isChecked ? '' : 'disabled' ?> class="entry-hidden-id">

                <div class="mt-1 entry-seed<?= $isChecked ? '' : ' d-none' ?>" id="eseed-<?= $se->id ?>">
                    <label class="form-label mb-0 small" for="etime-<?= $se->id ?>"><?= __('Seed Time') ?></label>
                    <input type="text" name="entries[<?= $entryCounter ?>][seed_time]"
                           id="etime-<?= $se->id ?>"
                           class="form-control form-control-sm"
                           style="max-width:120px"
                           value="<?= h($seedRaw) ?>"
                           placeholder="NT"
                           <?= $isChecked ? '' : 'disabled' ?>>
                    <div class="form-text"><?= __('MM:SS.hh or NT') ?></div>
                </div>
            </div>
        </div>
    </div>
    <?php $entryCounter++; ?>
    <?php endforeach; ?>
    </div>
</div>
<?php endforeach; ?>

<?php endif; ?>

<script>
function toggleEntry(chk, seId, counter) {
    const row    = document.getElementById('erow-' + seId);
    const seed   = document.getElementById('eseed-' + seId);
    const inputs = row.querySelectorAll('input[name^="entries[' + counter + ']"]');

    if (chk.checked) {
        seed.classList.remove('d-none');
        row.classList.add('bg-light-subtle');
        inputs.forEach(inp => inp.removeAttribute('disabled'));
    } else {
        seed.classList.add('d-none');
        row.classList.remove('bg-light-subtle');
        inputs.forEach(inp => { if (inp !== chk) inp.setAttribute('disabled', ''); });
    }
}
</script>

<div class="d-flex gap-2 mt-4">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
    </button>
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
        <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
    </button>
</div>
<?= $this->Form->end() ?>
