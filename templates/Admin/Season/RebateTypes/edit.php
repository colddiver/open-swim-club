<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonRebateType $rebateType
 */
$this->assign('title', __('{0}: {1}', __('Edit Rebate Type'), hd($rebateType->name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/season/rebate-types/view/' . $rebateType->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($rebateType, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Rebate Type Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('code', ['label' => __('Code'), 'required' => true, 'maxlength' => 50]) ?>
                <?= $this->Form->control('is_percentage', ['label' => __('Is Percentage')]) ?>
                <?= $this->Form->control('amount', ['type' => 'number', 'step' => '0.01', 'label' => __('Amount'), 'required' => true]) ?>
                <?= $this->Form->control('max_amount', ['type' => 'number', 'step' => '0.01', 'label' => __('Max Amount ($)')]) ?>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Labels & Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $rebateType,
                    'field'     => 'name',
                    'label'     => __('Name'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 100,
                ]) ?>
                <?= $this->element('translation-row', [
                    'entity'    => $rebateType,
                    'field'     => 'notes',
                    'label'     => __('Notes'),
                    'type'      => 'textarea',
                    'required'  => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/season/rebate-types/view/' . $rebateType->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
