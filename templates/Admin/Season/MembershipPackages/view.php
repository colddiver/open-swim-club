<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonMembershipPackage $membershipPackage
 */

use App\Lib\LocalDate;

$this->assign('title', hd($membershipPackage->name ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->element('admin/back_button', ['default' => '/admin/season/membership-packages', 'class' => 'btn btn-outline-secondary']) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), $this->Back->from('/admin/season/membership-packages/edit/' . $membershipPackage->id), ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), $this->Back->along('/admin/season/membership-packages/delete/' . $membershipPackage->id), ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this package?')]) ?>
    </div>
</div>
<div class="row g-3">
    <div class="col-md-5">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Package Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Name') ?></dt>
                    <dd class="col-sm-7"><?= hd($membershipPackage->name ?? '') ?></dd>
                    <dt class="col-sm-5"><?= __('Season') ?></dt>
                    <dd class="col-sm-7"><?= hd($membershipPackage->season->name ?? '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Cost') ?></dt>
                    <dd class="col-sm-7"><?= $membershipPackage->fee ? $this->Number->currency($membershipPackage->fee) : '—' ?></dd>
                    <dt class="col-sm-5"><?= __('Available From') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::day($membershipPackage->available_start_date) ?: '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Available Until') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::day($membershipPackage->available_end_date) ?: '—') ?></dd>
                    <dt class="col-sm-5"><?= __('Expiry Date') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::day($membershipPackage->expiry_date) ?: '—') ?></dd>

                    <?php // The other pair of dates: not when it can be bought, but
                          // the stretch of season it pays for. Empty means the whole
                          // season, which is what the practice counts assume. ?>
                    <dt class="col-sm-5"><?= __('Covers From') ?></dt>
                    <dd class="col-sm-7"><?= LocalDate::day($membershipPackage->validity_start_date) ?: '<span class="text-muted">' . __('Whole season') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Covers Until') ?></dt>
                    <dd class="col-sm-7"><?= LocalDate::day($membershipPackage->validity_end_date) ?: '<span class="text-muted">' . __('Whole season') . '</span>' ?></dd>

                    <?php $fmt = fn($v) => $v === null ? null : rtrim(rtrim(number_format((float)$v, 2), '0'), '.'); ?>
                    <dt class="col-sm-5"><?= __('Practices per week') ?></dt>
                    <dd class="col-sm-7"><?= $fmt($membershipPackage->weekly_practice_limit) ?? '<span class="text-muted">' . __('Unlimited') . '</span>' ?></dd>
                    <dt class="col-sm-5"><?= __('Practices in total') ?></dt>
                    <dd class="col-sm-7"><?= $fmt($membershipPackage->total_practice_limit) ?? '<span class="text-muted">' . __('Unlimited') . '</span>' ?></dd>

                    <dt class="col-sm-5"><?= __('Available To') ?></dt>
                    <dd class="col-sm-7"><?= h($membershipPackage->audienceLabel() ?? ($membershipPackage->is_coach_package ? '—' : __('All members'))) ?></dd>
                    <dt class="col-sm-5"><?= __('Coach package') ?></dt>
                    <dd class="col-sm-7"><?= $membershipPackage->is_coach_package ? __('Yes') : __('No') ?></dd>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-7">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <div><?= $this->RichText->html($membershipPackage->description) ?></div>
            </div>
        </div>
    </div>
    <?php if (!empty($membershipPackage->season_memberships)): ?>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('SeasonMemberships') ?> <span class="badge text-bg-secondary"><?= count($membershipPackage->season_memberships) ?></span></div>
            <div class="card-body p-0">
                <table class="table table-sm mb-0">
                    <thead class="table-light">
                        <tr>
                            <th><?= __('Member') ?></th>
                            <th><?= __('Season') ?></th>
                            <th><?= __('Cost') ?></th>
                            <th><?= __('Status') ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($membershipPackage->season_memberships as $m): ?>
                        <tr>
                            <td><?= hd($m->user->full_name ?? '—') ?></td>
                            <td><?= hd($m->season->name ?? '—') ?></td>
                            <td><?= $m->total_cost ? $this->Number->currency($m->total_cost) : '—' ?></td>
                            <td><?= ($m->is_complete ?? false) ? '<span class="badge text-bg-success">' . __('Complete') . '</span>' : '<span class="badge text-bg-warning">' . __('Pending') . '</span>' ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>
</div>
