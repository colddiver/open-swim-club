<?php
/**
 * Who handled this money — shown on every screen that lists payments, because
 * the site is meant to run with no payment provider, one, or several.
 *
 * The mapping lives in App\Lib\PaymentProvider so a new provider plugin does not
 * mean editing templates.
 *
 * @var \App\View\AppView $this
 * @var string|null $provider payments.provider
 * @var string|null $extraClass
 */
$tag = \App\Lib\PaymentProvider::describe($provider ?? null);
?>
<span class="badge <?= h($tag['class']) ?> <?= h($extraClass ?? '') ?>" title="<?= h($tag['title']) ?>"><?= h($tag['label']) ?></span>
