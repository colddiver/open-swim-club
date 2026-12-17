<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonPractice $practice
 * @var array $seasons
 * @var array $places
 * @var \Cake\ORM\ResultSet $placesWithLanes
 * @var array $workoutRows
 * @var array $workoutTypes
 * @var array<int, string> $practiceGroups
 */

use App\Lib\LocalDate;

$this->assign('title', __('Edit Practice') . ' ' . (LocalDate::day($practice->date) ?: '#' . $practice->id));
?>
<div class="mb-3">
    <?= $this->element('admin/back_button', ['default' => '/admin/season/practices/view/' . $practice->id, 'class' => 'btn btn-outline-secondary btn-sm']) ?>
</div>
<?= $this->Form->create($practice, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Practice Details') ?></div>
            <div class="card-body">
                <?= $this->element('admin/practice_fields', compact(
                    'practice',
                    'seasons',
                    'places',
                    'placesWithLanes',
                    'workoutRows',
                    'workoutTypes',
                    'practiceGroups',
                )) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/season/practices/view/' . $practice->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
