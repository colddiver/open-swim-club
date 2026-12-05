<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubAsset $clubAsset
 */
$this->assign('title', hd($clubAsset->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/assets', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/club/assets/edit/' . $clubAsset->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/club/assets/delete/' . $clubAsset->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this asset?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Asset Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($clubAsset->name ?? '') ?></dd>
                    <dt class="col-sm-5"><?= __('Quantity') ?></dt>
                    <dd class="col-sm-7"><?= h($clubAsset->quantity ?? 1) ?></dd>
                    <dt class="col-sm-5"><?= __('Purchase Price') ?></dt>
                    <dd class="col-sm-7"><?= $clubAsset->unit_purchase_price ? $this->Number->currency($clubAsset->unit_purchase_price) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Purchase Date') ?></dt>
                    <dd class="col-sm-7"><?= h($clubAsset->purchase_date?->format('Y-m-d') ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Serial #') ?></dt>
                    <dd class="col-sm-7"><?= hd($clubAsset->serial_number ?: '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Status') ?></dt>
                    <dd class="col-sm-7"><?= ($clubAsset->is_discarded ?? false) ? '<span class="badge text-bg-secondary">' . __('Discarded') . '</span>' : '<span class="badge text-bg-success">' . __('Active') . '</span>' ?></dd>
                    <?php if ($clubAsset->is_discarded && $clubAsset->discarded_date): ?>
                    <dt class="col-sm-5"><?= __('Discarded') ?></dt>
                    <dd class="col-sm-7"><?= h($clubAsset->discarded_date->format('Y-m-d')) ?></dd>
                    <?php endif; ?>
                    <dt class="col-sm-5"><?= __('Custodian') ?></dt>
                    <dd class="col-sm-7"><?= hd($clubAsset->user->full_name ?? '—') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <div><?= html_entity_decode($clubAsset->description ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></div>
            </div>
        </div>
    </div>
</div>
