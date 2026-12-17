<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\PlaceType $placeType
 * @var array $configuredLocales
 */
$this->assign('title', __('{0}: {1}', __('Edit Place Type'), h($placeType->name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/places', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<?= $this->Form->create($placeType, ['url' => $this->request->getRequestTarget()]) ?>
<div class="card" style="max-width:640px">
    <div class="card-header fw-semibold"><?= __('Place Type') ?></div>
    <div class="card-body">
        <div class="row g-3">
            <?= $this->element('translation-row', [
                'entity'    => $placeType,
                'field'     => 'name',
                'label'     => __('Name'),
                'type'      => 'text',
                'required'  => true,
                'maxlength' => 80,
            ]) ?>
        </div>
    </div>
    <div class="card-footer d-flex gap-2">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg"></i> <?= __('Save') ?>
        </button>
        <?= $this->Html->link(__('Cancel'), '/admin/places', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
