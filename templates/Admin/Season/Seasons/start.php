<?php
/**
 * Season wizard entry screen — start blank or clone an existing season.
 *
 * @var \App\View\AppView $this
 * @var array $seasons  id => "Name (YYYY-MM-DD)" for the template dropdown.
 * @var bool $describes Whether a model is connected to read a description of the changes.
 * @var array<string, mixed> $prepared What the assistant filled in (prepare_season), if anything.
 */
$this->assign('title', __('New Season'));
$hasSeasons = !empty($seasons);
// After a refusal the page shows again with what was posted, the choice of a template included.
// Before anything is posted, what the assistant prepared stands in for it.
$prepared ??= [];
$posted = fn(string $name): string => (string)($this->getRequest()->getData($name) ?? $prepared[$name] ?? '');
$useTemplate = $hasSeasons && $posted('mode') === 'template';
?>
<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card">
            <div class="card-header">
                <span class="card-title"><i class="bi bi-magic"></i> <?= __('New Season') ?></span>
            </div>
            <div class="card-body">
                <p class="text-muted">
                    <?= __('Start from scratch, or use a previous season as a template to pre-fill every step. You can review and edit everything before the season is created.') ?>
                </p>

                <?= $this->Form->create(null, ['url' => '/admin/season/seasons/start']) ?>

                <div class="form-check mb-3">
                    <input class="form-check-input" type="radio" name="mode" id="mode-blank" value="blank"<?= $useTemplate ? '' : ' checked' ?>>
                    <label class="form-check-label" for="mode-blank">
                        <strong><?= __('Start blank') ?></strong>
                        <span class="d-block text-muted small"><?= __('Begin with an empty wizard.') ?></span>
                    </label>
                </div>

                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="mode" id="mode-template" value="template"
                           <?= $hasSeasons ? '' : 'disabled' ?><?= $useTemplate ? ' checked' : '' ?>>
                    <label class="form-check-label" for="mode-template">
                        <strong><?= __('Use a season as a template') ?></strong>
                        <span class="d-block text-muted small">
                            <?= $hasSeasons
                                ? __('Pre-fill all steps from a previous season. Dates shift to the new season automatically.')
                                : __('No existing seasons to use as a template yet.') ?>
                            <?php if ($hasSeasons && $describes): ?>
                            <?= __('You can also describe how the new season differs, and AI changes the template to match.') ?>
                            <?php endif; ?>
                        </span>
                    </label>
                </div>

                <div id="template-options" class="ms-4 mb-3 hidden">
                    <div class="mb-3">
                        <label class="form-label" for="template_season_id"><?= __('Template season') ?></label>
                        <select class="form-select" name="template_season_id" id="template_season_id">
                            <?php foreach ($seasons as $id => $label): ?>
                            <option value="<?= (int)$id ?>"<?= $posted('template_season_id') === (string)$id ? ' selected' : '' ?>><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-sm-6 mb-3">
                            <?= $this->Form->control('start_date', [
                                'type' => 'date',
                                'label' => __('New season start date'),
                                'value' => $posted('start_date'),
                                'id' => 'start_date',
                            ]) ?>
                        </div>
                        <div class="col-sm-6 mb-3">
                            <?= $this->Form->control('end_date', [
                                'type' => 'date',
                                'label' => __('New season end date'),
                                'value' => $posted('end_date'),
                                'id' => 'end_date',
                            ]) ?>
                        </div>
                    </div>
                    <p class="form-text text-muted">
                        <i class="bi bi-info-circle"></i>
                        <?= __('Fee, package and store-deadline dates shift by the same offset as the new start date. Practice and event schedules regenerate for the new season range.') ?>
                    </p>
                    <?php if ($describes): ?>
                    <div class="mb-3">
                        <?= $this->Form->control('description', [
                            'type' => 'textarea',
                            'rows' => 4,
                            'label' => __('Describe the changes (optional)'),
                            'value' => $posted('description'),
                            'placeholder' => __('Masters moves to Tuesday and Thursday 6:00 to 7:30; the novice package goes up to $260; add a summer package at $120 for the Juniors.'),
                        ]) ?>
                        <div class="form-text">
                            <?= __('A model changes the template as you describe, and you see each change before the wizard opens. It is sent the season’s set-up and the club’s groups, pools and fee types by name, never its executives, coaches or members.') ?>
                            <?= $this->Html->link(__('How this works'), '/help/setting-up-a-season') ?>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <?= $this->Html->link(__('Cancel'), '/admin/season/seasons', ['class' => 'btn btn-outline-secondary']) ?>
                    <button type="submit" class="btn btn-primary" id="start-submit"><?= __('Continue') ?> <i class="bi bi-arrow-right"></i></button>
                </div>

                <?= $this->Form->end() ?>
            </div>
        </div>
    </div>
</div>

<style>.hidden { display: none !important; }</style>
<script>
(function () {
    var opts   = document.getElementById('template-options');
    var radios = document.querySelectorAll('input[name="mode"]');
    function sync() {
        var isTpl = document.getElementById('mode-template').checked;
        opts.classList.toggle('hidden', !isTpl);
        document.getElementById('template_season_id').required = isTpl;
        document.getElementById('start_date').required = isTpl;
        document.getElementById('end_date').required = isTpl;
    }
    radios.forEach(function (r) { r.addEventListener('change', sync); });
    sync();
    // Reading a description takes a model a while: say so, and stop a second submit.
    var form = document.getElementById('start-submit').form;
    form.addEventListener('submit', function () {
        var text = document.getElementById('description');
        if (!text || !document.getElementById('mode-template').checked || text.value.trim() === '') return;
        var btn = document.getElementById('start-submit');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status"></span>'
            + <?= json_encode(__('A model is reading the description. This can take a minute.')) ?>;
    });
})();
</script>
