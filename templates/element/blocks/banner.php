<?php
/**
 * Site banner markup, written by App\Service\Cms\Builder\BannerBuilder when the block is saved.
 * Translated fields are {{key}} placeholders, resolved per language on every page.
 *
 * @var bool $showLogo
 * @var string $logo media item name
 * @var array|null $alt
 * @var array|null $name
 * @var array|null $tagline
 * @var bool $center
 * @var \Closure $tok
 */
?>
<div class="container py-3">
    <a href="/" class="d-flex align-items-center gap-3 text-decoration-none<?= $center ? ' justify-content-center' : '' ?>">
<?php if ($showLogo): ?>
        <img src="{{img.<?= h($logo) ?>}}" alt="<?= $tok($alt) ?>" class="site-logo"
             onerror="this.style.display='none'">
<?php endif; ?>
<?php if ($tok($tagline) !== ''): ?>
        <span class="d-flex flex-column">
            <span class="site-name"><?= $tok($name) ?></span>
            <span class="site-tagline small"><?= $tok($tagline) ?></span>
        </span>
<?php else: ?>
        <span class="site-name"><?= $tok($name) ?></span>
<?php endif; ?>
    </a>
</div>
