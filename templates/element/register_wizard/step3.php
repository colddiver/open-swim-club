<?php
/**
 * Swimmer Registration Step 3: Review
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \App\Model\Entity\Meet $meet
 * @var \Cake\ORM\ResultSet $sessionEvents
 * @var int $step
 * @var string $wizardBase
 */
$s1 = $wizardData['step1'] ?? [];
$s2 = $wizardData['step2'] ?? [];

// Build session event lookup
$seMap = [];
foreach ($sessionEvents as $se) {
    $event  = $se->meet_event;
    $stroke = $event->stroke ?? null;
    $seMap[$se->id] = [
        'label'   => $event->distance . 'm ' . ($stroke->name ?? '') . (!empty($event->gender_id) ? ' (' . ($event->gender->name ?? $event->gender_id) . ')' : ''),
        'session' => $se->meet_session->name ?? '',
        'number'  => $se->event_number,
    ];
}

$selectedEntries = array_filter($s2['entries'] ?? [], fn($e) => !empty($e['meet_session_event_id']));

$genders = \Cake\ORM\TableRegistry::getTableLocator()->get('SwimGenders')->listForIndividuals();
$genderLabels = $genders;
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post']) ?>

<p class="text-muted small"><?= __('Please review your registration details before submitting.') ?></p>

<!-- Personal Info -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Your Information') ?></span>
        <a href="<?= h($wizardBase) ?>/1" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <div class="card-body py-2">
        <dl class="row small mb-0">
            <dt class="col-sm-4"><?= __('Name') ?></dt>
            <dd class="col-sm-8"><?= h(trim(($s1['first_name'] ?? '') . ' ' . ($s1['last_name'] ?? ''))) ?></dd>

            <dt class="col-sm-4"><?= __('Date of Birth') ?></dt>
            <dd class="col-sm-8"><?= h($s1['date_of_birth'] ?? '—') ?></dd>

            <dt class="col-sm-4"><?= __('Gender') ?></dt>
            <dd class="col-sm-8"><?= h($genderLabels[$s1['gender_id'] ?? ''] ?? '—') ?></dd>

            <dt class="col-sm-4"><?= __('Email') ?></dt>
            <dd class="col-sm-8"><?= h($s1['email'] ?? '—') ?></dd>

            <?php if (!empty($s1['club_name'])): ?>
            <dt class="col-sm-4"><?= __('Club') ?></dt>
            <dd class="col-sm-8"><?= h($s1['club_name']) ?><?= !empty($s1['club_code']) ? ' (' . h($s1['club_code']) . ')' : '' ?></dd>
            <?php endif; ?>
        </dl>
    </div>
</div>

<!-- Events -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Events ({0})', count($selectedEntries)) ?></span>
        <a href="<?= h($wizardBase) ?>/2" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <?php if (empty($selectedEntries)): ?>
    <div class="card-body py-2 text-muted small"><?= __('No events selected.') ?></div>
    <?php else: ?>
    <div class="table-responsive">
        <table class="table table-sm table-hover mb-0 small">
            <thead class="table-light">
                <tr>
                    <th>#</th>
                    <th><?= __('Session') ?></th>
                    <th><?= __('Event') ?></th>
                    <th><?= __('Seed Time') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($selectedEntries as $entry): ?>
            <?php $info = $seMap[$entry['meet_session_event_id']] ?? null; ?>
            <?php if (!$info) continue; ?>
            <tr>
                <td><?= !empty($info['number']) ? '#' . h($info['number']) : '—' ?></td>
                <td><?= h($info['session']) ?></td>
                <td><?= h($info['label']) ?></td>
                <td><?= h($entry['seed_time'] ?: 'NT') ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php endif; ?>
</div>

<div class="d-flex gap-2 mt-4">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
    </button>
    <button type="submit" name="_wizard_action" value="submit" class="btn btn-success">
        <i class="bi bi-check-lg"></i> <?= __('Submit Registration') ?>
    </button>
</div>
<?= $this->Form->end() ?>
