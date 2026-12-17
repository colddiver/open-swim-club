<?php
/**
 * The *Edit with AI* panel of a code editor (Docs/ai-assistance.md, section 8). Renders nothing
 * unless the writing aids are connected.
 *
 * Somebody says what should change; webroot/js/ai-code.js asks for it, shows the result (a preview,
 * and the difference in the code) and puts it in the editor when they press *Use this change*. The
 * form's own Save is what stores it. Nothing here has a name, so nothing is submitted with the form.
 *
 * @var \App\View\AppView $this
 * @var string $surface An editor of App\Service\Ai\Drafting\CodeSurfaces.
 * @var int|null $record The id of what is being edited.
 * @var string $editor The global that holds the Monaco editor.
 * @var string $help The help topic of the screen.
 * @var string $preview How the result is shown: 'widget', 'banner' or 'footer' (a block of the site),
 *   'styles' (the home page with the new stylesheet) or 'email'.
 */

use App\Service\Ai\AiSettings;
use Cake\Core\Configure;

if (!AiSettings::load()->isEnabled('drafting')) {
    return;
}
$panelId = 'ai-code-' . h($surface);
$isBlock = !in_array($preview, ['styles', 'email'], true);
$locales = array_values((array)Configure::read('App.configuredLocales', ['en']));
$csrf = (string)$this->getRequest()->getAttribute('csrfToken');
$admin = ['prefix' => 'Admin', 'plugin' => false];
$config = [
    'url' => $this->Url->build('/admin/ai-drafts/code'),
    'wordingUrl' => $this->Url->build('/admin/ai-drafts/wording'),
    'previewUrl' => $this->Url->build($admin + ['controller' => 'BlockEditor', 'action' => 'previewHtml']),
    'homeUrl' => $this->Url->build('/'),
    'csrf' => $csrf,
    'surface' => $surface,
    'record' => $record,
    'editor' => $editor,
    'preview' => $preview,
    'strings' => [
        'working' => __('Working on it… this can take a minute.'),
        'nothing' => __('Say what should change first.'),
        'notReady' => __('The editor is still loading. Try again in a moment.'),
        'proposed' => __('Here is the change. Nothing is in the editor yet.'),
        'used' => __('The change is in the editor. Look it over, then save. Ctrl+Z in the editor takes it out again.'),
        'stale' => __('The code was changed since you asked, so this no longer fits. Ask again.'),
        'failed' => __('The writing service did not answer. Try again in a moment.'),
        'wordingFailed' => __('The new wording could not be saved. Ask for the change again.'),
    ],
];
?>
<div class="border border-info-subtle rounded p-3 mb-3 ai-code-panel" id="<?= $panelId ?>">
    <div class="d-flex align-items-center mb-2">
        <span class="fw-semibold"><i class="bi bi-stars me-1" aria-hidden="true"></i><?= __('Edit with AI') ?></span>
        <?= $this->Html->link(__('How this works'), '/help/' . $help, ['class' => 'ms-auto small', 'target' => '_blank']) ?>
    </div>
    <label class="form-label" for="<?= $panelId ?>-request"><?= __('What should change?') ?></label>
    <textarea class="form-control ai-code-request" id="<?= $panelId ?>-request" rows="2" maxlength="4000"
              placeholder="<?= h(match ($preview) {
                  'styles' => __('e.g. Make the menu bar darker, and the headings a little smaller'),
                  'email' => __('e.g. Put our postal address in the footer: 12 Main Street, Riverbend'),
                  default => __('e.g. Add a button that says “Join us” and goes to /seasons'),
              }) ?>"></textarea>
    <div class="form-text"><?= __('Say it in your own words. You see the result before anything goes into the editor, and nothing is saved until you save.') ?></div>
    <button type="button" class="btn btn-outline-primary btn-sm mt-2 ai-code-ask">
        <i class="bi bi-stars me-1" aria-hidden="true"></i><?= __('Show me the change') ?>
    </button>
    <div class="ai-code-status small mt-2" role="status" aria-live="polite"></div>

    <div class="ai-code-proposal mt-3" hidden>
        <p class="ai-code-summary mb-2" style="white-space:pre-line"></p>
        <p class="small text-warning-emphasis ai-code-cleaned" hidden>
            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i><?= __('This code had scripts, forms, styles or comments, which only a superuser can save. They are left out here, as they would be when you save.') ?>
        </p>
        <div class="d-flex align-items-center mb-1">
            <span class="small fw-semibold"><?= $preview === 'styles' ? __('The home page with this change') : __('Preview') ?></span>
            <?php if ($isBlock && count($locales) > 1): ?>
            <div class="btn-group btn-group-sm ms-auto ai-code-langs" role="group" aria-label="<?= __('Preview language') ?>">
                <?php foreach ($locales as $i => $locale): ?>
                <button type="button" class="btn btn-outline-secondary<?= $i === 0 ? ' active' : '' ?>" data-lang="<?= h($locale) ?>"><?= h(strtoupper($locale)) ?></button>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>
        </div>
        <div class="border rounded overflow-hidden bg-white">
        <iframe class="border-0 d-block ai-code-preview" name="<?= $panelId ?>-preview"
                title="<?= __('Preview') ?>" style="height:<?= $isBlock ? 300 : 440 ?>px;width:100%;transform-origin:0 0"<?= $preview === 'email' ? ' sandbox=""' : '' ?>></iframe>
        </div>
        <details class="mt-2 ai-code-details">
            <summary class="small"><?= __('What changes in the code') ?></summary>
            <div class="border rounded mt-1 ai-code-diff" style="height:320px"></div>
        </details>
        <div class="d-flex gap-2 mt-3">
            <button type="button" class="btn btn-primary btn-sm ai-code-use">
                <i class="bi bi-check-lg me-1" aria-hidden="true"></i><?= __('Use this change') ?>
            </button>
            <button type="button" class="btn btn-outline-secondary btn-sm ai-code-drop"><?= __('Discard') ?></button>
        </div>
    </div>
    <script type="application/json"><?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
</div>
<?= $this->Html->script('ai-code', ['once' => true]) ?>
