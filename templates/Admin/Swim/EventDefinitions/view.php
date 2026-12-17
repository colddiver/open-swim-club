<?php
$this->assign('title', __('Event Definition'));
?>
<div class="mb-3 d-flex gap-2">
    <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/swim/event-definitions/edit/' . $swimEventDefinition->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/event-definitions', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/swim/event-definitions/delete/' . $swimEventDefinition->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this record?')]) ?>
</div>
<div class="card">
    <div class="card-body">
        <dl class="row">
                    <dt class="col-sm-3"><?= __('Event Type') ?></dt>
                    <dd class="col-sm-9"><?= h($swimEventDefinition->swim_event_type_id) ?></dd>
                    <dt class="col-sm-3"><?= __('Stroke') ?></dt>
                    <dd class="col-sm-9"><?= h($swimEventDefinition->swim_stroke_id) ?></dd>
                    <dt class="col-sm-3"><?= __('Distance') ?></dt>
                    <dd class="col-sm-9"><?= h($swimEventDefinition->distance) ?></dd>
                    <dt class="col-sm-3"><?= __('Is Relay') ?></dt>
                    <dd class="col-sm-9"><?= h($swimEventDefinition->is_relay) ?></dd>
        </dl>
    </div>
</div>
