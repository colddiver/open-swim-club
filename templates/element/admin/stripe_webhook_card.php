<?php
/**
 * Whether the payment provider can tell this site what happens to its money.
 *
 * Keys are only half of it. Refunds raised in the provider's own dashboard, the processing fee that
 * settles a couple of seconds after a payment, a refund the bank rejects days later — every one of
 * those reaches the books through the webhook or not at all, and every one of those failures is
 * silent. This is the only setting on the page that can be checked against the outside world
 * instead of merely stored, so it is worth checking.
 *
 * The buttons here submit through hidden forms that this element appends to the `settingsCheckForms`
 * block instead of writing in place. The settings page is one long form and these sit inside it; a
 * form nested in a form is invalid HTML, so the browser discards the inner one and the button ends
 * up pointing at nothing. Whichever page renders this element has to echo that block once it has
 * closed its own form.
 *
 * @var \App\View\AppView $this
 * @var array{configured: bool, reachable: bool, url: string, endpoint: ?array,
 *     missing: list<string>, extra: list<string>, hasSecret: bool, others: list<array>} $status
 */
if (!$status['configured']) {
    return;
}

// An endpoint on another named API release gets events in a shape the handler was not written for.
// `?? null`: an answer cached before this was checked has no such key.
$version = $status['apiVersion'] ?? null;
$versionOk = ($version['releaseOk'] ?? null) !== false;
$ok      = $status['endpoint'] !== null && empty($status['missing']) && $versionOk;
$unknown = !$status['reachable'];
?>
<div class="card mt-3 <?= $unknown ? 'border-secondary-subtle' : ($ok ? 'border-success-subtle' : 'border-warning') ?>">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><?= __('Webhook check') ?></span>
        <?php /* ms-auto, and no justify-content-between: AdminLTE gives every card-header a
                 clearfix ::after, which is a third flex item here, and space-between hands it a
                 share of the gap. The auto margin is what actually holds the badge at the edge. */ ?>
        <?php if ($unknown): ?>
        <span class="badge text-bg-secondary ms-auto"><?= __('Could not check') ?></span>
        <?php elseif ($ok): ?>
        <span class="badge text-bg-success ms-auto"><?= __('Set up correctly') ?></span>
        <?php else: ?>
        <span class="badge text-bg-warning ms-auto"><?= __('Needs attention') ?></span>
        <?php endif; ?>
    </div>
    <div class="card-body">
        <p class="small mb-2">
            <?= __('The payment provider tells this site when a payment succeeds, what it cost in fees, and when money is sent back. Without it, those never reach the books and nothing says so.') ?>
        </p>
        <p class="small mb-3">
            <?= __('This site listens at') ?>
            <code class="d-inline-block text-break"><?= h($status['url']) ?></code>
        </p>

        <?php if ($unknown): ?>
        <div class="alert alert-secondary small mb-0">
            <?= __('The provider could not be reached to check. The keys may be wrong, or it may simply be unavailable right now.') ?>
        </div>

        <?php else: ?>
        <dl class="row small mb-3">
            <dt class="col-sm-5"><?= __('Endpoint registered') ?></dt>
            <dd class="col-sm-7">
                <?php if ($status['endpoint'] === null): ?>
                <span class="text-danger"><?= __('No — nothing points at this site') ?></span>
                <?php else: ?>
                <span class="text-success"><?= __('Yes') ?></span>
                <span class="text-muted">(<?= h($status['endpoint']['status']) ?>)</span>
                <?php endif; ?>
            </dd>

            <dt class="col-sm-5"><?= __('Events needed') ?></dt>
            <dd class="col-sm-7">
                <?php if ($status['endpoint'] === null): ?>
                <span class="text-muted">—</span>
                <?php elseif (empty($status['missing'])): ?>
                <span class="text-success"><?= __('All present') ?></span>
                <?php else: ?>
                <span class="text-warning-emphasis"><?= __('Missing:') ?></span>
                <?php foreach ($status['missing'] as $event): ?>
                <code class="d-block"><?= h($event) ?></code>
                <?php endforeach; ?>
                <?php endif; ?>
            </dd>

            <?php if ($status['endpoint'] !== null && $version !== null): ?>
            <dt class="col-sm-5"><?= __('Event version') ?></dt>
            <dd class="col-sm-7">
                <?php if ($version['endpoint'] === ''): ?>
                <span class="text-muted"><?= __('The account\'s default') ?></span>
                <?php elseif ($versionOk): ?>
                <span class="text-success"><?= __('Yes') ?></span> <code><?= h($version['endpoint']) ?></code>
                <?php else: ?>
                <span class="text-danger">
                    <?= __('{0}, but this site is written for {1}. Events may arrive in a shape it does not understand. Replace the webhook below to register one on the right version.', h($version['endpoint']), h($version['expected'])) ?>
                </span>
                <?php endif; ?>
            </dd>
            <?php endif; ?>

            <dt class="col-sm-5"><?= __('Signing secret stored') ?></dt>
            <dd class="col-sm-7">
                <?php if ($status['hasSecret']): ?>
                <span class="text-success"><?= __('Yes') ?></span>
                <?php else: ?>
                <span class="text-danger"><?= __('No — events will be rejected') ?></span>
                <?php endif; ?>
            </dd>
        </dl>

        <?php if (!empty($status['extra'])): ?>
        <p class="small text-muted">
            <?= __('It also receives events this site does nothing with, which is harmless:') ?>
            <?= h(implode(', ', $status['extra'])) ?>
        </p>
        <?php endif; ?>

        <?php if (!empty($status['others'])): ?>
        <p class="small text-muted">
            <?= __('{0} other endpoint(s) are registered on this account, pointing elsewhere. They are left alone.', count($status['others'])) ?>
        </p>
        <?php endif; ?>

        <?php if (!$ok): ?>
        <?php if ($status['endpoint'] === null || !empty($status['missing'])): ?>
        <?php /*
         * Two operations behind one button, and the difference matters enough to say out loud.
         * Creating an endpoint is the only moment the signing secret can be read — the provider
         * never shows it again — so it is captured and stored here. Updating an existing one only
         * adds events and leaves the secret alone, because it cannot be read back.
         */ ?>
        <?= $this->Form->postLink(
            '<i class="bi bi-magic me-1"></i>' . ($status['endpoint'] === null
                ? __('Register the webhook for me')
                : __('Add the missing events')),
            '/admin/settings/apply-stripe-webhook',
            [
                'class' => 'btn btn-primary btn-sm',
                'escapeTitle' => false,
                'block' => 'settingsCheckForms',
                'confirm' => $status['endpoint'] === null
                    ? __('Register this site with the payment provider and save the signing secret?')
                    : __('Add the missing events to the existing webhook?'),
            ],
        ) ?>
        <div class="form-text">
            <?php if ($status['endpoint'] === null): ?>
            <?= __('Creates it and stores the signing secret automatically — the provider only reveals that once, so this is the moment to catch it.') ?>
            <?php else: ?>
            <?= __('Adds only what is missing. The signing secret is not touched, because the provider will not show it again.') ?>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <?php if ($status['endpoint'] !== null): ?>
        <?php /*
         * The way out when adding is not enough. A webhook is pinned forever to the API version it
         * was registered under, so one registered before an event existed can never be taught it --
         * the provider refuses the name every time it is offered. Starting again is the only repair,
         * and it is offered here rather than left to the provider's dashboard because a treasurer
         * should not need one to keep the books straight.
         *
         * Kept quiet and second: it is the right answer far less often than the button above it.
         */ ?>
        <hr class="my-3">
        <p class="small mb-2">
            <?php if (!$versionOk): ?>
            <?= __('A webhook keeps the API version it was registered under for good. Replacing it registers a new one on the version this site is written for.') ?>
            <?php else: ?>
            <?= __('Still asking for the same events after using the button above? The webhook is older than they are, and no webhook can be taught an event that did not exist when it was registered. Replacing it with a new one fixes that for good.') ?>
            <?php endif; ?>
        </p>
        <?= $this->Form->postLink(
            '<i class="bi bi-arrow-repeat me-1"></i>' . __('Replace the webhook'),
            '/admin/settings/replace-stripe-webhook',
            [
                'class' => 'btn btn-outline-secondary btn-sm',
                'escapeTitle' => false,
                'block' => 'settingsCheckForms',
                'confirm' => __(
                    'Register a new webhook and retire the current one?'
                    . "\n\n"
                    . 'Payments are not affected — taking a payment does not go through the webhook. '
                    . 'The new one is registered and confirmed working before the old one is removed, '
                    . 'so nothing stops being received in between.',
                ),
            ],
        ) ?>
        <div class="form-text">
            <?= __('The new webhook gets its own signing secret, which is saved here automatically. The old one is only removed once the new one is in place.') ?>
        </div>
        <?php endif; ?>
        <?php endif; ?>
        <?php endif; ?>
    </div>
</div>
