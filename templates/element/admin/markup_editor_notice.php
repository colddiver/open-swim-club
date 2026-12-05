<?php
/**
 * What a code editor on this site is for, and what it can cost.
 *
 * These editors are not a developer's back door left ajar — they are how a club actually themes
 * and tweaks its own site, and saying so matters, because somebody who does not realise that will
 * go looking for a settings screen that does not exist. But the same editor will accept an unclosed
 * `<div>` and put it on the front page, so both halves have to be said in the same breath.
 *
 * The link is to the framework the site is built on, per screen, so that somebody editing a
 * carousel is handed the carousel's own documentation rather than a homepage to search from. It is
 * offered only where the framework is actually in play: an email is rendered by a mail client that
 * has never heard of it, and saying otherwise would send somebody to write classes that do nothing.
 *
 * @var \App\View\AppView $this
 * @var string $kind      'html' or 'css' — what this editor holds.
 * @var string|null $docUrl    Framework documentation for what is being edited, if any applies.
 * @var string|null $docLabel  What that page is called, for the link text.
 * @var string|null $extra     One more sentence, where a screen has something of its own to add.
 */
$kind     = $kind ?? 'html';
$docUrl   = $docUrl ?? null;
$docLabel = $docLabel ?? null;
$extra    = $extra ?? null;
?>
<div class="alert alert-warning small d-flex gap-2">
    <i class="bi bi-braces-asterisk mt-1 flex-shrink-0" aria-hidden="true"></i>
    <div>
        <?php if ($kind === 'css'): ?>
        <strong><?= __('This is where the site’s appearance is really changed.') ?></strong>
        <?= __('It is also the fastest way to make the site look broken: a missing brace ends the stylesheet, and everything after it stops applying.') ?>
        <?php else: ?>
        <strong><?= __('This is where the site’s markup is really changed.') ?></strong>
        <?= __('It is also the fastest way to break a page: an unclosed tag does not stop at this block, it disturbs everything below it.') ?>
        <?php endif; ?>

        <?= __('Change one thing, save, and look at the public page before changing the next.') ?>

        <?php if ($extra !== null): ?>
        <?= h($extra) ?>
        <?php endif; ?>

        <?php if ($docUrl !== null): ?>
        <div class="mt-1">
            <?= __('The site is built on Bootstrap 5.3 — its classes are what these blocks are made of.') ?>
            <a href="<?= h($docUrl) ?>" target="_blank" rel="noopener noreferrer">
                <?= h($docLabel ?? __('Read the documentation')) ?>
                <i class="bi bi-box-arrow-up-right ms-1 small" aria-hidden="true"></i>
            </a>
        </div>
        <?php endif; ?>
    </div>
</div>
