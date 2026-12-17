<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SwimStroke $stroke
 */
$this->assign('title', __('{0}: {1}', __('Edit Stroke'), hd($stroke->name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/strokes/view/' . $stroke->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<?= $this->Form->create($stroke, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Stroke Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $stroke,
                    'field'    => 'name',
                    'label'    => __('Name'),
                    'type'     => 'text',
                    'required' => true,
                ]) ?>
                <div class="row g-3">
                    <div class="col-md-3">
                        <?= $this->Form->control('acronym', ['required' => true, 'maxlength' => 10, 'label' => __('Acronym')]) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/swim/strokes/view/' . $stroke->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
