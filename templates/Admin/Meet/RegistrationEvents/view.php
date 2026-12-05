<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSwimmerEvent $meetSwimmerEvent
 */
$this->assign('title', __('Swimmer Event Entry') . ' #' . $meetSwimmerEvent->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/registration-events', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/registration-events/edit/' . $meetSwimmerEvent->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/registration-events/delete/' . $meetSwimmerEvent->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this entry?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Entry Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Swimmer') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($meetSwimmerEvent->meet_swimmer ?? null): ?>
                            <?= $this->Html->link(hd($meetSwimmerEvent->meet_swimmer->first_name . ' ' . $meetSwimmerEvent->meet_swimmer->last_name), '/admin/meet/swimmers/view/' . $meetSwimmerEvent->meet_swimmer_id, ['escape' => false]) ?>
                        <?php else: ?>—<?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Session Event') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($meetSwimmerEvent->meet_session_event ?? null): ?>
                            <?php $mse = $meetSwimmerEvent->meet_session_event; ?>
                            <?= $this->Html->link(
                                h($mse->meet_event->distance ?? '') . ' ' . hd($mse->meet_event->stroke->name ?? '') . ' ' . hd($mse->meet_event->gender->name ?? $mse->meet_event->gender_id ?? ''),
                                '/admin/meet/session-events/view/' . $meetSwimmerEvent->meet_session_event_id
                            , ['escape' => false]) ?>
                        <?php else: ?>#<?= h($meetSwimmerEvent->meet_session_event_id) ?><?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Seed Time') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($meetSwimmerEvent->seed_time > 0):
                            $min = (int)floor($meetSwimmerEvent->seed_time / 6000);
                            $sec = (int)floor(($meetSwimmerEvent->seed_time % 6000) / 100);
                            $hun = $meetSwimmerEvent->seed_time % 100;
                            echo sprintf('%d:%02d.%02d', $min, $sec, $hun);
                        else: ?>NT<?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Status') ?></dt>
                    <dd class="col-sm-7"><?= h($meetSwimmerEvent->status ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Created') ?></dt>
                    <dd class="col-sm-7"><?= $meetSwimmerEvent->created ? h($meetSwimmerEvent->created->format('Y-m-d H:i')) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Modified') ?></dt>
                    <dd class="col-sm-7"><?= $meetSwimmerEvent->modified ? h($meetSwimmerEvent->modified->format('Y-m-d H:i')) : '—' ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
