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
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/events'), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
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
    <?= $this->element('admin/club_event_fields', compact(
        'event',
        'seasons',
        'eventTypes',
        'committees',
        'committeeObjectives',
        'places',
    )) ?>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Event') ?></button>
        <?php if ($embedded): ?>
        <button type="button" class="btn btn-outline-secondary" onclick="window.parent.postMessage({type: 'club-event-cancelled'}, window.location.origin)"><?= __('Cancel') ?></button>
        <?php else: ?>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/club/events'), ['class' => 'btn btn-outline-secondary']) ?>
        <?php endif; ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('admin/club_event_scripts', compact('placeTypes', 'swimCourses')) ?>
