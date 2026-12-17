<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubExpense $clubExpense
 * @var array $seasons
 * @var array|null $owner
 * @var array $expenseTypes
 */
$this->assign('title', __('New Season Expense'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/season/expenses'), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($clubExpense, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Expense Details') ?></div>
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
                <?= $this->Form->control('club_expense_type_id', ['options' => $expenseTypes, 'empty' => __('-- Select Type --'), 'label' => __('Expense Type'), 'required' => true]) ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('amount', ['type' => 'number', 'label' => __('Amount ($)'), 'min' => 0, 'step' => '0.01', 'required' => true]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('date', ['type' => 'date', 'label' => __('Date')]) ?>
                    </div>
                </div>
                <?php /* An invoice that pays for several months at once says so
                         here, and every month it covers stops being projected on
                         the season's finance tab. */ ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('covers_from', [
                            'type' => 'date', 'label' => __('Covers from'), 'required' => false, 'empty' => true,
                        ]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('covers_to', [
                            'type' => 'date', 'label' => __('Covers to'), 'required' => false, 'empty' => true,
                        ]) ?>
                    </div>
                </div>
                <div class="form-text mb-2">
                    <?= __('Only needed when one invoice pays for several months — a season of pool time settled in one cheque, a term of coaching. Leave both empty and the expense counts for the month it is dated in.') ?>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Description') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'   => $clubExpense,
                    'field'    => 'description',
                    'label'    => __('Description'),
                    'type'     => 'rich',
                    'required' => false,
                ]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Expense') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/season/expenses'), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
