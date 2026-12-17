<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsPage $cmsPage
 */

use App\Lib\LocalDate;

$this->assign('title', h($cmsPage->title ?: __('Page')));
$isDraft = ($cmsPage->status ?? 'draft') === 'draft';
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/cms/pages', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?php if (!$isDraft): ?>
        <?= $this->Html->link('<i class="bi bi-eye"></i> ' . __('View public'), '/content/' . $cmsPage->slug, ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false, 'target' => '_blank']) ?>
        <?php endif; ?>
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/cms/pages/edit/' . $cmsPage->id, ['class' => 'btn btn-sm btn-primary', 'escapeTitle' => false]) ?>
    </div>
</div>

<?php if ($isDraft): ?>
<div class="alert alert-warning d-flex align-items-center gap-2 mb-3">
    <i class="bi bi-eye-slash-fill"></i>
    <span><?= __('Draft — not publicly visible.') ?>
    <?= $this->Form->postLink(__('Publish now'), '/admin/cms/pages/toggle-status/' . $cmsPage->id, ['class' => 'alert-link fw-semibold']) ?>
    </span>
</div>
<?php else: ?>
<div class="alert alert-success d-flex align-items-center gap-2 mb-3">
    <i class="bi bi-check-circle-fill"></i>
    <span><?= __('Published') ?> <?= $cmsPage->published_at ? '· ' . h(LocalDate::parts($cmsPage->published_at, 'yMMMMd')) : '' ?>
    · <a href="/content/<?= h($cmsPage->slug) ?>" class="alert-link" target="_blank">/content/<?= h($cmsPage->slug) ?></a>
    </span>
</div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-md-4">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-4"><?= __('Slug') ?></dt>
                    <dd class="col-sm-8"><code><?= h($cmsPage->slug) ?></code></dd>
                    <dt class="col-sm-4"><?= __('Status') ?></dt>
                    <dd class="col-sm-8">
                        <?= $isDraft
                            ? '<span class="badge text-bg-secondary">' . __('Draft') . '</span>'
                            : '<span class="badge text-bg-success">' . __('Published') . '</span>' ?>
                    </dd>
                    <?php if ($cmsPage->modified): ?>
                    <dt class="col-sm-4"><?= __('Modified') ?></dt>
                    <dd class="col-sm-8 text-muted small"><?= h(LocalDate::parts($cmsPage->modified, 'yMMMd')) ?></dd>
                    <?php endif; ?>
                </dl>
            </div>
        </div>
    </div>
    <div class="col-md-8">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Content') ?></div>
            <div class="card-body">
                <h5><?= h($cmsPage->title) ?></h5>
                <div class="cms-content">
                    <?= $this->RichText->html($cmsPage->content) ?>
                </div>
            </div>
        </div>
    </div>
</div>
