<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubNewsArticle $news
 */

use App\Lib\LocalDate;

$this->assign('title', hd($news->title ?? ''));
?>
<div class="d-flex justify-content-between align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/news-articles', ['class' => 'btn btn-outline-secondary', 'escapeTitle' => false]) ?>
    <div class="d-flex gap-2">
        <?= $this->Html->link('<i class="bi bi-pencil"></i> ' . __('Edit'), '/admin/club/news-articles/edit/' . $news->id, ['class' => 'btn btn-primary', 'escapeTitle' => false]) ?>
        <?= $this->Form->postLink('<i class="bi bi-trash"></i> ' . __('Delete'), '/admin/club/news-articles/delete/' . $news->id, ['class' => 'btn btn-outline-danger', 'escapeTitle' => false, 'confirm' => __('Delete this article?')]) ?>
    </div>
</div>

<div class="row g-3">
    <div class="col-md-4">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <dl class="row mb-0">
                    <dt class="col-sm-5"><?= __('Season') ?></dt>
                    <dd class="col-sm-7">
                        <?= $news->has('season')
                            ? $this->Html->link(hd($news->season->name), '/admin/season/seasons/view/' . $news->season->id, ['escapeTitle' => false])
                            : '—' ?>
                    </dd>
                    <dt class="col-sm-5"><?= __('Title') ?></dt>
                    <dd class="col-sm-7"><?= hd($news->title ?? '') ?></dd>
                    <dt class="col-sm-5"><?= __('Created') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::moment($news->created)) ?></dd>
                    <dt class="col-sm-5"><?= __('Modified') ?></dt>
                    <dd class="col-sm-7"><?= h(LocalDate::moment($news->modified)) ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-md-8">
        <div class="card h-100">
            <div class="card-header fw-semibold"><?= __('Content') ?></div>
            <div class="card-body">
                <div><?= $this->RichText->html($news->message) ?></div>
            </div>
        </div>
    </div>
</div>
