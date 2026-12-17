<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Place $place
 * @var array $courses
 * @var array $placeTypes
 */
$this->assign('title', __('New Place'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/places'), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<?= $this->Form->create($place, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <?= $this->element('admin/place_fields', compact('place', 'courses', 'placeTypes')) ?>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Place') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/places'), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
