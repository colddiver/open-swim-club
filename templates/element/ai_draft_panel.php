<?php
/**
 * The *Draft with AI* panel (Docs/ai-assistance.md, section 8). Renders nothing unless the writing
 * aids are connected.
 *
 * Place it inside the form whose fields it fills: webroot/js/ai-draft.js finds them there by
 * `data-ai-field` and `data-ai-locale`, which translation-row.php puts on every input, and fills
 * each configured language. The notes box has no name, so it is never submitted with the form.
 *
 * @var \App\View\AppView $this
 * @var string $surface A surface of App\Service\Ai\Drafting\Surfaces.
 * @var list<string> $fields The fields it fills, as the surface names them.
 * @var int|null $record The record's id, for the run log only.
 * @var string|null $hint What to write in the notes, for this screen.
 * @var string $help The help topic of the screen, which says how its panel works.
 * @var bool|null $image The surface describes the record's picture (alt text).
 */
$image = $image ?? false;
$aiSettings = \App\Service\Ai\AiSettings::load();
// A surface that sends a picture needs a saved one, and a model that passed the image test.
if (!$aiSettings->isEnabled('drafting') || ($image && (!$aiSettings->readsImages('drafting') || empty($record)))) {
    return;
}
$record = $record ?? null;
$panelId = 'ai-draft-' . h($surface);
$config = [
    'url' => $this->Url->build('/admin/ai-drafts/draft'),
    'csrf' => (string)$this->getRequest()->getAttribute('csrfToken'),
    'surface' => $surface,
    'record' => $record,
    'fields' => array_values($fields),
    'image' => $image,
    'strings' => [
        'working' => __('Writing…'),
        'doneOne' => __('1 field filled. Review it before saving.'),
        'done' => __('{0} fields filled, in every language. Review them before saving.'),
        'nothing' => __('Write a few notes first, or start from some text to improve.'),
        'confirmReplace' => __('Replace the text already in these fields with a new draft, in every language?'),
        'marker' => __('Drafted by AI: review before saving'),
        'notice' => __('Some fields were drafted by AI. Read them before you save.'),
        'failed' => __('The writing service did not answer. Try again in a moment.'),
    ],
];
?>
<div class="card mb-3 border-info-subtle ai-draft-panel" id="<?= $panelId ?>">
    <div class="card-header d-flex align-items-center">
        <span class="fw-semibold"><i class="bi bi-stars me-1" aria-hidden="true"></i><?= __('Draft with AI') ?></span>
        <?= $this->Html->link(__('How this works'), '/help/' . $help, ['class' => 'ms-auto small', 'target' => '_blank']) ?>
    </div>
    <div class="card-body">
        <label class="form-label" for="<?= $panelId ?>-notes"><?= __('Your notes') ?></label>
        <textarea class="form-control ai-draft-notes" id="<?= $panelId ?>-notes" rows="3"
                  placeholder="<?= h($hint ?? __('What should it say? A few words are enough.')) ?>"></textarea>
        <div class="form-text"><?= $image
            ? __('Every language is written at once, from the picture itself. Notes are optional: say where it is used.')
            : __('Every language is written at once. Leave the notes empty to improve the wording of the text already in the fields.') ?></div>
        <button type="button" class="btn btn-outline-primary btn-sm mt-2 ai-draft-button">
            <i class="bi bi-stars me-1" aria-hidden="true"></i><?= __('Write the draft') ?>
        </button>
        <div class="ai-draft-status small mt-2" role="status" aria-live="polite"></div>
        <script type="application/json"><?= json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) ?></script>
    </div>
</div>
<?php if (!$this->get('_aiDraftScript')):
    $this->set('_aiDraftScript', true);
    $this->Html->script('ai-draft', ['block' => 'script']);
endif; ?>
