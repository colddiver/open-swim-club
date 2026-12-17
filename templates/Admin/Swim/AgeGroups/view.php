<?php
$this->assign('title', __('Age Group'));
?>
<div class="mb-3 d-flex gap-2">
    <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/swim/age-groups/edit/' . $swimAgeGroup->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/age-groups', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/swim/age-groups/delete/' . $swimAgeGroup->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this record?')]) ?>
</div>
<div class="card">
    <div class="card-body">
        <dl class="row">
            <dt class="col-sm-3"><?= __('Label') ?></dt>
            <dd class="col-sm-9"><?= h($swimAgeGroup->label) ?></dd>
            <dt class="col-sm-3"><?= __('Min Age') ?></dt>
            <dd class="col-sm-9"><?= h($swimAgeGroup->min_age) ?></dd>
            <dt class="col-sm-3"><?= __('Max Age') ?></dt>
            <dd class="col-sm-9"><?= $swimAgeGroup->max_age !== null ? h($swimAgeGroup->max_age) : '<span class="text-muted">' . __('Open-ended') . '</span>' ?></dd>
        </dl>
    </div>
</div>
