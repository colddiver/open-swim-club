<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsMediaItem $item
 * @var string[] $configuredLocales
 */

use App\Lib\LocalDate;

$allowedExt = 'jpg, jpeg, png, gif, svg, webp, avif';
?>

<div class="row g-3">
    <div class="col-lg-6">
        <form method="post"
              action="<?= $this->Url->build(['action' => 'editMedia', $item->id]) ?>"
              enctype="multipart/form-data">
            <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>

            <div class="card mb-3">
                <div class="card-header fw-semibold"><?= __('Name') ?></div>
                <div class="card-body">
                    <?= $this->element('translation-row', [
                        'entity'   => $item,
                        'field'    => 'name',
                        'label'    => __('Name'),
                        'type'     => 'text',
                        'required' => true,
                        'maxlength' => 100,
                    ]) ?>
                    <p class="form-text text-muted mb-0"><?= __('Used as the media token key, e.g. {{img.logo}}') ?></p>
                </div>
            </div>

            <div class="card mb-3">
                <div class="card-header fw-semibold"><?= __('Description') ?></div>
                <div class="card-body">
                    <?= $this->element('translation-row', [
                        'entity'   => $item,
                        'field'    => 'description',
                        'label'    => __('Description'),
                        'type'     => 'textarea',
                        'rows'     => 2,
                    ]) ?>
                </div>
            </div>

            <?php if ($item->isImage()): ?>
            <div class="card mb-3">
                <div class="card-header fw-semibold"><?= __('Alt text') ?></div>
                <div class="card-body">
                    <?= $this->element('ai_draft_panel', [
                        'surface' => \App\Service\Ai\Drafting\Surfaces::MEDIA_ALT,
                        'help' => 'tokens-and-media',
                        'fields' => ['alt_text'],
                        'record' => $item->id,
                        'image' => true,
                        'hint' => __('Optional. For example: the banner on the home page'),
                    ]) ?>
                    <?= $this->element('translation-row', [
                        'entity'    => $item,
                        'field'     => 'alt_text',
                        'label'     => __('Alt text'),
                        'type'      => 'textarea',
                        'rows'      => 2,
                        'maxlength' => 250,
                    ]) ?>
                    <p class="form-text text-muted mb-0"><?= __('What the picture shows, read aloud to people who cannot see it. Used when the picture is placed from the editor.') ?></p>
                </div>
            </div>
            <?php endif; ?>

            <div class="card mb-3">
                <div class="card-header fw-semibold">
                    <?= __('Replace File') ?> <span class="text-muted fw-normal small"><?= __('(optional)') ?></span>
                </div>
                <div class="card-body">
                    <input type="file" id="edit-file" name="media_file"
                           class="form-control"
                           accept=".jpg,.jpeg,.png,.gif,.svg,.webp,.avif">
                    <div class="form-text"><?= __('Leave empty to keep the current file. Allowed: {0}', $allowedExt) ?></div>
                </div>
            </div>

            <div class="d-flex gap-2">
                <button type="submit" class="btn btn-primary">
                    <i class="bi bi-save me-1" aria-hidden="true"></i><?= __('Save') ?>
                </button>
                <a href="<?= $this->Url->build(['action' => 'media']) ?>" class="btn btn-secondary">
                    <?= __('Cancel') ?>
                </a>
            </div>
        </form>
    </div>

    <!-- Current file preview -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Current File') ?></div>
            <div class="card-body text-center">
                <?php if ($item->isImage()): ?>
                    <img src="<?= h($item->file_path) ?>"
                         alt="<?= h($item->name) ?>"
                         style="max-height:300px; max-width:100%; object-fit:contain;"
                         class="mb-3">
                <?php else: ?>
                    <i class="bi bi-file-earmark-image text-muted mb-3 d-block" style="font-size:5rem;" aria-hidden="true"></i>
                <?php endif; ?>
                <dl class="row text-start small mb-0">
                    <dt class="col-5"><?= __('File name') ?></dt>
                    <dd class="col-7 text-truncate" title="<?= h($item->file_name) ?>"><?= h($item->file_name) ?></dd>
                    <dt class="col-5"><?= __('Path') ?></dt>
                    <dd class="col-7"><code><?= h($item->file_path) ?></code></dd>
                    <dt class="col-5"><?= __('MIME type') ?></dt>
                    <dd class="col-7"><?= h($item->mime_type) ?></dd>
                    <dt class="col-5"><?= __('Size') ?></dt>
                    <dd class="col-7"><?= h($item->formattedSize()) ?></dd>
                    <dt class="col-5"><?= __('Uploaded') ?></dt>
                    <dd class="col-7"><?= $item->created ? LocalDate::moment($item->created) : '—' ?></dd>
                </dl>
            </div>
        </div>
    </div>
</div>
<?= $this->element('rich-text-editor') ?>
