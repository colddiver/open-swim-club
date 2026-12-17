<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonPractice $practice
 * @var \App\Model\Entity\ClubWorkout $workout
 * @var array $workoutTypes
 * @var \App\Model\Entity\Season $season
 * @var \App\Model\Entity\ClubCoach $coach
 * @var list<\App\Model\Entity\ContentPhoto> $boardPhotos
 * @var bool $aiWorkouts
 * @var array<string|int, mixed> $backUrl Where Back, Cancel and Save return: the dashboard or the practice.
 * @var int $chosenPhotoId The board photograph to preselect, 0 for none.
 */

use App\Lib\LocalDate;

$this->assign('title', $title ?? __('Workout'));
$isEdit = !$workout->isNew();
?>

<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> '
        . (isset($backUrl['controller']) ? __('Back to the practice') : __('Back to Dashboard')),
        $backUrl,
        ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<div class="d-flex align-items-start gap-3 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">
            <i class="bi bi-journal-text me-2 text-primary"></i>
            <?= $isEdit ? __('Edit Workout') : __('Add Workout') ?>
        </h1>
        <p class="text-muted mb-0 small">
            <i class="bi bi-calendar3 me-1"></i>
            <?= h(LocalDate::parts($practice->date, 'yMMMMEEEEd')) ?>
            &middot;
            <?= h(LocalDate::time($practice->start_time)) ?> – <?= h(LocalDate::time($practice->end_time)) ?>
            <?php if (!empty($practice->place)): ?>
            &middot; <i class="bi bi-geo-alt me-1"></i><?= h($practice->place->name ?? '') ?>
            <?php endif; ?>
        </p>
        <?php if (!empty($practice->club_practice_groups)): ?>
        <div class="mt-1">
            <?php foreach ($practice->club_practice_groups as $pg): ?>
            <span class="badge fw-normal" style="background:<?= h($pg->color ?? '#6c757d') ?>">
                <?= h($pg->name ?? '') ?>
            </span>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<?= $this->Form->create($workout, ['url' => $this->request->getRequestTarget(), 'class' => 'workout-form']) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Workout Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('club_workout_type_id', [
                    'options'  => $workoutTypes,
                    'empty'    => __('-- Select Type --'),
                    'label'    => __('Type'),
                    'required' => true,
                ]) ?>
                <div class="mb-0">
                    <label class="form-label" for="distance"><?= __('Total Distance (m)') ?></label>
                    <input type="number" name="distance" id="distance" class="form-control"
                           value="<?= h($workout->distance ?? 0) ?>" min="0" readonly
                           title="<?= __('Auto-calculated from workout builder below') ?>">
                    <div class="form-text"><?= __('Calculated automatically from the workout builder.') ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <?= $this->element('ai_workout_panel') ?>
        <?= $this->element('workoutform') ?>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $workout,
                    'field'    => 'description',
                    'label'    => __('Description'),
                    'type'     => 'rich',
                    'required' => false,
                    'rows'     => 6,
                ]) ?>
                <div class="form-text"><?= __('Shown to swimmers with the workout.') ?></div>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg"></i> <?= __('Save Workout') ?>
        </button>
        <?= $this->Html->link(__('Cancel'),
            $backUrl,
            ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
