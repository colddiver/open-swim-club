<?php
/**
 * Workout builder form element — Bootstrap 5, CakePHP 5.
 * Must be rendered inside a <form class="workout-form">.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubWorkout $workout  (from view scope)
 */

use App\Service\Workouts\WorkoutFormat;

$sections = [
    'warmup'   => __('Warm Up'),
    'mainset'  => __('Main Set'),
    'cooldown' => __('Cool Down'),
];

$raw       = $workout->workout_json ?? null;
$initData  = is_string($raw) ? (json_decode($raw, true) ?? []) : ($raw ?? []);
$initJson  = json_encode($initData, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
?>

<!-- Serialised on submit by workout.js -->
<input type="hidden" name="workout_json" id="workout-json-data">

<div class="mb-2 d-flex justify-content-end">
    <span class="text-muted small"><?= __('Total distance:') ?> <strong id="wo-total-distance">0 m</strong></span>
</div>

<?php foreach ($sections as $sectionKey => $sectionLabel): ?>
<div class="card mb-3" data-section="<?= $sectionKey ?>">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= $sectionLabel ?></span>
        <div class="ms-auto d-flex align-items-center gap-2">
            <span class="badge text-bg-secondary wo-section-distance">0 m</span>
            <button type="button" class="btn btn-sm btn-outline-primary wo-add-series">
                <i class="bi bi-plus-lg"></i> <?= __('Add Series') ?>
            </button>
        </div>
    </div>
    <div class="card-body p-2">
        <div class="wo-series-list"></div>
        <p class="text-muted small mb-0 wo-empty-msg">
            <?= __('No series yet — click "Add Series" to begin.') ?>
        </p>
    </div>
</div>
<?php endforeach; ?>

<?php $this->append('script') ?>
<script>
window.workoutInitData = <?= $initJson ?>;
</script>
<?php $this->end() ?>
<?= $this->element('script_text', ['words' => array_combine(WorkoutFormat::STROKES, WorkoutFormat::strokeNames())
    + array_combine(WorkoutFormat::MODIFIERS, WorkoutFormat::modifierNames())
    + array_combine(WorkoutFormat::PACES, WorkoutFormat::paceNames())
    + [
        'Instructions…' => __('Instructions…'),
        'Series rest:' => __('Series rest:'),
        'Reps' => __('Reps'),
        'Dist.' => __('Dist.'),
        'Stroke / Mod' => __('Stroke / Mod'),
        'Pace' => __('Pace'),
        'Time on' => __('Time on'),
        'Item rest' => __('Item rest'),
        'Instructions' => __('Instructions'),
        'Add Item' => __x('workout', 'Add Item'),
    ]]) ?>
<?= $this->Html->script('workout') ?>
