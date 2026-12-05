<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetRuleGroup[]|\Cake\Collection\CollectionInterface $meetRuleGroups
 */
$this->assign('title', __('Meet Rule Groups'));
$fields = [
    'meet.name'   => ['label' => __('Meet'), 'hd' => true, 'sortable' => false],
    'description' => ['label' => __('Description'), 'hd' => true, 'link' => true],
    'scope'       => ['label' => __('Scope'), 'format' => 'badge', 'badgeMap' => []],
    'logic'       => ['label' => __('Logic'), 'format' => 'badge', 'badgeMap' => []],
    'max_events'  => ['label' => __('Max Events')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Rule Group'), '/admin/meet/rule-groups/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetRuleGroups', $fields, $meetRuleGroups, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
