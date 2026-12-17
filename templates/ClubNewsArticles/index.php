<?php
/**
 * Public news article list
 *
 * @var \App\View\AppView $this
 * @var \Cake\ORM\ResultSet $news
 * @var bool $isSuperuser
 */

use App\Lib\LocalDate;

$this->assign('title', __('Club News'));
?>

<div class="container py-4" style="max-width:720px">

<div class="d-flex justify-content-between align-items-center mb-4">
    <h1 class="h4 mb-0">
        <i class="bi bi-megaphone me-1 text-primary"></i><?= __('Club News') ?>
    </h1>
    <?php if (!empty($isSuperuser)): ?>
    <?= $this->Html->link('<i class="bi bi-gear me-1"></i>' . __('Manage News'),
        '/admin/club/news-articles',
        ['class' => 'btn btn-sm btn-outline-secondary', 'escapeTitle' => false]) ?>
    <?php endif; ?>
</div>

<?php if ($news->count() === 0): ?>
<p class="text-muted"><?= __('No news articles at the moment.') ?></p>
<?php else: ?>
    <?php foreach ($news as $article): ?>
    <div class="card mb-3 border-0 shadow-sm">
        <div class="card-body">
            <h2 class="h6 fw-semibold mb-1">
                <?= $this->Html->link(
                    h($article->title ?? ''),
                    ['escapeTitle' => false, 'controller' => 'ClubNewsArticles', 'action' => 'view', $article->id],
                    ['class' => 'text-decoration-none stretched-link']
                ) ?>
            </h2>
            <div class="small text-secondary mb-2">
                <?= mb_strimwidth(strip_tags((string)($article->message ?? '')), 0, 200, '…') ?>
            </div>
            <p class="text-muted small mb-0">
                <i class="bi bi-clock me-1"></i>
                <?php if (!empty($article->created)): ?>
                    <?= LocalDate::parts($article->created, 'yMMMd') ?>
                <?php endif; ?>
            </p>
        </div>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

</div>
