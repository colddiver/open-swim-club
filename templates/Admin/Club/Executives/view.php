<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExecutive $clubExecutive
 */
$this->assign('title', __('Club Executive'));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/executives'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/club/executives/edit/' . $clubExecutive->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/club/executives/delete/' . $clubExecutive->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Remove this executive?')]) ?>
    </div>
</div>
<div class="col-md-5">
    <div class="card">
        <div class="card-header fw-semibold"><?= __('Details') ?></div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-4"><?= __('Member') ?></dt>
                <dd class="col-sm-8"><?= h(trim(($clubExecutive->user->first_name ?? '') . ' ' . ($clubExecutive->user->last_name ?? '')) ?: $clubExecutive->user_id) ?></dd>
                <dt class="col-sm-4"><?= __('Role') ?></dt>
                <dd class="col-sm-8"><?= hd($clubExecutive->club_executive_role->name ?? '—') ?></dd>
                <dt class="col-sm-4"><?= __('Season') ?></dt>
                <dd class="col-sm-8"><?= hd($clubExecutive->season->name ?? '—') ?></dd>
            </dl>
        </div>
    </div>
</div>
