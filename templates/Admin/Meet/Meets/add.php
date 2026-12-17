<?php
/**
 * A meet typed in by hand: its record alone. The wizard sets up sessions, events and the rest.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\Meet $meet
 * @var array<int, string> $courses
 * @var array<int, string> $places
 * @var array<int, string> $placeTypes
 */
$this->assign('title', __('New Meet'));
?>
<div class="d-flex align-items-center mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/meet/meets'), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
    <?= $this->Html->link('<i class="bi bi-list-check"></i> ' . __('Use the wizard instead'), $this->Back->along('/admin/meet/meets/wizard/1'), ['class' => 'btn btn-outline-primary btn-sm ms-auto', 'escapeTitle' => false]) ?>
</div>

<?= $this->Form->create($meet, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <?= $this->element('meet_form', compact('meet', 'courses', 'places', 'placeTypes')) ?>

    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Meet') ?></button>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/meet/meets'), ['class' => 'btn btn-outline-secondary']) ?>
    </div>
</div>
<?= $this->Form->end() ?>

<?= $this->element('rich-text-editor') ?>
