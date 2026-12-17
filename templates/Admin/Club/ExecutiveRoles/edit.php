<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExecutiveRole $clubRole
 */
$this->assign('title', __('{0}: {1}', __('Edit Club Role'), hd($clubRole->name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/executive-roles/view/' . $clubRole->id), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($clubRole, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Club Role Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $clubRole,
                    'field'    => 'name',
                    'label'    => __('Name'),
                    'type'     => 'text',
                    'required' => true,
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
                    'entity'   => $clubRole,
                    'field'    => 'description',
                    'label'    => __('Description'),
                    'type'     => 'rich',
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/club/executive-roles/view/' . $clubRole->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
