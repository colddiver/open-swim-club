<?php
/**
 * @var \App\View\AppView $this
 * @var array $seasons
 * @var int|null $seasonId
 * @var array $coachSummaries
 */
$this->assign('title', __('Unpaid Practices'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/payment/staff-payouts', ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>

<?= $this->Form->create(null, ['type' => 'get', 'url' => '/admin/payment/staff-payouts/unpaid']) ?>
<div class="row g-2 align-items-end mb-4">
    <div class="col-md-4">
        <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'value' => $seasonId]) ?>
    </div>
    <div class="col-auto">
        <button type="submit" class="btn btn-primary"><?= __('View') ?></button>
    </div>
</div>
<?= $this->Form->end() ?>

<?php if ($seasonId && empty($coachSummaries)): ?>
<div class="alert alert-success"><?= __('All practices are paid for this season.') ?></div>
<?php endif; ?>

<?php foreach ($coachSummaries as $coachId => $summary):
    $coach = $summary['coach'];
    $user  = $coach->user;
    $onboarded = !empty($user->provider_payout_account_id) && $user->provider_payout_onboarding_complete;
?>
<div class="card mb-3">
    <div class="d-flex align-items-center card-header">
        <span><?= h($user->full_name) ?> — <?= h($coach->coach_role->name ?? '') ?></span>
        <div class="d-flex gap-2 ms-auto">
            <?php if (!$onboarded): ?>
            <?= $this->Html->link('<i class="bi bi-stripe"></i> ' . __('Setup Stripe Connect'), '/admin/payment/staff-payouts/onboard/' . $user->id, ['class' => 'btn btn-sm btn-warning', 'escape' => false]) ?>
            <?php else: ?>
            <?= $this->Html->link('<i class="bi bi-cash-stack"></i> ' . __('Pay Coach'), '/admin/payment/staff-payouts/pay/' . $coachId, ['class' => 'btn btn-sm btn-success', 'escape' => false]) ?>
            <?php endif; ?>
        </div>
    </div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Practice Date') ?></th>
                    <th><?= __('Fee (default)') ?></th>
                    <th><?= __('Status') ?></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($summary['assignments'] as $a): ?>
                <tr>
                    <td><?= $a->season_practice->date?->format('Y-m-d') ?></td>
                    <td>$<?= number_format((float)$a->default_fee, 2) ?></td>
                    <td><span class="badge bg-warning text-dark"><?= __('Unpaid') ?></span></td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php endforeach; ?>
