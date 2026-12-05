<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetEventComboItem $meetEventComboItem
 */
$this->assign('title', __('Meet Event Combo Item') . ' #' . $meetEventComboItem->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/event-combo-items', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/event-combo-items/edit/' . $meetEventComboItem->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/event-combo-items/delete/' . $meetEventComboItem->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this combo item?')]) ?>
    </div>
</div>
<div class="col-md-5">
    <div class="card">
        <div class="card-header fw-semibold"><?= __('Combo Item Details') ?></div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-5"><?= __('Combo') ?></dt>
                <dd class="col-sm-7"><?= $meetEventComboItem->meet_event_combo ? $this->Html->link(hd($meetEventComboItem->meet_event_combo->name ?? ''), '/admin/meet/event-combos/view/' . $meetEventComboItem->combo_id, ['escape' => false]) : '—' ?></dd>
                <dt class="col-sm-5"><?= __('Session Event') ?></dt>
                <dd class="col-sm-7"><?= $meetEventComboItem->meet_session_event ? $this->Html->link(h($meetEventComboItem->meet_session_event->name ?? '#' . $meetEventComboItem->meet_session_event_id), '/admin/meet/session-events/view/' . $meetEventComboItem->meet_session_event_id, ['escape' => false]) : '—' ?></dd>
            </dl>
        </div>
    </div>
</div>
