<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsWidgetTemplate $entity
 * @var array $widgetTypes
 */
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item">
            <a href="<?= $this->Url->build(['action' => 'index']) ?>"><?= __('Widget Templates') ?></a>
        </li>
        <li class="breadcrumb-item active"><?= __('Add Template') ?></li>
    </ol>
</nav>

<div class="card" style="max-width:640px">
    <div class="card-header">
        <h3 class="card-title mb-0"><i class="bi bi-plus-lg me-1"></i><?= __('Add Widget Template') ?></h3>
    </div>
    <div class="card-body">
        <?= $this->Form->create($entity, ['action' => 'create']) ?>

        <?= $this->Form->control('name', ['label' => __('Name'), 'required' => true]) ?>
        <?= $this->Form->control('cms_widget_type_id', [
            'label'   => __('Widget Type'),
            'type'    => 'select',
            'options' => array_column($widgetTypes, 'name', 'id'),
            'empty'   => __('— Choose type —'),
            'required' => true,
        ]) ?>
        <?= $this->Form->control('description', ['label' => __('Description'), 'required' => false]) ?>

        <p class="text-muted small mt-2">
            <?= __('You will be able to edit the HTML after creating the template.') ?>
        </p>

        <div class="d-flex gap-2 mt-3">
            <?= $this->Form->button(__('Create & Edit HTML'), ['class' => 'btn btn-primary']) ?>
            <a href="<?= $this->Url->build(['action' => 'index']) ?>"
               class="btn btn-secondary"><?= __('Cancel') ?></a>
        </div>

        <?= $this->Form->end() ?>
    </div>
</div>
