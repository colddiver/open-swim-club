<?php
/**
 * The navigation bar's links, for the menu editor's preview. The public layout draws its own
 * (templates/layout/default.php); keep the two looking alike.
 *
 * @var array<int, \App\Model\Entity\CmsMenuItem> $items
 */
$items = $items ?? [];
$target = fn($item): string => $item->opens_new_tab ? ' target="_blank" rel="noopener"' : '';
?>
<nav class="site-nav navbar navbar-expand">
    <div class="container">
        <ul class="navbar-nav me-auto flex-wrap">
<?php foreach ($items as $item): ?>
<?php if (!empty($item->child_items)): ?>
            <li class="nav-item dropdown">
                <a class="nav-link dropdown-toggle" href="#" role="button" data-bs-toggle="dropdown" aria-expanded="false"><?= h($item->label) ?></a>
                <ul class="dropdown-menu">
<?php foreach ($item->child_items as $child): ?>
                    <li><a class="dropdown-item" href="<?= h($child->href) ?>"<?= $target($child) ?>><?= h($child->label) ?></a></li>
<?php endforeach; ?>
                </ul>
            </li>
<?php else: ?>
            <li class="nav-item"><a class="nav-link" href="<?= h($item->href) ?>"<?= $target($item) ?>><?= h($item->label) ?></a></li>
<?php endif; ?>
<?php endforeach; ?>
        </ul>
    </div>
</nav>
