<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCommitteeObjective $committeeObjective
 * @var array $committees
 * @var array $seasons
 */
$this->assign('title', __('{0}: {1}', __('Edit Objective'), hd($committeeObjective->title ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/committee-objectives/view/' . $committeeObjective->id), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($committeeObjective, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('club_committee_id', ['options' => $committees, 'empty' => __('-- Select Committee --'), 'label' => __('Committee'), 'required' => true]) ?>
                <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
                <?= $this->element('translation-row', [
                    'entity'   => $committeeObjective,
                    'field'    => 'title',
                    'label'    => __('Title'),
                    'type'     => 'text',
                    'required' => true,
                    'maxlength' => 200,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $committeeObjective,
                    'field'    => 'description',
                    'label'    => __('Description'),
                    'type'     => 'rich',
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/club/committee-objectives/view/' . $committeeObjective->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
