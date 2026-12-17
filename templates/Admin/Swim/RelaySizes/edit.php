<?php
$this->assign('title', __('Edit Relay Size'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/swim/relay-sizes', ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($swimRelaySize, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-12">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('team_size', ['label' => __('Team Size')]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/swim/relay-sizes', ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
