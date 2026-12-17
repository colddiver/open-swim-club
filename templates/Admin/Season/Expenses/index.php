<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExpense[]|\Cake\Collection\CollectionInterface $clubExpenses
 */
$this->assign('title', __('Season Expenses'));
$fields = [
    'season.name'        => ['label' => __('Season'), 'hd' => true, 'sortable' => false, 'link' => true],
    'club_expense_type.name' => ['label' => __('Type'), 'hd' => true, 'sortable' => false],
    'amount'             => ['label' => __('Amount'), 'format' => 'currency'],
    'date'               => ['label' => __('Date')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Expense'), '/admin/season/expenses/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubExpenses', $fields, $clubExpenses, [
            'paginate'    => true,
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
