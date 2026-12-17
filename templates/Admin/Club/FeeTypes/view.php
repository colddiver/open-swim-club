<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubFeeType $feeType
 */
$this->assign('title', hd($feeType->description ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/fee-types', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/club/fee-types/edit/' . $feeType->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/club/fee-types/delete/' . $feeType->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this fee type?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Fee Type') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Code') ?></dt>
                    <dd class="col-sm-7"><code><?= h($feeType->code) ?></code></dd>
                    <dt class="col-sm-5"><?= __('Applies To') ?></dt>
                    <dd class="col-sm-7"><?= h($feeType->applies_to) ?></dd>
                    <dt class="col-sm-5"><?= __('Gov. Body Fee') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($feeType->is_governing_body_fee): ?>
                        <span class="badge bg-info"><?= __('Yes') ?></span>
                        <?php else: ?>
                        <span class="badge bg-secondary"><?= __('No') ?></span>
                        <?php endif; ?>
                    </dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Description') ?> <span class="badge bg-secondary">EN</span></dt>
                    <dd class="col-sm-8"><?= hd($feeType->translation('en')->description ?? '') ?></dd>
                    <dt class="col-sm-4"><?= __('Description') ?> <span class="badge bg-secondary">FR</span></dt>
                    <dd class="col-sm-8"><?= hd($feeType->translation('fr')->description ?? '') ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
