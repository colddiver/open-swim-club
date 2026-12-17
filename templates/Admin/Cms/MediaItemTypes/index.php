<?php
$this->assign('title', __('Media Item Types'));
$fields = [
    'name' => ['label' => __('Name'), 'hd' => true, 'link' => true],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Media Item Type'), '/admin/cms/media-item-types/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card"><div class="card-body p-0">
    <?= $this->List->index('CmsMediaItemTypes', $fields, $cmsMediaItemTypes, ['paginate' => true, 'adminPrefix' => true]) ?>
</div></div>
