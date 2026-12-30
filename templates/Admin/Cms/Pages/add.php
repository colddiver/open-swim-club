<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsPage $cmsPage
 * @var bool $fromAssistant Whether the assistant wrote it (PageDraft::prefill()).
 */
$this->assign('title', __('New Page'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/cms/pages', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<?php if ($fromAssistant): ?>
<div class="alert alert-info d-flex align-items-center">
    <i class="bi bi-stars me-2" aria-hidden="true"></i>
    <?php // phpcs:ignore Generic.Files.LineLength.TooLong -- one translatable sentence ?>
    <span><?= __('Drafted by the assistant. Check the wording, the prices and the dates, and change what you like: nothing is saved until you save it, and nobody sees the page until you publish it.') ?></span>
</div>
<?php endif; ?>

<?= $this->Form->create($cmsPage, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-8">
        <?= $this->element('ai_draft_panel', [
            'surface' => \App\Service\Ai\Drafting\Surfaces::PAGE,
            'help' => 'pages-and-menu',
            'fields' => ['title', 'content'],
            'record' => null,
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
                    <div class="form-text"><?= __('Lowercase letters, numbers and hyphens. Used in the page URL.') ?></div>
                </div>
                <div class="mb-0">
                    <label class="form-label"><?= __('Status') ?></label>
                    <p class="text-muted small mb-0"><?= __('New pages start as drafts. Use "Publish" from the page list to make them public.') ?></p>
                </div>
            </div>
        </div>

        <div class="d-flex gap-2 flex-wrap">
            <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Draft') ?></button>
            <?= $this->Html->link(__('Cancel'), '/admin/cms/pages', ['class' => 'btn btn-outline-secondary']) ?>
        </div>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
