<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExpenseType $expenseType
 */
$this->assign('title', hd($expenseType->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/expense-types', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/club/expense-types/edit/' . $expenseType->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/club/expense-types/delete/' . $expenseType->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this expense type?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Expense Type') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Name') ?></dt>
                    <dd class="col-sm-8"><?= hd($expenseType->name ?? '') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <div><?= html_entity_decode($expenseType->description ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></div>
            </div>
        </div>
    </div>
</div>
