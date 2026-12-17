<?php
$this->assign('title', __('Edit Swim Event'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/events', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($swimEvent, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <?= $this->element('swim_event_definition_picker', ['swimEventDefinitionsData' => $swimEventDefinitionsData, 'currentDefinitionId' => $swimEvent->swim_event_definition_id]) ?>
                <?= $this->Form->control('swim_gender_id', ['options' => $swimGenders, 'label' => __('Gender')]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/swim/events', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
