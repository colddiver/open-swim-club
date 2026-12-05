<?php
/**
 * A menu as columns of links: each top-level item a heading, its children the links under it.
 * A top-level item with no children is a link of its own, in a column of its own.
 *
 * Rendered per request for `{{menu.<handle>}}` (App\Service\Cms\MenuTree), so it is in the
 * reader's language. The footer block places it; the menu editor decides what is in it.
 *
 * @var array<int, \App\Model\Entity\CmsMenuItem> $items
 */
$items = $items ?? [];
if (!$items) {
    return;
}
$target = fn($item): string => $item->opens_new_tab ? ' target="_blank" rel="noopener"' : '';
?>
<div class="row align-items-start g-3 site-footer-menu">
<?php foreach ($items as $item): ?>
    <div class="col-md">
<?php if (!empty($item->child_items)): ?>
        <strong class="d-block mb-2"><?= h($item->label) ?></strong>
<?php foreach ($item->child_items as $child): ?>
        <a href="<?= h($child->href) ?>" class="site-footer-link d-block small mb-1"<?= $target($child) ?>><?= h($child->label) ?></a>
<?php endforeach; ?>
<?php else: ?>
        <a href="<?= h($item->href) ?>" class="site-footer-link d-block small mb-1"<?= $target($item) ?>><?= h($item->label) ?></a>
<?php endif; ?>
    </div>
<?php endforeach; ?>
</div>
