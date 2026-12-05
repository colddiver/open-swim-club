<?php
/**
 * "Insert link" for the code editors: a label and an address in each language, saved as the two
 * tokens a link needs in one step (BlockEditorController::insertLink()), and the finished
 * `<a href="{{…}}">{{…}}</a>` written where the cursor is.
 *
 * Before this a bilingual link meant two trips to the token library -- one for the wording, one for
 * the address -- each with a key somebody had to invent, then typing both into the markup.
 *
 * @var \App\View\AppView $this
 * @var string $editorVar the global holding the Monaco editor
 * @var string $kind 'widget' | 'theme_block'
 * @var int $id
 * @var array<string> $locales
 */
$locales = $locales ?? ['en'];
$modalId = 'insert-link-modal';
$strings = [
    'failed' => __('The link could not be saved. Please try again.'),
];
?>
<button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#<?= $modalId ?>">
    <i class="bi bi-link-45deg me-1" aria-hidden="true"></i><?= __('Insert link') ?>
</button>

<div class="modal fade" id="<?= $modalId ?>" tabindex="-1" aria-labelledby="<?= $modalId ?>-title" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="<?= $modalId ?>-title"><?= __('Insert a link') ?></h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= __('Close') ?>"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted"><?= __('Type what the link says and where it goes. Both are saved for you, in every language, and the link is written into the HTML where the cursor is.') ?></p>
                <?php foreach ($locales as $i => $locale): ?>
                <?= $this->Form->control("insert_link_label_{$locale}", [
                    'label' => __('Label ({0})', strtoupper($locale)),
                    'id'    => "{$modalId}-label-{$locale}",
                    'data-locale' => $locale,
                    'data-part'   => 'label',
                    'placeholder' => $i === 0 ? __('e.g. Contact us') : '',
                ]) ?>
                <?php endforeach; ?>
                <?php foreach ($locales as $i => $locale): ?>
                <div class="<?= $i > 0 ? 'insert-link-other' : '' ?>">
                    <?= $this->Form->control("insert_link_url_{$locale}", [
                        'label' => __('Address ({0})', strtoupper($locale)),
                        'id'    => "{$modalId}-url-{$locale}",
                        'data-locale' => $locale,
                        'data-part'   => 'url',
                        'placeholder' => $i === 0 ? __('/contact or https://…') : '',
                    ]) ?>
                </div>
                <?php if ($i === 0 && count($locales) > 1): ?>
                <?= $this->Form->control('insert_link_same', [
                    'type'    => 'checkbox',
                    'label'   => __('Same address in every language'),
                    'id'      => "{$modalId}-same",
                    'checked' => true,
                ]) ?>
                <?php endif; ?>
                <?php endforeach; ?>
                <div class="alert alert-danger small d-none" id="<?= $modalId ?>-error"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('Cancel') ?></button>
                <button type="button" class="btn btn-primary" id="<?= $modalId ?>-go"><?= __('Insert') ?></button>
            </div>
        </div>
    </div>
</div>

<script>
(function () {
    var modal  = document.getElementById(<?= json_encode($modalId) ?>);
    var same   = document.getElementById(<?= json_encode($modalId . '-same') ?>);
    var error  = document.getElementById(<?= json_encode($modalId . '-error') ?>);
    var go     = document.getElementById(<?= json_encode($modalId . '-go') ?>);
    var S      = <?= json_encode($strings) ?>;
    if (!modal || !go) { return; }

    function others() {
        modal.querySelectorAll('.insert-link-other').forEach(function (el) {
            el.classList.toggle('d-none', !!(same && same.checked));
        });
    }
    if (same) { same.addEventListener('change', others); }
    others();

    go.addEventListener('click', function () {
        var body = new FormData();
        body.append('kind', <?= json_encode($kind) ?>);
        body.append('id', <?= json_encode((int)$id) ?>);
        body.append('same_url', same && same.checked ? '1' : '');
        modal.querySelectorAll('[data-part]').forEach(function (input) {
            body.append(input.dataset.part + '[' + input.dataset.locale + ']', input.value);
        });
        error.classList.add('d-none');
        go.disabled = true;
        fetch(<?= json_encode($this->Url->build(['controller' => 'BlockEditor', 'action' => 'insertLink', 'prefix' => 'Admin'])) ?>, {
            method: 'POST',
            headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-Token': <?= json_encode($this->request->getAttribute('csrfToken')) ?> },
            body: body
        }).then(function (r) { return r.json(); }).then(function (json) {
            go.disabled = false;
            if (!json.success) {
                error.textContent = json.error || S.failed;
                error.classList.remove('d-none');
                return;
            }
            var editor = window[<?= json_encode($editorVar) ?>];
            if (editor) {
                editor.executeEdits('insert-link', [{
                    range: editor.getSelection(),
                    text: '<a href="{{' + json.url + '}}">{{' + json.text + '}}</a>'
                }]);
                editor.focus();
            }
            modal.querySelectorAll('[data-part]').forEach(function (input) { input.value = ''; });
            bootstrap.Modal.getOrCreateInstance(modal).hide();
            document.dispatchEvent(new CustomEvent('token-picker:created', { detail: { key: json.text, kind: 'text' } }));
            document.dispatchEvent(new CustomEvent('token-picker:created', { detail: { key: json.url, kind: 'url' } }));
        }).catch(function () {
            go.disabled = false;
            error.textContent = S.failed;
            error.classList.remove('d-none');
        });
    });
}());
</script>
