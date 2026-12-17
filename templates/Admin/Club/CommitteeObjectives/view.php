<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCommitteeObjective $committeeObjective
 */
$this->assign('title', hd($committeeObjective->title ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/committee-objectives'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/club/committee-objectives/edit/' . $committeeObjective->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/club/committee-objectives/delete/' . $committeeObjective->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this objective?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Committee') ?></dt>
                    <dd class="col-sm-7"><?= $this->Html->link(hd($committeeObjective->club_committee->name ?? '—'), '/admin/club/committees/view/' . $committeeObjective->club_committee_id, ['escapeTitle' => false]) ?></dd>
                    <dt class="col-sm-5"><?= __('Season') ?></dt>
                    <dd class="col-sm-7"><?= hd($committeeObjective->season->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Title') ?></dt>
                    <dd class="col-sm-7"><?= hd($committeeObjective->title ?? '') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <div><?= $this->RichText->html($committeeObjective->description) ?></div>
            </div>
        </div>
    </div>
</div>
