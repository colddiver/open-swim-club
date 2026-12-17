<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonMembershipPackage $membershipPackage
 * @var array $seasons
 */
$this->assign('title', __('{0}: {1}', __('Edit Package'), hd($membershipPackage->name ?? '')));
?>
<div class="mb-3">
    <?= $this->element('admin/back_button', ['default' => '/admin/season/membership-packages/view/' . $membershipPackage->id]) ?>
</div>
<?= $this->Form->create($membershipPackage, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Package Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $membershipPackage,
                    'field'    => 'name',
                    'label'    => __('Name'),
                    'type'     => 'text',
                    'required' => true,
                    'maxlength' => 100,
                ]) ?>
                <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season')]) ?>
                <?= $this->Form->control('fee', ['type' => 'number', 'label' => __('Fee ($)'), 'min' => 0, 'step' => '0.01']) ?>
                <div class="row g-3">
                    <div class="col-md-4">
                        <?= $this->Form->control('available_start_date', ['type' => 'date', 'label' => __('Available From')]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('available_end_date', ['type' => 'date', 'label' => __('Available Until')]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('expiry_date', ['type' => 'datetime-local', 'label' => __('Expiry Date')]) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('What it covers') ?></div>
            <div class="card-body">
                <?php // Distinct from the dates above: those say when a package can
                      // be bought, these say which stretch of the season it pays
                      // for. Left empty they mean the whole season, and the
                      // practices included are counted across that window. ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('validity_start_date', ['type' => 'date', 'label' => __('Covers From'),
                            'help' => __('Leave empty for the whole season.')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('validity_end_date', ['type' => 'date', 'label' => __('Covers Until')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('weekly_practice_limit', ['type' => 'number', 'step' => '0.01', 'min' => 0,
                            'label' => __('Practices per week'), 'help' => __('Empty means unlimited.')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('total_practice_limit', ['type' => 'number', 'step' => '0.01', 'min' => 0,
                            'label' => __('Practices in total')]) ?>
                    </div>
                </div>

                <div class="form-check form-switch mt-3">
                    <?= $this->Form->checkbox('is_for_new_swimmers', ['class' => 'form-check-input', 'role' => 'switch', 'id' => 'pkg-new']) ?>
                    <label class="form-check-label" for="pkg-new"><?= __('Recommended for new swimmers') ?></label>
                </div>
                <div class="form-check form-switch mt-2">
                    <?= $this->Form->checkbox('is_coach_package', ['class' => 'form-check-input', 'role' => 'switch', 'id' => 'pkg-coach']) ?>
                    <label class="form-check-label" for="pkg-coach"><?= __('Coach package') ?></label>
                    <div class="form-text"><?= __('Held by coaches rather than sold to swimmers.') ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card" style="overflow:hidden">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $membershipPackage,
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
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/season/membership-packages/view/' . $membershipPackage->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
