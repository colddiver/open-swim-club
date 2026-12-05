<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetEvent $meetEvent
 */
$title = ($meetEvent->distance ?? '') . ' ' . hd($meetEvent->stroke->name ?? '') . ' ' . hd($meetEvent->gender->name ?? $meetEvent->gender_id ?? '');
$this->assign('title', trim($title) ?: __('Meet Event') . ' #' . $meetEvent->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/events', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/swim/events/edit/' . $meetEvent->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/swim/events/delete/' . $meetEvent->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this meet event?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Meet Event Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Stroke') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetEvent->stroke->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Distance') ?></dt>
                    <dd class="col-sm-7"><?= $meetEvent->distance ? h($meetEvent->distance) . ' m' : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Course') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetEvent->course->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Gender') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetEvent->gender->name ?? $meetEvent->gender_id ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Individual') ?></dt>
                    <dd class="col-sm-7"><?= ($meetEvent->is_individual ?? false) ? '<span class="badge text-bg-primary">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Relay') ?></dt>
                    <dd class="col-sm-7"><?= ($meetEvent->is_relay ?? false) ? '<span class="badge text-bg-warning">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Official') ?></dt>
                    <dd class="col-sm-7"><?= ($meetEvent->is_official ?? false) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Open Water') ?></dt>
                    <dd class="col-sm-7"><?= ($meetEvent->is_open_water ?? false) ? '<span class="badge text-bg-info">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Created') ?></dt>
                    <dd class="col-sm-7"><?= $meetEvent->created ? h($meetEvent->created->format('Y-m-d H:i')) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Modified') ?></dt>
                    <dd class="col-sm-7"><?= $meetEvent->modified ? h($meetEvent->modified->format('Y-m-d H:i')) : '—' ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <?php if (!empty($meetEvent->meet_session_events)): ?>
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Session Events') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('#') ?></th>
                            <th><?= __('Event #') ?></th>
                            <th><?= __('Open') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($meetEvent->meet_session_events as $se): ?>
                        <tr>
                            <td><?= $this->Html->link('#' . $se->id, '/admin/meet/session-events/view/' . $se->id) ?></td>
                            <td><?= h($se->event_number ?? '—') ?></td>
                            <td><?= ($se->is_open ?? false) ? '<span class="badge text-bg-success">' . __('Open') . '</span>' : '<span class="badge text-bg-secondary">' . __('Closed') . '</span>' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
