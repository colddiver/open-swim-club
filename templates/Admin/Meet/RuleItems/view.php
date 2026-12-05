<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetRuleItem $meetRuleItem
 */
$this->assign('title', __('Rule Item') . ' #' . $meetRuleItem->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/rule-items', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/rule-items/edit/' . $meetRuleItem->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/rule-items/delete/' . $meetRuleItem->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this rule item?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Rule Item Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Rule Group') ?></dt>
                    <dd class="col-sm-7">
                        <?= ($meetRuleItem->meet_rule_group ?? null)
                            ? $this->Html->link(hd($meetRuleItem->meet_rule_group->description ?? ''), '/admin/meet/rule-groups/view/' . $meetRuleItem->meet_rule_group_id, ['escape' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Item Type') ?></dt>
                    <dd class="col-sm-7"><span class="badge text-bg-secondary"><?= h($meetRuleItem->item_type ?? '—') ?></span></dd>
                    <dt class="col-sm-5"><?= __('Item ID') ?></dt>
                    <dd class="col-sm-7">#<?= h($meetRuleItem->item_id ?? '—') ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
