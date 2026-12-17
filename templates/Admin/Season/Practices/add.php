<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\SeasonPractice $practice
 * @var array $seasons
 * @var array $places
 * @var \Cake\ORM\ResultSet $placesWithLanes
 * @var array $workoutRows
 * @var array $workoutTypes
 * @var array<int, string> $practiceGroups
 * @var array{values: array<string, mixed>, quotes: array<string, list<string>>, place: string, group: string|null}|null $fromEmail
 */
$this->assign('title', __('New Practice'));
$embedded = $this->request->getQuery('embed') === '1';
?>
<?php if (!$embedded): ?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), $this->Back->to('/admin/season/practices'), ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?php endif; ?>
<?php if ($fromEmail !== null): ?>
<div class="alert alert-info small">
    <p class="fw-semibold mb-1"><i class="bi bi-envelope-paper me-1"></i><?= h(__('Filled from the email. Check each field before saving.')) ?></p>
    <?php $fieldLabels = ['date' => __('Date'), 'start' => __('Start Time'), 'end' => __('End Time'), 'place' => __('Place')]; ?>
    <ul class="mb-1">
        <?php foreach ($fieldLabels as $field => $fieldLabel): ?>
            <?php if (!empty($fromEmail['quotes'][$field])): ?>
            <li><?= h($fieldLabel) ?>: <span class="fst-italic"><?= h(implode(' · ', array_map(fn(string $q): string => '“' . $q . '”', $fromEmail['quotes'][$field]))) ?></span></li>
            <?php endif; ?>
        <?php endforeach; ?>
    </ul>
    <?php if ($fromEmail['place'] !== '' && empty($fromEmail['values']['place_id'])): ?>
    <p class="mb-1"><?= h(__('No place is called “{0}”. Choose one.', $fromEmail['place'])) ?></p>
    <?php endif; ?>
    <?php if (empty($fromEmail['values']['season_id'])): ?>
    <p class="mb-1"><?= h(__('No season covers that day. Choose one.')) ?></p>
    <?php endif; ?>
    <?php if ($fromEmail['group'] !== null && empty($fromEmail['values']['club_practice_groups'])): ?>
    <p class="mb-0"><?= h(__('No practice group is called “{0}”. Choose one, or leave them all unticked.', $fromEmail['group'])) ?></p>
    <?php endif; ?>
</div>
<?php endif; ?>
<?= $this->Form->create($practice, ['url' => $this->request->getRequestTarget()]) ?>
<div class="row g-3">
    <div class="col-md-6">
        <div class="card">
            <div class="card-header fw-semibold"><?= __('Practice Details') ?></div>
            <div class="card-body">
                <?= $this->element('admin/practice_fields', compact(
                    'practice',
                    'seasons',
                    'places',
                    'placesWithLanes',
                    'workoutRows',
                    'workoutTypes',
                    'practiceGroups',
                )) ?>
            </div>
        </div>
    </div>
    <div class="col-12 d-flex gap-2">
        <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save Practice') ?></button>
        <?php if ($embedded): ?>
        <button type="button" class="btn btn-outline-secondary" onclick="window.parent.postMessage({type: 'practice-cancelled'}, window.location.origin)"><?= __('Cancel') ?></button>
        <?php else: ?>
        <?= $this->Html->link(__('Cancel'), $this->Back->to('/admin/season/practices'), ['class' => 'btn btn-outline-secondary']) ?>
        <?php endif; ?>
    </div>
</div>
<?= $this->Form->end() ?>
