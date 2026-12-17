<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubNewsArticle $news
 * @var array $seasons
 */
$this->assign('title', __('{0}: {1}', __('Edit Article'), hd($news->title ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/news-articles/view/' . $news->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<?= $this->Form->create($news, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <?= $this->element('admin/news_fields', ['article' => $news, 'seasons' => $seasons]) ?>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/news-articles/view/' . $news->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
