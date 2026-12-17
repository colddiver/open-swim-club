<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubRevenue $clubRevenue
 */

use App\Lib\LocalDate;

$this->assign('title', __('Revenue') . ' #' . $clubRevenue->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/season/revenues'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/season/revenues/edit/' . $clubRevenue->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/season/revenues/delete/' . $clubRevenue->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this revenue?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Revenue Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Season') ?></dt>
                    <dd class="col-sm-7"><?= hd($clubRevenue->season->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Type') ?></dt>
                    <dd class="col-sm-7"><?= hd($clubRevenue->club_revenue_type->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Amount') ?></dt>
                    <dd class="col-sm-7"><?= $clubRevenue->amount ? $this->Number->currency($clubRevenue->amount) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Date') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::day($clubRevenue->date) ?: '—') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <div><?= $this->RichText->html($clubRevenue->description) ?></div>
            </div>
        </div>
    </div>
</div>
