<?php
/**
 * Create or rename a navigation menu. Shared by add() and edit().
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsMenu $cmsMenu
 */
$isEdit = !$cmsMenu->isNew();
$this->assign('title', $isEdit ? __('Edit Menu') : __('New Menu'));
$mainHandle = \App\Controller\Admin\Cms\MenusController::MAIN_HANDLE;
?>
<div class="mb-3">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left"></i> ' . __('Navigation Menu'),
        '/admin/cms/menus',
        ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]
    ) ?>
</div>

<?= $this->Form->create($cmsMenu, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Menu') ?></div>
            <div class="card-body">
                <?= $this->Form->control('label', [
                    'label'    => __('Name'),
                    'required' => true,
                    'help'     => __('Shown here in the admin only — visitors see the items, not the menu name.'),
                ]) ?>

                <?= $this->Form->control('handle', [
                    'label'    => __('Handle'),
                    'required' => true,
                    'help'     => __('The name the site looks the menu up by. Use "{0}" for the main navigation bar.', $mainHandle),
                ]) ?>

                <?php // Only the "main" handle is read by the public layout today,
                      // so say so rather than letting someone create a menu that
                      // quietly appears nowhere. ?>
                <?php if (!$isEdit): ?>
                <div class="alert alert-warning py-2 small">
                    <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                    <strong><?= __('Creating a "{0}" menu takes over the navigation bar.', $mainHandle) ?></strong>
                    <?= __('The site currently shows a built-in default list of links because no menu exists. As soon as one does, the site shows that menu instead.') ?>
                </div>
                <div class="form-check mb-0">
                    <input class="form-check-input" type="checkbox" name="seed_defaults" value="1"
                           id="seed-defaults" checked>
                    <label class="form-check-label" for="seed-defaults">
                        <?= __('Start from the links the site is showing now') ?>
                        <span class="d-block text-muted small">
                            <?= __('Recommended — the navigation bar stays exactly as it is, and you can then rename, reorder or remove any of it. Leave this unticked to start with an empty menu.') ?>
                        </span>
                    </label>
                </div>
                <?php endif; ?>
            </div>
            <div class="card-footer bg-white">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-check2 me-1" aria-hidden="true"></i>
                    <?= $isEdit ? __('Save Menu') : __('Create Menu') ?>
                </button>
            </div>
        </div>
    </div>
</div>
<?= $this->Form->end() ?>
