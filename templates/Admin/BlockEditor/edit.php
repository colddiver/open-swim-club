<?php
/**
 * The visual editor for a widget or a theme block. See App\Controller\Admin\BlockEditorController.
 *
 * The page is a shell: the elements, their forms, the media picker and the preview are built by
 * webroot/js/block-editor.js from the JSON at the foot, and the whole block goes back as one JSON
 * field (`state`) on Save. Fields are built in script because which fields exist depends on the
 * element being edited -- the "JS-driven fields" exception in CONTRIBUTING.md -- and use the same
 * Bootstrap classes config/form_templates.php gives everything else.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsWidget|\App\Model\Entity\CmsThemeBlock $subject
 * @var \App\Service\Cms\BlockBuilder $builder
 * @var string $kind 'widget' | 'theme_block'
 * @var string $heading
 * @var array $schema
 * @var array $state
 * @var string|null $notice 'hand-edited' | 'detached' | 'adopting' | 'unreadable' | null
 * @var bool $footerMenuMissing
 * @var array $media
 * @var array $sharedTokens
 * @var array<string> $locales
 * @var array $codeUrl
 * @var array $backUrl
 */
$isWidget = $kind === 'widget';
$notices = [
    'hand-edited' => ['warning', 'bi-exclamation-triangle', __('This HTML was changed in the code editor after the visual editor last saved it. Saving here rebuilds it from this page, and those changes are replaced.')],
    'detached'    => ['warning', 'bi-code-slash', __('This block is being edited as HTML. Below is how the visual editor last left it. Saving here switches it back to the visual editor, and the changes made in the code editor are replaced.')],
    'adopting'    => ['info', 'bi-magic', __('This block was written before the visual editor existed. Its content has been read into the editor below. Check the preview, then save to switch it to the visual editor.')],
    'unreadable'  => ['warning', 'bi-question-circle', __('The visual editor could not read this block’s HTML, so it starts from a blank design. Saving here replaces the current HTML. To keep it, use the code editor instead.')],
];
$strings = [
    'add'            => __('Add'),
    'edit'           => __('Edit'),
    'duplicate'      => __('Make a copy'),
    'remove'         => __('Remove'),
    'moveUp'         => __('Move up'),
    'moveDown'       => __('Move down'),
    'confirmRemove'  => __('Remove “{0}”?'),
    'untitled'       => __('{0} {1}'),
    'empty'          => __('Nothing here yet.'),
    'sameAddress'    => __('Same address in every language'),
    'sharedWording'  => __('Shared wording'),
    'useShared'      => __('Use shared wording instead…'),
    'typeOwn'        => __('Type my own wording'),
    'computed'       => __('Filled in automatically'),
    'choose'         => __('Choose…'),
    'replace'        => __('Replace…'),
    'none'           => __('None'),
    'noMatches'      => __('Nothing matches.'),
    'uploading'      => __('Uploading {0} of {1}…'),
    'uploadFailed'   => __('Upload failed: {0}'),
    'notAllowed'     => __('File type not allowed: {0}'),
    'useSelected'    => __('Use the selected photos ({0})'),
    'unsaved'        => __('You have unsaved changes.'),
    'previewFailed'  => __('The preview could not be shown.'),
    'fallbackHint'   => __('Left blank, the English wording is shown.'),
    'required'       => __('Required'),
    'element'        => __('Element'),
];
$data = [
    'kind'    => $kind,
    'id'      => (int)$subject->id,
    'schema'  => $schema,
    'state'   => $state,
    'media'   => $media,
    'shared'  => $sharedTokens,
    'locales' => $locales,
    'strings' => $strings,
    'csrf'    => $this->request->getAttribute('csrfToken'),
    'urls'    => [
        'preview' => $this->Url->build(['action' => 'preview']),
        'upload'  => $this->Url->build('/admin/media/upload'),
    ],
];
$jsPath = WWW_ROOT . 'js' . DS . 'block-editor.js';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item">
            <a href="<?= $this->Url->build($backUrl) ?>"><?= $isWidget ? __('CmsWidgets') : __('Theme Blocks') ?></a>
        </li>
        <li class="breadcrumb-item active"><?= h($heading) ?></li>
    </ol>
</nav>

<?php if ($notice !== null && isset($notices[$notice])): [$tone, $icon, $text] = $notices[$notice]; ?>
<div class="alert alert-<?= $tone ?> small d-flex gap-2">
    <i class="bi <?= $icon ?> mt-1 flex-shrink-0" aria-hidden="true"></i>
    <div><?= h($text) ?></div>
</div>
<?php endif; ?>

<?php if (!empty($footerMenuMissing)): ?>
<div class="alert alert-info small d-flex gap-2">
    <i class="bi bi-list-nested mt-1 flex-shrink-0" aria-hidden="true"></i>
    <div><?= __('The footer’s links are kept in a menu of their own, so that adding one is a matter of typing its label and address. When you save, the links in the footer today are moved into that menu.') ?></div>
</div>
<?php endif; ?>

