<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetRuleItem $meetRuleItem
 * @var array $meetRuleGroups
 */
$this->assign('title', __('Edit Rule Item') . ' #' . $meetRuleItem->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/rule-items/view/' . $meetRuleItem->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($meetRuleItem, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Rule Item Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('meet_rule_group_id', ['options' => $meetRuleGroups, 'empty' => __('-- Select Rule Group --'), 'label' => __('Rule Group'), 'required' => true]) ?>
                <?= $this->Form->control('item_type', ['options' => ['session_event' => __('Session Event'), 'combo' => __('Combo')], 'empty' => __('-- Select Type --'), 'label' => __('Item Type'), 'required' => true]) ?>
                <?= $this->Form->control('item_id', ['type' => 'number', 'label' => __('Item ID'), 'min' => 1, 'required' => true]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/meet/rule-items/view/' . $meetRuleItem->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
