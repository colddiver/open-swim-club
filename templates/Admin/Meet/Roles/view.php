<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetRole $meetRole
 */
$this->assign('title', hd($meetRole->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/meet/roles'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/meet/roles/edit/' . $meetRole->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/meet/roles/delete/' . $meetRole->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this meet role?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Meet Role') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetRole->name ?? '') ?></dd>
                    <dt class="col-sm-5"><?= __('Description') ?></dt>
                    <dd class="col-sm-7"><?= hd($meetRole->description ?? '') ?: '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Certified Official') ?></dt>
                    <dd class="col-sm-7">
                        <?= ($meetRole->is_core_official ?? false)
                            ? '<span class="badge text-bg-success">' . __('Yes') . '</span>'
                            : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?>
                    </dd>
                </dl>
            </div>
        </div>

        <div class="card mt-3">
            <div class="card-header fw-semibold"><?= __('Staffing Requirements') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Number Required') ?></dt>
                    <dd class="col-sm-7"><?= $meetRole->number_required !== null ? h($meetRole->number_required) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Applies Per') ?></dt>
                    <dd class="col-sm-7">
                        <?php if ($meetRole->per_pool_lane ?? false): ?>
                            <span class="badge text-bg-info"><?= __('Pool Lane') ?></span>
                        <?php else: ?>
                            <span class="badge text-bg-primary"><?= __('Session') ?></span>
                        <?php endif; ?>
                    </dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Related Records') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-8"><?= __('Session Role Requirements') ?></dt>
                    <dd class="col-sm-4"><?= count($meetRole->meet_session_role_requirements) ?></dd>
                    <dt class="col-sm-8"><?= __('Volunteer Assignments') ?></dt>
                    <dd class="col-sm-4"><?= count($meetRole->meet_volunteer_assignments) ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
