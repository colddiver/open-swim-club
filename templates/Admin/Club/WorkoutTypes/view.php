<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubWorkoutType $workoutType
 */
$this->assign('title', hd($workoutType->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/workout-types', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/club/workout-types/edit/' . $workoutType->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/club/workout-types/delete/' . $workoutType->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this workout type?')]) ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-4">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($workoutType->name ?? '') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <div><?= html_entity_decode($workoutType->description ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?></div>
            </div>
        </div>
    </div>

    <?php if (!empty($workoutType->club_workouts)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Workouts ({0})', count($workoutType->club_workouts)) ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr>
                        <th><?= __('Description') ?></th>
                        <th><?= __('Distance (m)') ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($workoutType->club_workouts as $w): ?>
                    <tr>
                        <td><?= $this->Html->link(h(strip_tags(html_entity_decode($w->description ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8'))), '/admin/club/workouts/view/' . $w->id, ['escape' => false]) ?></td>
                        <td><?= h($w->distance) ?></td>
                    </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
