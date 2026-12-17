<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubAwardRecipient $awardRecipient
 */
$this->assign('title', __('Award Recipient'));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/award-recipients'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/club/award-recipients/edit/' . $awardRecipient->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/club/award-recipients/delete/' . $awardRecipient->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Remove this award recipient?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Recipient') ?></dt>
                    <dd class="col-sm-8"><?= hd($awardRecipient->user->full_name ?? $awardRecipient->user_id) ?></dd>
                    <dt class="col-sm-4"><?= __('Award') ?></dt>
                    <dd class="col-sm-8"><?= $this->Html->link(hd($awardRecipient->club_award->name ?? '—'), '/admin/club/awards/view/' . $awardRecipient->club_award_id, ['escapeTitle' => false]) ?></dd>
                    <dt class="col-sm-4"><?= __('Season') ?></dt>
                    <dd class="col-sm-8"><?= hd($awardRecipient->season->name ?? '—') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Message') ?></div>
            <div class="card-body">
                <div><?= $this->RichText->html($awardRecipient->message) ?></div>
            </div>
        </div>
    </div>
</div>
