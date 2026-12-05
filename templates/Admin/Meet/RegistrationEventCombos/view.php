<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSwimmerEventCombo $meetSwimmerEventCombo
 */
$this->assign('title', __('Swimmer Combo Selection') . ' #' . $meetSwimmerEventCombo->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/registration-event-combos', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/registration-event-combos/edit/' . $meetSwimmerEventCombo->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/registration-event-combos/delete/' . $meetSwimmerEventCombo->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this selection?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Selection Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Swimmer') ?></dt>
                    <dd class="col-sm-7">
                        <?= ($meetSwimmerEventCombo->meet_swimmer ?? null)
                            ? $this->Html->link(hd($meetSwimmerEventCombo->meet_swimmer->first_name . ' ' . $meetSwimmerEventCombo->meet_swimmer->last_name), '/admin/meet/swimmers/view/' . $meetSwimmerEventCombo->meet_swimmer_id, ['escape' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Event Combo') ?></dt>
                    <dd class="col-sm-7">
                        <?= ($meetSwimmerEventCombo->meet_event_combo ?? null)
                            ? $this->Html->link(hd($meetSwimmerEventCombo->meet_event_combo->name ?? '#' . $meetSwimmerEventCombo->meet_event_combo_id), '/admin/meet/event-combos/view/' . $meetSwimmerEventCombo->meet_event_combo_id, ['escape' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Status') ?></dt>
                    <dd class="col-sm-7"><?= h($meetSwimmerEventCombo->status ?? '—') ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
