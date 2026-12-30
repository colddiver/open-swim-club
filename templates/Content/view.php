<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsPage $cmsPage
 * @var bool $isSuperuser
 */
$this->assign('title', h($cmsPage->title ?? ''));
?>

<?php if ($isSuperuser && ($cmsPage->status ?? '') === 'draft'): ?>
<div class="alert alert-warning rounded-0 border-0 border-start border-warning border-4 mb-0">
    <div class="container d-flex align-items-center gap-2">
        <i class="bi bi-eye-slash-fill"></i>
        <span><?= __('Preview — this page is a draft and is not publicly visible.') ?></span>
        <?= $this->Html->link(__('Edit'), '/admin/cms/pages/edit/' . $cmsPage->id, ['class' => 'alert-link ms-2 fw-semibold']) ?>
    </div>
</div>
<?php endif; ?>

<style>
/* Tables from the rich-text editor carry no class; those the site makes have Bootstrap's. */
.cms-content table:not(.table) { width: 100%; margin-bottom: 1rem; border-collapse: collapse; }
.cms-content table:not(.table) :is(td, th) { padding: .5rem; border-bottom: 1px solid var(--bs-border-color); vertical-align: top; }
.cms-content table:not(.table) :is(td, th) p { margin: 0; }
</style>

<div class="container py-4" style="max-width:800px">
    <h1 class="mb-4"><?= h($cmsPage->title) ?></h1>
    <div class="cms-content">
        <?= $this->RichText->page($cmsPage->content) ?>
    </div>
</div>
