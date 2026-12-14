<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\Datasource\EntityInterface $session
 * @var \Cake\Datasource\EntityInterface[]|\Cake\Collection\CollectionInterface $stagedMeets
 * @var array $nearbyMeets       [staged_meet_id => Meet[]]
 * @var array $autoMatched       [staged_meet_id => meet_id] same name, same day
 * @var array<int, string> $ownClubCodes  Club codes whose times count for club records
 * @var \App\Service\Swim\SwimServiceInterface[] $availableServices
 */
$this->assign('title', __('Review Import — {0}', h($session->user->full_name ?? $session->user_id)));

$serviceId       = $session->service_identifier;
// Our own club codes, upper-cased. Empty means nobody has said which club is ours, so
// no meet can be judged as belonging to another club.
$ownCodes = array_map('strtoupper', $ownClubCodes);

function fmtCs(?int $cs): string {
    if ($cs === null) return '—';
    $m = intdiv($cs, 6000);
    $s = intdiv($cs % 6000, 100);
    $c = $cs % 100;
    return $m > 0 ? sprintf('%d:%02d.%02d', $m, $s, $c) : sprintf('%d.%02d', $s, $c);
}
?>

<div class="d-flex align-items-center mb-3 gap-2">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'),
        '/admin/swim/import-review',
        ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]) ?>
    <span class="text-muted small">
        <?= __('Submitted {0} · Service: {1} · External ID: {2}',
            h($session->created?->format('M j, Y')),
            h(strtoupper($serviceId)),
            h($session->external_id)) ?>
    </span>
</div>

<!-- ── Club association panel ────────────────────────────────────────────── -->
<?php $service = $availableServices[$serviceId] ?? null; ?>

<div class="card border-0 shadow-sm mb-4">
    <div class="card-body">
        <h6 class="fw-semibold"><?= __('What importing does') ?></h6>
        <p class="small text-muted mb-2">
            <?= __('Each meet below is matched to one already in the database, or created as a new meet. The times you leave ticked are then saved against this swimmer, and appear in their meet history and personal bests.') ?>
        </p>

        <?php if (empty($ownCodes)): ?>
            <div class="alert alert-warning small mb-0">
                <?= __('No club code is marked as ours, so times swum for another club cannot be told apart and will all count towards club records.') ?>
                <?= $this->Html->link(__('Set the club code'), '/admin/swim/service-clubs') ?>
            </div>
        <?php else: ?>
            <h6 class="fw-semibold mt-3"><?= __('Meets swum for another club') ?></h6>
            <p class="small text-muted mb-1">
                <?= __('This swimmer competed for a club other than ours at some of these meets. Our club\'s code is {0}. You have two choices, per meet:',
                    '<span class="font-monospace fw-semibold">' . h(implode(', ', $ownCodes)) . '</span>') ?>
            </p>
            <ul class="small text-muted mb-0">
                <li>
                    <?= __('<strong>Import them anyway</strong> — the swimmer sees their full history and their personal bests are correct. These times are marked as another club\'s, so they never appear on the club records board.') ?>
                </li>
                <li>
                    <?= __('<strong>Exclude them</strong> — nothing is saved, and the swimmer sees only the times they swam for us. Their personal bests will not include anything from before they joined.') ?>
                </li>
                <li>
                    <?= __('Excluding every time in a meet means the meet itself is not created. If another of our swimmers raced there, it will be created when their times are imported.') ?>
                </li>
            </ul>
        <?php endif; ?>
    </div>
</div>

<!-- ── Import form ───────────────────────────────────────────────────────── -->
<?= $this->Form->create(null, ['url' => '/admin/swim/import-review/approve/' . $session->id, 'method' => 'post']) ?>

<?php foreach ($stagedMeets as $sm):
    $meetClubCode = strtoupper(trim($sm->club_code ?? ''));
    // A mismatch is a code we hold that is not one of ours. With no own code recorded,
    // or no code on the meet, there is nothing to judge.
    $clubMismatch = $ownCodes !== [] && $meetClubCode !== '' && !in_array($meetClubCode, $ownCodes, true);
    $autoMatchId  = $autoMatched[$sm->id] ?? null;
    $stagedTimes  = $sm->staged_swim_time_entries ?? [];
    $allRejected  = $stagedTimes !== [] && !array_filter($stagedTimes, fn($e) => !$e->is_rejected);
