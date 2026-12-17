<?php
/**
 * Volunteer Registration Step 3: Review
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \App\Model\Entity\Meet $meet
 * @var \App\Model\Entity\MeetSession[] $sessions
 * @var \App\Model\Entity\MeetRole[] $roles
 * @var array<int,\App\Model\Entity\MeetRole> $rolesById
 * @var int $step
 * @var string $wizardBase
 */
$s1 = $wizardData['step1'] ?? [];
$s2 = $wizardData['step2'] ?? [];

$sessionMap  = [];
foreach ($sessions as $s) { $sessionMap[$s->id] = $s; }

$assignments = $s2['assignments'] ?? [];   // [sessionId] => roleId ('' = not available)

// Build a flat list of selected session+role pairs for display
$selectedAssignments = [];
foreach ($assignments as $sid => $rid) {
    if (!empty($rid) && isset($sessionMap[$sid]) && isset($rolesById[$rid])) {
        $selectedAssignments[] = [
            'session' => $sessionMap[$sid],
            'role'    => $rolesById[$rid],
        ];
    }
}
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post']) ?>

<p class="text-muted small"><?= __('Please review your information before submitting.') ?></p>

<!-- Personal info -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Your Information') ?></span>
        <a href="<?= h($wizardBase) ?>/1" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <div class="card-body py-2">
        <dl class="row small mb-0">
            <dt class="col-sm-4"><?= __('Name') ?></dt>
            <dd class="col-sm-8"><?= h(trim(($s1['first_name'] ?? '') . ' ' . ($s1['last_name'] ?? ''))) ?></dd>

            <dt class="col-sm-4"><?= __('Email') ?></dt>
            <dd class="col-sm-8"><?= h($s1['email'] ?? '—') ?></dd>

            <?php if (!empty($s1['phone'])): ?>
            <dt class="col-sm-4"><?= __('Phone') ?></dt>
            <dd class="col-sm-8"><?= h($s1['phone']) ?></dd>
            <?php endif; ?>

            <?php if (!empty($s1['city'])): ?>
            <dt class="col-sm-4"><?= __('City') ?></dt>
            <dd class="col-sm-8"><?= h($s1['city']) ?></dd>
            <?php endif; ?>
        </dl>
    </div>
</div>

<!-- Assignments -->
<div class="card mb-3">
    <div class="card-header d-flex align-items-center py-2">
        <span class="fw-semibold small"><?= __('Volunteer Assignments') ?></span>
        <a href="<?= h($wizardBase) ?>/2" class="btn btn-outline-secondary btn-sm ms-auto"><?= __('Edit') ?></a>
    </div>
    <div class="card-body py-2 small">
        <?php if (empty($selectedAssignments)): ?>
        <p class="text-muted mb-0"><?= __('No roles selected. You can still submit and be assigned later.') ?></p>
        <?php else: ?>
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Session') ?></th>
                    <th><?= __('Role') ?></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($selectedAssignments as $a): ?>
            <tr>
                <td><?= h($a['session']->name ?? '—') ?><?= !empty($a['session']->date) ? ' <span class="text-muted">(' . h(\Cake\I18n\Date::parse($a['session']->date)->i18nFormat(IntlDateFormatter::MEDIUM)) . ')</span>' : '' ?></td>
                <td><?= h($a['role']->name) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>

        <?php if (!empty($s2['comments'])): ?>
        <p class="mt-2 mb-1 fw-semibold"><?= __('Comments:') ?></p>
        <p class="mb-0"><?= nl2br(h($s2['comments'])) ?></p>
        <?php endif; ?>
    </div>
</div>

<div class="d-flex gap-2 mt-4">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
        <i class="bi bi-arrow-left"></i> <?= __('Back') ?>
    </button>
    <button type="submit" name="_wizard_action" value="submit" class="btn btn-success">
        <i class="bi bi-check-lg"></i> <?= __('Submit Volunteer Registration') ?>
    </button>
</div>
<?= $this->Form->end() ?>
