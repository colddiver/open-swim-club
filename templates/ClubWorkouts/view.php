<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubWorkout $workout
 * @var bool $isSuperuser
 */

use App\Lib\LocalDate;

$title = strip_tags(html_entity_decode($workout->description ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'));
$this->assign('title', mb_strimwidth($title, 0, 80, '…') ?: __('Workout'));

$workoutData = [];
if (!empty($workout->workout_json)) {
    $workoutData = json_decode($workout->workout_json, true) ?? [];
}
?>

<div class="container py-4" style="max-width:720px">

<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left me-1"></i>' . __('All Workouts'),
        '/workouts',
        ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]
    ) ?>
    <?php if (!empty($isSuperuser)): ?>
    <?= $this->Html->link(
        '<i class="bi bi-pencil me-1"></i>' . __('Edit'),
        '/admin/club/workouts/edit/' . $workout->id,
        ['class' => 'btn btn-sm btn-primary', 'escapeTitle' => false]
    ) ?>
    <?php endif; ?>
</div>

<div class="card border-0 shadow-sm mb-3">
    <div class="card-body">
        <div class="d-flex gap-3 flex-wrap text-muted small">
            <?php if (!empty($workout->club_workout_type)): ?>
            <span>
                <i class="bi bi-tag me-1"></i><?= hd($workout->club_workout_type->name ?? '') ?>
            </span>
            <?php endif; ?>
            <?php if ($workout->distance): ?>
            <span>
                <i class="bi bi-rulers me-1"></i><?= h($workout->distance) ?> m
            </span>
            <?php endif; ?>
            <?php if (!empty($workout->created)): ?>
            <span>
                <i class="bi bi-clock me-1"></i><?= LocalDate::parts($workout->created, 'yMMMMd') ?>
            </span>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php if (!empty($workout->description)): ?>
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header fw-semibold"><?= __('Description') ?></div>
    <div class="card-body">
        <?= $this->RichText->html($workout->description) ?>
    </div>
</div>
<?php endif; ?>

<?php if (!empty($workoutData)): ?>
<?= $this->element('workoutview', ['workoutData' => $workoutData]) ?>
<?php endif; ?>

</div>
