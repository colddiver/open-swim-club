<?php
/**
 * The sandbox's webhook: how the provider tells this site about test meets' card payments, on a site
 * whose own keys are live. See \App\Service\SandboxStripe and PaymentsController::webhookSandbox().
 *
 * Its button submits through the `settingsCheckForms` block, like the webhook card's, because this
 * sits inside the settings form.
 *
 * @var \App\View\AppView $this
 * @var array|null $status StripeHealth::sandboxStatus(); null in an answer cached before it existed.
 */
use Cake\I18n\DateTime;

if ($status === null) {
    return;
}
$when = fn(int $at): string => (new DateTime())->setTimestamp($at)
    ->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT]);
$ok = $status['endpoint'] !== null && $status['missing'] === [] && $status['hasSecret'];
?>
<div id="stripe-sandbox" class="card mt-3 <?= !$status['needed'] || !$status['configured'] ? 'border-secondary-subtle' : ($ok ? 'border-success-subtle' : 'border-warning') ?>">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Sandbox webhook') ?></span>
        <?php if (!$status['needed']): ?>
        <span class="badge text-bg-secondary ms-auto"><?= __('Not needed') ?></span>
        <?php elseif (!$status['configured']): ?>
        <span class="badge text-bg-secondary ms-auto"><?= __('Off') ?></span>
        <?php elseif (!$status['reachable']): ?>
        <span class="badge text-bg-secondary ms-auto"><?= __('Could not check') ?></span>
        <?php elseif ($ok): ?>
        <span class="badge text-bg-success ms-auto"><?= __('Set up correctly') ?></span>
        <?php else: ?>
        <span class="badge text-bg-warning ms-auto"><?= __('Needs attention') ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <?php if (!$status['needed']): ?>
        <p class="small mb-0">
            <?= __('This site runs on test keys, so everything on it is a sandbox and test meets are told of at the webhook above. There is nothing more to set up.') ?>
        </p>
        <?php else: ?>
        <p class="small mb-2">
            <?= __('Test meets take card payments on the provider\'s sandbox. This webhook lets the provider tell the site about them, as it does for real payments: a payment whose tab was closed is still recorded, and refunds are followed.') ?>
        </p>
        <?php if (!$status['configured']): ?>
        <p class="small text-muted mb-0">
            <?= __('Save the test-payment key and the test-payment publishable key above to turn this on.') ?>
        </p>
        <?php else: ?>
        <p class="small mb-3">
            <?= __('It listens at') ?>
            <code class="d-inline-block text-break"><?= h($status['url']) ?></code>
        </p>
        <?php if ($status['reachable']): ?>
        <dl class="row small mb-3">
            <dt class="col-sm-5"><?= __('Endpoint registered') ?></dt>
            <dd class="col-sm-7">
                <?php if ($status['endpoint'] === null): ?>
                <span class="text-danger"><?= __('No — nothing points at this site') ?></span>
                <?php elseif ($status['missing'] !== []): ?>
                <span class="text-warning-emphasis"><?= __('Missing:') ?></span>
                <?php foreach ($status['missing'] as $event): ?>
                <code class="d-block"><?= h($event) ?></code>
                <?php endforeach; ?>
                <?php else: ?>
                <span class="text-success"><?= __('Yes') ?></span>
                <?php endif; ?>
            </dd>
            <dt class="col-sm-5"><?= __('Signing secret stored') ?></dt>
            <dd class="col-sm-7">
                <?php if ($status['hasSecret']): ?>
                <span class="text-success"><?= __('Yes') ?></span>
                <?php else: ?>
                <span class="text-danger"><?= __('No — events will be rejected') ?></span>
                <?php endif; ?>
            </dd>
            <dt class="col-sm-5"><?= __('Last event received') ?></dt>
            <dd class="col-sm-7">
                <?= $status['lastVerifiedAt'] === null ? '<span class="text-muted">—</span>' : h($when($status['lastVerifiedAt'])) ?>
                <?php if ($status['lastRejectedAt'] !== null && $status['lastRejectedAt'] > (int)$status['lastVerifiedAt']): ?>
                <span class="d-block text-danger">
                    <?= __('One was refused on {0}: the signing secret does not match. Register the webhook again.', h($when($status['lastRejectedAt']))) ?>
                </span>
                <?php endif; ?>
            </dd>
        </dl>
        <?php else: ?>
        <div class="alert alert-secondary small">
            <?= __('The provider could not be reached to check. The keys may be wrong, or it may simply be unavailable right now.') ?>
        </div>
        <?php endif; ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-magic me-1"></i>' . ($status['endpoint'] === null
                ? __('Register the sandbox webhook')
                : __('Register it again')),
            '/admin/settings/register-sandbox-webhook',
            [
                'class' => $ok ? 'btn btn-outline-secondary btn-sm' : 'btn btn-primary btn-sm',
                'escapeTitle' => false,
                'block' => 'settingsCheckForms',
                'confirm' => __('Register this site\'s sandbox webhook with the provider and save its signing secret?'),
            ],
        ) ?>
        <div class="form-text">
            <?= __('Makes a new endpoint in the provider\'s test mode, saves its signing secret, and removes any earlier one at this address. Real payments are not affected.') ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
