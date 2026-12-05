<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\MeetVolunteer $meetVolunteer
 * @var array $meets
 */
$this->assign('title', __('Edit Volunteer Registration') . ' #' . $meetVolunteer->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/meet/volunteers/view/' . $meetVolunteer->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($meetVolunteer, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-7">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Volunteer Details') ?></div>
            <div class="card-body">
                <?= $this->Form->control('meet_id', ['options' => $meets, 'empty' => __('-- Select Meet --'), 'label' => __('Meet'), 'required' => true]) ?>
                <div class="row g-2">
                    <div class="col-md-6">
                        <?= $this->Form->control('first_name', ['label' => __('First Name'), 'required' => true]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('last_name', ['label' => __('Last Name'), 'required' => true]) ?>
                    </div>
                </div>
                <div class="row g-2 mt-1">
                    <div class="col-md-6">
                        <?= $this->Form->control('email', ['type' => 'email', 'label' => __('Email')]) ?>
                    </div>
                    <div class="col-md-6">
                        <?= $this->Form->control('phone', ['type' => 'tel', 'label' => __('Phone')]) ?>
                    </div>
                </div>
                <?= $this->Form->control('status', ['options' => ['pending' => __('Pending'), 'confirmed' => __('Confirmed'), 'cancelled' => __('Cancelled')], 'label' => __('Status')]) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/meet/volunteers/view/' . $meetVolunteer->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
