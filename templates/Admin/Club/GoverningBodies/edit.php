<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubGoverningBody $governingBody
 */
$this->assign('title', __('{0}: {1}', __('Edit Governing Body'), hd($governingBody->name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/governing-bodies', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($governingBody, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Governing Body Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $governingBody,
                    'field'     => 'name',
                    'label'     => __('Name'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 100,
                ]) ?>
                <?= $this->element('translation-row', [
                    'entity'   => $governingBody,
                    'field'    => 'website',
                    'label'    => __('Website'),
                    'type'     => 'url',
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/governing-bodies', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
