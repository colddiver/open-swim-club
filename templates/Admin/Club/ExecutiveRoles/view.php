<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExecutiveRole $clubRole
 */
$this->assign('title', hd($clubRole->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/executive-roles'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/club/executive-roles/edit/' . $clubRole->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/club/executive-roles/delete/' . $clubRole->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this club role?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Club Role') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Name') ?></dt>
                    <dd class="col-sm-8"><?= hd($clubRole->name ?? '') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <div><?= $this->RichText->html($clubRole->description) ?></div>
            </div>
        </div>
    </div>
</div>
