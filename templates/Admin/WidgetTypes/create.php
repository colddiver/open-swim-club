<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsWidgetType $entity
 */
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item">
            <a href="<?= $this->Url->build(['action' => 'index']) ?>"><?= __('Widget Types') ?></a>
        </li>
        <li class="breadcrumb-item active"><?= __('Add Type') ?></li>
    </ol>
</nav>

<div class="card" style="max-width:600px">
    <div class="card-header">
        <h3 class="card-title mb-0"><i class="bi bi-plus-lg me-1"></i><?= __('Add Widget Type') ?></h3>
    </div>
    <div class="card-body">
        <?= $this->Form->create($entity, ['action' => 'create']) ?>

        <?= $this->Form->control('name', ['label' => __('Name'), 'required' => true]) ?>
        <?= $this->Form->control('slug', [
            'label' => __('Slug'),
            'required' => true,
            'help'  => __('Lowercase, no spaces (e.g. jumbotron, carousel)'),
        ]) ?>
        <?= $this->Form->control('description', ['label' => __('Description'), 'required' => false]) ?>

        <div class="d-flex gap-2 mt-3">
            <?= $this->Form->button(__('Create'), ['class' => 'btn btn-primary']) ?>
            <a href="<?= $this->Url->build(['action' => 'index']) ?>"
               class="btn btn-secondary"><?= __('Cancel') ?></a>
        </div>

        <?= $this->Form->end() ?>
    </div>
</div>
