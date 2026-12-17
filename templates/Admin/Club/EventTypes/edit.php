<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\ClubEventType $eventType
 */
$this->assign('title', __('{0}: {1}', __('Edit Event Type'), hd($eventType->name ?? '')));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/club/event-types/view/' . $eventType->id), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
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

                <?php // Retiring beats deleting for a type that history depends on:
                      // "Meet" still labels 42 events from before the club had a
                      // meets schema, and those events carry the only record of who
                      // said they were going. ?>
                <div class="form-check form-switch mt-3">
                    <?= $this->Form->checkbox('is_retired', [
                        'class'   => 'form-check-input',
                        'role'    => 'switch',
                        'id'      => 'type-retired',
                        'checked' => (bool)$eventType->is_retired,
                    ]) ?>
                    <label class="form-check-label" for="type-retired"><?= __('Retired') ?></label>
                    <div class="form-text">
                        <?= __('Hidden when choosing a type for a new event. Events already using it keep it, and it stays available when editing one of them.') ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Changes') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/club/event-types/view/' . $eventType->id), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>
