<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetSession $meetSession
 * @var array $meets
 * @var array $places
 * @var \Cake\ORM\ResultSet $placesWithLanes
 */
$this->assign('title', __('Edit Meet Session') . ' #' . $meetSession->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/sessions/view/' . $meetSession->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($meetSession, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Session Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('meet_id', ['options' => $meets, 'empty' => __('-- Select Meet --'), 'label' => __('Meet'), 'required' => true]) ?>
                <?= $this->element('translation-row', [
                    'entity' => $meetSession,
                    'field'  => 'name',
                    'label'  => __('Name'),
                    'type'   => 'text',
                ]) ?>
                <div class="row g-2 mt-1">
                    <div class="col-md-4">
                        <?= $this->Form->control('date', ['type' => 'date', 'label' => __('Date')]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('start_time', ['type' => 'time', 'label' => __('Start Time')]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('end_time', ['type' => 'time', 'label' => __('End Time')]) ?>
                    </div>
                </div>
                <div class="row g-2 mt-1">
                    <div class="col-md-6">
                        <?= $this->Form->control('warm_up_start_time', ['type' => 'time', 'label' => __('Warm-Up Start')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('warm_up_end_time', ['type' => 'time', 'label' => __('Warm-Up End')]) ?>
                    </div>
                </div>
                <?= $this->Form->control('place_id', ['options' => $places, 'empty' => __('-- None --'), 'label' => __('Place')]) ?>
                <?= $this->Form->control('place_hourly_cost', ['type' => 'number', 'label' => __('Place Hourly Cost'), 'step' => '0.01']) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/meet/sessions/view/' . $meetSession->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
