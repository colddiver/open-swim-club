<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SwimStroke $stroke
 */
$this->assign('title', __('Stroke #{0}', $stroke->id));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/strokes', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/swim/strokes/edit/' . $stroke->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/swim/strokes/delete/' . $stroke->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this stroke?')]) ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Stroke Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Name') ?></dt>
                    <dd class="col-sm-8"><?= hd($stroke->name) ?></dd>
                    <dt class="col-sm-4"><?= __('Acronym') ?></dt>
                    <dd class="col-sm-8"><?= hd($stroke->acronym) ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
