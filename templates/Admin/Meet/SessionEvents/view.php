<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSessionEvent $meetSessionEvent
 */
$this->assign('title', __('Session Event') . ' #' . $meetSessionEvent->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/session-events', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/session-events/edit/' . $meetSessionEvent->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/session-events/delete/' . $meetSessionEvent->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this session event?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Session Event Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Session') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($meetSessionEvent->meet_session ?? null): ?>
                            <?= $this->Html->link(hd($meetSessionEvent->meet_session->name ?? ''), '/admin/meet/sessions/view/' . $meetSessionEvent->meet_session_id, ['escape' => false]) ?>
                        <?php else: ?>—<?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Meet Event') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($meetSessionEvent->meet_event ?? null): ?>
                            <?= $this->Html->link(
                                h($meetSessionEvent->meet_event->distance ?? '') . ' ' . hd($meetSessionEvent->meet_event->stroke->name ?? '') . ' ' . hd($meetSessionEvent->meet_event->gender->name ?? $meetSessionEvent->meet_event->gender_id ?? ''),
                                '/admin/swim/events/view/' . $meetSessionEvent->meet_event_id
                            , ['escape' => false]) ?>
                        <?php else: ?>—<?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Event #') ?></dt>
                    <dd class="col-sm-7"><?= $meetSessionEvent->event_number !== null ? h($meetSessionEvent->event_number) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Open') ?></dt>
                    <dd class="col-sm-7"><?= ($meetSessionEvent->is_open ?? false) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Created') ?></dt>
                    <dd class="col-sm-7"><?= $meetSessionEvent->created ? h($meetSessionEvent->created->format('Y-m-d H:i')) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Modified') ?></dt>
                    <dd class="col-sm-7"><?= $meetSessionEvent->modified ? h($meetSessionEvent->modified->format('Y-m-d H:i')) : '—' ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <?php if (!empty($meetSessionEvent->meet_swimmer_events)): ?>
    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Swimmer Entries') . ' (' . count($meetSessionEvent->meet_swimmer_events) . ')' ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Swimmer') ?></th>
                            <th><?= __('Seed Time') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($meetSessionEvent->meet_swimmer_events as $entry): ?>
                        <tr>
                            <td><?= $this->Html->link('#' . $entry->meet_swimmer_id, '/admin/meet/registration-events/view/' . $entry->id) ?></td>
                            <td>
                                <?php if ($entry->seed_time > 0):
                                    $min = (int)floor($entry->seed_time / 6000);
                                    $sec = (int)floor(($entry->seed_time % 6000) / 100);
                                    $hun = $entry->seed_time % 100;
                                    echo sprintf('%d:%02d.%02d', $min, $sec, $hun);
                                else: ?>
                                    NT
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
