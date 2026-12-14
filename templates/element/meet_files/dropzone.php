<?php
/**
 * One place to drop the host's files, as many at once as there are: the events file (.ev3, .hyv),
 * the meet package (PDF, Word), or the zip either came in. Dropping or choosing files sends the
 * form; `submit` instead leaves that to a button (a form with other fields to fill first).
 *
 * @var \App\View\AppView $this
 * @var string $id      Unique on the page.
 * @var bool|null $submit  Send the form as soon as files are chosen (default true).
 */
$submit ??= true;
$accept = '.zip,.ev3,.hyv,.txt,.pdf,.doc,.docx,.xls,.xlsx';
?>
<div id="<?= h($id) ?>" class="meet-files-drop border rounded p-4 text-center mb-2"
     style="border-style:dashed!important;cursor:pointer;transition:background .15s"
     tabindex="0" role="button"
     aria-label="<?= h(__('Choose the host’s files')) ?>">
    <i class="bi bi-cloud-arrow-up fs-3 text-muted" aria-hidden="true"></i>
    <p class="mb-0 mt-2 small"><?= __('Drop the host’s files here, or click to choose them') ?></p>
    <p class="mb-0 small text-muted"><?= __('Several at once: the events file (.ev3 or .hyv), the meet package (PDF or Word), or the zip they came in.') ?></p>
    <p class="mb-0 mt-2 small fw-semibold d-none" data-names></p>
    <div class="mt-2 d-none" data-busy>
        <span class="spinner-border spinner-border-sm text-primary" role="status"></span>
        <span class="small ms-1 text-muted"><?= __('Uploading…') ?></span>
    </div>
</div>
<?= $this->Form->control('files', [
    'type' => 'file',
    'name' => 'files[]',
    'multiple' => true,
    'accept' => $accept,
    'label' => false,
    'hidden' => true,
    'id' => $id . '-input',
    'templates' => ['inputContainer' => '{{content}}'],
]) ?>
<script>
(function () {
    var zone = document.getElementById(<?= json_encode($id) ?>);
    var input = document.getElementById(<?= json_encode($id . '-input') ?>);
    var autoSubmit = <?= json_encode($submit) ?>;
    function chosen() {
        if (!input.files.length) return;
        var names = zone.querySelector('[data-names]');
        names.textContent = Array.prototype.map.call(input.files, function (f) { return f.name; }).join(', ');
        names.classList.remove('d-none');
        if (autoSubmit) {
            zone.querySelector('[data-busy]').classList.remove('d-none');
            input.form.requestSubmit();
        }
    }
    zone.addEventListener('click', function () { input.click(); });
    zone.addEventListener('keydown', function (e) {
        if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); input.click(); }
    });
    zone.addEventListener('dragover', function (e) { e.preventDefault(); zone.style.background = 'var(--bs-tertiary-bg)'; });
    zone.addEventListener('dragleave', function () { zone.style.background = ''; });
    zone.addEventListener('drop', function (e) {
        e.preventDefault();
        zone.style.background = '';
        if (!e.dataTransfer.files.length) return;
        input.files = e.dataTransfer.files;
        chosen();
    });
    input.addEventListener('change', chosen);
})();
</script>
