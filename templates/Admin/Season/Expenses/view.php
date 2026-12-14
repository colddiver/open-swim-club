<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExpense $clubExpense
 */
$this->assign('title', __('Expense') . ' #' . $clubExpense->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/season/expenses', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/season/expenses/edit/' . $clubExpense->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/season/expenses/delete/' . $clubExpense->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this expense?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Expense Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Season') ?></dt>
                    <dd class="col-sm-7"><?= hd($clubExpense->season->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Type') ?></dt>
                    <dd class="col-sm-7"><?= hd($clubExpense->club_expense_type->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Amount') ?></dt>
                    <dd class="col-sm-7"><?= $clubExpense->amount ? $this->Number->currency($clubExpense->amount) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Date') ?></dt>
                    <dd class="col-sm-7"><?= h($clubExpense->date?->format('Y-m-d') ?? '—') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <div><?= html_entity_decode($clubExpense->description ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></div>
            </div>
        </div>
    </div>
</div>
