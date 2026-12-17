<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubCoach $coach
 * @var array $configuredLocales
 */
$this->assign('title', hd($coach->user->full_name ?? __('Coach')) . ' — ' . hd($coach->season->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/coaches'), ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/club/coaches/edit/' . $coach->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/club/coaches/delete/' . $coach->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this coach?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Coach Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Coach') ?></dt>
                    <dd class="col-sm-7"><?= $this->Html->link(hd($coach->user->full_name ?? '—'), '/admin/users/view/' . $coach->user_id, ['escapeTitle' => false]) ?></dd>
                    <dt class="col-sm-5"><?= __('Season') ?></dt>
                    <dd class="col-sm-7"><?= hd($coach->season->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Role') ?></dt>
                    <dd class="col-sm-7"><?= hd($coach->club_coach_role->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Fee') ?></dt>
                    <dd class="col-sm-7"><?= $coach->fee ? $this->Number->currency($coach->fee) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Fee Type') ?></dt>
                    <dd class="col-sm-7"><?= hd($coach->fee_type ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Swimmer Reg. Paid') ?></dt>
                    <dd class="col-sm-7"><?= ($coach->is_swimmer_registration_paid ?? false) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Coach Reg. Paid') ?></dt>
                    <dd class="col-sm-7"><?= ($coach->is_coach_registration_paid ?? false) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Place Pass') ?></dt>
                    <dd class="col-sm-7"><?= ($coach->is_place_pass_provided ?? false) ? '<span class="badge text-bg-success">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Membership Waived') ?></dt>
                    <dd class="col-sm-7"><?= ($coach->is_club_membership_waived ?? false) ? '<span class="badge text-bg-info">' . __('Yes') . '</span>' : '<span class="badge text-bg-secondary">' . __('No') . '</span>' ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <?php
        $hasBio = false;
        foreach ($configuredLocales as $locale) {
            if (!empty($coach->translation($locale)->biography ?? ($locale === $configuredLocales[0] ? ($coach->biography ?? '') : ''))) { $hasBio = true; break; }
        }
    ?>
    <?php if ($hasBio): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Biography') ?></div>
            <div class="card-body">
                <?php foreach ($configuredLocales as $locale): ?>
                <?php $bio = $coach->translation($locale)->biography ?? ($locale === $configuredLocales[0] ? ($coach->biography ?? null) : null); ?>
                <?php if (!empty($bio)): ?>
                <div class="mb-3">
                    <span class="badge bg-secondary mb-1"><?= strtoupper(h($locale)) ?></span>
                    <div><?= $this->RichText->html($bio) ?></div>
                </div>
                <?php endif; ?>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
