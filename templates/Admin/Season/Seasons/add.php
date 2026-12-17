<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var array<int, string> $liabilityWaivers
 */
$this->assign('title', __('New Season'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back to Seasons'), '/admin/season/seasons', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-magic"></i> ' . __('Use Wizard Instead'), '/admin/season/seasons/start', ['class' => 'btn btn-outline-primary btn-sm', 'escapeTitle' => false]) ?>
</div>

<?= $this->Form->create($season, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <?= $this->element('admin/season_fields', compact('season', 'liabilityWaivers')) ?>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Season') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/season/seasons', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
