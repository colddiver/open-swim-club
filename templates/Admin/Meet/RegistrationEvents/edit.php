<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSwimmerEvent $meetSwimmerEvent
 * @var array $meetSwimmers
 * @var array $meetSessionEvents
 */
$this->assign('title', __('Edit Swimmer Event Entry') . ' #' . $meetSwimmerEvent->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/registration-events/view/' . $meetSwimmerEvent->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($meetSwimmerEvent, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Entry Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('meet_swimmer_id', ['options' => $meetSwimmers, 'empty' => __('-- Select Swimmer --'), 'label' => __('Swimmer'), 'required' => true]) ?>
                <?= $this->Form->control('meet_session_event_id', ['options' => $meetSessionEvents, 'empty' => __('-- Select Event --'), 'label' => __('Session Event'), 'required' => true]) ?>
                <?= $this->Form->control('seed_time', ['type' => 'number', 'label' => __('Seed Time (hundredths of seconds, 0 = NT)'), 'min' => 0]) ?>
                <?= $this->Form->control('status', ['options' => ['pending' => __('Pending'), 'confirmed' => __('Confirmed'), 'scratched' => __('Scratched')], 'label' => __('Status')]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/meet/registration-events/view/' . $meetSwimmerEvent->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
