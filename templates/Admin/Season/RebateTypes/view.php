<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonRebateType $rebateType
 */
$this->assign('title', hd($rebateType->description ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/season/rebate-types', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/season/rebate-types/edit/' . $rebateType->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/season/rebate-types/delete/' . $rebateType->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this rebate type?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Rebate Type') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Code') ?></dt>
                    <dd class="col-sm-7"><code><?= h($rebateType->code) ?></code></dd>
                    <dt class="col-sm-5"><?= __('Amount') ?></dt>
                    <dd class="col-sm-7"><?= h($rebateType->amount) ?></dd>
                    <dt class="col-sm-5"><?= __('Max Amount') ?></dt>
                    <dd class="col-sm-7"><?= $rebateType->max_amount !== null ? h($rebateType->max_amount) : '<span class="text-muted">' . __('N/A') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Is Percentage') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($rebateType->is_percentage): ?>
                        <span class="badge bg-info"><?= __('Percentage') ?></span>
                        <?php else: ?>
                        <span class="badge bg-secondary"><?= __('Fixed') ?></span>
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
                    <dd class="col-sm-8"><?= hd($rebateType->translation('en')->description ?? '') ?></dd>
                    <dt class="col-sm-4"><?= __('Description') ?> <span class="badge bg-secondary">FR</span></dt>
                    <dd class="col-sm-8"><?= hd($rebateType->translation('fr')->description ?? '') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <?php if (!empty($rebateType->season_rebate_rules)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Rebate Rules') ?></div>
            <div class="card-body p-0">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th><?= __('ID') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rebateType->season_rebate_rules as $rule): ?>
                        <tr>
                            <td><?= h($rule->id) ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
