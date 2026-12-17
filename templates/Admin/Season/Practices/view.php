<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonPractice $practice
 */

use App\Lib\LocalDate;

$this->assign('title', __('Practice') . ' ' . (LocalDate::day($practice->date) ?: '#' . $practice->id));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/season/practices'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/season/practices/edit/' . $practice->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/season/practices/delete/' . $practice->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this practice?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Practice Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Date') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::day($practice->date) ?: '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Start Time') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::time($practice->start_time) ?: '—') ?></dd>
                    <dt class="col-sm-5"><?= __('End Time') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::time($practice->end_time) ?: '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Season') ?></dt>
                    <dd class="col-sm-7"><?= hd($practice->season->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Place') ?></dt>
                    <dd class="col-sm-7"><?= hd($practice->place->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Workout') ?></dt>
                    <dd class="col-sm-7"><?= $practice->club_workout_id ? $this->Html->link('#' . $practice->club_workout_id, '/admin/club/workouts/view/' . $practice->club_workout_id) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Distance') ?></dt>
                    <dd class="col-sm-7"><?= $practice->distance ? h($practice->distance) . ' m' : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Attendance') ?></dt>
                    <dd class="col-sm-7"><?= h($practice->attendance ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Status') ?></dt>
                    <dd class="col-sm-7"><?= ($practice->is_cancelled ?? false) ? '<span class="badge text-bg-danger">' . __('Cancelled') . '</span>' : '<span class="badge text-bg-success">' . __('Active') . '</span>' ?></dd>
                    <?php if ($practice->is_not_regular_datetime ?? false): ?>
                    <dt class="col-sm-5"><?= __('Irregular Time') ?></dt>
                    <dd class="col-sm-7"><span class="badge text-bg-warning"><?= __('Yes') ?></span></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
    <?php if (!empty($practice->club_coaches)): ?>
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('ClubCoaches') ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light"><tr><th><?= __('Coach') ?></th><th><?= __('Season') ?></th></tr></thead>
                    <tbody>
                        <?php foreach ($practice->club_coaches as $c): ?>
                        <tr>
                            <td><?= hd($c->user->full_name ?? '—') ?></td>
                            <td><?= hd($c->season->name ?? '—') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
