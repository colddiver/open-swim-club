<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var array $courses
 */
$this->assign('title', __('New Meet'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/meets', ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>

<?= $this->Form->create($meet, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Meet Information') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $meet,
                    'field'    => 'name',
                    'label'    => __('Name'),
                    'type'     => 'text',
                    'required' => true,
                ]) ?>
                <?= $this->element('translation-row', [
                    'entity' => $meet,
                    'field'  => 'description',
                    'label'  => __('Description'),
                    'type'   => 'textarea',
                    'rows'   => 4,
                ]) ?>
                <div class="row g-3">
                    <div class="col-md-4">
                        <?= $this->Form->control('course_id', ['options' => $courses, 'empty' => __('-- Select Course --'), 'label' => __('Course')]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('start_datetime', ['type' => 'datetime-local', 'label' => __('Start Date/Time')]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('end_datetime', ['type' => 'datetime-local', 'label' => __('End Date/Time')]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('registration_deadline', ['type' => 'datetime-local', 'label' => __('Registration Deadline')]) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('registration_change_deadline', ['type' => 'datetime-local', 'label' => __('Change Deadline')]) ?>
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
                        <?= $this->Form->control('place_hourly_cost', ['type' => 'number', 'label' => __('Place Hourly Cost ($)'), 'min' => 0, 'step' => '0.01']) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('per_meet_sanction_fee', ['type' => 'number', 'label' => __('Per-Meet Sanction Fee ($)'), 'min' => 0, 'step' => '0.01']) ?>
                    </div>
                    <div class="col-md-4">
                        <?= $this->Form->control('per_swimmer_fee', ['type' => 'number', 'label' => __('Per-Swimmer Fee ($)'), 'min' => 0, 'step' => '0.01']) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Publication') ?></div>
            <div class="card-body">
                <?= $this->Form->control('is_published', ['label' => __('Published (visible to swimmers)')]) ?>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Meet') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/meet/meets', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
