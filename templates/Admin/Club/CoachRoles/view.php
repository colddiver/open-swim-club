<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCoachRole $coachRole
 */
$this->assign('title', hd($coachRole->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/coach-roles'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/club/coach-roles/edit/' . $coachRole->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/club/coach-roles/delete/' . $coachRole->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this coach role?')]) ?>
    </div>
</div>
<div class="col-md-5">
    <div class="card">
        <div class="card-header fw-semibold"><?= __('Coach Role') ?></div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-4"><?= __('Name') ?></dt>
                <dd class="col-sm-8"><?= hd($coachRole->name ?? '') ?></dd>
            </dl>
        </div>
    </div>
</div>
