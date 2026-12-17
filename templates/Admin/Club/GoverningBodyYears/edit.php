<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubGoverningBodyYear $governingBodyYear
 * @var array $governingBodies
 */
$this->assign('title', __('{0}: {1}', __('Edit Governing Body Year'), h($governingBodyYear->year_label ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/governing-bodies', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($governingBodyYear, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Year Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('club_governing_body_id', ['options' => $governingBodies, 'empty' => __('-- Select --'), 'label' => __('Governing Body'), 'required' => true]) ?>
                <?= $this->Form->control('year_label', ['label' => __('Year Label'), 'required' => true, 'maxlength' => 20]) ?>
                <?= $this->Form->control('start_date', ['type' => 'date', 'label' => __('Start Date'), 'required' => true]) ?>
                <?= $this->Form->control('end_date', ['type' => 'date', 'label' => __('End Date'), 'required' => true]) ?>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('The Club’s Own Registration') ?></div>
            <div class="card-body">
                <?= $this->Form->control('club_registered_on', [
                    'type' => 'date', 'label' => __('Registered on'), 'required' => false, 'empty' => true,
                ]) ?>
                <?= $this->Form->control('club_registration_number', [
                    'label' => __('Registration number'), 'required' => false, 'maxlength' => 100,
                ]) ?>
                <div class="form-text">
                    <?= __('The club registers itself with its governing body each year. Recording the date here is what puts the annual club fee in the season’s books.') ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/governing-bodies', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
