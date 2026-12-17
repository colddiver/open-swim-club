<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\AiGlossaryTerm $term
 * @var list<string> $configuredLocales
 */
$this->assign('title', $term->isNew() ? __('New term') : __('Edit term'));
?>
<div class="mb-3">
    <?= $this->Html->link('<i class="bi bi-arrow-left"></i> ' . __('Back'), ['action' => 'index'], ['class' => 'btn btn-outline-secondary btn-sm', 'escapeTitle' => false]) ?>
</div>
<?= $this->Form->create($term) ?>
<div class="card mb-3">
    <div class="card-body">
        <?= $this->element('translation-row', [
            'entity' => $term,
            'field' => 'term',
            'label' => __('Term'),
            'type' => 'text',
            'required' => true,
            'maxlength' => 120,
        ]) ?>
        <?= $this->Form->control('notes', [
            'type' => 'textarea',
            'rows' => 2,
            'maxlength' => 1000,
            'label' => __('Notes'),
            'help' => __('Optional: when the term applies, for example "a competition between clubs, not a social gathering".'),
        ]) ?>
    </div>
</div>
<div class="d-flex gap-2">
    <button type="submit" class="btn btn-primary"><i class="bi bi-check-lg"></i> <?= __('Save') ?></button>
    <?= $this->Html->link(__('Cancel'), ['action' => 'index'], ['class' => 'btn btn-outline-secondary']) ?>
</div>
<?= $this->Form->end() ?>
