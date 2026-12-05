<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var array<int, string> $liabilityWaivers
 */
$this->assign('title', __('New Season'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back to Seasons'), '/admin/season/seasons', ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-magic"></i> ' . __('Use Wizard Instead'), '/admin/season/seasons/start', ['class' => 'btn btn-outline-primary btn-sm', 'escape' => false]) ?>
</div>

<?= $this->Form->create($season, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Basic Information') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $season,
                    'field'     => 'name',
                    'label'     => __('Name'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 100,
                ]) ?>
                <div class="row g-3">
                    <div class="col-md-4">
                        <?= $this->Form->control('start_date', ['type' => 'date', 'label' => __('Start Date'), 'required' => true]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('end_date', ['type' => 'date', 'label' => __('End Date'), 'required' => true]) ?>
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <?= $this->Form->control('isClosedForRegistration', ['type' => 'checkbox', 'label' => __('Closed for Registration')]) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Fees') ?></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-4">
                        <?= $this->Form->control('club_registration_fee', ['type' => 'number', 'label' => __('Club Registration Fee ($)'), 'min' => 0, 'step' => '0.01']) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('coach_registration_fee', ['type' => 'number', 'label' => __('Coach Registration Fee ($)'), 'min' => 0, 'step' => '0.01']) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('swimmer_registration_fee', ['type' => 'number', 'label' => __('Swimmer Registration Fee ($)'), 'min' => 0, 'step' => '0.01']) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Descriptions') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity' => $season,
                    'field'  => 'description',
                    'label'  => __('Description'),
                    'type'   => 'textarea',
                    'rows'   => 5,
                ]) ?>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Liability Waiver') ?></div>
            <div class="card-body">
                <p class="form-text text-muted mt-0">
                    <?= __('The waiver members must accept when they register for this season. Waivers are versioned: pick the latest for a new season, and leave a past season on the version its members actually signed.') ?>
                    <?= $this->Html->link(__('Manage waivers'), '/admin/club/liability-waivers', ['target' => '_blank']) ?>.
                </p>
                <div class="row g-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('club_liability_waiver_id', [
                            'type'    => 'select',
                            'label'   => __('Liability Waiver'),
                            'options' => $liabilityWaivers,
                            'empty'   => __('-- None --'),
                        ]) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Season') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/season/seasons', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
