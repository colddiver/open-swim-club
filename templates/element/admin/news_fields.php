<?php
/**
 * The fields of a news article, on its own screens and in the Season Manager, where the season is known.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubNewsArticle $article
 * @var array<int, string>|null $seasons To choose the season from
 */
?>
<div class="col-12">
    <div class="card">
        <div class="card-header fw-semibold"><?= __('Article Details') ?></div>
        <div class="card-body">
            <?php if (isset($seasons)): ?>
            <div class="row g-3">
                <div class="col-md-6">
                    <?= $this->Form->control('season_id', ['options' => $seasons, 'empty' => __('-- Select Season --'), 'label' => __('Season'), 'required' => true]) ?>
                </div>
            </div>
            <?php endif; ?>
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
