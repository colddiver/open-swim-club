<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetFee $meetFee
 */
$this->assign('title', __('Meet Fee') . ' #' . $meetFee->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/fees', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/fees/edit/' . $meetFee->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/fees/delete/' . $meetFee->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this meet fee?')]) ?>
    </div>
</div>
<div class="col-md-5">
    <div class="card">
        <div class="card-header fw-semibold"><?= __('Meet Fee Details') ?></div>
        <div class="card-body">
            <dl class="row mb-0">
                <dt class="col-sm-4"><?= __('Meet') ?></dt>
                <dd class="col-sm-8"><?= $meetFee->meet ? $this->Html->link(hd($meetFee->meet->name ?? ''), '/admin/meet/meets/view/' . $meetFee->meet_id, ['escape' => false]) : '—' ?></dd>
                <dt class="col-sm-4"><?= __('Fee Type') ?></dt>
                <dd class="col-sm-8"><span class="badge text-bg-secondary"><?= h($meetFee->fee_type ?? '—') ?></span></dd>
                <dt class="col-sm-4"><?= __('Amount') ?></dt>
                <dd class="col-sm-8"><?= h($meetFee->amount ?? '—') ?></dd>
                <dt class="col-sm-4"><?= __('Currency') ?></dt>
                <dd class="col-sm-8"><?= h($meetFee->currency ?? '—') ?></dd>
            </dl>
        </div>
    </div>
</div>
