<?php
/**
 * Season wizard entry screen — start blank or clone an existing season.
 *
 * @var \App\View\AppView $this
 * @var array $seasons  id => "Name (YYYY-MM-DD)" for the template dropdown.
 */
$this->assign('title', __('New Season'));
$hasSeasons = !empty($seasons);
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
                    <input class="form-check-input" type="radio" name="mode" id="mode-blank" value="blank" checked>
                    <label class="form-check-label" for="mode-blank">
                        <strong><?= __('Start blank') ?></strong>
                        <span class="d-block text-muted small"><?= __('Begin with an empty wizard.') ?></span>
                    </label>
                </div>

                <div class="form-check mb-2">
                    <input class="form-check-input" type="radio" name="mode" id="mode-template" value="template"
                           <?= $hasSeasons ? '' : 'disabled' ?>>
                    <label class="form-check-label" for="mode-template">
                        <strong><?= __('Use a season as a template') ?></strong>
                        <span class="d-block text-muted small">
                            <?= $hasSeasons
                                ? __('Pre-fill all steps from a previous season. Dates shift to the new season automatically.')
                                : __('No existing seasons to use as a template yet.') ?>
                        </span>
                    </label>
                </div>

                <div id="template-options" class="ms-4 mb-3 hidden">
                    <div class="mb-3">
                        <label class="form-label" for="template_season_id"><?= __('Template season') ?></label>
                        <select class="form-select" name="template_season_id" id="template_season_id">
                            <?php foreach ($seasons as $id => $label): ?>
                            <option value="<?= (int)$id ?>"><?= h($label) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="row">
                        <div class="col-sm-6 mb-3">
                            <label class="form-label" for="start_date"><?= __('New season start date') ?></label>
                            <input type="date" class="form-control" name="start_date" id="start_date">
                        </div>
                        <div class="col-sm-6 mb-3">
                            <label class="form-label" for="end_date"><?= __('New season end date') ?></label>
                            <input type="date" class="form-control" name="end_date" id="end_date">
                        </div>
                    </div>
                    <p class="form-text text-muted">
                        <i class="bi bi-info-circle"></i>
                        <?= __('Fee, package and store-deadline dates shift by the same offset as the new start date. Practice and event schedules regenerate for the new season range.') ?>
                    </p>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <?= $this->Html->link(__('Cancel'), '/admin/season/seasons', ['class' => 'btn btn-outline-secondary']) ?>
                    <button type="submit" class="btn btn-primary"><?= __('Continue') ?> <i class="bi bi-arrow-right"></i></button>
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
})();
</script>
