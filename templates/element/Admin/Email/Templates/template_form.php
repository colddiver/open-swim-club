<?php
/**
 * Shared add/edit form for email templates.
 *
 * @var \App\View\AppView $this
 * @var \App\Model\Entity\EmailTemplate $template
 * @var string[] $configuredLocales
 * @var string[] $cmsTokens
 * @var bool     $isEdit
 * @var string   $monacoBase
 * @var string   $csrfToken
 * @var string   $formAction
 */

// All tokens available in email templates (system + category-specific)
$systemTokens = [
    'site.name'  => __('Club name'),
    'site.url'   => __('Site URL'),
    'site.year'  => __('Current year'),
    'body'       => __('Message body (REQUIRED in shell)'),
];
$userTokens = [
    'user.first_name' => __('Recipient first name'),
    'user.last_name'  => __('Recipient last name'),
    'user.email'      => __('Recipient email'),
];
$meetTokens = [
    'meet.name'                  => __('Meet name'),
    'meet.start_date'            => __('Meet start date'),
    'meet.end_date'              => __('Meet end date'),
    'meet.registration_deadline' => __('Registration deadline'),
    'meet.location'              => __('Meet location'),
    'meet.register_url'          => __('Swimmer registration URL'),
    'meet.volunteer_url'         => __('Volunteer sign-up URL'),
];
$newsletterTokens = [
    'period.start_date'       => __('Period start date'),
    'period.end_date'         => __('Period end date'),
    'period.events'           => __('Events (first configured language — for single-language templates)'),
    'period.news'             => __('News (first configured language — for single-language templates)'),
    'period.practice_changes' => __('Practice changes (first configured language — for single-language templates)'),
];
// Add locale-specific variants so bilingual templates can place the right language in each section
foreach ($configuredLocales as $loc) {
    $tag = strtoupper($loc);
    $newsletterTokens['period.events.' . $loc]           = __('Events list [{0}]', $tag);
    $newsletterTokens['period.news.' . $loc]             = __('News list [{0}]', $tag);
    $newsletterTokens['period.practice_changes.' . $loc] = __('Practice changes [{0}]', $tag);
}
?>

<div class="mb-3 d-flex gap-2 align-items-center">
    <?= $this->Html->link(
        '<i class="bi bi-arrow-left me-1"></i>' . __('Back to Templates'),
        ['action' => 'index'],
        ['class' => 'btn btn-outline-secondary btn-sm', 'escape' => false]
    ) ?>
    <?php if ($isEdit): ?>
    <?= $this->Html->link(
        '<i class="bi bi-send me-1"></i>' . __('Send Campaign'),
        ['prefix' => 'Admin/Email', 'controller' => 'Campaigns', 'action' => 'add', '?' => ['template_id' => $template->id]],
        ['class' => 'btn btn-outline-primary btn-sm', 'escape' => false]
    ) ?>
    <?php endif; ?>
</div>

<form method="post" action="<?= h($formAction) ?>" id="template-form">
    <?= $this->Form->hidden('_csrfToken', ['value' => $csrfToken]) ?>

