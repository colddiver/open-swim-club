<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubEvent $event
 * @var array $seasons
 * @var array $eventTypes
 * @var array $committees
 * @var array $committeeObjectives
 * @var array $places        id => name (is_used_for_club_events)
 * @var array $placeTypes    id => name
 * @var array $swimCourses   id => name (needed if a pool is created via quick-add)
 * @var array{values: array<string, mixed>, quotes: array<string, list<string>>, place: string}|null $fromEmail
 */
$this->assign('title', __('New Event'));
$embedded = $this->request->getQuery('embed') === '1';
// Filled from a group email: a language the email was not written in is translated on load.
$fillEmpty = $fromEmail !== null
    && count((array)($fromEmail['values']['_translations'] ?? [])) < count((array)\Cake\Core\Configure::read('App.configuredLocales', ['en']));
?>
<?php if (!$embedded): ?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/events', ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?php endif; ?>

<?php if ($fromEmail !== null): ?>
<div class="alert alert-info small">
    <p class="fw-semibold mb-1"><i class="bi bi-envelope-paper me-1"></i><?= h(__('Filled from the email. Check each field before saving.')) ?></p>
    <?php
    $fieldLabels = [
        'date' => __('Date'), 'start' => __('Start Time'), 'end' => __('End Time'),
        'place' => __('Place'), 'cost' => __('Cost ($)'),
    ];
    ?>
    <ul class="mb-1">
        <?php foreach ($fieldLabels as $field => $fieldLabel): ?>
            <?php if (!empty($fromEmail['quotes'][$field])): ?>
            <li><?= h($fieldLabel) ?>: <span class="fst-italic"><?= h(implode(' · ', array_map(fn(string $q): string => '“' . $q . '”', $fromEmail['quotes'][$field]))) ?></span></li>
            <?php endif; ?>
        <?php endforeach; ?>
    </ul>
    <?php if ($fromEmail['place'] !== '' && empty($fromEmail['values']['place_id'])): ?>
    <p class="mb-0"><?= h(__('No place for club events is called “{0}”. Choose one, or add it with the + button.', $fromEmail['place'])) ?></p>
    <?php endif; ?>
</div>
<?php endif; ?>

<?= $this->Form->create($event, ['url' => $this->request->getRequestTarget(), 'data-ai-fill-empty' => $fillEmpty ? '1' : null]) ?>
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
                                <option value="<?= h($pid) ?>"<?= (string)$event->place_id === (string)$pid ? ' selected' : '' ?>><?= h($pname) ?></option>
                                <?php endforeach; ?>
                            </select>
                            <button type="button" class="btn btn-outline-secondary btn-sm flex-shrink-0" id="btn-new-place"
                                    title="<?= h(__('Add new place')) ?>">
                                <i class="bi bi-plus-lg"></i>
                            </button>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('cost', ['type' => 'number', 'label' => __('Cost ($)'), 'min' => 0, 'step' => '0.01', 'default' => 0]) ?>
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
                <?php $inline = ['checkboxContainer' => '{{content}}']; ?>
                <div class="d-flex flex-wrap gap-4">
                    <?= $this->Form->control('requires_travel', ['type' => 'checkbox', 'label' => __('Requires Travel'), 'templates' => $inline]) ?>
                    <?= $this->Form->control('is_tentative', ['type' => 'checkbox', 'label' => __('Tentative'), 'templates' => $inline]) ?>
                    <?= $this->Form->control('is_submitted', ['type' => 'checkbox', 'label' => __('Submitted'), 'templates' => $inline]) ?>
                    <?= $this->Form->control('is_approved', ['type' => 'checkbox', 'label' => __('Approved'), 'templates' => $inline]) ?>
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
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Event') ?></button>
        <?php if ($embedded): ?>
        <button type="button" class="btn btn-outline-secondary" onclick="window.parent.postMessage({type: 'club-event-cancelled'}, window.location.origin)"><?= __('Cancel') ?></button>
        <?php else: ?>
        <?= $this->Html->link(__('Cancel'), '/admin/club/events', ['class' => 'btn btn-outline-secondary']) ?>
        <?php endif; ?>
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
