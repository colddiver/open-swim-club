<?php
use App\Service\Cms\Wording;

$monacoBasePath = $this->Url->build('/monaco-editor/min/vs', ['fullBase' => false]);

// Build combined token list for Monaco autocomplete
$siteTokens = [];
$wording = new Wording();
foreach ($tokens as $t) {
    $siteTokens[] = [
        'key'         => $t->token_key,
        'value_en'    => $wording->of($t, 'value'),
        'type'        => $t->type,
        'description' => $t->description ?? '',
    ];
}
foreach ($mediaItems as $m) {
    $siteTokens[] = [
        'key'         => 'img.' . $m->name,
        'value_en'    => $m->file_path,
        'type'        => 'image',
        'description' => $m->description ?? '',
    ];
}
$siteTokensJson   = json_encode($siteTokens, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
$siteStringMapJson = json_encode($siteStringMap, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
?>
<div class="row">
    <!-- Left panel: Monaco editor -->
    <div class="col-lg-7">
        <div class="card">
            <div class="card-header">
                <h3 class="card-title">
                    <?= __('Editing: {0}', '<code>' . h($themeBlock->block_name) . '</code>') ?>
                </h3>
            </div>
            <div class="card-body">
                <?php if ($hasVisual ?? false): ?>
                <div class="alert <?= $themeBlock->builder !== null ? 'alert-secondary' : 'alert-warning' ?> small d-flex gap-2">
                    <i class="bi bi-sliders mt-1 flex-shrink-0" aria-hidden="true"></i>
                    <div>
                        <?php if ($themeBlock->builder !== null): ?>
                        <?= __('This block is built in the visual editor. Saving changed HTML here hands it over to this code editor.') ?>
                        <?php else: ?>
                        <?= __('This block is edited as HTML. Opening it in the visual editor and saving there rebuilds the HTML and replaces the changes made here.') ?>
                        <?php endif; ?>
                        <a href="<?= $this->Url->build(['controller' => 'BlockEditor', 'action' => 'themeBlock', $themeBlock->id]) ?>"><?= __('Open the visual editor') ?></a>
                    </div>
                </div>
                <?php endif; ?>
                <?php $docs = $this->BootstrapDocs->forMarkup(); ?>
                <?= $this->element('admin/markup_editor_notice', [
                    'kind'     => 'html',
                    'docUrl'   => $docs['url'],
                    'docLabel' => $docs['label'],
                ]) ?>
                <p class="text-muted">
                    <?= __('Use the editor below to modify the HTML for this theme block. Type <kbd>{{</kbd> to autocomplete token placeholders.') ?>
                </p>

                <div class="mb-2">
                    <?= $this->element('admin/insert_link', [
                        'editorVar' => 'monacoEditor',
                        'kind'      => 'theme_block',
                        'id'        => $themeBlock->id,
                        'locales'   => $configuredLocales,
                    ]) ?>
                </div>

                <form method="post" action="<?= $this->Url->build(['action' => 'editThemeBlock', $themeBlock->id]) ?>"
                      id="theme-block-form">
                    <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>

                    <?= $this->element('ai_code_panel', [
                        'surface' => \App\Service\Ai\Drafting\CodeSurfaces::THEME_BLOCK,
                        'record'  => $themeBlock->id,
                        'editor'  => 'monacoEditor',
                        'help'    => 'theming-the-site',
                        'preview' => $themeBlock->block_name === 'site_footer' ? 'footer' : 'banner',
                    ]) ?>
                    <div class="mb-3">
                        <label for="block-html-editor" class="form-label fw-semibold visually-hidden">
                            <?= __('HTML Content') ?>
                        </label>
                        <textarea name="block_html"
                                  id="block-html-editor"
                                  class="form-control monacoEditor"
                                  rows="20"
                                  aria-label="<?= __('HTML Content for {0}', h($themeBlock->block_name)) ?>"><?= h($themeBlock->block_html) ?></textarea>
                    </div>

                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="bi bi-save me-1" aria-hidden="true"></i>
                            <?= __('Save') ?>
                        </button>
                        <a href="<?= $this->Url->build(['action' => 'themeBlocks']) ?>" class="btn btn-secondary">
                            <?= __('Cancel') ?>
                        </a>
                    </div>
                </form>
            </div>
        </div>

        <!-- Preview -->
        <div class="card">
            <div class="card-header d-flex align-items-center"
                 role="button" data-bs-toggle="collapse" data-bs-target="#preview-panel" aria-expanded="false">
                <h3 class="card-title mb-0">
                    <i class="bi bi-eye me-1" aria-hidden="true"></i><?= __('Preview') ?>
                </h3>
                <i class="bi bi-chevron-down ms-auto" aria-hidden="true"></i>
            </div>
            <div class="collapse" id="preview-panel">
                <div class="card-body">
                    <div class="d-flex align-items-center gap-2 mb-2">
                        <select id="preview-lang" class="form-select form-select-sm w-auto">
                            <?php foreach ($configuredLocales as $loc): ?>
                                <option value="<?= h($loc) ?>"><?= strtoupper(h($loc)) ?></option>
                            <?php endforeach; ?>
                        </select>
                        <button type="button" id="refresh-preview-btn" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i><?= __('Refresh Preview') ?>
                        </button>
                    </div>
                    <iframe id="preview-frame" sandbox=""
                            style="width:100%;height:300px;border:1px solid #dee2e6;border-radius:0.375rem;"
                            sandbox="allow-same-origin"
                            title="<?= __('Block preview') ?>"></iframe>
                </div>
            </div>
        </div>
    </div>

    <!-- Right panel: token pickers + preview -->
    <div class="col-lg-5">

        <?= $this->element('token_picker', [
            'tokenType'        => null,
            'tokens'           => $tokens,
            'mediaItems'       => $mediaItems,
            'editorVar'        => 'monacoEditor',
            'panelId'          => 'tokens-panel',
            'configuredLocales' => $configuredLocales,
            'csrfToken'        => $this->request->getAttribute('csrfToken'),
        ]) ?>

        <?= $this->element('token_picker', [
            'tokenType'        => 'url',
            'tokens'           => $tokens,
            'mediaItems'       => $mediaItems,
            'editorVar'        => 'monacoEditor',
            'panelId'          => 'url-tokens-panel',
            'configuredLocales' => $configuredLocales,
            'csrfToken'        => $this->request->getAttribute('csrfToken'),
        ]) ?>

        <?= $this->element('token_picker', [
            'tokenType'        => 'media',
            'tokens'           => $tokens,
            'mediaItems'       => $mediaItems,
            'editorVar'        => 'monacoEditor',
            'panelId'          => 'media-tokens-panel',
            'configuredLocales' => $configuredLocales,
            'csrfToken'        => $this->request->getAttribute('csrfToken'),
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
var siteTokens   = <?= $siteTokensJson ?>;
var siteStringMap = <?= $siteStringMapJson ?>;
var monacoEditor = null;

var require = { paths: { vs: '<?= h($monacoBasePath) ?>' } };
</script>
<script src="<?= h($monacoBasePath) ?>/loader.js"></script>
<script>
    require(['vs/editor/editor.main'], function () {
        var textarea  = document.getElementById('block-html-editor');
        var container = document.createElement('div');
        container.className = 'monaco-editor-container';
        container.style.height = '500px';
        textarea.style.display = 'none';
        textarea.parentNode.insertBefore(container, textarea);

        monacoEditor = monaco.editor.create(container, {
            value: textarea.value,
            language: 'html',
            theme: 'vs',
            automaticLayout: true,
            minimap: { enabled: false },
            scrollBeyondLastLine: false,
            wordWrap: 'on',
            lineNumbers: 'on',
            tabSize: 2,
            formatOnPaste: true,
        });

        // Token autocomplete: trigger on '{' and suggest all {{key}} snippets
        monaco.languages.registerCompletionItemProvider('html', {
            triggerCharacters: ['{'],
            provideCompletionItems: function (model, position) {
                var suggestions = siteTokens.map(function (t) {
                    return {
                        label: '{{' + t.key + '}}',
                        kind: monaco.languages.CompletionItemKind.Variable,
                        insertText: '{{' + t.key + '}}',
                        detail: t.type,
                        documentation: t.description + (t.value_en ? ' (en: ' + t.value_en + ')' : ''),
                        range: {
                            startLineNumber: position.lineNumber,
                            endLineNumber: position.lineNumber,
                            startColumn: Math.max(1, position.column - 1),
                            endColumn: position.column,
                        },
                    };
                });
                return { suggestions: suggestions };
            }
        });

        document.getElementById('theme-block-form').addEventListener('submit', function () {
            textarea.value = monacoEditor.getValue();
        });
    });

// Preview: apply token substitution client-side and render in iframe
function renderPreview() {
    if (!monacoEditor) { return; }
    var lang = document.getElementById('preview-lang').value;
    var tokenMap = siteStringMap[lang] || siteStringMap['en'] || {};
    var html = monacoEditor.getValue();
    html = html.replace(/\{\{([^}]+)\}\}/g, function (match, key) {
        key = key.trim();
        return Object.prototype.hasOwnProperty.call(tokenMap, key) ? tokenMap[key] : match;
    });
    var frame = document.getElementById('preview-frame');
    frame.srcdoc = '<html><body style="margin:8px;font-family:sans-serif">' + html + '</body></html>';
}

document.getElementById('refresh-preview-btn').addEventListener('click', renderPreview);
document.getElementById('preview-lang').addEventListener('change', renderPreview);
document.getElementById('preview-panel').addEventListener('show.bs.collapse', renderPreview);
</script>
