<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetRuleGroup $meetRuleGroup
 */
$this->assign('title', hd($meetRuleGroup->description));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/rule-groups', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/rule-groups/edit/' . $meetRuleGroup->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/rule-groups/delete/' . $meetRuleGroup->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this rule group?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Rule Group Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Meet') ?></dt>
                    <dd class="col-sm-7">
                        <?= ($meetRuleGroup->meet ?? null)
                            ? $this->Html->link(hd($meetRuleGroup->meet->name), '/admin/meet/meets/view/' . $meetRuleGroup->meet->id, ['escape' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Description') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetRuleGroup->description) ?></dd>
                    <dt class="col-sm-5"><?= __('Scope') ?></dt>
                    <dd class="col-sm-7"><span class="badge text-bg-secondary"><?= h($meetRuleGroup->scope ?? '—') ?></span></dd>
                    <dt class="col-sm-5"><?= __('Logic') ?></dt>
                    <dd class="col-sm-7"><span class="badge text-bg-info"><?= h($meetRuleGroup->logic ?? '—') ?></span></dd>
                    <dt class="col-sm-5"><?= __('Max Events') ?></dt>
                    <dd class="col-sm-7"><?= $meetRuleGroup->max_events !== null ? h($meetRuleGroup->max_events) : __('No limit') ?></dd>
                    <dt class="col-sm-5"><?= __('Max Combos') ?></dt>
                    <dd class="col-sm-7"><?= $meetRuleGroup->max_combos !== null ? h($meetRuleGroup->max_combos) : __('No limit') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <?php if (!empty($meetRuleGroup->meet_rule_items)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><?= __('Rule Items ({0})', count($meetRuleGroup->meet_rule_items)) ?></span>
                <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('Add Rule Item'), '/admin/meet/rule-items/add', ['class' => 'btn btn-sm btn-outline-primary ms-auto', 'escape' => false]) ?>
            </div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Type') ?></th>
                            <th><?= __('Item ID') ?></th>
                            <th class="text-end"><?= __('Actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($meetRuleGroup->meet_rule_items as $item): ?>
                        <tr>
                            <td><span class="badge text-bg-secondary"><?= h($item->item_type ?? '—') ?></span></td>
                            <td>#<?= h($item->item_id ?? '—') ?></td>
                            <td class="text-end">
                                <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/meet/rule-items/edit/' . $item->id, ['class' => 'btn btn-sm btn-outline-primary', 'escape' => false]) ?>
                                <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/meet/rule-items/delete/' . $item->id, ['class' => 'btn btn-sm btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this rule item?')]) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
