<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubNewsArticle $news
 * @var array $seasons
 */
$this->assign('title', __('Edit Article') . ': ' . hd($news->title ?? ''));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/news-articles/view/' . $news->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>

<?= $this->Form->create($news, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Article Details') ?></div>
            <div class="card-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
                    </div>
                </div>
                <?= $this->element('translation-row', [
                    'entity'    => $news,
                    'field'     => 'title',
                    'label'     => __('Title'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 200,
                ]) ?>
            </div>
        </div>
    </div>

    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Content') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $news,
                    'field'    => 'message',
                    'label'    => __('Message'),
                    'type'     => 'rich',
                    'required' => true,
                    'rows'     => 8,
                ]) ?>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/news-articles/view/' . $news->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
