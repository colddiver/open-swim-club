<?php
/**
 * Whether the payment provider is actually working, checked against the provider itself.
 *
 * The keys below this card can be saved wrong and nothing on the page will say so -- the first
 * sign used to be a member's card being declined. These are read-only calls to the provider (no
 * charge is ever made), each turned into a line a treasurer can act on. The webhook card that
 * follows covers the notifications; this one covers whether a payment can be taken at all.
 *
 * The signing secret has no line of its own because the provider will not let it be checked: it
 * is shown once at registration and never again. What stands in for it is the delivery record --
 * when a real event last passed verification, and how many have been refused since.
 *
 * @var \App\View\AppView $this
 * @var array $health See \App\Service\StripeHealth::check()
 */
use Cake\I18n\DateTime;

if (!$health['configured']) {
    return;
}

$key        = $health['key'];
$account    = $health['account'];
$delivery   = $health['delivery'];
$rejected   = $delivery['rejectedCount'] > 0
    && ($delivery['lastVerifiedAt'] === null || $delivery['lastRejectedAt'] > $delivery['lastVerifiedAt']);
$unknown    = $key['problem'] === 'unreachable' || $key['problem'] === 'error';
// `?? null`: an answer cached before these were checked has no such keys.
$wrongMode  = ($health['expectedMode'] ?? null) !== null && $health['mode'] !== null
    && $health['mode'] !== $health['expectedMode'];
$silence    = $health['silence'] ?? null;
$attention  = !$unknown && (
    !$key['ok']
    || ($account !== null && (!$account['chargesEnabled'] || !$account['payoutsEnabled']))
    || $health['currency']['ok'] === false
    || !$health['publishable']['present']
    || $health['publishable']['ok'] === false
    || $rejected
    || $wrongMode
    || $silence !== null
);
$when = fn(?int $ts): string => $ts === null
    ? '—'
    : (new DateTime())->setTimestamp($ts)->i18nFormat([IntlDateFormatter::MEDIUM, IntlDateFormatter::SHORT]);
