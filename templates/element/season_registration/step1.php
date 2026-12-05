<?php
/**
 * Step 1 — Welcome / intro. No input required; clicking Begin advances to step 2.
 *
 * @var \App\View\AppView $this
 * @var object $season
 * @var string $wizardBase
 * @var array  $wizardData
 * @var array  $stepTitles
 * @var int    $totalSteps
 */
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/1', 'id' => 'reg-step1']) ?>

<p class="mb-4">
    <?= __('Welcome! You are about to register for this season. The process takes just a few minutes and your progress is saved automatically at each step.') ?>
</p>

<!-- Step overview -->
<div class="mb-4">
    <p class="small fw-semibold text-muted text-uppercase mb-2"><?= __('Registration steps') ?></p>
    <ol class="list-group list-group-numbered list-group-flush border rounded">
        <?php foreach ($stepTitles as $i => $title): ?>
        <?php if ($i === 1) continue; ?>
        <li class="list-group-item py-2 small"><?= h($title) ?></li>
        <?php endforeach; ?>
    </ol>
</div>

<?php if (!empty($season->description)): ?>
<div class="alert alert-info py-2 small mb-4">
    <?= $season->description ?>
</div>
<?php endif; ?>

<?= $this->Form->hidden('_wizard_action', ['value' => 'next']) ?>
<button type="submit" class="btn btn-primary">
    <i class="bi bi-chevron-right me-1"></i>
    <?= __('Begin Registration') ?>
</button>

<?= $this->Form->end() ?>
