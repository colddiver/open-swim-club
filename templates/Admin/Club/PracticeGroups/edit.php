<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubPracticeGroup $practiceGroup
 */
$this->assign('title', __('{0}: {1}', __('Edit Practice Group'), hd($practiceGroup->name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/practice-groups/view/' . $practiceGroup->id), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($practiceGroup, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-8">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Practice Group Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $practiceGroup,
                    'field'     => 'name',
                    'label'     => __('Name'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 100,
                ]) ?>
                <?= $this->element('translation-row', [
                    'entity'   => $practiceGroup,
                    'field'    => 'description',
                    'label'    => __('Description'),
                    'type'     => 'textarea',
                    'required' => false,
                    'rows'     => 3,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-md-4">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Display') ?></div>
            <div class="card-body">
                <?= $this->Form->control('sort_order', ['type' => 'number', 'label' => __('Sort Order')]) ?>
                <div class="mb-3">
                    <label class="form-label fw-semibold" for="color"><?= __('Color') ?></label>
                    <div class="d-flex align-items-center gap-2">
                        <input type="color" id="color" name="color" class="form-control form-control-color" value="<?= h($practiceGroup->color ?? '#3498db') ?>" title="<?= __('Choose a color') ?>">
                        <small class="text-muted"><?= __('Hex color for display') ?></small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/club/practice-groups/view/' . $practiceGroup->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
