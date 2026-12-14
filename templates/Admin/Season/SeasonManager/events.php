<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \App\Model\Entity\ClubEvent[]|\Cake\Collection\CollectionInterface $events
 * @var array $eventTypes   id => name
 * @var array $places       id => name
 * @var list<array<string, mixed>> $announced Club events emails announced for this season, not in the calendar
 * @var array<string, string> $reasons
 */
$this->assign('title', __('Events') . ' — ' . hd($season->name));
$today = date('Y-m-d');

// Where the screens this page links out to should send Back: those screens
// belong to their own index, which is not where somebody working on a season
// wants to land.
$backToManager = '/admin/season/season-manager/events/' . $season->id;
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'events']) ?>

<div class="row g-3">
    <div class="col-lg-8">
        <?php // The recurring-event wizard lives on the seasons screen, which this
              // one replaced for day-to-day work — so it had quietly become
              // unreachable from where the events actually are. Both go back to
              // this page when they finish. ?>
        <div class="d-flex justify-content-end gap-2 mb-2">
            <?= $this->Html->link(
                '<i class="bi bi-arrow-repeat"></i> ' . __('Add Recurring Events'),
                '/admin/season/seasons/add-events/' . $season->id . '/1?redirect=' . urlencode($backToManager),
                ['class' => 'btn btn-outline-primary btn-sm', 'escape' => false]
            ) ?>
            <?= $this->Html->link(
                '<i class="bi bi-plus-lg"></i> ' . __('Add Event'),
                '/admin/club/events/add?season_id=' . $season->id . '&redirect=' . urlencode($backToManager),
                ['class' => 'btn btn-primary btn-sm', 'escape' => false]
            ) ?>
        </div>
        <div class="card">
            <div class="card-body p-0">
                <table class="table table-sm table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Date') ?></th>
                            <th><?= __('Time') ?></th>
                            <th><?= __('Type') ?></th>
                            <th><?= __('Place') ?></th>
                            <th><?= __('Status') ?></th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if ($events->isEmpty()): ?>
                        <tr><td colspan="6" class="text-center text-muted py-4"><?= __('No events scheduled.') ?></td></tr>
                        <?php endif; ?>
                        <?php foreach ($events as $event): ?>
                        <tr class="<?= $event->date->format('Y-m-d') < $today ? 'text-muted' : '' ?>">
                            <td class="text-nowrap"><?= h($event->date->i18nFormat(\IntlDateFormatter::FULL)) ?></td>
                            <td class="small text-nowrap"><?= h($event->start_time?->i18nFormat(\IntlDateFormatter::SHORT)) ?> – <?= h($event->end_time?->i18nFormat(\IntlDateFormatter::SHORT)) ?></td>
                            <td><?= h($event->club_event_type->name ?? '—') ?></td>
                            <td class="small"><?= h($event->place->name ?? ($event->legacy_location ?? '—')) ?></td>
                            <td>
                                <?php if ($event->is_tentative): ?>
                                <span class="badge bg-warning text-dark"><?= __('Tentative') ?></span>
                                <?php elseif ($event->is_approved): ?>
                                <span class="badge bg-success"><?= __('Approved') ?></span>
                                <?php elseif ($event->is_submitted): ?>
                                <span class="badge bg-info"><?= __('Submitted') ?></span>
                                <?php else: ?>
                                <span class="badge bg-secondary"><?= __('Draft') ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/club/events/edit/' . $event->id . '?redirect=' . urlencode($backToManager), ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]) ?>
                                <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/club/events/delete/' . $event->id, ['class' => 'btn btn-sm btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this event?')]) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
        <?php if ($announced !== []): ?>
        <div class="card mt-3 border-warning" id="announced-events">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Announced but not in the calendar') ?></span>
                <?= $this->Html->link(__('All of them'), ['prefix' => 'Admin/Email', 'controller' => 'AnnouncedEvents', 'action' => 'index'], ['class' => 'ms-auto small']) ?>
            </div>
            <div class="card-body">
                <p class="small text-body-secondary"><?= __('Group emails announced these club events for this season, and the calendar does not have them.') ?></p>
                <?= $this->element('announced_events', ['announced' => $announced, 'reasons' => $reasons, 'back' => $backToManager]) ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <div class="col-lg-4">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Quick Add Event') ?></div>
            <div class="card-body">
                <?= $this->Form->create(null, ['url' => '/admin/club/events/add']) ?>
                <input type="hidden" name="season_id" value="<?= $season->id ?>">
                <?= $this->Form->control('club_event_type_id', ['options' => $eventTypes, 'empty' => __('-- Type --'), 'label' => __('Type'), 'required' => true]) ?>
                <?= $this->Form->control('date', ['type' => 'date', 'label' => __('Date'), 'required' => true]) ?>
                <?= $this->Form->control('start_time', ['type' => 'time', 'label' => __('Start'), 'required' => true]) ?>
                <?= $this->Form->control('end_time', ['type' => 'time', 'label' => __('End'), 'required' => true]) ?>
                <?= $this->Form->control('place_id', ['options' => $places, 'empty' => __('-- Place (optional) --'), 'label' => __('Place')]) ?>
                <?= $this->Form->control('is_tentative', ['label' => __('Tentative')]) ?>
                <button type="submit" class="btn btn-primary w-100 mt-2"><?= __('Add Event') ?></button>
                <?= $this->Form->end() ?>
            </div>
        </div>
        <div class="card mt-3">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Event Types') ?></span>
                <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('Add Type'), '/admin/club/event-types/add', ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escape' => false]) ?>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <?php foreach ($eventTypes as $tid => $tname): ?>
                    <tr>
                        <td><?= h($tname) ?></td>
                        <td class="text-end">
                            <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/club/event-types/edit/' . $tid, ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]) ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                    <?php if (empty($eventTypes)): ?>
                    <tr><td class="text-muted text-center py-2"><?= __('No event types defined.') ?></td></tr>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>
</div>
