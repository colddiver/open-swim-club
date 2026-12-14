<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsWidget[] $activeWidgets
 * @var \App\Model\Entity\CmsWidget[] $inactiveWidgets
 */
$csrfToken = $this->request->getAttribute('csrfToken');
?>

<div class="d-flex justify-content-between align-items-center mb-3">
    <h1 class="h4 fw-bold mb-0">
        <i class="bi bi-layout-wtf me-1"></i><?= __('CmsWidgets') ?>
    </h1>
    <div class="d-flex gap-2">
        <a href="<?= $this->Url->build(['controller' => 'WidgetTypes', 'action' => 'index']) ?>"
           class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-tags me-1"></i><?= __('Types') ?>
        </a>
        <a href="<?= $this->Url->build(['controller' => 'WidgetTemplates', 'action' => 'index']) ?>"
           class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-layout-text-window me-1"></i><?= __('Templates') ?>
        </a>
        <a href="<?= $this->Url->build(['action' => 'create']) ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg me-1"></i><?= __('Add Widget') ?>
        </a>
    </div>
</div>

<div class="row g-3">

    <!-- ── Active widgets ───────────────────────────────────────────────────── -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">
                    <i class="bi bi-eye me-1 text-success"></i><?= __('Active') ?>
                    <span class="badge bg-success fw-normal ms-1"><?= count($activeWidgets) ?></span>
                </h3>
                <small class="text-muted ms-auto"><?= __('Drag to reorder') ?></small>
            </div>
            <div class="card-body p-0">
                <?php if (empty($activeWidgets)): ?>
                <p class="text-center text-muted py-4 mb-0"><?= __('No active widgets.') ?></p>
                <?php else: ?>
                <ul id="active-sortable" class="list-group list-group-flush" data-csrf="<?= h($csrfToken) ?>">
                    <?php foreach ($activeWidgets as $w): ?>
                    <li class="list-group-item d-flex align-items-center gap-2 px-3 py-2"
                        data-id="<?= $w->id ?>" draggable="true">
                        <i class="bi bi-grip-vertical text-muted" style="cursor:grab"></i>
                        <div class="flex-grow-1">
                            <span class="fw-semibold"><?= h($w->name) ?></span>
                            <span class="badge bg-secondary fw-normal ms-1 small">
                                <?= h($w->cms_widget_type->name ?? '') ?>
                            </span>
                            <span class="badge bg-info fw-normal ms-1 small text-dark">
                                <?= h($w->position ?? 'top') ?>
                            </span>
                        </div>
                        <div class="d-flex gap-1 flex-shrink-0">
                            <?php /*
                             * Edit opens the visual editor: a carousel is pictures in an order with
                             * words under them, a thing to arrange rather than to describe in markup.
                             * The code editor is one button along, and the only choice for a custom
                             * widget, which has no builder -- or for one handed over to HTML.
                             */ ?>
                            <?php $visual = $w->builder !== null || in_array($w->cms_widget_type->slug ?? '', $visualTypes, true); ?>
                            <a href="<?= $this->Url->build($visual ? ['controller' => 'BlockEditor', 'action' => 'widget', $w->id] : ['action' => 'edit', $w->id]) ?>"
                               class="btn btn-xs btn-outline-primary py-0 px-2"
                               title="<?= __('Edit') ?>">
                                <i class="bi bi-pencil"></i>
                            </a>
                            <?php if ($visual): ?>
                            <a href="<?= $this->Url->build(['action' => 'edit', $w->id]) ?>"
                               class="btn btn-xs btn-outline-secondary py-0 px-2"
                               title="<?= __('Edit the HTML') ?>">
                                <i class="bi bi-code-slash"></i>
                            </a>
                            <?php endif; ?>
                            <form method="post"
                                  action="<?= $this->Url->build(['action' => 'toggle', $w->id]) ?>"
                                  class="d-inline">
                                <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                                <button type="submit" class="btn btn-xs btn-outline-warning py-0 px-2"
                                        title="<?= __('Deactivate') ?>">
                                    <i class="bi bi-eye-slash"></i>
                                </button>
                            </form>
                            <?php if ($this->Access->can(['action' => 'delete', $w->id])): ?>
                            <form method="post"
                                  action="<?= $this->Url->build(['action' => 'delete', $w->id]) ?>"
                                  class="d-inline"
                                  onsubmit="return confirm('<?= h(addslashes(__('Delete widget {0}?', $w->name))) ?>')">
                                <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                                <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2"
                                        title="<?= __('Delete') ?>">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- ── Inactive widgets ─────────────────────────────────────────────────── -->
    <div class="col-lg-6">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title mb-0">
                    <i class="bi bi-eye-slash me-1 text-muted"></i><?= __('Inactive') ?>
                    <span class="badge bg-secondary fw-normal ms-1"><?= count($inactiveWidgets) ?></span>
                </h3>
            </div>
            <div class="card-body p-0">
                <?php if (empty($inactiveWidgets)): ?>
                <p class="text-center text-muted py-4 mb-0"><?= __('No inactive widgets.') ?></p>
                <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($inactiveWidgets as $w): ?>
                    <li class="list-group-item d-flex align-items-center gap-2 px-3 py-2">
                        <div class="flex-grow-1">
                            <span class="fw-semibold"><?= h($w->name) ?></span>
                            <span class="badge bg-secondary fw-normal ms-1 small">
                                <?= h($w->cms_widget_type->name ?? '') ?>
                            </span>
                            <span class="badge bg-info fw-normal ms-1 small text-dark">
                                <?= h($w->position ?? 'top') ?>
                            </span>
                        </div>
                        <div class="d-flex gap-1 flex-shrink-0">
                            <?php // As in the active list: the visual editor first, the code one along. ?>
                            <?php $visual = $w->builder !== null || in_array($w->cms_widget_type->slug ?? '', $visualTypes, true); ?>
                            <a href="<?= $this->Url->build($visual ? ['controller' => 'BlockEditor', 'action' => 'widget', $w->id] : ['action' => 'edit', $w->id]) ?>"
                               class="btn btn-xs btn-outline-primary py-0 px-2"
                               title="<?= __('Edit') ?>">
                                <i class="bi bi-pencil"></i>
                            </a>
                            <?php if ($visual): ?>
                            <a href="<?= $this->Url->build(['action' => 'edit', $w->id]) ?>"
                               class="btn btn-xs btn-outline-secondary py-0 px-2"
                               title="<?= __('Edit the HTML') ?>">
                                <i class="bi bi-code-slash"></i>
                            </a>
                            <?php endif; ?>
                            <?php if ($w->html_content): ?>
                            <form method="post"
                                  action="<?= $this->Url->build(['action' => 'toggle', $w->id]) ?>"
                                  class="d-inline">
                                <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                                <button type="submit" class="btn btn-xs btn-outline-success py-0 px-2"
                                        title="<?= __('Activate') ?>">
                                    <i class="bi bi-eye"></i>
                                </button>
                            </form>
                            <?php else: ?>
                            <button type="button" class="btn btn-xs btn-outline-secondary py-0 px-2" disabled
                                    title="<?= __('Save it in the editor first') ?>">
                                <i class="bi bi-eye"></i>
                            </button>
                            <?php endif; ?>
                            <?php if ($this->Access->can(['action' => 'delete', $w->id])): ?>
                            <form method="post"
                                  action="<?= $this->Url->build(['action' => 'delete', $w->id]) ?>"
                                  class="d-inline"
                                  onsubmit="return confirm('<?= h(addslashes(__('Delete widget {0}?', $w->name))) ?>')">
                                <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                                <button type="submit" class="btn btn-xs btn-outline-danger py-0 px-2"
                                        title="<?= __('Delete') ?>">
                                    <i class="bi bi-trash"></i>
                                </button>
                            </form>
                            <?php endif; ?>
                        </div>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Drag-and-drop reordering for active widgets -->
