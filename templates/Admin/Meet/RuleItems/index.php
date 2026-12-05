<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetRuleItem[]|\Cake\Collection\CollectionInterface $meetRuleItems
 */
$this->assign('title', __('Meet Rule Items'));
$fields = [
    'meet_rule_group.description' => ['label' => __('Rule Group'), 'hd' => true, 'link' => true, 'sortable' => false],
    'item_type'                   => ['label' => __('Type'), 'format' => 'badge', 'badgeMap' => []],
    'item_id'                     => ['label' => __('Item ID')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Rule Item'), '/admin/meet/rule-items/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetRuleItems', $fields, $meetRuleItems, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