<?= $this->Form->create(null, ['id' => 'block-editor-form', 'url' => $this->request->getRequestTarget()]) ?>
<?= $this->Form->hidden('state', ['id' => 'block-editor-state']) ?>
<div class="row g-3">

    <!-- ── Left: what the block is made of ──────────────────────────────────── -->
    <div class="col-lg-5">

        <?php if ($isWidget): ?>
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center">
                <span class="card-title mb-0 fw-semibold">
                    <i class="bi <?= h($builder->slug() === 'carousel' ? 'bi-images' : 'bi-window') ?> me-1" aria-hidden="true"></i><?= h($builder->label()) ?>
                </span>
                <?php if ($subject->is_active): ?>
                <span class="badge bg-success ms-auto"><?= __('Active') ?></span>
                <?php else: ?>
                <span class="badge bg-secondary ms-auto"><?= __('Inactive') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?= $this->Form->control('name', ['value' => $subject->name, 'label' => __('Name (shown only in the admin)')]) ?>
                <?= $this->Form->control('position', [
                    'type'    => 'select',
                    'value'   => $subject->position,
                    'label'   => __('Position on the home page'),
                    'options' => [
                        'top'            => __('Top'),
                        'main-top'       => __('Main top'),
                        'sidebar-top'    => __('Sidebar top'),
                        'sidebar-bottom' => __('Sidebar bottom'),
                    ],
                ]) ?>
            </div>
        </div>
        <?php endif; ?>

        <?php if (!empty($schema['settings'])): ?>
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center">
                <span class="card-title mb-0 fw-semibold"><i class="bi bi-sliders me-1" aria-hidden="true"></i><?= __('Settings') ?></span>
            </div>
            <div class="card-body" id="be-settings"></div>
        </div>
        <?php endif; ?>

        <?php if (!empty($schema['root'])): ?>
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center">
                <span class="card-title mb-0 fw-semibold"><i class="bi bi-collection me-1" aria-hidden="true"></i><?= __('Content') ?></span>
                <span class="text-muted small ms-auto"><?= __('Drag to reorder') ?></span>
            </div>
            <div class="card-body p-2">
                <ul class="list-group be-list" id="be-items" data-parent=""></ul>
                <div class="d-flex flex-wrap gap-2 mt-2" id="be-add"></div>
            </div>
        </div>
        <?php endif; ?>

        <?php foreach ((array)($schema['links'] ?? []) as $link): ?>
        <a href="<?= h($link['url']) ?>" class="btn btn-outline-primary w-100 mb-3">
            <i class="bi <?= h($link['icon'] ?? 'bi-box-arrow-up-right') ?> me-1" aria-hidden="true"></i><?= h($link['label']) ?>
        </a>
        <?php endforeach; ?>

        <div class="d-flex flex-wrap gap-2 align-items-center">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-floppy me-1" aria-hidden="true"></i><?= __('Save') ?>
            </button>
            <a href="<?= $this->Url->build($backUrl) ?>" class="btn btn-secondary"><?= __('Back') ?></a>
            <a href="<?= $this->Url->build($codeUrl) ?>" class="btn btn-link btn-sm ms-auto">
                <i class="bi bi-code-slash me-1" aria-hidden="true"></i><?= __('Edit the HTML instead') ?>
            </a>
        </div>
    </div>

    <!-- ── Right: how it looks ──────────────────────────────────────────────── -->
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
                <iframe name="be-preview-frame" id="be-preview" title="<?= __('Preview') ?>"
                        class="w-100 border-0 d-block" style="height:420px"></iframe>
            </div>
            <div class="card-footer small text-muted">
                <?= __('Unsaved changes show here as you type. Visitors see them once you save.') ?>
            </div>
        </div>
    </div>
</div>
<?= $this->Form->end() ?>

<!-- One element's form -->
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

<!-- Media picker -->
<div class="modal fade" id="be-media-modal" tabindex="-1" aria-labelledby="be-media-title" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="be-media-title"><?= __('Choose a photo') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <div class="d-flex gap-2 mb-3">
                    <input type="search" class="form-control" id="be-media-search" placeholder="<?= __('Search by name') ?>" aria-label="<?= __('Search by name') ?>">
                    <label class="btn btn-outline-primary text-nowrap mb-0">
                        <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i><?= __('Upload') ?>
                        <input type="file" class="d-none" id="be-media-files" multiple accept=".jpg,.jpeg,.png,.gif,.svg,.webp,.avif">
                    </label>
                </div>
                <div id="be-media-status" class="small mb-2 d-none"></div>
                <div class="row g-2" id="be-media-grid"></div>
            </div>
            <div class="modal-footer d-none" id="be-media-footer">
                <button type="button" class="btn btn-primary" id="be-media-use"></button>
            </div>
        </div>
    </div>
</div>

<!-- Shared wording picker -->
<div class="modal fade" id="be-shared-modal" tabindex="-1" aria-labelledby="be-shared-title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="be-shared-title"><?= __('Use shared wording') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted"><?= __('Shared wording is kept in the token library and can be used in several places. Changing it there changes it everywhere it is used.') ?></p>
                <input type="search" class="form-control mb-2" id="be-shared-search" placeholder="<?= __('Search') ?>" aria-label="<?= __('Search') ?>">
                <div class="list-group" id="be-shared-list"></div>
            </div>
        </div>
    </div>
</div>

<script type="application/json" id="be-data"><?= json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE) ?></script>
<script src="<?= $this->Url->build('/js/block-editor.js') ?>?v=<?= file_exists($jsPath) ? filemtime($jsPath) : 0 ?>"></script>
