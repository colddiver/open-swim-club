<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetVolunteerAssignment $meetVolunteerAssignment
 */
$this->assign('title', __('Volunteer Assignment') . ' #' . $meetVolunteerAssignment->id);
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/volunteer-assignments', ['class' => 'btn btn-outline-secondary', 'escape' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/meet/volunteer-assignments/edit/' . $meetVolunteerAssignment->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/meet/volunteer-assignments/delete/' . $meetVolunteerAssignment->id, ['class' => 'btn btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this assignment?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Assignment Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Volunteer') ?></dt>
                    <dd class="col-sm-7">
                        <?= ($meetVolunteerAssignment->meet_volunteer ?? null)
                            ? $this->Html->link(hd($meetVolunteerAssignment->meet_volunteer->first_name . ' ' . $meetVolunteerAssignment->meet_volunteer->last_name), '/admin/meet/volunteers/view/' . $meetVolunteerAssignment->meet_volunteer_id, ['escape' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Session') ?></dt>
                    <dd class="col-sm-7">
                        <?= ($meetVolunteerAssignment->meet_session ?? null)
                            ? $this->Html->link(hd($meetVolunteerAssignment->meet_session->name ?? ''), '/admin/meet/sessions/view/' . $meetVolunteerAssignment->meet_session_id, ['escape' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Role') ?></dt>
                    <dd class="col-sm-7">
                        <?= ($meetVolunteerAssignment->meet_role ?? null)
                            ? $this->Html->link(hd($meetVolunteerAssignment->meet_role->name ?? ''), '/admin/meet/roles/view/' . $meetVolunteerAssignment->meet_role_id, ['escape' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Notes') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetVolunteerAssignment->notes ?? '—') ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
