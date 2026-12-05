<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetEventComboItem $meetEventComboItem
 * @var array $meetEventCombos
 * @var array $meetSessionEvents
 */
$this->assign('title', __('Edit Meet Event Combo Item') . ' #' . $meetEventComboItem->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/event-combo-items/view/' . $meetEventComboItem->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($meetEventComboItem, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Combo Item Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('combo_id', ['options' => $meetEventCombos, 'empty' => __('-- Select Combo --'), 'label' => __('Combo'), 'required' => true]) ?>
                <?= $this->Form->control('meet_session_event_id', ['options' => $meetSessionEvents, 'empty' => __('-- Select Session Event --'), 'label' => __('Session Event'), 'required' => true]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/meet/event-combo-items/view/' . $meetEventComboItem->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
