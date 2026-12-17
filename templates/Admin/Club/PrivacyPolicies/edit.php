<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubPrivacyPolicy $privacyPolicy
 */
$this->assign('title', __('Edit Privacy Policy') . ' #' . $privacyPolicy->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/privacy-policies/view/' . $privacyPolicy->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($privacyPolicy, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Policy Text') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $privacyPolicy,
                    'field'    => 'description',
                    'label'    => __('Description'),
                    'type'     => 'rich',
                    'required' => true,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/privacy-policies/view/' . $privacyPolicy->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
