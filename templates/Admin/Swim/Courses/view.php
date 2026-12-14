<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SwimCourse $course
 */
$this->assign('title', hd($course->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/courses', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/swim/courses/edit/' . $course->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/swim/courses/delete/' . $course->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete course "{0}"?', hd($course->name ?? ''))]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Course Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($course->name ?? '') ?></dd>
                    <dt class="col-sm-5"><?= __('Acronym') ?></dt>
                    <dd class="col-sm-7"><span class="badge text-bg-secondary fs-6"><?= hd($course->acronym ?? '') ?></span></dd>
                    <dt class="col-sm-5"><?= __('Distance') ?></dt>
                    <dd class="col-sm-7"><?= $course->distance ? h($course->distance) . ' m' : '—' ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <?php if (!empty($course->meets)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Meets using this course ({0})', count($course->meets)) ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Meet') ?></th>
                            <th><?= __('Start Date') ?></th>
                            <th class="text-end"><?= __('Actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($course->meets as $meet): ?>
                        <tr>
                            <td><?= $this->Html->link(hd($meet->name ?? ''), '/admin/meet/meets/view/' . $meet->id, ['escape' => false]) ?></td>
                            <td><?= h($meet->start_datetime?->format('Y-m-d') ?? '—') ?></td>
                            <td class="text-end">
                                <?= $this->Html->link('<i class="bi bi-eye"></i>', '/admin/meet/meets/view/' . $meet->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]) ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
