<?php
/**
 * The club's entry file for a meet somebody else hosts, and everything that would keep a swimmer
 * out of it.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var array<string, mixed> $plan  ClubEntryExport::plan()
 * @var array{count: int, total: float, names: list<string>} $owing  ClubEntryPayments::owing()
 * @var array<string, list<array{byClub: bool, sessions: list<array{session: string, when: string, entries: list<array{code: string, label: string, time: string}>}>}>> $events What each swimmer is entered in, by meet swimmer id
 * @var string $teamCode
 * @var string $teamName
 * @var string $contactName
 * @var string $contactPhone
 * @var list<array{field: string, label: string, current: string, proposed: string}> $differences
 * @var list<\App\Model\Entity\MeetFile> $meetFiles
 * @var list<\App\Model\Entity\MeetFile> $pastFiles
 */
use App\Service\GoverningBodyName;
use App\Service\MeetEntries\ClubEntryExport;

$this->assign('title', $title ?? '');

$reasonText = [
    ClubEntryExport::NO_ID => __('Missing: {0}', GoverningBodyName::numberLabel()),
    ClubEntryExport::NO_BIRTH_DATE => __('No date of birth'),
    ClubEntryExport::NO_GENDER => __('No gender (male or female)'),
];
$swimmerCount = count($plan['swimmers']);
$entryCount = count($plan['entries']);
$relayCount = count($plan['relays']);
$noIdCount = count(array_filter($plan['dropped'], fn($d) => in_array(ClubEntryExport::NO_ID, $d['reasons'], true)));
?>

<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'entry_files']) ?>

<?php if (!$meet->is_externally_hosted): ?>
<p class="text-muted">
    <?= __('The club hosts this meet. Other clubs’ entries arrive as entry files: each club’s sent to you, or every club’s together from whoever collected them.') ?>
    <?= $this->Html->link(__('How entry files work'), ['prefix' => false, 'plugin' => null, 'controller' => 'Help', 'action' => 'view', 'meet-entry-files']) ?>
</p>
<div class="card">
    <div class="card-header fw-semibold"><?= __('Entries from other clubs') ?></div>
    <div class="card-body">
        <p class="small mb-2">
            <?= __('An .sd3 file, or the zip a club’s team software makes (Hy-Tek, PoolQ, Splash). You will see what it holds before anything is imported. Importing a club again replaces what that club had: the file is its whole entry.') ?>
        </p>
        <?= $this->Form->create(null, ['url' => ['action' => 'previewEntries', $meet->id], 'type' => 'file']) ?>
        <div class="row g-2 align-items-end">
            <div class="col-sm-8">
                <?= $this->Form->control('entries_file', [
                    'type' => 'file',
                    'label' => __('Entry file'),
                    'accept' => '.sd3,.cl2,.zip',
                    'required' => true,
                ]) ?>
            </div>
            <div class="col-sm-4">
                <?= $this->Form->button(__('Show what it holds'), ['class' => 'btn btn-outline-primary mb-3']) ?>
            </div>
        </div>
        <?= $this->Form->end() ?>
    </div>
</div>
<?php return; ?>
<?php endif; ?>

<p class="text-muted">
    <?= __('The file below holds the swimmers you tick: members who registered here, and those the club entered. Send or upload it to whoever collects the entries — a governing body’s entry system, the meet manager or the host club; the meet package says which.') ?>
    <?= $this->Html->link(__('How entry files work'), ['prefix' => false, 'plugin' => null, 'controller' => 'Help', 'action' => 'view', 'meet-entry-files']) ?>
</p>

<div class="card mb-3" id="host-files">
    <div class="card-header fw-semibold"><?= __('The host’s files') ?></div>
    <div class="card-body">
        <p class="small mb-2">
            <?= __('The events file and the meet package, as you downloaded them; the host often publishes them separately, and a meet over several days can have one of each per day. Each events file gives this meet the host’s events under the host’s numbers, which the entry file has to quote: reading one adds and corrects events, it never removes one. A file already uploaded is refused; a new version of one is kept beside it until you say whether it replaces it.') ?>
        </p>
        <?= $this->Form->create(null, ['url' => ['action' => 'importEvents', $meet->id], 'type' => 'file']) ?>
        <?= $this->element('meet_files/dropzone', ['id' => 'entry-files-drop']) ?>
        <?= $this->Form->end() ?>
        <?= $this->element('meet_files/list', ['meetId' => (int)$meet->id, 'meetFiles' => $meetFiles, 'pastFiles' => $pastFiles]) ?>
    </div>
