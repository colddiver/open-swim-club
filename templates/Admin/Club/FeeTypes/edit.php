<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubFeeType $feeType
 */
$this->assign('title', __('{0}: {1}', __('Edit Fee Type'), hd($feeType->description ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/fee-types/view/' . $feeType->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($feeType, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Fee Type Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('code', ['label' => __('Code'), 'required' => true, 'maxlength' => 50]) ?>
                <?= $this->Form->control('applies_to', ['options' => ['club' => __('Club'), 'coach' => __('Coach'), 'swimmer' => __('Swimmer')], 'label' => __('Applies To'), 'required' => true]) ?>
                <?= $this->Form->control('is_governing_body_fee', ['label' => __('Is Governing Body Fee')]) ?>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $feeType,
                    'field'     => 'description',
                    'label'     => __('Description'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 255,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/fee-types/view/' . $feeType->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