?>
<div class="card mb-3<?= $clubMismatch ? ' border-warning' : '' ?>">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= h($sm->proposed_name) ?></span>
        <div class="d-flex align-items-center gap-2 ms-auto">
            <?php if ($meetClubCode): ?>
            <span class="badge <?= $clubMismatch ? 'text-bg-warning' : 'text-bg-secondary' ?>"
                  title="<?= $clubMismatch
                      ? h(__('Swum for {0}, not for us — these times will not count towards club records', $meetClubCode))
                      : h(__('Swum for us')) ?>">
                <i class="bi bi-shield<?= $clubMismatch ? '-exclamation' : '' ?> me-1"></i><?= h($meetClubCode) ?>
            </span>
            <?php endif; ?>
            <span class="text-muted small">
                <?= h($sm->start_date?->format('M j, Y') ?? __('No date')) ?>
                <?php if ($sm->proposed_location): ?>
                    · <?= h($sm->proposed_location) ?>
                <?php endif; ?>
            </span>
        </div>
    </div>
    <div class="card-body">

        <?php if ($sm->status === 'matched' && $sm->matched_meet_id): ?>
            <div class="alert alert-success py-2 small mb-2">
                <i class="bi bi-check-circle-fill"></i>
                <?= __('Auto-matched to meet #{0}', $sm->matched_meet_id) ?>
            </div>
            <input type="hidden" name="meet[<?= $sm->id ?>][action]" value="match">
            <input type="hidden" name="meet[<?= $sm->id ?>][meet_id]" value="<?= $sm->matched_meet_id ?>">

        <?php else: ?>
            <div class="alert alert-warning py-2 small mb-3">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <?= __('No automatic match found. Select an existing meet or create a new one.') ?>
            </div>

            <?php $nearby = $nearbyMeets[$sm->id] ?? []; ?>
            <div class="mb-2">
                <label class="form-label fw-semibold small"><?= __('Action') ?></label>
                <div class="d-flex gap-2 flex-wrap align-items-center">
                    <div class="form-check">
                        <input class="form-check-input meet-action-radio" type="radio"
                            name="meet[<?= $sm->id ?>][action]" value="create_new"
                            id="action-new-<?= $sm->id ?>"
                            <?= $autoMatchId === null ? 'checked' : '' ?>>
                        <label class="form-check-label" for="action-new-<?= $sm->id ?>">
                            <?= __('Create new meet') ?>
                        </label>
                        <div class="form-text mt-0" style="font-size:.75rem">
                            <?php // The importer resolves the times first and only creates a meet
                                  // when one survives, so say so rather than leaving it to be guessed. ?>
                            <?= __('Only created if you keep at least one time below.') ?>
                        </div>
                    </div>
                    <?php if (!empty($nearby)): ?>
                    <div class="form-check">
                        <input class="form-check-input meet-action-radio" type="radio"
                            name="meet[<?= $sm->id ?>][action]" value="match"
                            id="action-match-<?= $sm->id ?>"
                            <?= $autoMatchId !== null ? 'checked' : '' ?>>
                        <label class="form-check-label" for="action-match-<?= $sm->id ?>">
                            <?= __('Match to existing') ?>
                        </label>
                        <?php if ($autoMatchId !== null): ?>
                            <div class="form-text mt-0" style="font-size:.75rem">
                                <i class="bi bi-check-circle text-success"></i>
                                <?= __('Recognised: same name, same day. Change it if that is wrong.') ?>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <?php if (!empty($nearby)): ?>
            <div class="mb-0" id="match-select-<?= $sm->id ?>">
                <label class="form-label small"><?= __('Nearby meets (±3 days)') ?></label>
                <select name="meet[<?= $sm->id ?>][meet_id]" class="form-select form-select-sm">
                    <option value=""><?= __('— Select —') ?></option>
                    <?php foreach ($nearby as $nm): ?>
                    <option value="<?= $nm->id ?>"<?= (int)$nm->id === (int)$autoMatchId ? ' selected' : '' ?>>
                        <?= h($nm->name) ?> (<?= h($nm->start_datetime?->format('M j, Y') ?? '') ?>)
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        <?php endif; ?>

        <?php if (!empty($sm->staged_swim_time_entries)): ?>
        <div class="mt-3">
            <div class="d-flex justify-content-between align-items-center mb-1">
                <span class="small fw-semibold text-muted">
                    <?= __('Time entries') ?>
                    <span class="badge text-bg-light text-dark ms-1"><?= count($sm->staged_swim_time_entries) ?></span>
                </span>
                <?php if ($clubMismatch): ?>
                <span class="d-flex align-items-center gap-2">
                    <span class="text-muted" style="font-size:.75rem">
                        <?= __('Swum for {0}. Keep them for the swimmer\'s own history, or:', h($meetClubCode)) ?>
                    </span>
                    <button type="button" class="btn btn-xs btn-outline-warning py-0 px-2"
                            style="font-size:0.75rem"
                            onclick="setMeetImport(<?= $sm->id ?>, false)">
                        <i class="bi bi-x-circle me-1"></i><?= __('Skip all of this meet') ?>
                    </button>
                </span>
                <?php endif; ?>
            </div>
            <table class="table table-sm table-hover mb-0" style="font-size:0.82rem">
                <thead class="table-light">
                    <tr>
                        <th style="width:34px" class="text-center">
                            <?php // Ticked means import. The form posts what to keep, not
                                  // what to drop, so the box reads the way it looks. ?>
                            <input type="checkbox" class="form-check-input meet-check-all"
                                   data-meet="<?= $sm->id ?>"
                                   title="<?= h(__('Import all / none')) ?>"
                                   <?= $allRejected ? '' : 'checked' ?>>
                        </th>
                        <th><?= __('Event') ?></th>
                        <th><?= __('Course') ?></th>
                        <th class="text-end"><?= __x('swim', 'Time') ?></th>
                        <th class="text-end"><?= __x('ranking', 'Place') ?></th>
                        <th style="width:7.5rem"><?= __('Will be') ?></th>
                        <th><?= __('Note') ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($sm->staged_swim_time_entries as $se): ?>
                    <?php $willImport = !$se->is_rejected; ?>
                    <tr class="entry-row<?= $willImport ? '' : ' table-danger' ?>" data-meet="<?= $sm->id ?>">
                        <td class="text-center align-middle">
                            <input type="checkbox"
                                   class="form-check-input entry-import-cb"
                                   name="import[<?= $se->id ?>]"
                                   value="1"
                                   <?= $willImport ? 'checked' : '' ?>
                                   aria-label="<?= h(__('Import this time')) ?>">
                        </td>
                        <td><?= h($se->raw_event_string) ?></td>
                        <td><?= h($se->course) ?></td>
                        <td class="text-end font-monospace"><?= fmtCs($se->time) ?></td>
                        <td class="text-end"><?= $se->place ?? '—' ?></td>
                        <td>
                            <?php // Spelled out per row, because a tick box alone left people
                                  // guessing which way round it read. ?>
                            <span class="badge entry-outcome <?= $willImport ? 'text-bg-success' : 'text-bg-danger' ?>">
                                <?= $willImport ? __('Import') : __('Skip') ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($se->invalid_reason_code): ?>
                            <span class="badge text-bg-warning" title="<?= h(__('The service recorded no valid time')) ?>">
                                <?= h($se->invalid_reason_code) ?>
                            </span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>

    </div>
