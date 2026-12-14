<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubEventParticipant $eventParticipant
 * @var array $users
 * @var array $events
 */
$this->assign('title', __('Edit Meet Entry') . ' #' . $eventParticipant->id);
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), '/admin/club/event-participants/view/' . $eventParticipant->id, ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]) ?>
</div>
<?= $this->Form->create($eventParticipant, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Entry Details') ?></div>
            <div class="card-body">
                <?= $this->element('user_autocomplete', ['name' => 'user_id', 'users' => $users, 'selId' => $eventParticipant->user_id ?? '', 'label' => __('Participant'), 'required' => true]) ?>
                <?= $this->Form->control('club_event_id', ['options' => $events, 'empty' => __('-- Select Event --'), 'label' => __('Event'), 'required' => true]) ?>
                <div class="row g-2">
                    <div class="col-6">
                        <?= $this->Form->control('is_needing_transportation', ['type' => 'checkbox', 'label' => __('Needs Transportation')]) ?>
                    </div>
                    <div class="col-6">
                        <?= $this->Form->control('is_providing_transportation', ['type' => 'checkbox', 'label' => __('Providing Transportation')]) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), '/admin/club/event-participants/view/' . $eventParticipant->id, ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->element('user_autocomplete_script', ['users' => $users]) ?>
<?= $this->Form->end() ?>
