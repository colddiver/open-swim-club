<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExpenseType $expenseType
 */
$this->assign('title', __('{0}: {1}', __('Edit Expense Type'), hd($expenseType->name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/expense-types/view/' . $expenseType->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($expenseType, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Expense Type Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $expenseType,
                    'field'     => 'name',
                    'label'     => __('Name'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 100,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $expenseType,
                    'field'    => 'description',
                    'label'    => __('Description'),
                    'type'     => 'textarea',
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/expense-types/view/' . $expenseType->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
