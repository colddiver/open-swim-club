<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSession $meetSession
 */
$this->assign('title', hd($meetSession->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/sessions', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/sessions/edit/' . $meetSession->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/sessions/delete/' . $meetSession->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this session?')]) ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Session Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Meet') ?></dt>
                    <dd class="col-sm-7">
                        <?= $meetSession->has('meet')
                            ? $this->Html->link(hd($meetSession->meet->name), '/admin/meet/meets/view/' . $meetSession->meet->id, ['escape' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetSession->name ?? '') ?></dd>
                    <dt class="col-sm-5"><?= __('Date') ?></dt>
                    <dd class="col-sm-7"><?= h($meetSession->date ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Start Time') ?></dt>
                    <dd class="col-sm-7"><?= h($meetSession->start_time ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('End Time') ?></dt>
                    <dd class="col-sm-7"><?= h($meetSession->end_time ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Warm-Up Start') ?></dt>
                    <dd class="col-sm-7"><?= h($meetSession->warm_up_start_time ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Warm-Up End') ?></dt>
                    <dd class="col-sm-7"><?= h($meetSession->warm_up_end_time ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Place') ?></dt>
                    <dd class="col-sm-7">
                        <?= $meetSession->has('place')
                            ? $this->Html->link(hd($meetSession->place->name), '/admin/places/view/' . $meetSession->place->id, ['escape' => false])
                            : '—' ?>
                    </dd>
                    <?php if ($meetSession->place_hourly_cost !== null): ?>
                    <dt class="col-sm-5"><?= __('Place Hourly Cost') ?></dt>
                    <dd class="col-sm-7"><?= $this->Number->currency($meetSession->place_hourly_cost) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>

    <?php if (!empty($meetSession->meet_session_events)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Session Events ({0})', count($meetSession->meet_session_events)) ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Event #') ?></th>
                            <th><?= __('Distance') ?></th>
                            <th><?= __('Stroke') ?></th>
                            <th><?= __('Gender') ?></th>
                            <th class="text-end"><?= __('Actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($meetSession->meet_session_events as $mse): ?>
                        <tr>
                            <td><?= h($mse->event_number ?? '—') ?></td>
                            <td><?= h($mse->distance ?? '—') ?></td>
                            <td><?= h($mse->stroke ?? '—') ?></td>
                            <td><?= h($mse->gender_id ?? '—') ?></td>
                            <td class="text-end">
                                <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/meet/session-events/edit/' . $mse->id, ['class' => 'btn btn-sm btn-outline-primary', 'escape' => false, 'title' => __('Edit')]) ?>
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
