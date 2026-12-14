<?php
/**
 * The meet record's own fields, for the quick editor and for a meet added by hand.
 *
 * Only what is on the `meets` row and its translations: the sessions, events, rules, fees by type,
 * volunteering and store belong to the wizard, which this does not replace. Its submit button and
 * the form tags are the caller's.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var array<int, string> $courses
 * @var array<int, string> $places
 * @var array<int, string> $placeTypes
 */
?>
<div class="col-12">
    <?= $this->element('ai_draft_panel', [
        'surface' => \App\Service\Ai\Drafting\Surfaces::MEET,
        'help' => 'new-meet-wizard',
        'fields' => ['description'],
        'record' => $meet->id,
        // Its dates, sessions and fees are read from the saved meet, so a new one has none yet.
        'hint' => $meet->isNew() ? null : __('Leave empty to announce the meet from its saved dates, sessions and fees, or add what else to say'),
    ]) ?>
</div>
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
                'type'   => 'rich',
                'rows'   => 4,
            ]) ?>
            <?= $this->element('translation-row', [
                'entity' => $meet,
                'field'  => 'url',
                'label'  => __('Meet information'),
                'type'   => 'url',
            ]) ?>
            <div class="row g-3">
                <div class="col-md-4">
                    <?= $this->Form->control('start_datetime', ['type' => 'datetime', 'label' => __('Start Date/Time')]) ?>
                </div>
                <div class="col-md-4">
                    <?= $this->Form->control('end_datetime', ['type' => 'datetime', 'label' => __('End Date/Time')]) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="col-12">
    <div class="card">
        <div class="card-header fw-semibold"><?= __('Hosting and registration') ?></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <?= $this->Form->control('is_externally_hosted', [
                        'type'    => 'radio',
                        'label'   => __('Who hosts it'),
                        'options' => [0 => __('Our club hosts it'), 1 => __('Another club hosts it')],
                        'default' => 0,
                    ]) ?>
                </div>
                <div class="col-md-6">
                    <?= $this->Form->control('has_club_registration', [
                        'type'    => 'radio',
                        'label'   => __('Who sends the entries, when another club hosts it'),
                        'options' => [0 => __('Each swimmer, with the host'), 1 => __('The club, for its swimmers')],
                        'default' => 0,
                    ]) ?>
                </div>
                <div class="col-md-4">
                    <?= $this->Form->control('registration_deadline', ['type' => 'datetime', 'label' => __('Registration Deadline')]) ?>
                </div>
                <div class="col-md-4">
                    <?= $this->Form->control('registration_change_deadline', ['type' => 'datetime', 'label' => __('Change Deadline')]) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="col-12">
    <div class="card">
        <div class="card-header fw-semibold"><?= __('Place') ?></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-3">
                    <?= $this->Form->control('place_type_id', ['options' => $placeTypes, 'label' => __('Type'), 'required' => true]) ?>
                </div>
                <div class="col-md-5">
                    <?= $this->Form->control('place_id', ['options' => $places, 'empty' => __('-- Select --'), 'label' => __('Place')]) ?>
                </div>
                <div class="col-md-4">
                    <?= $this->Form->control('swim_course_id', ['options' => $courses, 'empty' => __('-- Select Course --'), 'label' => __('Course')]) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="col-12">
    <div class="card">
        <div class="card-header fw-semibold"><?= __('Age Calculation') ?></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <?= $this->Form->control('age_rule', [
                        'label'   => __('Age Rule'),
                        'options' => [
                            'age_on_dec31'         => __('Age on December 31st of the meet year (default)'),
                            'age_on_start_date'    => __('Age on the meet start date'),
                            'age_on_specific_date' => __('Age on a specific date'),
                        ],
                    ]) ?>
                </div>
                <div class="col-md-3">
                    <?= $this->Form->control('age_rule_date', ['type' => 'date', 'label' => __('Specific Date')]) ?>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="col-12">
    <div class="card">
        <div class="card-header fw-semibold"><?= __('Meet Manager') ?></div>
        <div class="card-body">
            <div class="row g-3">
                <div class="col-md-6">
                    <?= $this->Form->control('manager_name', ['label' => __('Name')]) ?>
                </div>
                <div class="col-md-6">
                    <?= $this->Form->control('manager_email', ['type' => 'email', 'label' => __('Email')]) ?>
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
            <div class="form-text"><?= __('Until it is published, the home page lists the meet as tentative, with details to follow.') ?></div>
        </div>
    </div>
</div>
