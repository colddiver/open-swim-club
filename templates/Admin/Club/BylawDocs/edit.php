<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubBylawDoc $bylawDoc
 * @var array $configuredLocales
 */
$this->assign('title', __('Edit Bylaw Document') . ' — ' . hd($bylawDoc->title ?? '#' . $bylawDoc->id));
?>
<div class="mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left"></i> ' . __('Back'),
        '/admin/club/bylaw-docs/view/' . $bylawDoc->id,
        ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]
    ) ?>
</div>

<?= $this->Form->create($bylawDoc, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card shadow-sm">
            <div class="card-header fw-semibold"><?= __('Content') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $bylawDoc,
                    'field'    => 'title',
                    'label'    => __('Title'),
                    'type'     => 'text',
                    'required' => true,
                ]) ?>
                <?= $this->element('translation-row', [
                    'entity'   => $bylawDoc,
                    'field'    => 'body',
                    'label'    => __('Body'),
                    'type'     => 'rich',
                    'rows'     => 18,
                ]) ?>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-check-lg"></i> <?= __('Save Changes') ?>
        </button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/bylaw-docs/view/' . $bylawDoc->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