<div class="row g-3">

    <!-- ── Left column: Monaco shell editor ─────────────────────────────────── -->
    <div class="col-xl-8">

        <!-- Shell editor -->
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><i class="bi bi-code-slash me-1"></i><?= __('Template Shell (HTML)') ?></span>
                <span class="badge text-bg-secondary ms-auto"><?= __('Monaco Editor') ?></span>
            </div>
            <div class="card-body">
                <?php /* No framework link here, deliberately. A mail client renders this, and a mail
                         client has never loaded the site's stylesheet -- pointing somebody at
                         Bootstrap would have them writing classes that do nothing in an inbox. */ ?>
                <?= $this->element('admin/markup_editor_notice', [
                    'kind'  => 'html',
                    'extra' => __('Email is not a web page: style it with inline attributes and tables, because a mail client ignores the site’s stylesheet and much of modern CSS.'),
                ]) ?>
                <p class="text-muted small mb-2">
                    <?= __('Design the full HTML email wrapper here — header, footer, styles, layout. Use <kbd>{{</kbd> to autocomplete tokens. The <code>{{body}}</code> token (required) marks where the message body will be injected.') ?>
                </p>
                <textarea name="body_html"
                          id="template-shell-editor"
                          class="form-control"
                          rows="30"><?= h($template->body_html ?? '') ?></textarea>
                <?php if ($template->hasErrors()): ?>
                    <?php foreach ($template->getError('body_html') as $err): ?>
                    <div class="text-danger small mt-1"><?= h($err) ?></div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <!-- Translated subjects -->
        <div class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-envelope me-1"></i><?= __('Subject Line') ?></div>
            <div class="card-body">
                <p class="text-muted small mb-2">
                    <?= __('For group/bilingual sends the subject will be used as-is. For individual sends, the locale-matching subject is used.') ?>
                </p>
                <?= $this->element('translation-row', [
                    'entity'    => $template,
                    'field'     => 'subject',
                    'label'     => __('Subject'),
                    'type'      => 'text',
                    'required'  => false,
                    'maxlength' => 300,
                ]) ?>
            </div>
        </div>

        <!-- Translated default body -->
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center">
                <span class="fw-semibold"><i class="bi bi-body-text me-1"></i><?= __('Default Body Content') ?></span>
                <span class="badge text-bg-info ms-auto"><?= __('Quill Editor') ?></span>
            </div>
            <div class="card-body">
                <p class="text-muted small mb-2">
                    <?= __('This content is injected into <code>{{body}}</code> when no body is provided at send time (used for system/transactional templates). Token placeholders like <code>{{user.first_name}}</code> are resolved at send time.') ?>
                </p>
                <?= $this->element('translation-row', [
                    'entity'   => $template,
                    'field'    => 'default_body',
                    'label'    => __('Default Body'),
                    'type'     => 'rich',
                    'required' => false,
                    'rows'     => 8,
                ]) ?>
            </div>
        </div>

    </div><!-- /left col -->

    <!-- ── Right column: metadata + token reference ─────────────────────────── -->
    <div class="col-xl-4">

        <!-- Metadata -->
        <div class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-info-circle me-1"></i><?= __('Template Details') ?></div>
            <div class="card-body">
                <div class="mb-3">
                    <label class="form-label fw-semibold"><?= __('Name') ?> <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control"
                           value="<?= h($template->name ?? '') ?>" required maxlength="200">
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold"><?= __('Slug') ?> <span class="text-danger">*</span></label>
                    <input type="text" name="slug" class="form-control font-monospace"
                           value="<?= h($template->slug ?? '') ?>" required maxlength="100"
                           pattern="[a-z0-9_\-]+" placeholder="e.g. newsletter_weekly">
                    <div class="form-text"><?= __('Lowercase letters, numbers, hyphens, underscores only.') ?></div>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold"><?= __('Category') ?> <span class="text-danger">*</span></label>
                    <select name="category" class="form-select" id="template-category" required>
                        <option value="system"     <?= ($template->category ?? '') === 'system'     ? 'selected' : '' ?>><?= __('System / Transactional') ?></option>
                        <option value="group"      <?= ($template->category ?? '') === 'group'      ? 'selected' : '' ?>><?= __('Group Broadcast') ?></option>
                        <option value="newsletter" <?= ($template->category ?? '') === 'newsletter' ? 'selected' : '' ?>><?= __('Newsletter (periodic)') ?></option>
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-semibold"><?= __('Description') ?></label>
                    <textarea name="description" class="form-control" rows="3"><?= h($template->description ?? '') ?></textarea>
                </div>
                <div class="form-check mb-2">
                    <input class="form-check-input" type="checkbox" name="is_active" id="is-active"
                           value="1" <?= ($template->is_active ?? true) ? 'checked' : '' ?>>
                    <label class="form-check-label" for="is-active"><?= __('Active') ?></label>
                </div>
            </div>
        </div>

        <!-- Token reference panels -->
        <div class="card mb-3">
            <div class="card-header fw-semibold"><i class="bi bi-braces me-1"></i><?= __('Available Tokens') ?></div>
            <div class="card-body p-0">

                <div class="accordion accordion-flush" id="token-accordion">

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button py-2" type="button" data-bs-toggle="collapse" data-bs-target="#tok-system">
                                <?= __('System') ?>
                            </button>
                        </h2>
                        <div id="tok-system" class="accordion-collapse collapse show" data-bs-parent="#token-accordion">
                            <div class="accordion-body p-2">
                                <?php foreach ($systemTokens as $key => $desc): ?>
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <code class="token-copy small" role="button" title="<?= __('Click to copy') ?>"
                                          data-token="{{<?= h($key) ?>}}">{{<?= h($key) ?>}}</code>
                                    <span class="text-muted small ms-2"><?= $desc ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button py-2 collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#tok-user">
                                <?= __('User / Recipient') ?>
                            </button>
                        </h2>
                        <div id="tok-user" class="accordion-collapse collapse" data-bs-parent="#token-accordion">
                            <div class="accordion-body p-2">
                                <?php foreach ($userTokens as $key => $desc): ?>
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <code class="token-copy small" role="button" data-token="{{<?= h($key) ?>}}">{{<?= h($key) ?>}}</code>
                                    <span class="text-muted small ms-2"><?= $desc ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button py-2 collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#tok-meet">
                                <?= __('Meet') ?>
                            </button>
                        </h2>
                        <div id="tok-meet" class="accordion-collapse collapse" data-bs-parent="#token-accordion">
                            <div class="accordion-body p-2">
                                <?php foreach ($meetTokens as $key => $desc): ?>
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <code class="token-copy small" role="button" data-token="{{<?= h($key) ?>}}">{{<?= h($key) ?>}}</code>
                                    <span class="text-muted small ms-2"><?= $desc ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <div class="accordion-item" id="tok-newsletter-panel">
                        <h2 class="accordion-header">
                            <button class="accordion-button py-2 collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#tok-newsletter">
                                <?= __('Newsletter (period)') ?>
                            </button>
                        </h2>
                        <div id="tok-newsletter" class="accordion-collapse collapse" data-bs-parent="#token-accordion">
                            <div class="accordion-body p-2">
                                <?php foreach ($newsletterTokens as $key => $desc): ?>
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <code class="token-copy small" role="button" data-token="{{<?= h($key) ?>}}">{{<?= h($key) ?>}}</code>
                                    <span class="text-muted small ms-2"><?= $desc ?></span>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>

                    <?php if (!empty($cmsTokens)): ?>
                    <div class="accordion-item">
                        <h2 class="accordion-header">
                            <button class="accordion-button py-2 collapsed" type="button" data-bs-toggle="collapse" data-bs-target="#tok-cms">
                                <?= __('CMS Tokens ({0})', count($cmsTokens)) ?>
                            </button>
                        </h2>
                        <div id="tok-cms" class="accordion-collapse collapse" data-bs-parent="#token-accordion">
                            <div class="accordion-body p-2" style="max-height:200px;overflow-y:auto">
                                <?php foreach ($cmsTokens as $key): ?>
                                <code class="token-copy small d-block mb-1" role="button" data-token="{{<?= h($key) ?>}}">{{<?= h($key) ?>}}</code>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                </div><!-- /accordion -->
            </div>
        </div><!-- /token card -->

        <!-- Save actions -->
        <div class="d-flex gap-2">
            <button type="submit" class="btn btn-primary">
                <i class="bi bi-floppy me-1"></i><?= __('Save Template') ?>
            </button>
            <?= $this->Html->link(__('Cancel'), ['action' => 'index'], ['class' => 'btn btn-outline-secondary']) ?>
        </div>

    </div><!-- /right col -->

