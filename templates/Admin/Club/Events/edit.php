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
 */
$this->assign('title', __('{0}: {1}', __('Edit Event'), hd($event->name ?? '')));
?>
<div class="mb-3">
    <?= $this->element('admin/back_button', ['default' => '/admin/club/events/view/' . $event->id, 'class' => 'btn btn-outline-secondary btn-sm']) ?>
</div>

<?= $this->Form->create($event, ['url' => $this->request->getRequestTarget()]) ?>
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
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/club/events/view/' . $event->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('admin/club_event_scripts', compact('placeTypes', 'swimCourses')) ?>
