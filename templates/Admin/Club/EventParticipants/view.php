<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubEventParticipant $eventParticipant
 */
$this->assign('title', __('Meet Entry') . ' #' . $eventParticipant->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/event-participants', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/club/event-participants/edit/' . $eventParticipant->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/club/event-participants/delete/' . $eventParticipant->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this entry?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Entry Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Participant') ?></dt>
                    <dd class="col-sm-7"><?= $eventParticipant->user_id ? $this->Html->link(hd($eventParticipant->user->full_name ?? '#' . $eventParticipant->user_id), '/admin/users/view/' . $eventParticipant->user_id, ['escapeTitle' => false]) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Event') ?></dt>
                    <dd class="col-sm-7"><?= $eventParticipant->club_event_id ? $this->Html->link(hd($eventParticipant->club_event->name ?? '#' . $eventParticipant->club_event_id), '/admin/club/events/view/' . $eventParticipant->club_event_id, ['escapeTitle' => false]) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Needs Transportation') ?></dt>
                    <dd class="col-sm-7"><?= ($eventParticipant->is_needing_transportation ?? false) ? '<span class="badge text-bg-warning">' . __('Yes') . '</span>' : __('No') ?></dd>
                    <dt class="col-sm-5"><?= __('Providing Transportation') ?></dt>
                    <dd class="col-sm-7"><?= ($eventParticipant->is_providing_transportation ?? false) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : __('No') ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