$yes  = '<span class="text-success">' . __('Yes') . '</span>';
?>
<div id="stripe-check" class="card mt-3 <?= $unknown ? 'border-secondary-subtle' : ($attention ? 'border-warning' : 'border-success-subtle') ?>">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold">
            <?= __('Connection check') ?>
            <?php if ($health['mode'] !== null): ?>
            <span class="badge <?= $health['mode'] === 'live' ? 'text-bg-danger' : 'text-bg-info' ?> ms-2">
                <?= $health['mode'] === 'live' ? __('LIVE') : __('TEST') ?>
            </span>
            <?php endif; ?>
        </span>
        <?php /* ms-auto, and no justify-content-between: see the webhook card. */ ?>
        <?php if ($unknown): ?>
        <span class="badge text-bg-secondary ms-auto"><?= __('Could not check') ?></span>
        <?php elseif ($attention): ?>
        <span class="badge text-bg-warning ms-auto"><?= __('Needs attention') ?></span>
        <?php else: ?>
        <span class="badge text-bg-success ms-auto"><?= __('Ready to take payments') ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <p class="small mb-3">
            <?= __('Asks the provider directly whether these keys work and whether the account behind them can take money. Nothing is charged.') ?>
        </p>

        <dl class="row small mb-3">
            <dt class="col-sm-5"><?= __('Secret key') ?></dt>
            <dd class="col-sm-7">
                <?php if ($key['ok']): ?>
                <?= $yes ?> <span class="text-muted"><?= __('accepted by the provider') ?></span>
                <?php elseif ($key['problem'] === 'invalid'): ?>
                <span class="text-danger"><?= __('Rejected — the key is wrong, or has been revoked') ?></span>
                <?php elseif ($key['problem'] === 'restricted'): ?>
                <span class="text-danger"><?= __('Accepted, but it is a restricted key without the permissions this site needs') ?></span>
                <?php elseif ($key['problem'] === 'unreachable'): ?>
                <span class="text-muted"><?= __('The provider could not be reached — the key was not tested') ?></span>
                <?php else: ?>
                <span class="text-muted"><?= __('The provider answered with an error — see the log') ?></span>
                <?php endif; ?>
                <?php if (!$key['ok'] && $key['detail'] !== ''): ?>
                <div class="text-muted font-monospace text-break"><?= h($key['detail']) ?></div>
                <?php endif; ?>
                <?php if ($wrongMode): ?>
                <div class="text-danger">
                    <?= __('This is a test-mode key, on a site taking real payments. Members\' payments will appear to succeed and no money will be collected. Put the live keys here; a test key belongs in the test-payment field.') ?>
                </div>
                <?php endif; ?>
            </dd>

            <?php if ($account !== null): ?>
            <dt class="col-sm-5"><?= __('Account') ?></dt>
            <dd class="col-sm-7">
                <?= h($account['name'] !== '' ? $account['name'] : __('(unnamed)')) ?>
                <span class="text-muted">
                    <code><?= h($account['id']) ?></code>
                    <?php if ($account['country'] !== ''): ?>· <?= h($account['country']) ?><?php endif; ?>
                </span>
            </dd>

            <dt class="col-sm-5"><?= __('Can take payments') ?></dt>
            <dd class="col-sm-7">
                <?php if ($account['chargesEnabled']): ?>
                <?= $yes ?>
                <?php else: ?>
                <span class="text-danger"><?= __('No — the provider has switched charging off for this account') ?></span>
                <?php endif; ?>
            </dd>

            <dt class="col-sm-5"><?= __('Can receive payouts') ?></dt>
            <dd class="col-sm-7">
                <?php if ($account['payoutsEnabled']): ?>
                <?= $yes ?>
                <?php else: ?>
                <span class="text-warning-emphasis"><?= __('No — money taken will sit with the provider until this is resolved') ?></span>
                <?php endif; ?>
            </dd>

            <dt class="col-sm-5"><?= __('Currency') ?></dt>
            <dd class="col-sm-7">
                <?php if ($health['currency']['ok'] === true): ?>
                <?= $yes ?> <span class="text-muted"><?= h(strtoupper($health['currency']['site'])) ?></span>
                <?php elseif ($health['currency']['ok'] === false): ?>
                <span class="text-warning-emphasis">
                    <?= __('This site charges in {0}; the account settles in {1}.', strtoupper($health['currency']['site']), strtoupper($account['currency'])) ?>
                </span>
                <?php else: ?>
                <span class="text-muted">—</span>
                <?php endif; ?>
            </dd>
            <?php endif; ?>

            <dt class="col-sm-5"><?= __('Publishable key') ?></dt>
            <dd class="col-sm-7">
                <?php if (!$health['publishable']['present']): ?>
                <span class="text-danger"><?= __('Missing — the payment form cannot load without it') ?></span>
                <?php elseif ($health['publishable']['ok'] === false): ?>
                <span class="text-danger">
                    <?= __('Wrong side: it is a {0} key and the secret key is {1}. The payment form will fail.', strtoupper((string)$health['publishable']['mode']), strtoupper((string)$health['mode'])) ?>
                </span>
                <?php else: ?>
                <?= $yes ?> <span class="text-muted"><?= __('present, same side as the secret key') ?></span>
                <?php endif; ?>
            </dd>

            <dt class="col-sm-5"><?= __('Last event received') ?></dt>
            <dd class="col-sm-7">
                <?php if ($delivery['lastVerifiedAt'] !== null): ?>
                <?= $yes ?> <span class="text-muted"><?= h($when($delivery['lastVerifiedAt'])) ?></span>
                <?php else: ?>
                <span class="text-muted"><?= __('None yet — the first real payment or refund will show here') ?></span>
                <?php endif; ?>
                <?php if ($silence !== null): ?>
                <div class="text-danger">
                    <?= __('{0} payment(s) were recorded over the last day with no event received since. Events are not getting through: check the webhook below and its recent deliveries in the Stripe dashboard.', $silence['payments']) ?>
                </div>
                <?php endif; ?>
                <?php if ($rejected): ?>
                <div class="text-danger">
                    <?= __('{0} event(s) refused since, the last at {1}: their signature did not match. The webhook signing secret stored here is wrong. Use “Replace the webhook” below to get a fresh one.', $delivery['rejectedCount'], $when($delivery['lastRejectedAt'])) ?>
                </div>
                <?php endif; ?>
            </dd>
        </dl>

        <div class="d-flex align-items-center gap-3">
            <a href="<?= h($this->Url->build(['action' => 'siteSettings', '?' => ['recheck' => 1]])) ?>#stripe-check" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-clockwise me-1"></i><?= __('Run check now') ?>
            </a>
            <span class="form-text mt-0">
                <?= __('Last checked {0}. Results are kept for an hour.', h($when($health['checkedAt']))) ?>
            </span>
        </div>
    </div>
</div>
