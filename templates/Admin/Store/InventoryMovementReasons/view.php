<?php
$this->assign('title', hd($reason->name ?? __('Inventory Movement Reason')));
?>
<div class="mb-3 d-flex gap-2">
    <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/store/inventory-movement-reasons/edit/' . $reason->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/inventory-movement-reasons', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/store/inventory-movement-reasons/delete/' . $reason->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this reason?')]) ?>
</div>
<div class="card">
    <div class="card-body">
        <dl class="row mb-0">
            <dt class="col-sm-3"><?= __('Name') ?></dt>
            <dd class="col-sm-9"><?= h($reason->name) ?></dd>
        </dl>
    </div>
</div>
