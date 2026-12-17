<?php
/**
 * One product photograph's alt text.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\StoreProductPhoto $photo
 * @var string $back
 */
$this->assign('title', __('Alt text'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $back, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($photo, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-lg-4">
        <div class="card">
            <div class="card-body text-center">
                <img src="<?= h($photo->file_path) ?>" alt="" class="img-fluid" style="max-height:320px;object-fit:contain">
                <p class="small text-muted mt-2 mb-0"><?= h($photo->store_product?->name ?? '') ?></p>
            </div>
        </div>
    </div>
    <div class="col-lg-8">
        <?= $this->element('ai_draft_panel', [
            'surface' => \App\Service\Ai\Drafting\Surfaces::PHOTO_ALT,
            'help' => 'managing-the-store',
            'fields' => ['alt_text'],
            'record' => $photo->id,
            'image' => true,
            'hint' => __('Optional. For example: shown first on the product page'),
        ]) ?>
        <div class="card">
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $photo,
                    'field'     => 'alt_text',
                    'label'     => __('Alt text'),
                    'type'      => 'textarea',
                    'rows'      => 2,
                    'maxlength' => 250,
                ]) ?>
                <p class="form-text text-muted mb-0"><?= __('What the photograph shows, read aloud to members who cannot see it. Without one, the product\'s name is read.') ?></p>
            </div>
        </div>
        <div class="d-flex gap-2 mt-3">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save') ?></button>
            <?= $this->Html->link(__('Cancel'), $back, ['class' => 'btn btn-outline-secondary']) ?>
        </div>
    </div>
</div>
<?= $this->Form->end() ?>
