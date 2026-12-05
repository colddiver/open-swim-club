<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubWorkout $workout
 */
$this->assign('title', hd(strip_tags($workout->description ?? '')));

$workoutData = [];
if (!empty($workout->workout_json)) {
    $workoutData = json_decode($workout->workout_json, true) ?? [];
}
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/workouts', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/club/workouts/edit/' . $workout->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/club/workouts/delete/' . $workout->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this workout?')]) ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-4">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Type') ?></dt>
                    <dd class="col-sm-7">
                        <?= $workout->has('club_workout_type')
                            ? $this->Html->link(hd($workout->club_workout_type->name ?? ''), '/admin/club/workout-types/view/' . $workout->club_workout_type->id, ['escape' => false])
                            : ($workout->has('workout_type')
                                ? $this->Html->link(hd($workout->workout_type->name ?? ''), '/admin/club/workout-types/view/' . $workout->workout_type->id, ['escape' => false])
                                : '—') ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Distance') ?></dt>
                    <dd class="col-sm-7"><?= h($workout->distance) ?> m</dd>
                </dl>
            </div>
        </div>
    </div>

    <?php if (!empty($workout->description)): ?>
    <div class="col-md-8">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= html_entity_decode($workout->description ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if (!empty($workoutData)): ?>
    <div class="col-12">
        <?= $this->element('workoutview', ['workoutData' => $workoutData]) ?>
    </div>
    <?php endif; ?>

    <?php if (!empty($workout->practices)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Practices ({0})', count($workout->practices)) ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr>
                        <th><?= __('Date') ?></th>
                        <th><?= __('Start Time') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($workout->practices as $p): ?>
                    <tr>
                        <td><?= h($p->date ?? '—') ?></td>
                        <td><?= h($p->start_time ?? '—') ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
