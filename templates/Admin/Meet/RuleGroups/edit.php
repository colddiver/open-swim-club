<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetRuleGroup $meetRuleGroup
 * @var array $meets
 */
$this->assign('title', __('Edit Rule Group') . ' #' . $meetRuleGroup->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/rule-groups/view/' . $meetRuleGroup->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($meetRuleGroup, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Rule Group Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('meet_id', ['options' => $meets, 'empty' => __('-- Select Meet --'), 'label' => __('Meet'), 'required' => true]) ?>
                <?= $this->Form->control('description', ['label' => __('Description'), 'required' => true]) ?>
                <div class="row g-2">
                    <div class="col-md-6">
                        <?= $this->Form->control('scope', ['options' => ['meet' => __('Meet'), 'session' => __('Session')], 'label' => __('Scope')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('logic', ['options' => ['AND' => 'AND', 'OR' => 'OR', 'XOR' => 'XOR'], 'label' => __('Logic')]) ?>
                    </div>
                </div>
                <div class="row g-2 mt-1">
                    <div class="col-md-6">
                        <?= $this->Form->control('max_events', ['type' => 'number', 'label' => __('Max Events'), 'min' => 0, 'placeholder' => __('No limit')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('max_combos', ['type' => 'number', 'label' => __('Max Combos'), 'min' => 0, 'placeholder' => __('No limit')]) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/meet/rule-groups/view/' . $meetRuleGroup->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
