<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetEventCombo $meetEventCombo
 * @var array $meets
 */
$this->assign('title', __('Edit Meet Event Combo') . ': ' . h($meetEventCombo->name));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/event-combos/view/' . $meetEventCombo->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($meetEventCombo, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Meet Event Combo Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('meet_id', ['options' => $meets, 'empty' => __('-- Select Meet --'), 'label' => __('Meet'), 'required' => true]) ?>
                <?= $this->Form->control('name', ['label' => __('Name'), 'required' => true, 'maxlength' => 255]) ?>
                <?= $this->Form->control('description', ['type' => 'textarea', 'label' => __('Description'), 'rows' => 3]) ?>
                <?= $this->Form->control('fee', ['type' => 'number', 'label' => __('Fee'), 'step' => '0.01', 'min' => 0]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/meet/event-combos/view/' . $meetEventCombo->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
