<?php
$this->assign('title', __('Edit Event Type'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/event-types', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($swimEventType, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity' => $swimEventType, 'field' => 'name', 'label' => __('Name'), 'type' => 'text', 'required' => true,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/swim/event-types', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
