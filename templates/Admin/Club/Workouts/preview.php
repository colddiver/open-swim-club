<?php
/**
 * Workout preview fragment (AJAX) — used by the season-practice workout picker.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubWorkout $workout
 */
$data = json_decode((string)$workout->workout_json, true) ?: [];
?>
<div class="mb-2 d-flex flex-wrap gap-2 align-items-center">
    <span class="badge text-bg-primary"><?= h($workout->club_workout_type->name ?? '') ?></span>
    <span class="badge text-bg-secondary"><?= (int)$workout->distance ?> m</span>
    <span class="text-muted small ms-auto">#<?= (int)$workout->id ?></span>
</div>
<?php if (!empty($workout->description)): ?>
<div class="mb-3"><?= html_entity_decode($workout->description, ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></div>
<?php endif; ?>
<?= $this->element('workoutview', ['workoutData' => $data]) ?>
