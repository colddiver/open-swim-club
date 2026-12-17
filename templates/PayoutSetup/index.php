<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\User $coach
 * @var array{transfers: ?string, payouts: ?string, due: list<string>}|null $state
 * @var bool $configured
 */
$this->assign('title', __('Being paid to your bank account'));
$ready = (bool)$coach->provider_payout_onboarding_complete;
$held = $ready && ($state['payouts'] ?? 'active') !== 'active';
$started = !empty($coach->provider_payout_account_id);
?>
<div class="row justify-content-center">
    <div class="col-md-8 col-lg-6">
        <div class="card shadow-sm">
            <div class="card-header fw-semibold">
                <i class="bi bi-bank me-1" aria-hidden="true"></i><?= __('Being paid to your bank account') ?>
            </div>
            <div class="card-body">
                <?php if (!$configured): ?>
                <p class="mb-0"><?= __('The club cannot pay this way at the moment. Please ask the treasurer.') ?></p>
                <?php elseif ($ready && !$held): ?>
                <div class="alert alert-success mb-0">
                    <i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>
                    <?= __('All set. The club can now pay you straight to your bank account.') ?>
                </div>
                <?php else: ?>
                    <?php if ($held): ?>
                <div class="alert alert-warning">
                    <?= __('The club can pay you, but the payment provider is holding your money until it has everything it needs.') ?>
                </div>
                    <?php elseif ($started): ?>
                <div class="alert alert-warning">
                    <?= __('This is not finished yet. The payment provider still needs some of your details.') ?>
                </div>
                    <?php endif; ?>
                <p><?= __('The club would like to pay you for your coaching straight to your bank account, through its payment provider, Stripe.') ?></p>
                <ul>
                    <li><?= __('You give your banking and tax details to Stripe. The club never sees them.') ?></li>
                    <li><?= __('It costs you nothing, and you can stop and finish it later.') ?></li>
                    <li><?= __('If you would rather not, the club can pay you another way.') ?></li>
                </ul>
                <p class="small text-muted"><?= __('You may be asked for your password first, so that we know it is you.') ?></p>
                <?= $this->Form->create(null, ['url' => '/payout-setup']) ?>
                <button type="submit" class="btn btn-primary" data-osc-busy>
                    <?= $started ? __('Continue with Stripe') : __('Set it up with Stripe') ?>
                </button>
                <?= $this->Form->end() ?>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>
