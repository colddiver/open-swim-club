<?php
$this->assign('title', __('Edit Event Definition'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/event-definitions', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($swimEventDefinition, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('swim_event_type_id', ['options' => $swimEventTypes, 'label' => __('Event Type')]) ?>
                <?= $this->Form->control('swim_stroke_id', ['options' => $swimStrokes, 'label' => __('Stroke')]) ?>
                <?= $this->Form->control('distance', ['label' => __('Distance')]) ?>
                <?= $this->Form->control('is_relay', ['type' => 'checkbox', 'label' => __('Is Relay')]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/swim/event-definitions', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