</div><!-- /row -->
</form>

<?= $this->element('rich-text-editor') ?>

<!-- Monaco's AMD loader defines the global `require`; it must load before the
     editor script below, otherwise `require.config` throws and the shell editor
     silently falls back to a plain textarea (no syntax highlighting). -->
<script src="<?= h($monacoBase) ?>/loader.js"></script>
<script>
// ── Monaco editor for the template shell ───────────────────────────────────
require.config({ paths: { vs: '<?= h($monacoBase) ?>' } });
require(['vs/editor/editor.main'], function () {
    var textarea = document.getElementById('template-shell-editor');
    var container = document.createElement('div');
    container.style.cssText = 'height:600px;border:1px solid #dee2e6;border-radius:4px';
    textarea.style.display = 'none';
    textarea.parentNode.insertBefore(container, textarea);

    // All known tokens for autocomplete
    var knownTokens = <?= json_encode(array_merge(
        array_keys($systemTokens),
        array_keys($userTokens),
        array_keys($meetTokens),
        array_keys($newsletterTokens),
        $cmsTokens
    )) ?>;

    monaco.languages.registerCompletionItemProvider('html', {
        triggerCharacters: ['{'],
        provideCompletionItems: function (model, position) {
            var word  = model.getWordUntilPosition(position);
            var range = {
                startLineNumber: position.lineNumber, endLineNumber: position.lineNumber,
                startColumn: word.startColumn, endColumn: word.endColumn
            };
            return {
                suggestions: knownTokens.map(function (k) {
                    return {
                        label: '{{' + k + '}}',
                        kind: monaco.languages.CompletionItemKind.Variable,
                        insertText: '{{' + k + '}}',
                        range: range
                    };
                })
            };
        }
    });

    var editor = monaco.editor.create(container, {
        value:     textarea.value,
        language:  'html',
        theme:     'vs',
        wordWrap:  'on',
        minimap:   { enabled: false },
        fontSize:  13,
        automaticLayout: true,
    });

    // Sync on form submit
    document.getElementById('template-form').addEventListener('submit', function () {
        textarea.value = editor.getValue();
    });
});

// ── Token click-to-insert into Monaco or copy to clipboard ────────────────
document.querySelectorAll('.token-copy').forEach(function (el) {
    el.style.cursor = 'pointer';
    el.addEventListener('click', function () {
        var token = el.dataset.token;
        navigator.clipboard && navigator.clipboard.writeText(token);
        var orig = el.style.outline;
        el.style.outline = '2px solid #0d6efd';
        setTimeout(function () { el.style.outline = orig; }, 600);
    });
});
</script>
