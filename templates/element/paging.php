<?php
/**
 * Bootstrap 5 paginator element.
 */
if (!$this->Paginator->hasPrev() && !$this->Paginator->hasNext()) {
    return;
}
$this->Paginator->setTemplates([
    'prevActive'   => '<li class="page-item"><a class="page-link" rel="prev" href="{{url}}">{{text}}</a></li>',
    'prevDisabled' => '<li class="page-item disabled"><span class="page-link" aria-hidden="true">{{text}}</span></li>',
    'nextActive'   => '<li class="page-item"><a class="page-link" rel="next" href="{{url}}">{{text}}</a></li>',
    'nextDisabled' => '<li class="page-item disabled"><span class="page-link" aria-hidden="true">{{text}}</span></li>',
    'number'       => '<li class="page-item"><a class="page-link" href="{{url}}">{{text}}</a></li>',
    'current'      => '<li class="page-item active" aria-current="page"><span class="page-link">{{text}}</span></li>',
    'ellipsis'     => '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>',
    'first'        => '<li class="page-item"><a class="page-link" href="{{url}}">{{text}}</a></li>',
    'last'         => '<li class="page-item"><a class="page-link" href="{{url}}">{{text}}</a></li>',
]);
?>
<nav aria-label="<?= __('Pagination') ?>">
    <ul class="pagination pagination-sm mb-0">
        <?= $this->Paginator->prev('<span aria-hidden="true">&laquo;</span>', ['escape' => false]) ?>
        <?= $this->Paginator->numbers() ?>
        <?= $this->Paginator->next('<span aria-hidden="true">&raquo;</span>', ['escape' => false]) ?>
    </ul>
</nav>
<p class="text-muted small mt-1">
    <?= $this->Paginator->counter(__('Page {{page}} of {{pages}}, showing {{current}} of {{count}} records')) ?>
</p>
