<?php
/**
 * The last test payment, and a button to make one now. See \App\Service\StripeProbe.
 *
 * The connection check above asks the provider questions that never charge. This is the one that
 * does: a test-mode payment made exactly as a member's is, then refunded. It is what notices that
 * the provider has stopped accepting what the site sends -- the failure that leaves every other
 * check green. Shown only once a test key is saved, or a result exists to show.
 *
 * @var \App\View\AppView $this
 * @var array|null $probe See \App\Service\StripeProbe::run(); null when it has not run since the cache was cleared.
 * @var bool $hasKey Whether a test key is saved.
 */
use App\Service\StripeService;
use Cake\I18n\DateTime;

$status = $probe['status'] ?? null;
$border = match ($status) {
    'passed' => 'border-success-subtle',
    'failed' => 'border-danger',
    default => 'border-secondary-subtle',
};
$stepLabels = [
    'key' => __('Test key'),
    'create' => __('Payment'),
    'retrieve' => __('Read back'),
    'refund' => __('Refund'),
];
?>
<div id="stripe-probe" class="card mt-3 <?= $border ?>">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Test payment') ?></span>
        <?php if ($status === 'passed'): ?>
        <span class="badge text-bg-success ms-auto"><?= __('Passed') ?></span>
        <?php elseif ($status === 'failed'): ?>
        <span class="badge text-bg-danger ms-auto"><?= __('Failed') ?></span>
        <?php else: ?>
        <span class="badge text-bg-secondary ms-auto"><?= __('Not run yet') ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <p class="small mb-3">
            <?= __('Makes a one-dollar payment in Stripe\'s test mode exactly as a member\'s payment is made, then refunds it. No money moves and nothing is recorded in the books. It runs at every restart of the site; a failure files a report in Feedback.') ?>
        </p>

        <?php if ($probe !== null && $status !== 'skipped'): ?>
        <dl class="row small mb-3">
            <dt class="col-sm-5"><?= __('Last run') ?></dt>
            <dd class="col-sm-7">
                <?= h((new DateTime())->setTimestamp((int)$probe['at'])->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT])) ?>
                <span class="text-muted">· <?= h($probe['apiVersion']) ?> · stripe-php <?= h($probe['sdkVersion']) ?></span>
            </dd>
            <dt class="col-sm-5"><?= __('Steps') ?></dt>
            <dd class="col-sm-7">
                <?php foreach ($probe['steps'] as $step): ?>
                <span class="d-block <?= $step['ok'] ? 'text-success' : 'text-danger' ?>">
                    <i class="bi <?= $step['ok'] ? 'bi-check-circle' : 'bi-x-circle' ?> me-1"></i><?= h($stepLabels[$step['name']] ?? $step['name']) ?>
                    <span class="text-muted"><?= __('{0} ms', $step['ms']) ?></span>
                </span>
                <?php endforeach; ?>
                <?php if (($probe['reason'] ?? null) === 'not_a_test_key'): ?>
                <span class="text-danger"><?= __('The saved key is not a test-mode secret key, so nothing was tried.') ?></span>
                <?php endif; ?>
            </dd>
            <?php if (!empty($probe['error'])): ?>
            <dt class="col-sm-5"><?= __('Stripe said') ?></dt>
            <dd class="col-sm-7">
                <span class="font-monospace text-break"><?= h($probe['error']['message']) ?></span>
                <span class="d-block text-muted">
                    <?= h($probe['error']['class']) ?>
                    <?php if ($probe['error']['code'] !== null): ?>· <code><?= h($probe['error']['code']) ?></code><?php endif; ?>
                    <?php if ($probe['error']['requestId'] !== null): ?>· <code><?= h($probe['error']['requestId']) ?></code><?php endif; ?>
                </span>
            </dd>
            <?php endif; ?>
            <?php if ($probe['apiVersion'] !== StripeService::API_VERSION): ?>
            <dt class="col-sm-5"></dt>
            <dd class="col-sm-7 text-muted">
                <?= __('That run used API {0}; the site now uses {1}. Run it again to test the current version.', h($probe['apiVersion']), h(StripeService::API_VERSION)) ?>
            </dd>
            <?php endif; ?>
        </dl>
        <?php endif; ?>

        <?php if ($hasKey): ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-credit-card me-1"></i>' . __('Make a test payment now'),
            '/admin/settings/run-stripe-probe',
            ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false, 'block' => 'settingsCheckForms'],
        ) ?>
        <?php else: ?>
        <p class="small text-muted mb-0">
            <?= __('Save a test-mode secret key in the test-payment field above to turn this on.') ?>
        </p>
        <?php endif; ?>
    </div>
</div>
