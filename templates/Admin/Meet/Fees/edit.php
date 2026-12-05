<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetFee $meetFee
 * @var array $meets
 */
$this->assign('title', __('Edit Meet Fee') . ' #' . $meetFee->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/fees/view/' . $meetFee->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($meetFee, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Meet Fee Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('meet_id', ['options' => $meets, 'empty' => __('-- Select Meet --'), 'label' => __('Meet'), 'required' => true]) ?>
                <?= $this->Form->control('fee_type', ['options' => ['per_event' => __('Per Event'), 'per_relay' => __('Per Relay'), 'per_session' => __('Per Session'), 'per_combo' => __('Per Combo'), 'base' => __('Base'), 'late' => __('Late'), 'deck_entry' => __('Deck Entry'), 'spectator' => __('Spectator')], 'empty' => __('-- Select Fee Type --'), 'label' => __('Fee Type'), 'required' => true]) ?>
                <div class="row g-3">
                    <div class="col-md-6">
                        <?= $this->Form->control('amount', ['type' => 'number', 'label' => __('Amount'), 'step' => '0.01', 'min' => 0, 'required' => true]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('currency', ['label' => __('Currency'), 'maxlength' => 3]) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/meet/fees/view/' . $meetFee->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
