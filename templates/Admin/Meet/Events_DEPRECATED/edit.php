<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetEvent $meetEvent
 * @var array $strokes
 * @var array $courses
 * @var array $genders
 */
$this->assign('title', __('Edit Meet Event') . ' #' . $meetEvent->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/events/view/' . $meetEvent->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($meetEvent, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Event Details') ?></div>
            <div class="card-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label required" for="stroke-id"><?= __('Stroke') ?></label>
                        <select name="stroke_id" id="stroke-id" class="form-select" required>
                            <option value=""><?= __('-- Select Stroke --') ?></option>
                            <?php foreach ($strokes as $id => $name): ?>
                            <option value="<?= h($id) ?>"<?= ($meetEvent->stroke_id == $id) ? ' selected' : '' ?>><?= h($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label required" for="distance"><?= __('Distance (m)') ?></label>
                        <input type="number" name="distance" id="distance" class="form-control" value="<?= h($meetEvent->distance ?? '') ?>" min="1" required>
                    </div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-md-6">
                        <label class="form-label required" for="course-id"><?= __('Course') ?></label>
                        <select name="course_id" id="course-id" class="form-select" required>
                            <option value=""><?= __('-- Select Course --') ?></option>
                            <?php foreach ($courses as $id => $name): ?>
                            <option value="<?= h($id) ?>"<?= ($meetEvent->course_id == $id) ? ' selected' : '' ?>><?= h($name) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label" for="gender-id"><?= __('Gender') ?></label>
                        <?= $this->Form->select('gender_id', $genders, ['id' => 'gender-id', 'empty' => __('-- Select --'), 'class' => 'form-select', 'value' => $meetEvent->gender_id]) ?>
                    </div>
                </div>
                <div class="row g-2">
                    <div class="col-6 col-md-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_individual" id="is-individual" value="1"<?= ($meetEvent->is_individual ?? false) ? ' checked' : '' ?>>
                            <label class="form-check-label" for="is-individual"><?= __('Individual') ?></label>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_relay" id="is-relay" value="1"<?= ($meetEvent->is_relay ?? false) ? ' checked' : '' ?>>
                            <label class="form-check-label" for="is-relay"><?= __('Relay') ?></label>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_official" id="is-official" value="1"<?= ($meetEvent->is_official ?? false) ? ' checked' : '' ?>>
                            <label class="form-check-label" for="is-official"><?= __('Official') ?></label>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="is_open_water" id="is-open-water" value="1"<?= ($meetEvent->is_open_water ?? false) ? ' checked' : '' ?>>
                            <label class="form-check-label" for="is-open-water"><?= __('Open Water') ?></label>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/swim/events/view/' . $meetEvent->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
