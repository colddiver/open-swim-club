<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubPracticeGroup $practiceGroup
 */
$this->assign('title', hd($practiceGroup->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/practice-groups'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/club/practice-groups/edit/' . $practiceGroup->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/club/practice-groups/delete/' . $practiceGroup->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this practice group?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Practice Group') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Name') ?> <span class="badge bg-secondary">EN</span></dt>
                    <dd class="col-sm-8"><?= hd($practiceGroup->translation('en')->name ?? '') ?></dd>
                    <dt class="col-sm-4"><?= __('Name') ?> <span class="badge bg-secondary">FR</span></dt>
                    <dd class="col-sm-8"><?= hd($practiceGroup->translation('fr')->name ?? '') ?></dd>
                    <dt class="col-sm-4"><?= __('Sort Order') ?></dt>
                    <dd class="col-sm-8"><?= h($practiceGroup->sort_order) ?></dd>
                    <dt class="col-sm-4"><?= __('Color') ?></dt>
                    <dd class="col-sm-8">
                        <?php if (!empty($practiceGroup->color)): ?>
                        <span style="display:inline-block;width:24px;height:24px;background:<?= h($practiceGroup->color) ?>;border-radius:4px;border:1px solid #ccc;vertical-align:middle;"></span>
                        <span class="ms-2"><?= h($practiceGroup->color) ?></span>
                        <?php else: ?>
                        <span class="text-muted"><?= __('None') ?></span>
                        <?php endif; ?>
                    </dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Description') ?> <span class="badge bg-secondary">EN</span></dt>
                    <dd class="col-sm-8"><?= hd($practiceGroup->translation('en')->description ?? '') ?></dd>
                    <dt class="col-sm-4"><?= __('Description') ?> <span class="badge bg-secondary">FR</span></dt>
                    <dd class="col-sm-8"><?= hd($practiceGroup->translation('fr')->description ?? '') ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
