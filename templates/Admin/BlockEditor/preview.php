<?php
/**
 * A block, resolved in one language, inside the wrapper the public layout puts it in.
 *
 * @var \App\View\AppView $this
 * @var string $html
 * @var string $wrapper 'widget' | 'banner' | 'footer' | 'nav' (a menu's own <nav>)
 */
?>
<?php if ($wrapper === 'nav'): ?>
<?= $html ?>
<?php elseif ($wrapper === 'banner'): ?>
<header class="site-banner"><?= $html ?></header>
<?php elseif ($wrapper === 'footer'): ?>
<footer class="site-footer py-4"><?= $html ?></footer>
<?php else: ?>
<main class="container py-4"><div class="widget-zone"><?= $html ?></div></main>
<?php endif; ?>
