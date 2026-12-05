<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetFee[]|\Cake\Collection\CollectionInterface $meetFees
 */
$this->assign('title', __('Meet Fees'));
$fields = [
    'meet.name' => ['label' => __('Meet'), 'hd' => true, 'link' => true, 'sortable' => false],
    'fee_type'  => ['label' => __('Fee Type'), 'format' => 'badge', 'badgeMap' => []],
    'amount'    => ['label' => __('Amount')],
    'currency'  => ['label' => __('Currency')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Meet Fee'), '/admin/meet/fees/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('MeetFees', $fields, $meetFees, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
