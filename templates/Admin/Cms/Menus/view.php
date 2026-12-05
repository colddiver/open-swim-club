<?php
/**
 * A menu in the visual editor -- the same editor as widgets and theme blocks
 * (webroot/js/block-editor.js), with menu items as its elements. See MenusController::view().
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsMenu $cmsMenu
 * @var array $schema
 * @var array $state
 * @var array<string> $locales
 * @var string|null $where what this menu is on the site, or null for one the site does not show
 */
$this->assign('title', h($cmsMenu->label));
$data = [
    'kind'    => 'menu',
    'id'      => (int)$cmsMenu->id,
    'schema'  => $schema,
    'state'   => $state,
    'media'   => [],
    'shared'  => [],
    'locales' => $locales,
    'csrf'    => $this->request->getAttribute('csrfToken'),
    'urls'    => ['preview' => $this->Url->build(['action' => 'preview', $cmsMenu->id])],
    'strings' => [
        'add'           => __('Add'),
        'edit'          => __('Edit'),
        'duplicate'     => __('Make a copy'),
        'remove'        => __('Remove'),
        'moveUp'        => __('Move up'),
        'moveDown'      => __('Move down'),
        'confirmRemove' => __('Remove “{0}” and the links under it?'),
        'untitled'      => __('{0} {1}'),
        'empty'         => __('No links yet.'),
        'sameAddress'   => __('Same address in every language'),
        'fallbackHint'  => __('Left blank, the English wording is shown.'),
        'choose'        => __('Choose…'),
        'replace'       => __('Replace…'),
        'none'          => __('None'),
        'noMatches'     => __('Nothing matches.'),
        'unsaved'       => __('You have unsaved changes.'),
        'required'      => __('Required'),
    ],
];
$jsPath = WWW_ROOT . 'js' . DS . 'block-editor.js';
?>
<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item"><a href="<?= $this->Url->build(['action' => 'index']) ?>"><?= __('Menus') ?></a></li>
        <li class="breadcrumb-item active"><?= h($cmsMenu->label) ?></li>
    </ol>
</nav>

<?php if ($where === null): ?>
<div class="alert alert-warning small">
    <?= __('The site does not show a menu with the handle “{0}”. Its links are kept, but nobody sees them.', h($cmsMenu->handle)) ?>
</div>
<?php endif; ?>

<?= $this->Form->create(null, ['id' => 'block-editor-form', 'url' => $this->request->getRequestTarget()]) ?>
<?= $this->Form->hidden('state', ['id' => 'block-editor-state']) ?>
<div class="row g-3">
    <div class="col-lg-5">
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center">
                <span class="card-title mb-0 fw-semibold"><i class="bi bi-list-nested me-1" aria-hidden="true"></i><?= h($cmsMenu->label) ?></span>
                <span class="text-muted small ms-auto"><?= __('Drag to reorder, or onto a link to put it under that one') ?></span>
            </div>
            <div class="card-body p-2">
                <?php if ($where !== null): ?>
                <p class="small text-muted px-1"><?= h($where) ?></p>
                <?php endif; ?>
                <ul class="list-group be-list" id="be-items" data-parent=""></ul>
                <div class="d-flex flex-wrap gap-2 mt-2" id="be-add"></div>
            </div>
        </div>
        <div class="d-flex flex-wrap gap-2 align-items-center">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-floppy me-1" aria-hidden="true"></i><?= __('Save') ?>
            </button>
            <a href="<?= $this->Url->build(['action' => 'index']) ?>" class="btn btn-secondary"><?= __('Back') ?></a>
            <a href="<?= $this->Url->build(['action' => 'edit', $cmsMenu->id]) ?>" class="btn btn-link btn-sm ms-auto"><?= __('Rename') ?></a>
        </div>
    </div>
    <div class="col-lg-7">
        <div class="card position-sticky" style="top:1rem">
            <div class="card-header d-flex align-items-center">
                <span class="card-title mb-0 fw-semibold"><i class="bi bi-eye me-1" aria-hidden="true"></i><?= __('Preview') ?></span>
                <div class="btn-group btn-group-sm ms-auto" role="group" aria-label="<?= __('Preview language') ?>" id="be-langs">
                    <?php foreach ($locales as $i => $locale): ?>
                    <button type="button" class="btn btn-outline-secondary<?= $i === 0 ? ' active' : '' ?>" data-lang="<?= h($locale) ?>"><?= h(strtoupper($locale)) ?></button>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="card-body p-0 bg-body-tertiary">
                <iframe name="be-preview-frame" id="be-preview" title="<?= __('Preview') ?>" class="w-100 border-0 d-block" style="height:200px"></iframe>
            </div>
            <div class="card-footer small text-muted">
                <?= __('Unsaved changes show here as you type. Visitors see them once you save.') ?>
            </div>
        </div>
    </div>
</div>
<?= $this->Form->end() ?>

<div class="offcanvas offcanvas-end" tabindex="-1" id="be-offcanvas" aria-labelledby="be-offcanvas-title" style="width:min(480px,100vw)">
    <div class="offcanvas-header border-bottom">
        <h5 class="offcanvas-title" id="be-offcanvas-title"></h5>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="<?= __('Close') ?>"></button>
    </div>
    <div class="offcanvas-body" id="be-offcanvas-body"></div>
    <div class="border-top p-3">
        <button type="button" class="btn btn-primary w-100" data-bs-dismiss="offcanvas"><?= __('Done') ?></button>
    </div>
</div>

<script type="application/json" id="be-data"><?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script src="<?= $this->Url->build('/js/block-editor.js') ?>?v=<?= file_exists($jsPath) ? filemtime($jsPath) : 0 ?>"></script>
