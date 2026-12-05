<?php
/**
 * Pagination, in the plugin's own hand.
 *
 * A host almost certainly has one of these already, and this is the same twenty lines — but
 * reaching for `$this->element('paging')` would be a second thing the plugin needs the host to
 * have, on top of `FeedbackAppController`. The whole point of confining the coupling to one file
 * is that lifting the plugin somewhere else is a one-line change; a template that silently expects
 * a host element by name is exactly the sort of thing that turns that into an afternoon.
 *
 * The default templates are Bootstrap 3 shaped — a bare `<li><a>` — which Bootstrap 5 renders as
 * an unstyled list, so the classes have to be stated.
 *
 * @var \App\View\AppView $this
 */
if (!$this->Paginator->hasPrev() && !$this->Paginator->hasNext()) {
    return;
}

$this->Paginator->setTemplates([
    'prevActive' => '<li class="page-item"><a class="page-link" rel="prev" href="{{url}}">{{text}}</a></li>',
    'prevDisabled' => '<li class="page-item disabled"><span class="page-link" aria-hidden="true">{{text}}</span></li>',
    'nextActive' => '<li class="page-item"><a class="page-link" rel="next" href="{{url}}">{{text}}</a></li>',
    'nextDisabled' => '<li class="page-item disabled"><span class="page-link" aria-hidden="true">{{text}}</span></li>',
    'number' => '<li class="page-item"><a class="page-link" href="{{url}}">{{text}}</a></li>',
    'current' => '<li class="page-item active" aria-current="page"><span class="page-link">{{text}}</span></li>',
    'ellipsis' => '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>',
    'first' => '<li class="page-item"><a class="page-link" href="{{url}}">{{text}}</a></li>',
    'last' => '<li class="page-item"><a class="page-link" href="{{url}}">{{text}}</a></li>',
]);
?>
<nav aria-label="<?= h(__d('feedback', 'Pagination')) ?>">
    <ul class="pagination pagination-sm mb-1">
        <?= $this->Paginator->prev('<span aria-hidden="true">&laquo;</span>', ['escape' => false]) ?>
        <?= $this->Paginator->numbers() ?>
        <?= $this->Paginator->next('<span aria-hidden="true">&raquo;</span>', ['escape' => false]) ?>
    </ul>
</nav>
<p class="small text-muted">
    <?= $this->Paginator->counter(__d('feedback', 'Page {{page}} of {{pages}}, showing {{current}} of {{count}}')) ?>
</p>
