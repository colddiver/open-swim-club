<?php
/**
 * The plugin's own trail, drawn at the top of its own pages.
 *
 * `FeedbackAppController` builds `$breadcrumbs` for every action here because a self-contained
 * plugin has to carry its own navigation — the host builds trails for its own controllers and
 * leaves plugin pages alone. In a host whose theme renders a `$breadcrumbs` view variable this
 * element is redundant and can be dropped from the templates; Open Swim Club's layouts render none, so
 * without it the trail would be built and never seen.
 *
 * The last crumb is where you are, so it is text rather than a link.
 *
 * @var \App\View\AppView $this
 * @var list<array{title: string, url?: array}>|null $breadcrumbs
 */
$crumbs = $breadcrumbs ?? $this->get('breadcrumbs') ?? [];
if (count($crumbs) < 2) {
    // One crumb is the page you are already on. A trail that goes nowhere is furniture.
    return;
}
?>
<nav aria-label="<?= h(__d('feedback', 'Breadcrumb')) ?>">
    <ol class="breadcrumb small">
        <?php foreach ($crumbs as $index => $crumb): ?>
            <?php $last = $index === count($crumbs) - 1; ?>
            <li class="breadcrumb-item<?= $last ? ' active' : '' ?>"<?= $last ? ' aria-current="page"' : '' ?>>
                <?= $last || empty($crumb['url'])
                    ? h($crumb['title'])
                    : $this->Html->link($crumb['title'], $crumb['url']) ?>
            </li>
        <?php endforeach; ?>
    </ol>
</nav>
