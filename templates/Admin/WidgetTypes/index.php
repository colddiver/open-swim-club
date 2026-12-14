<?php
/**
 * @var \App\View\AppView $this
 * @var array $widgetTypes
 */
$csrfToken = $this->request->getAttribute('csrfToken');
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 fw-bold mb-0">
        <i class="bi bi-tags me-1"></i><?= __('Widget Types') ?>
    </h1>
    <div class="d-flex gap-2">
        <a href="<?= $this->Url->build(['controller' => 'Widgets', 'action' => 'index']) ?>"
           class="btn btn-sm btn-outline-secondary"><?= __('Back to Widgets') ?></a>
        <a href="<?= $this->Url->build(['action' => 'create']) ?>"
           class="btn btn-sm btn-primary">
            <i class="bi bi-plus-lg me-1"></i><?= __('Add Type') ?>
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <?php if (empty($widgetTypes)): ?>
        <p class="text-center text-muted py-4 mb-0"><?= __('No widget types defined.') ?></p>
        <?php else: ?>
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Name') ?></th>
                    <th><?= __('Slug') ?></th>
                    <th><?= __('Templates') ?></th>
                    <th style="width:120px"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($widgetTypes as $type): ?>
                <tr>
                    <td class="fw-semibold"><?= h($type->name) ?></td>
                    <td><code><?= h($type->slug) ?></code></td>
                    <td class="text-muted small">
                        <?= count($type->cms_widget_templates ?? []) ?>
                    </td>
                    <td class="text-end pe-3">
                        <a href="<?= $this->Url->build(['action' => 'edit', $type->id]) ?>"
                           class="btn btn-xs btn-outline-primary py-0 px-2"
                           title="<?= __('Edit') ?>"><i class="bi bi-pencil"></i></a>
                        <?php if (empty($type->cms_widget_templates)): ?>
                        <?php if ($this->Access->can(['action' => 'delete', $type->id])): ?>
                        <form method="post"
                              action="<?= $this->Url->build(['action' => 'delete', $type->id]) ?>"
                              class="d-inline"
                              onsubmit="return confirm('<?= h(addslashes(__('Delete type {0}?', $type->name))) ?>')">
                            <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                            <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2"
                                    title="<?= __('Delete') ?>"><i class="bi bi-trash"></i>
                            </button>
                        </form>
                        <?php endif; ?>
                        <?php endif; ?>
                    </td>
                </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>
</div>
