<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExpenseType[]|\Cake\Collection\CollectionInterface $expenseTypes
 */
$this->assign('title', __('Expense Types'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Expense Type'), '/admin/club/expense-types/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubExpenseTypes', $fields, $expenseTypes, [
            'paginate'    => true,
            'search'      => 'name',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
