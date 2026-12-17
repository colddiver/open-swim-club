<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsPage $cmsPage
 */

use App\Lib\LocalDate;

$this->assign('title', __('Edit Page'));
$isDraft = ($cmsPage->status ?? 'draft') === 'draft';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/cms/pages', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    <div class="d-flex align-items-center gap-2">
        <?php if ($isDraft): ?>
        <span class="badge text-bg-secondary fs-6"><?= __('Draft') ?></span>
        <?= $this->Form->postLink('<i class="bi bi-send me-1"></i>' . __('Publish'), '/admin/cms/pages/toggle-status/' . $cmsPage->id, ['class' => 'btn btn-success btn-sm', 'escapeTitle' => false]) ?>
        <?php else: ?>
        <span class="badge text-bg-success fs-6"><?= __('Published') ?></span>
        <?= $this->Html->link('<i class="bi bi-eye me-1"></i>' . __('View public page'), '/content/' . $cmsPage->slug, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false, 'target' => '_blank']) ?>
        <?= $this->Form->postLink('<i class="bi bi-eye-slash me-1"></i>' . __('Revert to draft'), '/admin/cms/pages/toggle-status/' . $cmsPage->id, ['class' => 'btn btn-outline-warning btn-sm', 'escapeTitle' => false, 'confirm' => __('This will hide the page from the public. Continue?')]) ?>
        <?php endif; ?>
    </div>
</div>

<?php if ($isDraft): ?>
<div class="alert alert-warning d-flex align-items-center gap-2 mb-3">
    <i class="bi bi-eye-slash-fill"></i>
    <span><?= __('This page is a draft and is not publicly visible. Publish it when it\'s ready.') ?></span>
</div>
<?php endif; ?>

<?= $this->Form->create($cmsPage, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-8">
        <?= $this->element('ai_draft_panel', [
            'surface' => \App\Service\Ai\Drafting\Surfaces::PAGE,
            'help' => 'pages-and-menu',
            'fields' => ['title', 'content'],
            'record' => $cmsPage->id,
            'hint' => __('For example: how to join the club, tryouts in September, who to write to'),
        ]) ?>
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Content') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $cmsPage,
                    'field'    => 'title',
                    'label'    => __('Title'),
                    'type'     => 'text',
                    'required' => true,
                ]) ?>
                <?= $this->element('translation-row', [
                    'entity' => $cmsPage,
                    'field'  => 'content',
                    'label'  => __('Content'),
                    'type'   => 'rich',
                    'rows'   => 16,
                ]) ?>
            </div>
        </div>
    </div>

    <div class="col-md-4">
        <div class="card mb-3">
            <div class="card-header fw-semibold"><?= __('Settings') ?></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label required" for="slug"><?= __('Slug') ?></label>
                    <div class="input-group">
                        <span class="input-group-text text-muted">/content/</span>
                        <input type="text" name="slug" id="slug" class="form-control"
                               value="<?= h($cmsPage->slug) ?>" required
                               pattern="[a-z0-9\-]+" title="<?= __('Lowercase letters, numbers and hyphens only') ?>">
                    </div>
                    <?php if (!$isDraft): ?>
                    <div class="form-text text-danger"><?= __('Changing the slug will break existing links to this page.') ?></div>
                    <?php endif; ?>
                </div>
                <?php if ($cmsPage->published_at): ?>
                <div class="mb-0">
                    <span class="text-muted small"><?= __('First published:') ?> <?= h(LocalDate::parts($cmsPage->published_at, 'yMMMMd')) ?></span>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save') ?></button>
            <?= $this->Html->link(__('Cancel'), '/admin/cms/pages', ['class' => 'btn btn-outline-secondary']) ?>
            <?= $this->Form->postLink('<i class="bi bi-trash"></i>', '/admin/cms/pages/delete/' . $cmsPage->id, [
                'class' => 'btn btn-outline-danger ms-auto', 'escapeTitle' => false,
                'confirm' => __('Delete "{0}"? This cannot be undone.', $cmsPage->title ?: $cmsPage->slug),
            ]) ?>
        </div>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
