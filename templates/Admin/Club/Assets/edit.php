<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubAsset $clubAsset
 * @var array $users
 */
$this->assign('title', __('{0}: {1}', __('Edit Asset'), hd($clubAsset->name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/assets/view/' . $clubAsset->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($clubAsset, ['url' => $this->request->getRequestTarget(), 'type' => 'file']) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Asset Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $clubAsset,
                    'field'     => 'name',
                    'label'     => __('Name'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 100,
                ]) ?>
                <div class="row g-3">
                    <div class="col-md-4">
                        <?= $this->Form->control('quantity', ['type' => 'number', 'label' => __('Quantity'), 'min' => 0]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('unit_purchase_price', ['type' => 'number', 'label' => __('Unit Price ($)'), 'min' => 0, 'step' => '0.01']) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('purchase_date', ['type' => 'date', 'label' => __('Purchase Date')]) ?>
                    </div>
                </div>
                <?= $this->Form->control('serial_number', ['label' => __('Serial Number'), 'maxlength' => 100]) ?>
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'selId' => $clubAsset->user_id ?? '', 'label' => __('Custodian'), 'required' => false]) ?>
                <?= $this->element('photo_upload', ['entity' => $clubAsset]) ?>
                <?= $this->Form->control('is_discarded', ['type' => 'checkbox', 'label' => __('Discarded')]) ?>
                <div id="discarded-date-wrap">
                    <?= $this->Form->control('discarded_date', ['type' => 'date', 'label' => __('Discarded Date')]) ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $clubAsset,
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
        <?= $this->Html->link(__('Cancel'), '/admin/club/assets/view/' . $clubAsset->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
