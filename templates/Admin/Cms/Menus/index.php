<?php
/**
 * The menus the site shows -- the navigation bar and the footer links -- whether or not they
 * exist yet, and any other menu somebody made.
 *
 * A menu the site shows but nobody has created yet is offered with a Create button that fills it
 * with what the site already shows there (MenuEditor::create()), so creating one never empties the
 * navigation bar or the footer.
 *
 * @var \App\View\AppView $this
 * @var \Cake\ORM\ResultSet $cmsMenus
 */
use App\Service\Cms\MenuEditor;

$this->assign('title', __('Menus'));
$byHandle = [];
foreach ($cmsMenus as $menu) {
    $byHandle[$menu->handle] = $menu;
}
$known = MenuEditor::known();
$names = [
    'main'   => __('Navigation bar'),
    'footer' => __('Footer links'),
];
?>
<div class="row g-3">
<?php foreach ($known as $handle => $where): $menu = $byHandle[$handle] ?? null; ?>
<div class="col-md-6">
    <div class="card h-100">
        <div class="card-header d-flex align-items-center">
            <span class="fw-semibold"><?= h($menu->label ?? ($names[$handle] ?? $handle)) ?></span>
            <code class="ms-2 text-muted small"><?= h($handle) ?></code>
            <?php if ($menu !== null): ?>
            <span class="ms-auto d-flex gap-1">
                <?= $this->Html->link('<i class="bi bi-pencil-square"></i>', ['action' => 'edit', $menu->id], ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Rename')]) ?>
                <?= $this->Form->postLink('<i class="bi bi-trash"></i>', ['action' => 'delete', $menu->id], [
                    'class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'title' => __('Delete'),
                    'confirm' => __('Delete "{0}" and all of its items? This cannot be undone.', $menu->label),
                ]) ?>
            </span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <p class="text-muted small"><?= h($where) ?></p>
            <?php if ($menu !== null): ?>
            <p class="small mb-3"><?= __('{0} links', count($menu->cms_menu_items)) ?></p>
            <?= $this->Html->link('<i class="bi bi-list-nested me-1"></i>' . __('Edit the links'), ['action' => 'view', $menu->id], ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
            <?php else: ?>
            <p class="small mb-3"><?= __('Not created yet. The site shows its built-in links here until it is.') ?></p>
            <?= $this->Form->postLink('<i class="bi bi-plus-lg me-1"></i>' . __('Create it from what the site shows now'), ['action' => 'create', $handle], [
                'class' => 'btn btn-primary', 'escapeTitle' => false,
            ]) ?>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endforeach; ?>

<?php foreach ($byHandle as $handle => $menu): if (isset($known[$handle])) { continue; } ?>
<div class="col-md-6">
    <div class="card h-100">
        <div class="card-header d-flex align-items-center">
            <span class="fw-semibold"><?= h($menu->label) ?></span>
            <code class="ms-2 text-muted small"><?= h($handle) ?></code>
            <span class="ms-auto d-flex gap-1">
                <?= $this->Html->link('<i class="bi bi-pencil-square"></i>', ['action' => 'edit', $menu->id], ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'title' => __('Rename')]) ?>
                <?= $this->Form->postLink('<i class="bi bi-trash"></i>', ['action' => 'delete', $menu->id], [
                    'class' => 'btn btn-sm btn-outline-danger', 'escapeTitle' => false, 'title' => __('Delete'),
                    'confirm' => __('Delete "{0}" and all of its items? This cannot be undone.', $menu->label),
                ]) ?>
            </span>
        </div>
        <div class="card-body">
            <p class="small text-warning-emphasis"><?= __('The site does not show this menu anywhere.') ?></p>
            <?= $this->Html->link(__('Edit the links'), ['action' => 'view', $menu->id], ['class' => 'btn btn-outline-primary btn-sm']) ?>
        </div>
    </div>
</div>
<?php endforeach; ?>
</div>