</div>

<?php if ($differences): ?>
<?php
// Ticked unless it is usually the club's own business: its deadline comes before the host's, and
// what it charges is its own. The file's deadline can also be out of date.
$unticked = ['deadline', 'swimmer_fee', 'event_fee'];
?>
<div class="card mb-3 border-warning">
    <div class="card-header d-flex align-items-center bg-warning-subtle">
        <span class="fw-semibold"><?= __('The host’s file says something else about this meet') ?></span>
        <?= $this->Form->postLink(__('Leave it as it is'), ['action' => 'dismissDetails', $meet->id], ['class' => 'btn btn-sm btn-outline-secondary ms-auto', 'block' => 'dismissDetails']) ?>
    </div>
    <div class="card-body">
        <p class="small mb-2">
            <?= __('Tick what this meet should take from the file. The deadline and fees are not ticked: the club’s deadline is usually earlier than the host’s, what it charges is its own, and a host that moves its deadline does not always make the file again.') ?>
        </p>
        <?= $this->Form->create(null, ['url' => ['action' => 'applyDetails', $meet->id]]) ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-2">
                <thead>
                    <tr>
                        <th scope="col" class="text-center"><?= __('Take it') ?></th>
                        <th scope="col"><?= __('Field') ?></th>
                        <th scope="col"><?= __('This meet') ?></th>
                        <th scope="col"><?= __('The host’s file') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($differences as $d): ?>
                    <tr>
                        <td class="text-center">
                            <input class="form-check-input" type="checkbox" name="fields[]" value="<?= h($d['field']) ?>"
                                   id="field-<?= h($d['field']) ?>" <?= in_array($d['field'], $unticked, true) ? '' : 'checked' ?>>
                        </td>
                        <td><label for="field-<?= h($d['field']) ?>"><?= h($d['label']) ?></label></td>
                        <td class="text-muted"><?= h($d['current']) ?></td>
                        <td class="fw-semibold"><?= h($d['proposed']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->Form->button(__('Update the meet'), ['class' => 'btn btn-primary btn-sm']) ?>
        <?= $this->Form->end() ?>
        <?= $this->fetch('dismissDetails') ?>
    </div>
</div>
<?php endif; ?>

<div class="row g-3 mb-3">
    <div class="col-sm-4">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <div class="fs-4 fw-bold"><?= $swimmerCount ?></div>
            <div class="text-muted small"><?= __('swimmers ticked for the file') ?></div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <div class="fs-4 fw-bold"><?= $entryCount ?></div>
            <div class="text-muted small"><?= __('individual entries') ?></div>
        </div></div>
    </div>
    <div class="col-sm-4">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body">
            <div class="fs-4 fw-bold"><?= $relayCount ?></div>
            <div class="text-muted small"><?= __('relay teams') ?></div>
        </div></div>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Enter a swimmer yourself') ?></span>
        <?= $this->Html->link(
            '<i class="bi bi-person-plus me-1" aria-hidden="true"></i>' . h(__('Enter a swimmer yourself')),
            ['action' => 'entries', $meet->id],
            ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escapeTitle' => false],
        ) ?>
    </div>
    <div class="card-body small">
        <?= __('Members who have not registered themselves can be entered here, event by event, with their seed times. For each one you say whether they have paid the club, have nothing to pay, or should get a link to pay by card.') ?>
    </div>
</div>

<?php if ($owing['count'] > 0): ?>
<div class="card border-warning mb-3">
    <div class="card-header d-flex align-items-center bg-warning-subtle">
        <span class="fw-semibold">
            <i class="bi bi-cash-coin me-1" aria-hidden="true"></i>
            <?= __n(
                '{0} swimmer the club entered has not paid yet',
                '{0} swimmers the club entered have not paid yet',
                $owing['count'],
                $owing['count'],
            ) ?>
        </span>
        <?= $this->Html->link(__('See who'), ['action' => 'entries', $meet->id], ['class' => 'btn btn-sm btn-outline-secondary ms-auto']) ?>
    </div>
    <div class="card-body small">
        <p class="mb-2"><?= h(implode(', ', $owing['names'])) ?>: <?= $this->Number->currency($owing['total']) ?>.</p>
        <p class="mb-0">
            <?= __('They are not ticked for the file below. Once the file is submitted, the club owes the host for every swimmer in it, whether or not they pay the club, and a host rarely refunds an entry after its deadline. Collect first if there is time, or tick them and take that risk for them.') ?>
        </p>
    </div>
</div>
<?php endif; ?>

<?php if ($plan['dropped']): ?>
<div class="card border-warning mb-3">
    <div class="card-header d-flex align-items-center bg-warning-subtle">
        <span class="fw-semibold">
            <i class="bi bi-exclamation-triangle me-1"></i>
            <?= __n(
                '{0} swimmer will be left out of the file',
                '{0} swimmers will be left out of the file',
                count($plan['dropped']),
                count($plan['dropped']),
            ) ?>
        </span>
    </div>
    <div class="card-body">
        <p class="small mb-3">
            <?= __('Whoever receives the file may refuse all of it when one swimmer fails their checks, so these are left out until they are fixed. Fix them here and the page will count them in, or enter them by hand once the file is accepted.') ?>
        </p>
        <?= $this->Form->create(null, ['url' => ['action' => 'saveIds', $meet->id]]) ?>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-2">
                <thead>
                    <tr>
                        <th><?= __('Swimmer') ?></th>
                        <th><?= __('Why') ?></th>
                        <th style="width: 14rem"><?= h(GoverningBodyName::numberLabel()) ?></th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($plan['dropped'] as $drop):
                    $swimmer = $drop['swimmer']; ?>
                    <tr>
                        <td>
                            <?= h(trim($swimmer->last_name . ', ' . $swimmer->first_name, ', ')) ?>
                            <?php if (!$drop['isMember']): ?>
                            <span class="badge text-bg-light border ms-1"><?= __('guest') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="small">
                            <?= h(implode(' · ', array_map(fn($r) => $reasonText[$r] ?? $r, $drop['reasons']))) ?>
                        </td>
                        <td>
                            <?php if (in_array(ClubEntryExport::NO_ID, $drop['reasons'], true)): ?>
                            <?= $this->Form->control('ids.' . $swimmer->id, [
                                'label' => false,
                                'templates' => ['inputContainer' => '{{content}}'],
                                'maxlength' => 20,
                                'autocomplete' => 'off',
                                'aria-label' => __('{0} for {1} {2}', GoverningBodyName::numberLabel(), $swimmer->first_name, $swimmer->last_name),
                            ]) ?>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <?php if (array_diff($drop['reasons'], [ClubEntryExport::NO_ID])): ?>
                            <?= $this->Html->link(
                                __('Edit swimmer'),
                                $this->Back->from('/admin/meet/swimmers/edit/' . $swimmer->id),
                                ['class' => 'btn btn-sm btn-outline-secondary'],
                            ) ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php if ($noIdCount > 0): ?>
        <p class="small text-muted mb-2">
            <?= __('This is the number the governing body knows the swimmer by. For a member it is also saved on their governing-body registration for this season, so the next meet does not ask again.') ?>
        </p>
        <?= $this->Form->button(__('Save IDs'), ['class' => 'btn btn-primary btn-sm']) ?>
        <?php endif; ?>
        <?= $this->Form->end() ?>
    </div>
</div>
<?php endif; ?>

<?php if ($plan['poolUnknown'] || $plan['unnumbered'] || $plan['unwritable'] || $plan['droppedRelays'] || $plan['incomplete'] || $plan['noTime'] > 0): ?>
<div class="card mb-3">
    <div class="card-header fw-semibold"><?= __('Also worth knowing') ?></div>
    <ul class="list-group list-group-flush small">
        <?php if ($plan['poolUnknown']): ?>
        <li class="list-group-item text-danger-emphasis">
            <?= __('Nothing here says how long the pool is, so the file will say short course metres. Set the course in the meet wizard if that is wrong.') ?>
        </li>
        <?php endif; ?>
        <?php if ($plan['unwritable']): ?>
        <li class="list-group-item">
            <?= __('An entry file has no code for the stroke of these events, so their entries are left out: {0}. Enter them with the host by hand.', implode(', ', $plan['unwritable'])) ?>
        </li>
        <?php endif; ?>
        <?php if ($plan['unnumbered']): ?>
        <li class="list-group-item">
            <?= __('These events have no event number, so their entries are left out: {0}. The number is the host’s, from their meet events file; add it in the meet wizard.', implode(', ', $plan['unnumbered'])) ?>
        </li>
        <?php endif; ?>
        <?php foreach ($plan['droppedRelays'] as $relay): ?>
        <li class="list-group-item"><?= __('Relay left out because one of its swimmers is: {0}', $relay) ?></li>
        <?php endforeach; ?>
        <?php if ($plan['incomplete']): ?>
        <li class="list-group-item">
            <?= __('Started registering here but never finished or paid, so not in the file:') ?>
            <?php foreach ($plan['incomplete'] as $i => $started): ?>
                <?= $i > 0 ? ', ' : '' ?>
                <?php if ($started->user_id !== null): ?>
                <?= $this->Html->link(
                    trim($started->first_name . ' ' . $started->last_name),
                    $this->Back->from('/admin/meet/entry-files/swimmer/' . $meet->id . '/' . $started->user_id),
                ) ?>
                <?php else: ?>
                <?= h(trim($started->first_name . ' ' . $started->last_name)) ?>
                <?php endif; ?>
            <?php endforeach; ?>
            <div class="text-muted mt-1">
                <?= __('Open a member to enter them for the club, with the events they had chosen, and ask them to pay or record that they did.') ?>
            </div>
        </li>
        <?php endif; ?>
        <?php if ($plan['noTime'] > 0): ?>
        <li class="list-group-item">
            <?= __n(
                '{0} entry has no seed time. Many meets refuse a no-time entry; check the meet package.',
                '{0} entries have no seed time. Many meets refuse a no-time entry; check the meet package.',
                $plan['noTime'],
                $plan['noTime'],
            ) ?>
        </li>
        <?php endif; ?>
    </ul>
</div>
<?php endif; ?>

<div class="card">
    <div class="card-header fw-semibold"><?= __('Download the entry file') ?></div>
    <div class="card-body">
        <?php if (!$plan['choices']): ?>
        <p class="text-muted mb-0"><?= __('There are no entries to put in a file yet.') ?></p>
        <?php else: ?>
        <?= $this->Form->create(null, ['url' => ['action' => 'download', $meet->id], 'id' => 'entry-file-form']) ?>
        <?= $this->Form->hidden('choose', ['value' => 1]) ?>
        <p class="small mb-2">
            <?= __('Tick who goes in the file. Swimmers who have paid, or have nothing to pay, are ticked; those who still owe the club are not. Whoever is ticked, the club owes the host for.') ?>
        </p>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-3" id="entry-file-swimmers">
                <thead>
                    <tr>
                        <th scope="col" class="text-center">
                            <input class="form-check-input" type="checkbox" id="entry-file-all"
                                   aria-label="<?= h(__('Tick everyone')) ?>">
                        </th>
                        <th scope="col"><?= __('Swimmer') ?></th>
                        <th scope="col"><?= __('Events entered') ?></th>
                        <th scope="col"><?= __('Entered by') ?></th>
                        <th scope="col"><?= __('Payment') ?></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($plan['choices'] as $choice):
                    $swimmer = $choice['swimmer'];
                    $id = (string)$swimmer->id;
                    $name = trim($swimmer->last_name . ', ' . $swimmer->first_name, ', ');
                    $isIn = in_array($id, $plan['included'], true); ?>
                    <tr>
                        <td class="text-center">
                            <input class="form-check-input entry-file-pick" type="checkbox" name="include[]"
                                   value="<?= h($id) ?>" id="include-<?= h($id) ?>" <?= $isIn ? 'checked' : '' ?>>
                        </td>
                        <td><label for="include-<?= h($id) ?>"><?= h($name) ?></label></td>
                        <td><?= $this->element('meet_entries/events_toggle', ['id' => $id, 'count' => $choice['events']]) ?></td>
                        <td class="small"><?= $choice['byClub'] ? __('the club') : __('themselves') ?></td>
                        <td>
                            <?php if ($choice['state'] === ClubEntryExport::PAID): ?>
                            <span class="badge text-bg-success"><?= __('Paid') ?></span>
                            <?php elseif ($choice['state'] === ClubEntryExport::FREE): ?>
                            <span class="badge text-bg-light border"><?= __('Nothing to pay') ?></span>
                            <?php elseif ($choice['state'] === ClubEntryExport::REFUNDED): ?>
                            <span class="badge text-bg-secondary"><?= __('Refunded') ?></span>
                            <?php else: ?>
                            <span class="badge text-bg-warning"><?= __('Owes {0}', $this->Number->currency($choice['owed'])) ?></span>
                            <?php if ($swimmer->user_id !== null): ?>
                            <?= $this->Html->link(
                                __('Collect'),
                                $this->Back->from('/admin/meet/entry-files/swimmer/' . $meet->id . '/' . $swimmer->user_id),
                                ['class' => 'small ms-1'],
                            ) ?>
                            <?php endif; ?>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?= $this->element('meet_entries/events_row', ['id' => $id, 'columns' => 5, 'lists' => $events[$id] ?? []]) ?>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?= $this->element('meet_entries/events_script') ?>
        <?php if ($plan['dropped']): ?>
        <p class="small text-muted mb-3">
            <?= __('Swimmers in the list of those left out above are not here: they cannot go in until they are fixed.') ?>
        </p>
        <?php endif; ?>
        <div class="row g-2">
            <div class="col-sm-3">
                <?= $this->Form->control('team_code', [
                    'label' => __('Team code'),
                    'value' => $teamCode,
                    'maxlength' => 6,
                    'required' => true,
                    'help' => __('The club’s code as the governing body knows it, without the province (such as RAC)'),
                ]) ?>
            </div>
            <div class="col-sm-5">
                <?= $this->Form->control('team_name', ['label' => __('Club name'), 'value' => $teamName, 'maxlength' => 30]) ?>
            </div>
            <div class="col-sm-2">
                <?= $this->Form->control('contact_name', ['label' => __('Contact'), 'value' => $contactName, 'maxlength' => 20]) ?>
            </div>
            <div class="col-sm-2">
                <?= $this->Form->control('contact_phone', ['label' => __('Phone'), 'value' => $contactPhone, 'maxlength' => 12]) ?>
            </div>
        </div>
        <?= $this->Form->button(
            '<i class="bi bi-download me-1"></i>' . h(__('Download the entry file')),
            ['class' => 'btn btn-primary', 'escapeTitle' => false],
        ) ?>
        <span class="ms-2 small text-muted" id="entry-file-count" aria-live="polite"></span>
        <?= $this->Form->end() ?>
        <script>
        (function () {
            const picks = Array.from(document.querySelectorAll('.entry-file-pick'));
            const all = document.getElementById('entry-file-all');
            const count = document.getElementById('entry-file-count');
            const one = <?= json_encode(__('{0} swimmer ticked')) ?>;
            const many = <?= json_encode(__('{0} swimmers ticked')) ?>;
            function update() {
                const n = picks.filter(p => p.checked).length;
                count.textContent = (n === 1 ? one : many).replace('{0}', n);
                all.checked = n === picks.length;
                all.indeterminate = n > 0 && n < picks.length;
            }
            all.addEventListener('change', () => { picks.forEach(p => { p.checked = all.checked; }); update(); });
            picks.forEach(p => p.addEventListener('change', update));
            update();
        })();
        </script>
        <?php endif; ?>
    </div>
</div>
