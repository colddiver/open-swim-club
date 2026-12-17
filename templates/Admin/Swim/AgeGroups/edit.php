<?php
$this->assign('title', __('Edit Age Group'));
$locales  = $configuredLocales ?? ['en'];
$allTrans = $swimAgeGroup->get('_translations') ?? [];
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/age-groups', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($swimAgeGroup, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Label') ?></div>
            <div class="card-body row g-2">
                <?php foreach ($locales as $locale): ?>
                <div class="col-md-6">
                    <label class="form-label" for="label-<?= h($locale) ?>">
                        <?= __('Label') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                    </label>
                    <input type="text" name="_translations[<?= h($locale) ?>][label]" id="label-<?= h($locale) ?>"
                           class="form-control"
                           value="<?= h($allTrans[$locale]->label ?? $swimAgeGroup->label ?? '') ?>">
                </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Age Range') ?></div>
            <div class="card-body row g-2">
                <div class="col-md-4">
                    <?= $this->Form->control('min_age', ['label' => __('Min Age')]) ?>
                </div>
                <div class="col-md-4">
                    <?= $this->Form->control('max_age', ['label' => __('Max Age (blank = open-ended)')]) ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/swim/age-groups', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
