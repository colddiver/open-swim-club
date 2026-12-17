<?php
/**
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\CmsWidgetTemplate $entity
 * @var array $widgetTypes
 * @var string $monacoBasePath
 */
$csrfToken = $this->request->getAttribute('csrfToken');
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb">
        <li class="breadcrumb-item">
            <a href="<?= $this->Url->build(['action' => 'index']) ?>"><?= __('Widget Templates') ?></a>
        </li>
        <li class="breadcrumb-item active"><?= h($entity->name) ?></li>
    </ol>
</nav>

<div class="row">

    <!-- ── Left: Monaco editor ──────────────────────────────────────────────── -->
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">
                    <i class="bi bi-code-slash me-1"></i><?= __('Template HTML') ?>
                </h3>
                <?php if (!empty($entity->is_system)): ?>
                <span class="badge bg-secondary ms-auto"><?= __('system') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <?php /* The slug is not loaded here, so this offers the component index rather than
                         guessing which component a template is for. */ ?>
                <?php $docs = $this->BootstrapDocs->forWidgetType(null); ?>
                <?= $this->element('admin/markup_editor_notice', [
                    'kind'     => 'html',
                    'docUrl'   => $docs['url'],
                    'docLabel' => $docs['label'],
                ]) ?>
                <p class="text-muted small mb-2">
                    <?= __('This is the user-editable starting HTML that becomes a widget\'s initial content. For wizard-assisted types, the <strong>Wizard Skeleton</strong> tab holds the <code>__PLACEHOLDER__</code> version.') ?>
                </p>
                <form method="post"
                      action="<?= $this->Url->build(['action' => 'edit', $entity->id]) ?>"
                      id="template-edit-form">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>
                    <?= $this->Form->hidden('name', ['value' => $entity->name]) ?>
                    <?= $this->Form->hidden('cms_widget_type_id', ['value' => $entity->cms_widget_type_id]) ?>
                    <?= $this->Form->hidden('description', ['value' => $entity->description ?? '']) ?>
                    <?= $this->element('ai_code_panel', [
                        'surface' => \App\Service\Ai\Drafting\CodeSurfaces::WIDGET_TEMPLATE,
                        'record'  => $entity->id,
                        'editor'  => 'templateEditor',
                        'help'    => 'front-page-widgets',
                        'preview' => 'widget',
                    ]) ?>
                    <div class="mb-3">
                        <textarea name="template_html"
                                  id="template-html-editor"
                                  class="form-control"
                                  rows="20"><?= h($entity->template_html ?? '') ?></textarea>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-floppy me-1"></i><?= __('Save Template') ?>
                        </button>
                        <a href="<?= $this->Url->build(['action' => 'index']) ?>"
                           class="btn btn-secondary"><?= __('Back') ?></a>
                        <?php if (empty($entity->is_system) && $this->Access->can(['action' => 'delete', $entity->id])): ?>
                        <?php // Its form goes after this one: a form inside a form is dropped by the browser. ?>
                        <?= $this->Form->postLink(__('Delete'), ['action' => 'delete', $entity->id], [
                            'class'   => 'btn btn-outline-danger ms-auto',
                            'confirm' => __('Delete template {0}?', $entity->name),
                            'block'   => 'templateDelete',
                        ]) ?>
                        <?php endif; ?>
                    </div>
                </form>
                <?= $this->fetch('templateDelete') ?>
            </div>
        </div>

        <?php if (!empty($entity->helper_html)): ?>
        <!-- Wizard skeleton (read-only for system templates) -->
        <div class="card mt-3">
            <div class="card-header d-flex align-items-center">
                <h3 class="card-title mb-0">
                    <i class="bi bi-magic me-1"></i><?= __('Wizard Skeleton') ?>
                    <small class="text-muted fw-normal ms-2"><?= __('helper_html') ?></small>
                </h3>
                <?php if (!empty($entity->is_system)): ?>
                <span class="badge bg-secondary ms-auto"><?= __('read-only') ?></span>
                <?php endif; ?>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-2">
                    <?= __('Used by the setup wizard to generate initial widget HTML. Contains <code>__PLACEHOLDER__</code> markers replaced at widget creation time.') ?>
                </p>
                <pre class="bg-light border rounded p-3 small" style="max-height:300px;overflow-y:auto"><?= h($entity->helper_html) ?></pre>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- ── Right: Metadata ──────────────────────────────────────────────────── -->
    <div class="col-lg-4">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title mb-0"><i class="bi bi-info-circle me-1"></i><?= __('Details') ?></h3>
            </div>
            <div class="card-body">
                <?= $this->Form->create($entity, ['url' => ['action' => 'edit', $entity->id], 'id' => 'template-meta-form']) ?>
                <?= $this->Form->hidden('template_html', ['value' => $entity->template_html ?? '', 'id' => 'template-meta-html-sync']) ?>
                <?= $this->Form->control('name', ['label' => __('Name'), 'required' => true]) ?>
                <?= $this->Form->control('cms_widget_type_id', [
                    'label'    => __('Widget Type'),
                    'type'     => 'select',
                    'options'  => array_column($widgetTypes, 'name', 'id'),
                    'required' => true,
                ]) ?>
                <?= $this->Form->control('description', ['label' => __('Description'), 'required' => false]) ?>
                <div class="mt-2">
                    <?= $this->Form->button(__('Save Details'), ['class' => 'btn btn-outline-primary btn-sm']) ?>
                </div>
                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>

<style>
.monaco-editor-container {
    border: 1px solid #dee2e6;
    border-radius: 0.375rem;
    overflow: hidden;
    min-height: 400px;
}
</style>

<script>
var templateEditor = null;
var require = { paths: { vs: '<?= h($monacoBasePath) ?>' } };
</script>
<script src="<?= h($monacoBasePath) ?>/loader.js"></script>
<script>
require(['vs/editor/editor.main'], function () {
    var textarea  = document.getElementById('template-html-editor');
    var container = document.createElement('div');
    container.className = 'monaco-editor-container';
    container.style.height = '520px';
    textarea.style.display = 'none';
    textarea.parentNode.insertBefore(container, textarea);

    templateEditor = monaco.editor.create(container, {
        value:                textarea.value,
        language:             'html',
        theme:                'vs',
        automaticLayout:      true,
        minimap:              { enabled: false },
        scrollBeyondLastLine: false,
        wordWrap:             'on',
        lineNumbers:          'on',
        tabSize:              2,
        formatOnPaste:        true,
    });

    document.getElementById('template-edit-form').addEventListener('submit', function () {
        textarea.value = templateEditor.getValue();
    });

    // Also sync to the meta form's hidden field so saving details keeps HTML
    var metaSync = document.getElementById('template-meta-html-sync');
    document.getElementById('template-meta-form').addEventListener('submit', function () {
        if (metaSync) metaSync.value = templateEditor.getValue();
    });
});
</script>
