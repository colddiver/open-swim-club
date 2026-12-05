<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $user
 * @var array{transfers: ?string, payouts: ?string, due: list<string>}|null $payoutState
 */
$this->assign('title', __('Stripe Connect Setup'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back to Unpaid Practices'), '/admin/payment/staff-payouts/unpaid', ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<div class="card col-md-6">
    <div class="card-body">
        <?php if ($user->provider_payout_onboarding_complete && ($payoutState['payouts'] ?? 'active') !== 'active'): ?>
        <div class="alert alert-warning">
            <i class="bi bi-hourglass-split"></i>
            <?= __('{0} can be paid, but Stripe is holding the money in their Stripe balance until they finish what it still needs. Stripe will ask them directly.', h($user->full_name)) ?>
        </div>
        <?php if (!empty($payoutState['due'])): ?>
        <p class="small text-muted mb-1"><?= __('Stripe is waiting for:') ?></p>
        <ul class="small text-muted">
            <?php foreach ($payoutState['due'] as $due): ?>
            <li><code><?= h($due) ?></code></li>
            <?php endforeach; ?>
        </ul>
        <?php endif; ?>
        <?php elseif ($user->provider_payout_onboarding_complete): ?>
        <div class="alert alert-success">
            <i class="bi bi-check-circle-fill"></i>
            <?= __('Stripe Connect setup is complete for {0}. They can now receive payouts.', h($user->full_name)) ?>
        </div>
        <?php else: ?>
        <div class="alert alert-warning">
            <i class="bi bi-exclamation-triangle-fill"></i>
            <?= __('Stripe Connect setup is not yet complete for {0}. They may need to finish filling in their details.', h($user->full_name)) ?>
        </div>
        <?= $this->Html->link(__('Restart Onboarding'), '/admin/payment/staff-payouts/onboard/' . $user->id, ['class' => 'btn btn-primary']) ?>
        <?php endif; ?>
    </div>
</div>
