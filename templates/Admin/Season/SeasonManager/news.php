<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \App\Model\Entity\ClubNewsArticle[]|\Cake\Collection\CollectionInterface $articles
 */
$this->assign('title', __('News') . ' — ' . hd($season->name));
$base = '/admin/season/season-manager';
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'news']) ?>

<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Article'), $base . '/add-news/' . $season->id, ['class' => 'btn btn-primary', 'escape' => false]) ?>
</div>

<div class="card">
    <div class="card-body p-0">
        <table class="table table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Title') ?></th>
                    <th><?= __('Created') ?></th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <?php if ($articles->isEmpty()): ?>
                <tr><td colspan="3" class="text-center text-muted py-4"><?= __('No news articles for this season yet.') ?></td></tr>
                <?php endif; ?>
                <?php foreach ($articles as $article): ?>
                <tr>
                    <td class="fw-semibold"><?= h($article->title ?? '—') ?></td>
                    <td class="small text-muted"><?= h($article->created?->format('Y-m-d')) ?></td>
                    <td class="text-end text-nowrap">
                        <?= $this->Html->link('<i class="bi bi-pencil"></i>', $base . '/edit-news/' . $season->id . '/' . $article->id, ['class' => 'btn btn-sm btn-outline-secondary', 'escape' => false]) ?>
                        <?= $this->Form->postLink('<i class="bi bi-trash"></i>', $base . '/delete-news/' . $season->id . '/' . $article->id, ['class' => 'btn btn-sm btn-outline-danger', 'escape' => false, 'confirm' => __('Delete this article?')]) ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
