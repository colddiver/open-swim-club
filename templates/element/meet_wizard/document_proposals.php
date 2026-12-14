<?php
/**
 * What the meet document proposes for this step, from a model's reading of it (MeetDocumentProposals).
 *
 * *Add to this step* and *Dismiss* submit the step's own form, so what was typed on it is kept;
 * the step then shows again, with the proposals among its rows, to be checked and saved with Next.
 *
 * @var \App\View\AppView $this
 * @var array{items: list<array{text: string, quote: string}>, warnings: list<string>, document: string, scanned: bool} $proposals
 * @var int $step
 */
?>
<div class="alert alert-info" id="document-proposals" role="region"
     aria-label="<?= h(__('From the meet document')) ?>">
    <div class="d-flex align-items-center gap-2 mb-1">
        <i class="bi bi-file-earmark-text" aria-hidden="true"></i>
        <span class="fw-semibold"><?= __('From the meet document {0}', h($proposals['document'])) ?></span>
    </div>
    <p class="small mb-2">
        <?= __('A model read the document. Each line shows the words it came from; check them before you add them, and check the step after.') ?>
        <?php if ($proposals['scanned']): ?>
        <?= __('The document is a scan: the words are from the model’s transcription of it.') ?>
        <?php endif; ?>
    </p>
    <?php if ($proposals['items'] !== []): ?>
    <ul class="small mb-2">
        <?php foreach ($proposals['items'] as $item): ?>
        <li><?= h($item['text']) ?> <span class="text-body-secondary fst-italic">“<?= h($item['quote']) ?>”</span></li>
        <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <?php foreach ($proposals['warnings'] as $warning): ?>
    <div class="small text-warning-emphasis mb-2"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i><?= h($warning) ?></div>
    <?php endforeach; ?>
    <div class="d-flex gap-2">
        <?php if ($proposals['items'] !== []): ?>
        <button type="button" class="btn btn-sm btn-primary" data-document-action="ai_apply">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i><?= __('Add to this step') ?>
        </button>
        <?php endif; ?>
        <button type="button" class="btn btn-sm btn-outline-secondary" data-document-action="ai_dismiss"><?= __('Dismiss') ?></button>
    </div>
</div>
<script>
document.querySelectorAll('[data-document-action]').forEach(function (btn) {
    btn.addEventListener('click', function () {
        var form = document.querySelector('form[action$="/wizard/<?= (int)$step ?>"]');
        if (!form) return;
        var input = document.createElement('input');
        input.type = 'hidden';
        input.name = '_wizard_action';
        input.value = btn.dataset.documentAction;
        form.appendChild(input);
        // What the step holds so far is kept as it is, complete or not: this is not Next.
        form.noValidate = true;
        form.requestSubmit();
    });
});
</script>
