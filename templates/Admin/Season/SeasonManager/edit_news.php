<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Season $season
 * @var \App\Model\Entity\ClubNewsArticle $article
 */
$this->assign('title', __('Edit Article') . ' — ' . hd($season->name));
$base = '/admin/season/season-manager';
?>
<?= $this->element('season_manager_nav', ['season' => $season, 'activeSection' => 'news']) ?>

<?= $this->Form->create($article, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <?= $this->element('ai_draft_panel', [
            'surface' => \App\Service\Ai\Drafting\Surfaces::NEWS,
            'help' => 'season-manager-tour',
            'fields' => ['title', 'message'],
            'record' => $article->id,
            'hint' => __('For example: pool closed Monday for maintenance, practices move to Tuesday'),
        ]) ?>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Article Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $article,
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
                    'entity'   => $article,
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
        <?= $this->Html->link(__('Cancel'), $base . '/news/' . $season->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
