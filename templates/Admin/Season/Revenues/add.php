<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubRevenue $clubRevenue
 * @var array $seasons
 * @var array|null $owner
 * @var array $revenueTypes
 */
$this->assign('title', __('New Season Revenue'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/season/revenues'), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($clubRevenue, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Revenue Details') ?></div>
            <div class="card-body">
                <?php
                // A caller that owns this row already said so -- the meet manager
                // links here naming the meet -- and asking it to pick a season
                // instead would file the row against the wrong thing.
                $ownedElsewhere = !empty($owner['model']) && $owner['model'] !== 'Seasons';
                ?>
                <?php if ($ownedElsewhere): ?>
                <?= $this->Form->hidden('model', ['value' => $owner['model']]) ?>
                <?= $this->Form->hidden('foreign_key', ['value' => $owner['foreign_key']]) ?>
                <div class="mb-3">
                    <label class="form-label"><?= __('Belongs to') ?></label>
                    <div><span class="badge text-bg-secondary"><?= h($owner['model']) ?> #<?= h($owner['foreign_key']) ?></span></div>
                </div>
                <?php else: ?>
                <?= $this->Form->control('season_id', [
                    'options'  => $seasons,
                    'empty'    => __('-- Select Season --'),
                    'label'    => __('Season'),
                    'required' => true,
                    'value'    => $this->request->getData('season_id') ?? $owner['foreign_key'] ?? null,
                ]) ?>
                <?php endif; ?>
                <?= $this->Form->control('club_revenue_type_id', ['options' => $revenueTypes, 'empty' => __('-- Select Type --'), 'label' => __('Revenue Type'), 'required' => true]) ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('amount', ['type' => 'number', 'label' => __('Amount ($)'), 'min' => 0, 'step' => '0.01', 'required' => true]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('date', ['type' => 'date', 'label' => __('Date')]) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $clubRevenue,
                    'field'    => 'description',
                    'label'    => __('Description'),
                    'type'     => 'rich',
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Revenue') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/season/revenues'), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
