<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubLiabilityWaiver $liabilityWaiver
 */
$this->assign('title', __('Edit Liability Waiver') . ' #' . $liabilityWaiver->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/liability-waivers/view/' . $liabilityWaiver->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($liabilityWaiver, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Waiver Body') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $liabilityWaiver,
                    'field'    => 'waiver_body',
                    'label'    => __('Waiver Body'),
                    'type'     => 'rich',
                    'required' => true,
                    'rows'     => 15,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/liability-waivers/view/' . $liabilityWaiver->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
