<?php
$this->assign('title', __('Edit Order Status'));
$locales  = $configuredLocales ?? ['en'];
$allTrans = $storeOrderStatus->get('_translations') ?? [];
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/order-statuses', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($storeOrderStatus, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Name') ?></div>
            <div class="card-body row g-2">
                <?php foreach ($locales as $locale): ?>
                <div class="col-md-6">
                    <label class="form-label" for="name-<?= h($locale) ?>">
                        <?= __('Name') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                    </label>
                    <input type="text" name="_translations[<?= h($locale) ?>][name]" id="name-<?= h($locale) ?>"
                           class="form-control"
                           value="<?= h($allTrans[$locale]->name ?? $storeOrderStatus->name ?? '') ?>">
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body row g-2">
                <div class="col-md-4">
                    <?= $this->Form->control('display_order', ['label' => __('Display Order')]) ?>
                </div>
                <div class="col-12">
                    <?= $this->Form->control('applies_to_individual_orders', ['type' => 'checkbox', 'label' => __('Applies to individual orders')]) ?>
                </div>
                <div class="col-12">
                    <?= $this->Form->control('applies_to_group_orders', ['type' => 'checkbox', 'label' => __('Applies to group orders')]) ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/store/order-statuses', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
