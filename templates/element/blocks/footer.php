<?php
/**
 * Site footer markup, written by App\Service\Cms\Builder\FooterBuilder when the block is saved.
 * `{{menu.footer}}` is replaced on every page by the footer menu, in the reader's language.
 *
 * @var string $menu the menu placeholder, or '' when the links are hidden
 * @var array|null $copyright
 * @var \Closure $tok
 */
?>
<div class="container">
<?php if ($menu !== ''): ?>
    <?= $menu ?>

<?php endif; ?>
<?php if ($tok($copyright) !== ''): ?>
<?php if ($menu !== ''): ?>
    <hr class="opacity-25 mt-3">
<?php endif; ?>
    <p class="small mb-0 opacity-50"><?= $tok($copyright) ?></p>
<?php endif; ?>
</div>
