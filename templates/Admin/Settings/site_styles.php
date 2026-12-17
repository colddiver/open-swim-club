<?php
use App\Service\Cms\Wording;

$monacoBasePath = $this->Url->build('/monaco-editor/min/vs', ['fullBase' => false]);

// Build combined token list for Monaco CSS autocomplete
$allTokens = [];
$wording = new Wording();
foreach ($colorTokens as $c) {
    $allTokens[] = [
        'key'         => $c->token_key,
        'insertText'  => '{{' . $c->token_key . '}}',
        'type'        => 'color',
        'description' => $c->description ?? '',
        'value'       => $wording->of($c, 'value'),
    ];
}
foreach ($mediaItems as $m) {
    $allTokens[] = [
        'key'         => 'img.' . $m->name,
        'insertText'  => 'url({{img.' . $m->name . '}})',
        'type'        => 'image',
        'description' => $m->description ?? '',
        'value'       => $m->file_path,
    ];
}
$allTokensJson = json_encode($allTokens, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
?>
<div class="row">
    <!-- Left panel: Monaco CSS editor -->
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <i class="bi bi-palette2 me-1" aria-hidden="true"></i>
                    <?= __('Custom CSS') ?>
                </h3>
            </div>
            <div class="card-body">
                <?php $docs = $this->BootstrapDocs->forStyles(); ?>
                <?= $this->element('admin/markup_editor_notice', [
                    'kind'     => 'css',
                    'docUrl'   => $docs['url'],
                    'docLabel' => $docs['label'],
                ]) ?>
                <p class="text-muted">
                    <?= __('Edit the CSS for this site. Type <kbd>{{</kbd> to autocomplete colour and image token placeholders.') ?>
                </p>

                <form method="post" action="<?= $this->Url->build(['action' => 'siteStyles']) ?>"
                      id="site-styles-form">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>

                    <?= $this->element('ai_code_panel', [
                        'surface' => \App\Service\Ai\Drafting\CodeSurfaces::SITE_STYLES,
                        'record'  => null,
                        'editor'  => 'monacoEditor',
                        'help'    => 'theming-the-site',
                        'preview' => 'styles',
                    ]) ?>
                    <div class="mb-3">
                        <label for="css-content-editor" class="form-label fw-semibold visually-hidden">
                            <?= __('CSS Content') ?>
                        </label>
                        <textarea name="css_content"
                                  id="css-content-editor"
                                  class="form-control"
                                  rows="24"
                                  aria-label="<?= __('CSS Content') ?>"><?= h($siteStyle->css_content) ?></textarea>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i>
                            <?= __('Save & Deploy') ?>
                        </button>
                        <a href="<?= $this->Url->build(['controller' => 'Settings', 'action' => 'index']) ?>" class="btn btn-secondary">
                            <?= __('Cancel') ?>
                        </a>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Right panel: sync status, token pickers -->
    <div class="col-lg-5">

        <!-- Sync Status -->
        <div class="card mb-3">
            <div class="card-header">
                <h3 class="card-title mb-0">
                    <i class="bi bi-hdd-network me-1" aria-hidden="true"></i><?= __('Deploy Status') ?>
                </h3>
            </div>
            <div class="card-body">
                <?php if ($syncStatus === 'synced'): ?>
                    <span class="badge bg-success fs-6">
                        <i class="bi bi-check-circle me-1" aria-hidden="true"></i><?= __('Deployed') ?>
                    </span>
                    <p class="text-muted small mt-2 mb-0">
                        <?= __('The CSS file on disk matches the stored styles.') ?>
                    </p>
                <?php elseif ($syncStatus === 'out-of-sync'): ?>
                    <span class="badge bg-warning text-dark fs-6">
                        <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i><?= __('Out of sync') ?>
                    </span>
                    <p class="text-muted small mt-2 mb-1">
                        <?= __('The CSS file on disk does not match the stored styles (tokens may have changed).') ?>
                    </p>
                    <form method="post" action="<?= $this->Url->build(['action' => 'deploySiteStyles']) ?>">
                        <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>
                        <button type="submit" class="btn btn-sm btn-warning">
                            <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i><?= __('Re-deploy') ?>
                        </button>
                    </form>
                <?php elseif ($syncStatus === 'no-file'): ?>
                    <span class="badge bg-danger fs-6">
                        <i class="bi bi-x-circle me-1" aria-hidden="true"></i><?= __('File missing') ?>
                    </span>
                    <p class="text-muted small mt-2 mb-1">
                        <?= __('The CSS file does not exist on disk. Re-deploy to write it.') ?>
                    </p>
                    <form method="post" action="<?= $this->Url->build(['action' => 'deploySiteStyles']) ?>">
                        <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>
                        <button type="submit" class="btn btn-sm btn-danger">
                            <i class="bi bi-cloud-upload me-1" aria-hidden="true"></i><?= __('Re-deploy') ?>
                        </button>
                    </form>
                <?php else: ?>
                    <span class="badge bg-secondary fs-6">
                        <i class="bi bi-question-circle me-1" aria-hidden="true"></i><?= __('Not yet deployed') ?>
                    </span>
                    <p class="text-muted small mt-2 mb-0">
                        <?= __('Save & Deploy to write the CSS file to disk for the first time.') ?>
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <?= $this->element('token_picker', [
            'tokenType'         => 'color',
            'tokens'            => $colorTokens,
            'mediaItems'        => [],
            'editorVar'         => 'monacoEditor',
            'panelId'           => 'color-tokens-panel',
            'configuredLocales' => $configuredLocales,
            'csrfToken'         => $this->request->getAttribute('csrfToken'),
            'showCreate'        => true,
        ]) ?>

        <?= $this->element('token_picker', [
            'tokenType'         => 'media',
            'tokens'            => [],
            'mediaItems'        => $mediaItems,
            'editorVar'         => 'monacoEditor',
            'panelId'           => 'image-tokens-panel',
            'configuredLocales' => $configuredLocales,
            'csrfToken'         => $this->request->getAttribute('csrfToken'),
            'showCreate'        => true,
            'insertPrefix'      => 'url(',
            'insertSuffix'      => ')',
        ]) ?>

    </div><!-- /col-lg-5 -->
</div>

<style>
.monaco-editor-container {
    border: 1px solid #dee2e6;
    border-radius: 0.375rem;
    overflow: hidden;
    min-height: 500px;
}
</style>

<script>
var siteStyleTokens = <?= $allTokensJson ?>;
var monacoEditor = null;

var require = { paths: { vs: '<?= h($monacoBasePath) ?>' } };
</script>
<script src="<?= h($monacoBasePath) ?>/loader.js"></script>
<script>
    require(['vs/editor/editor.main'], function () {
        var textarea  = document.getElementById('css-content-editor');
        var container = document.createElement('div');
        container.className = 'monaco-editor-container';
        container.style.height = '520px';
        textarea.style.display = 'none';
        textarea.parentNode.insertBefore(container, textarea);

        monacoEditor = monaco.editor.create(container, {
            value: textarea.value,
            language: 'css',
            theme: 'vs',
            automaticLayout: true,
            minimap: { enabled: false },
            scrollBeyondLastLine: false,
            wordWrap: 'on',
            lineNumbers: 'on',
            tabSize: 4,
            formatOnPaste: true,
        });

        // Token autocomplete: trigger on '{' and suggest all {{token}} / url({{token}}) snippets
        monaco.languages.registerCompletionItemProvider('css', {
            triggerCharacters: ['{'],
            provideCompletionItems: function (model, position) {
                var suggestions = siteStyleTokens.map(function (t) {
                    return {
                        label: t.insertText,
                        kind: t.type === 'color'
                            ? monaco.languages.CompletionItemKind.Color
                            : monaco.languages.CompletionItemKind.File,
                        insertText: t.insertText,
                        detail: t.type,
                        documentation: (t.description ? t.description + ' ' : '') + '(' + t.value + ')',
                        range: {
                            startLineNumber: position.lineNumber,
                            endLineNumber:   position.lineNumber,
                            startColumn:     Math.max(1, position.column - 1),
                            endColumn:       position.column,
                        },
                    };
                });
                return { suggestions: suggestions };
            }
        });

        document.getElementById('site-styles-form').addEventListener('submit', function () {
            textarea.value = monacoEditor.getValue();
        });
    });
</script>
