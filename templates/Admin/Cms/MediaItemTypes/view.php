<?php
$this->assign('title', __('Media Item Type'));
?>
<div class="mb-3 d-flex gap-2">
    <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/cms/media-item-types/edit/' . $cmsMediaItemType->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/cms/media-item-types', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/cms/media-item-types/delete/' . $cmsMediaItemType->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this record?')]) ?>
</div>
<div class="card">
    <div class="card-body">
        <dl class="row">
                    <dt class="col-sm-3"><?= __('Name') ?></dt>
                    <dd class="col-sm-9"><?= h($cmsMediaItemType->name) ?></dd>
        </dl>
    </div>
</div>
