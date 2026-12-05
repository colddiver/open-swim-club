<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Event $event
 * @var array $seasons
 * @var array $eventTypes
 * @var array $committees
 * @var array $committeeObjectives
 * @var array $places        id => name (is_used_for_club_events)
 * @var array $placeTypes    id => name
 * @var array $swimCourses   id => name (needed if a pool is created via quick-add)
 */
$this->assign('title', __('Edit Event') . ': ' . hd($event->name ?? ''));
?>
<div class="mb-3">
    <?= $this->element('admin/back_button', ['default' => '/admin/club/events/view/' . $event->id, 'class' => 'btn btn-outline-secondary btn-sm']) ?>
</div>

<?= $this->Form->create($event, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Event Information') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $event,
                    'field'     => 'name',
                    'label'     => __('Name'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 100,
                ]) ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('club_event_type_id', ['options' => $eventTypes, 'empty' => __('-- Select Type --'), 'label' => __('Event Type')]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('date', ['type' => 'date', 'label' => __('Date')]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('start_time', ['type' => 'time', 'label' => __('Start Time')]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('end_time', ['type' => 'time', 'label' => __('End Time')]) ?>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label"><?= __('Place') ?></label>
                        <div class="d-flex gap-1">
                            <select name="place_id" id="event-place-select" class="form-select">
                                <option value=""><?= h(__('— None —')) ?></option>
                                <?php foreach ($places as $pid => $pname): ?>
                                <option value="<?= h($pid) ?>" <?= $event->place_id == $pid ? 'selected' : '' ?>><?= h($pname) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn btn-outline-secondary btn-sm flex-shrink-0" id="btn-new-place"
                                    title="<?= h(__('Add new place')) ?>">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('cost', ['type' => 'number', 'label' => __('Cost ($)'), 'min' => 0, 'step' => '0.01']) ?>
                    </div>
                    <div class="col-12">
                        <?= $this->element('translation-row', [
                            'entity'    => $event,
                            'field'     => 'url',
                            'label'     => __('URL'),
                            'type'      => 'url',
                            'maxlength' => 200,
                        ]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('club_committee_id', ['options' => $committees, 'empty' => __('-- None --'), 'label' => __('Committee')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('club_committee_objective_id', ['options' => $committeeObjectives, 'empty' => __('-- None --'), 'label' => __('Committee Objective')]) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Flags') ?></div>
            <div class="card-body">
                <div class="d-flex flex-wrap gap-4">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="requiresTravel" id="req-travel" value="1"
                               <?= ($event->requiresTravel ?? false) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="req-travel"><?= __('Requires Travel') ?></label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_tentative" id="is-tentative" value="1"
                               <?= ($event->is_tentative ?? false) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is-tentative"><?= __('Tentative') ?></label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_submitted" id="is-submitted" value="1"
                               <?= ($event->is_submitted ?? false) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is-submitted"><?= __('Submitted') ?></label>
                    </div>
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="is_approved" id="is-approved" value="1"
                               <?= ($event->is_approved ?? false) ? 'checked' : '' ?>>
                        <label class="form-check-label" for="is-approved"><?= __('Approved') ?></label>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Descriptions') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity' => $event,
                    'field'  => 'description',
                    'label'  => __('Description'),
                    'type'   => 'rich',
                    'rows'   => 5,
                ]) ?>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/events/view/' . $event->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
<?= $this->element('place_quick_add_modal', ['placeTypes' => $placeTypes, 'swimCourses' => $swimCourses]) ?>
<script>
document.getElementById('btn-new-place').addEventListener('click', function () {
    window.PlaceQuickAdd.open({ forClubEvents: true }, function (data) {
        var sel = document.getElementById('event-place-select');
        var opt = document.createElement('option');
        opt.value = String(data.id);
        opt.textContent = data.name;
        sel.appendChild(opt);
        sel.value = String(data.id);
    });
});
</script>
