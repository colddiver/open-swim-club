<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSessionEvent $meetSessionEvent
 * @var array $meetSessions
 * @var array $meetEvents
 */
$this->assign('title', __('Edit Session Event') . ' #' . $meetSessionEvent->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/session-events/view/' . $meetSessionEvent->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($meetSessionEvent, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Session Event Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('meet_session_id', ['options' => $meetSessions, 'empty' => __('-- Select Session --'), 'label' => __('Session'), 'required' => true]) ?>
                <?= $this->Form->control('swim_event_id', ['options' => $meetEvents, 'empty' => __('-- Select Event --'), 'label' => __('Meet Event'), 'required' => true]) ?>
                <?= $this->Form->control('event_number', ['type' => 'number', 'label' => __('Event Number')]) ?>
                <?= $this->Form->control('event_letter', [
                    'label' => __('Age-group letter'),
                    'maxlength' => 1,
                    'help' => __('The letter after the host’s event number, as in 1A or 101U. Leave it blank when there is none.'),
                ]) ?>
                <?= $this->Form->control('is_open', ['type' => 'checkbox', 'label' => __('Open to all clubs')]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/meet/session-events/view/' . $meetSessionEvent->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
