<?php
/**
 * What importing an entry file into a hosted meet would do, club by club, before it is done.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var string $fileName
 * @var array{name: string, start: \Cake\I18n\Date|null} $fileMeet
 * @var array<string, array<string, mixed>> $summary  HostedEntriesImport::preview()
 */
$this->assign('title', $title ?? '');
$total = array_sum(array_column($summary, 'entries'));
$swimmers = array_sum(array_column($summary, 'swimmers'));
?>

<?= $this->element('meet_management/nav', ['meet' => $meet, 'active' => 'entry_files']) ?>

<div class="card mb-3">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= h($fileName) ?></span>
        <span class="ms-auto text-muted small">
            <?= h(trim($fileMeet['name'] . ' ' . ($fileMeet['start']?->i18nFormat(\IntlDateFormatter::MEDIUM) ?? ''))) ?>
        </span>
    </div>
    <div class="card-body">
        <p class="mb-0">
            <?= __('{0} entries for {1} swimmers from {2} clubs.', $total, $swimmers, count($summary)) ?>
        </p>
    </div>
</div>

<?php foreach ($summary as $team): ?>
<div class="card mb-3">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= h($team['name'] ?: $team['code']) ?></span>
        <span class="badge text-bg-secondary ms-2"><?= h($team['code']) ?></span>
        <span class="ms-auto small text-muted">
            <?= __('{0} swimmers ({1} new), {2} entries, {3} relays', $team['swimmers'], $team['newSwimmers'], $team['entries'], $team['relays']) ?>
        </span>
    </div>
    <?php
    $notes = [];
    if ($team['unknownEvents']) {
        $notes[] = ['danger', __('Event numbers this meet does not have, so those entries are skipped: {0}. Is the file for this meet?', implode(', ', $team['unknownEvents']))];
    }
    if ($team['mismatched']) {
        $notes[] = ['warning', __('The file’s stroke for these events is not this meet’s: {0}. Check the file is for this meet before importing.', implode(', ', $team['mismatched']))];
    }
    if ($team['otherCourse']) {
        $notes[] = ['warning', __('Seed times for these events were swum in a pool of another length: {0}. They are imported as they are, not converted, so check them before seeding heats.', implode(', ', $team['otherCourse']))];
    }
    if ($team['noId']) {
        $notes[] = ['warning', __('No registration number in the file for: {0}. Their results cannot go back to the governing body until they have one.', implode(', ', $team['noId']))];
    }
    foreach ($team['ruleProblems'] as $name => $problems) {
        $notes[] = ['warning', __('{0}: {1}', $name, implode(' ', $problems))];
    }
    ?>
    <?php if ($notes): ?>
    <ul class="list-group list-group-flush small">
        <?php foreach ($notes as [$level, $text]): ?>
        <li class="list-group-item list-group-item-<?= h($level) ?>"><?= h($text) ?></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
</div>
<?php endforeach; ?>

<div class="d-flex gap-2">
    <?= $this->Form->postButton(
        __('Import these entries'),
        ['action' => 'applyEntries', $meet->id],
        ['class' => 'btn btn-primary'],
    ) ?>
    <?= $this->Html->link(__('Cancel'), ['action' => 'index', $meet->id], ['class' => 'btn btn-outline-secondary']) ?>
</div>
