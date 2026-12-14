<?php
/**
 * @var \App\View\AppView $this
 * @var array $templates
 */
$csrfToken = $this->request->getAttribute('csrfToken');
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 fw-bold mb-0">
        <i class="bi bi-layout-text-window me-1"></i><?= __('Widget Templates') ?>
    </h1>
    <div class="d-flex gap-2">
        <a href="<?= $this->Url->build(['controller' => 'Widgets', 'action' => 'index']) ?>"
           class="btn btn-sm btn-outline-secondary"><?= __('Back to Widgets') ?></a>
        <a href="<?= $this->Url->build(['action' => 'create']) ?>"
           class="btn btn-sm btn-primary">
            <i class="bi bi-plus-lg me-1"></i><?= __('Add Template') ?>
        </a>
    </div>
</div>

<div class="card">
    <div class="card-body p-0">
        <?php if (empty($templates)): ?>
        <p class="text-center text-muted py-4 mb-0"><?= __('No templates defined.') ?></p>
        <?php else: ?>
        <table class="table table-hover mb-0">
            <thead class="table-light">
                <tr>
                    <th><?= __('Name') ?></th>
                    <th><?= __('Type') ?></th>
                    <th><?= __('Description') ?></th>
                    <th style="width:130px"></th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($templates as $tpl): ?>
                <tr>
                    <td class="fw-semibold">
                        <?= h($tpl->name) ?>
                        <?php if (!empty($tpl->is_system)): ?>
                        <span class="badge bg-secondary fw-normal ms-1"><?= __('system') ?></span>
                        <?php endif; ?>
                        <?php if (!empty($tpl->helper_html)): ?>
                        <span class="badge bg-info fw-normal ms-1 text-dark" title="<?= __('Has wizard skeleton') ?>">
                            <i class="bi bi-magic"></i>
                        </span>
                        <?php endif; ?>
                    </td>
                    <td class="text-muted small"><?= h($tpl->cms_widget_type->name ?? '—') ?></td>
                    <td class="text-muted small"><?= h($tpl->description ?? '') ?></td>
                    <td class="text-end pe-3">
                        <a href="<?= $this->Url->build(['action' => 'edit', $tpl->id]) ?>"
                           class="btn btn-xs btn-outline-primary py-0 px-2"
                           title="<?= __('Edit') ?>"><i class="bi bi-pencil"></i></a>
                        <?php if (empty($tpl->is_system)): ?>
                        <?php if ($this->Access->can(['action' => 'delete', $tpl->id])): ?>
                        <form method="post"
                              action="<?= $this->Url->build(['action' => 'delete', $tpl->id]) ?>"
                              class="d-inline"
                              onsubmit="return confirm('<?= h(addslashes(__('Delete template {0}?', $tpl->name))) ?>')">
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
