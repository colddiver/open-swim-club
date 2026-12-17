<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubNewsArticle[]|\Cake\Collection\CollectionInterface $news
 */
$this->assign('title', __('ClubNewsArticles'));
$fields = [
    'title'       => ['label' => __('Title'), 'hd' => true, 'link' => true],
    'season.name' => ['label' => __('Season'), 'hd' => true, 'sortable' => false],
    'created'     => ['label' => __('Created')],
];
?>
<div class="d-flex justify-content-end mb-3">
    <?= $this->Html->link('<i class="bi bi-plus-lg"></i> ' . __('New Article'), '/admin/club/news-articles/add', ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
</div>
<div class="card">
    <div class="card-body p-0">
        <?= $this->List->index('ClubNewsArticles', $fields, $news, [
            'paginate'    => true,
            'search'      => 'title',
            'adminPrefix' => true,
        ]) ?>
    </div>
</div>
