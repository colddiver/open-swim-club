<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubEventType $eventType
 */
$this->assign('title', __('New Event Type'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/event-types'), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>

<?= $this->Form->create($eventType, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Event Type Details') ?></div>
            <div class="card-body">
                <?= $this->element('translation-row', [
                    'entity'    => $eventType,
                    'field'     => 'name',
                    'label'     => __('Name'),
                    'type'      => 'text',
                    'required'  => true,
                    'maxlength' => 45,
                ]) ?>
                <?= $this->element('icon_picker', [
                    'field'       => 'icon',
                    'label'       => __('Icon'),
                    'currentIcon' => h($eventType->icon ?? ''),
                    'required'    => true,
                ]) ?>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Event Type') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/club/event-types'), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