</div>
<?php endforeach; ?>

<div class="d-flex gap-2 mt-3">
    <button type="submit" class="btn btn-success">
        <i class="bi bi-check-lg"></i> <?= __('Approve & Import') ?>
    </button>
    <?= $this->Form->end() ?>
    <?= $this->Form->postLink(
        '<i class="bi bi-x-circle"></i> ' . __('Reject'),
        '/admin/swim/import-review/reject/' . $session->id,
        ['class' => 'btn btn-outline-danger', 'escape' => false,
         'confirm' => __('Reject and discard this import session?')]
    ) ?>
</div>

<script>
const IMPORT_LABEL = <?= json_encode(__('Import')) ?>;
const SKIP_LABEL   = <?= json_encode(__('Skip')) ?>;
const CSRF_TOKEN  = '<?= $this->request->getAttribute('csrfToken') ?>';
const SERVICE_ID  = '<?= h($serviceId) ?>';

// ── Meet action radios ────────────────────────────────────────────────────
(function () {
    document.querySelectorAll('.meet-action-radio').forEach(function (radio) {
        radio.addEventListener('change', function () {
            var parts = this.name.match(/meet\[(\d+)\]/);
            if (!parts) return;
            var sel = document.getElementById('match-select-' + parts[1]);
            if (sel) sel.style.display = (this.value === 'match') ? '' : 'none';
        });
    });
    document.querySelectorAll('.meet-action-radio[value="create_new"]:checked').forEach(function (r) {
        var parts = r.name.match(/meet\[(\d+)\]/);
        if (!parts) return;
        var sel = document.getElementById('match-select-' + parts[1]);
        if (sel) sel.style.display = 'none';
    });
}());

// ── Entry reject checkboxes — select-all per meet ────────────────────────
document.querySelectorAll('.meet-check-all').forEach(function (cb) {
    cb.addEventListener('change', function () {
        setMeetImport(this.dataset.meet, cb.checked);
    });
});

// One place decides how a row looks, so the badge, the tint and the header box can
// never disagree about whether a time is being imported.
function paintRow(row) {
    var cb = row.querySelector('.entry-import-cb');
    var badge = row.querySelector('.entry-outcome');
    if (!cb || !badge) return;
    row.classList.toggle('table-danger', !cb.checked);
    badge.classList.toggle('text-bg-success', cb.checked);
    badge.classList.toggle('text-bg-danger', !cb.checked);
    badge.textContent = cb.checked ? IMPORT_LABEL : SKIP_LABEL;
}

function setMeetImport(meetId, importing) {
    document.querySelectorAll('tr.entry-row[data-meet="' + meetId + '"]').forEach(function (row) {
        var cb = row.querySelector('.entry-import-cb');
        if (cb) { cb.checked = importing; paintRow(row); }
    });
    var head = document.querySelector('.meet-check-all[data-meet="' + meetId + '"]');
    if (head) { head.checked = importing; }
}

document.querySelectorAll('.entry-import-cb').forEach(function (cb) {
    cb.addEventListener('change', function () { paintRow(cb.closest('tr')); });
});

// ── Club search ───────────────────────────────────────────────────────────
// The club search that lived here moved to the Club Codes tab, which is where the
// club a service knows us by is configured. This screen only reports mismatches.
</script>
