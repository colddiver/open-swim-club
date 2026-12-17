<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCommitteeMember $committeeMember
 */
$this->assign('title', __('Committee Member'));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/committee-members'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/club/committee-members/edit/' . $committeeMember->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/club/committee-members/delete/' . $committeeMember->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Remove this committee member?')]) ?>
    </div>
</div>
<div class="col-md-5">
    <div class="card">
        <div class="card-header fw-semibold"><?= __('Details') ?></div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-4"><?= __('Member') ?></dt>
                <dd class="col-sm-8"><?= hd($committeeMember->user->full_name ?? $committeeMember->user_id) ?></dd>
                <dt class="col-sm-4"><?= __('Committee') ?></dt>
                <dd class="col-sm-8"><?= $this->Html->link(hd($committeeMember->club_committee->name ?? '—'), '/admin/club/committees/view/' . $committeeMember->club_committee_id, ['escapeTitle' => false]) ?></dd>
                <dt class="col-sm-4"><?= __('Season') ?></dt>
                <dd class="col-sm-8"><?= hd($committeeMember->season->name ?? '—') ?></dd>
                <dt class="col-sm-4"><?= __('Chair') ?></dt>
                <dd class="col-sm-8"><?= $committeeMember->is_chair ? '<span class="badge text-bg-primary">' . __('Yes') . '</span>' : __('No') ?></dd>
            </dl>
        </div>
    </div>
</div>