<script>
(function () {
    var list = document.getElementById('active-sortable');
    if (!list) return;

    var dragged = null;
    var csrfToken = list.dataset.csrf;

    list.querySelectorAll('li[data-id]').forEach(function (item) {
        item.addEventListener('dragstart', function (e) {
            dragged = item;
            item.classList.add('opacity-50');
            e.dataTransfer.effectAllowed = 'move';
        });
        item.addEventListener('dragend', function () {
            item.classList.remove('opacity-50');
            list.querySelectorAll('li').forEach(function (li) {
                li.classList.remove('border-primary', 'border-top', 'border-bottom');
            });
            saveOrder();
        });
        item.addEventListener('dragover', function (e) {
            e.preventDefault();
            if (item !== dragged) {
                item.classList.add('border-top', 'border-primary');
            }
        });
        item.addEventListener('dragleave', function () {
            item.classList.remove('border-top', 'border-primary');
        });
        item.addEventListener('drop', function (e) {
            e.preventDefault();
            if (item !== dragged) {
                var items = Array.from(list.querySelectorAll('li[data-id]'));
                var fromIdx = items.indexOf(dragged);
                var toIdx   = items.indexOf(item);
                if (fromIdx < toIdx) {
                    list.insertBefore(dragged, item.nextSibling);
                } else {
                    list.insertBefore(dragged, item);
                }
            }
            item.classList.remove('border-top', 'border-primary');
        });
    });

    function saveOrder() {
        var ids = Array.from(list.querySelectorAll('li[data-id]')).map(function (li) {
            return li.dataset.id;
        });
        var formData = new FormData();
        ids.forEach(function (id) { formData.append('order[]', id); });
        fetch('<?= $this->Url->build(['action' => 'reorder']) ?>', {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'X-CSRF-Token': csrfToken,
            },
            body: formData,
        });
    }
}());
</script>
