<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubWorkout $workout
 * @var array $workoutTypes
 */
$this->assign('title', __('Edit Workout'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/workouts/view/' . $workout->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<?= $this->Form->create($workout, ['url' => $this->request->getRequestTarget(), 'class' => 'workout-form']) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Workout Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('club_workout_type_id', ['options' => $workoutTypes, 'empty' => __('-- Select Type --'), 'label' => __('Type'), 'required' => true]) ?>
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
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $workout,
                    'field'    => 'description',
                    'label'    => __('Description'),
                    'type'     => 'rich',
                    'required' => false,
                    'rows'     => 8,
                ]) ?>
            </div>
        </div>
    </div>

    <div class="col-12">
        <?= $this->element('workoutform') ?>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/workouts/view/' . $workout->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
