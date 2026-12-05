<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetVolunteer $meetVolunteer
 */
$this->assign('title', hd($meetVolunteer->first_name . ' ' . $meetVolunteer->last_name));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/volunteers', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/volunteers/edit/' . $meetVolunteer->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/volunteers/delete/' . $meetVolunteer->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this volunteer registration?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Volunteer Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Meet') ?></dt>
                    <dd class="col-sm-7">
                        <?= ($meetVolunteer->meet ?? null)
                            ? $this->Html->link(hd($meetVolunteer->meet->name), '/admin/meet/meets/view/' . $meetVolunteer->meet->id, ['escape' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('First Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetVolunteer->first_name) ?></dd>
                    <dt class="col-sm-5"><?= __('Last Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetVolunteer->last_name) ?></dd>
                    <dt class="col-sm-5"><?= __('Email') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetVolunteer->email ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Phone') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetVolunteer->phone ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Status') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($meetVolunteer->status === 'confirmed'): ?>
                            <span class="badge text-bg-success"><?= __('Confirmed') ?></span>
                        <?php elseif ($meetVolunteer->status === 'pending'): ?>
                            <span class="badge text-bg-warning"><?= __('Pending') ?></span>
                        <?php else: ?>
                            <span class="badge text-bg-secondary"><?= h($meetVolunteer->status ?? '—') ?></span>
                        <?php endif; ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Registered') ?></dt>
                    <dd class="col-sm-7"><?= $meetVolunteer->created ? h($meetVolunteer->created->format('Y-m-d H:i')) : '—' ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <?php if (!empty($meetVolunteer->meet_volunteer_assignments)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Assignments ({0})', count($meetVolunteer->meet_volunteer_assignments)) ?></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Session') ?></th>
                            <th><?= __('Role') ?></th>
                            <th class="text-end"><?= __('Actions') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($meetVolunteer->meet_volunteer_assignments as $assignment): ?>
                        <tr>
                            <td><?= hd($assignment->meet_session->name ?? '#' . $assignment->meet_session_id) ?></td>
                            <td><?= hd($assignment->meet_role->name ?? '#' . $assignment->meet_role_id) ?></td>
                            <td class="text-end">
                                <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/meet/volunteer-assignments/edit/' . $assignment->id, ['class' => 'btn btn-sm btn-outline-primary', 'escape' => false]) ?>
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
