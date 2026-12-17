<?php
$this->assign('title', __('Edit Inventory Movement Reason'));
$locales  = $configuredLocales ?? ['en'];
$allTrans = $reason->get('_translations') ?? [];
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/store/inventory-movement-reasons', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($reason, ['url' => $this->request->getRequestTarget()]) ?>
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
                           value="<?= h($allTrans[$locale]->name ?? $reason->name ?? '') ?>">
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/store/inventory-movement-reasons', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
