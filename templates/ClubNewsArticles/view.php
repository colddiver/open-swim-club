<?php
/**
 * Public news article view
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubNewsArticle $article
 * @var bool $isSuperuser
 */
$this->assign('title', $article->title ?? __('News'));
?>

<div class="container py-4" style="max-width:720px">

<div class="d-flex justify-content-between align-items-center mb-3">
    <div>
        <?= $this->Html->link(
            '<i class="bi bi-arrow-left me-1"></i>' . __('All News'),
            ['controller' => 'ClubNewsArticles', 'action' => 'index'],
            ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]
        ) ?>
    </div>
    <?php if (!empty($isSuperuser)): ?>
    <?= $this->Html->link(
        '<i class="bi bi-pencil me-1"></i>' . __('Edit'),
        '/admin/club/news-articles/edit/' . $article->id,
        ['class' => 'btn btn-sm btn-primary', 'escape' => false]
    ) ?>
    <?php endif; ?>
</div>

<h1 class="h4 mb-1"><?= h($article->title ?? '') ?></h1>

<?php if (!empty($article->created)): ?>
<p class="text-muted small mb-4">
    <i class="bi bi-clock me-1"></i><?= $article->created->i18nFormat('MMMM d, y') ?>
</p>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <?= html_entity_decode($article->message ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?>
    </div>
</div>

</div>
