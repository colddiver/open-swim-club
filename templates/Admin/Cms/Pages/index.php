<?php
/**
 * @var \App\View\AppView $this
 * @var \Cake\ORM\ResultSet $cmsPages
 */
$this->assign('title', __('Pages'));
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Page'), '/admin/cms/pages/add', ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Title') ?></th>
                    <th><?= __('Slug') ?></th>
                    <th><?= __('Status') ?></th>
                    <th><?= __('Published') ?></th>
                    <th><?= __('Modified') ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
            <?php foreach ($cmsPages as $page): ?>
            <tr>
                <td>
                    <?= $this->Html->link(h($page->title ?: __('(untitled)')), '/admin/cms/pages/view/' . $page->id, ['escape' => false]) ?>
                </td>
                <td>
                    <code><?= h($page->slug) ?></code>
                    <?php if (in_array($page->slug, \App\Controller\PagesController::CMS_BACKED, true)): ?>
                        <?php // These are not pages of their own: each is the body of a fixed route
                              // in the site's navigation. Saying so here is the whole point of
                              // moving them in -- somebody looking for "the About page" now finds
                              // it, and can see where it comes out. ?>
                        <span class="badge text-bg-light border ms-1"
                              title="<?= h(__('This page is the body of the /{0} page in the main menu.', $page->slug)) ?>">
                            /<?= h($page->slug) ?>
                        </span>
                    <?php endif; ?>
                </td>
                <td>
                    <?php if ($page->status === 'published'): ?>
                    <span class="badge text-bg-success"><?= __('Published') ?></span>
                    <?php else: ?>
                    <span class="badge text-bg-secondary"><?= __('Draft') ?></span>
                    <?php endif; ?>
                </td>
                <td class="text-muted small">
                    <?= $page->published_at ? h($page->published_at->i18nFormat('MMM d, y')) : '—' ?>
                </td>
                <td class="text-muted small">
                    <?= $page->modified ? h($page->modified->i18nFormat('MMM d, y')) : '—' ?>
                </td>
                <td class="text-end text-nowrap">
                    <?php // A fixed page is served at its own route, not under /content. ?>
                    <?= $this->Html->link(
                        '<i class="bi bi-eye"></i>',
                        (in_array($page->slug, \App\Controller\PagesController::CMS_BACKED, true) ? '/' : '/content/') . $page->slug,
                        ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false, 'target' => '_blank'],
                    ) ?>
                    <?= $this->Html->link('<i class="bi bi-pencil"></i>', '/admin/cms/pages/edit/' . $page->id, ['class' => 'btn btn-sm btn-outline-primary', 'escape' => false]) ?>
                    <?= $this->Form->postLink(
                        $page->status === 'published' ? '<i class="bi bi-eye-slash"></i>' : '<i class="bi bi-send"></i>',
                        '/admin/cms/pages/toggle-status/' . $page->id,
                        ['class' => 'btn btn-sm ' . ($page->status === 'published' ? 'btn-outline-warning' : 'btn-outline-success'), 'escape' => false,
                         'title' => $page->status === 'published' ? __('Set to draft') : __('Publish')]
                    ) ?>
                    <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/cms/pages/delete/' . $page->id, [
                        'class' => 'btn btn-sm btn-outline-danger', 'escape' => false,
                        'confirm' => __('Delete "{0}"?', $page->title ?: $page->slug),
                    ]) ?>
                </td>
            </tr>
            <?php endforeach; ?>
            <?php // count() on the paginated set itself: reaching through to the ResultSet's own
                  // methods is deprecated in CakePHP 5.1, and toList() here materialised the page
                  // a second time to ask a question the set already answers. ?>
            <?php if (count($cmsPages) === 0): ?>
            <tr><td colspan="6" class="text-center text-muted py-4"><?= __('No pages yet.') ?></td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>
