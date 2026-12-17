<?php
$this->assign('title', __('Swim Event'));
?>
<div class="mb-3 d-flex gap-2">
    <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/swim/swim-events/edit/' . $swimEvent->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/swim-events', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/swim/swim-events/delete/' . $swimEvent->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this record?')]) ?>
</div>
<div class="card">
    <div class="card-body">
        <dl class="row">
                    <dt class="col-sm-3"><?= __('Definition') ?></dt>
                    <dd class="col-sm-9"><?= h($swimEvent->swim_event_definition_id) ?></dd>
                    <dt class="col-sm-3"><?= __('Gender') ?></dt>
                    <dd class="col-sm-9"><?= h($swimEvent->swim_gender_id) ?></dd>
        </dl>
    </div>
</div>
