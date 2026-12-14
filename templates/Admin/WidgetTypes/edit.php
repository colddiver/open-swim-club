<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsWidgetType $entity
 */
$csrfToken = $this->request->getAttribute('csrfToken');
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item">
            <a href="<?= $this->Url->build(['action' => 'index']) ?>"><?= __('Widget Types') ?></a>
        </li>
        <li class="breadcrumb-item active"><?= h($entity->name) ?></li>
    </ol>
</nav>

<div class="card" style="max-width:600px">
    <div class="card-header">
        <h3 class="card-title mb-0">
            <i class="bi bi-pencil me-1"></i><?= h($entity->name) ?>
        </h3>
    </div>
    <div class="card-body">
        <?= $this->Form->create($entity, ['url' => ['action' => 'edit', $entity->id]]) ?>

        <?= $this->Form->control('name', ['label' => __('Name'), 'required' => true]) ?>
        <?= $this->Form->control('slug', [
            'label'    => __('Slug'),
            'required' => true,
        ]) ?>

        <div class="d-flex gap-2 mt-3">
            <?= $this->Form->button(__('Save'), ['class' => 'btn btn-primary']) ?>
            <a href="<?= $this->Url->build(['action' => 'index']) ?>"
               class="btn btn-secondary"><?= __('Cancel') ?></a>
            <?php if ($this->Access->can(['action' => 'delete', $entity->id])): ?>
            <form method="post" class="ms-auto d-inline"
                  action="<?= $this->Url->build(['action' => 'delete', $entity->id]) ?>"
                  onsubmit="return confirm('<?= h(addslashes(__('Delete {0}?', $entity->name))) ?>')">
                <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                <button type="submit" class="btn btn-outline-danger"><?= __('Delete') ?></button>
            </form>
            <?php endif; ?>
        </div>

        <?= $this->Form->end() ?>
    </div>
</div>
