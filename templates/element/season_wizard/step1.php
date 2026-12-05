<?php
/**
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \App\Model\Entity\Season|null $previousSeason
 * @var array $configuredLocales
 * @var array $liabilityWaivers    [id => label]
 * @var array $governingBodyYears  [id => label]
 */
$saved = $wizardData['step1'] ?? [];
?>
<?= $this->Form->create(null, ['url' => ($wizardBase ?? '/seasons/wizard') . '/1', 'novalidate' => false, 'id' => 'wizard-step1']) ?>
<fieldset>
    <legend><?= __('Season Details') ?></legend>
    <div class="row">
        <?php foreach ($configuredLocales as $locale): ?>
        <div class="col-md-6">
            <div class="mb-3">
                <label class="form-label required">
                    <?= __('Season Name') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                </label>
                <input type="text" name="_translations[<?= h($locale) ?>][name]" class="form-control" maxlength="100"
                       value="<?= h($saved['_translations'][$locale]['name'] ?? '') ?>"
                       required aria-required="true">
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <div class="row">
        <div class="col-md-6">
            <div class="mb-3">
                <label class="form-label required" for="start-date"><?= __('Start Date') ?></label>
                <input type="date" name="start_date" id="start-date" class="form-control"
                       value="<?= h($saved['start_date'] ?? '') ?>" required aria-required="true">
            </div>
        </div>
        <div class="col-md-6">
            <div class="mb-3">
                <label class="form-label required" for="end-date"><?= __('End Date') ?></label>
                <input type="date" name="end_date" id="end-date" class="form-control"
                       value="<?= h($saved['end_date'] ?? '') ?>" required aria-required="true">
            </div>
        </div>
    </div>
</fieldset>

<fieldset>
    <legend><?= __('Descriptions') ?></legend>
    <p class="form-text text-muted"><?= __('These will appear on the season page.') ?></p>
    <div class="row">
        <?php foreach ($configuredLocales as $locale): ?>
        <div class="col-md-6">
            <div class="mb-3">
                <label class="form-label required">
                    <?= __('Description') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
                </label>
                <textarea name="_translations[<?= h($locale) ?>][description]" class="form-control rtEditor" rows="4"
                          required aria-required="true"><?= h($saved['_translations'][$locale]['description'] ?? '') ?></textarea>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</fieldset>

<fieldset>
    <legend><?= __('Liability Waiver') ?></legend>
    <p class="form-text text-muted"><?= __('Select the waiver members must accept during registration. Manage waivers at') ?>
        <?= $this->Html->link(__('Liability Waivers'), '/admin/club/liability-waivers', ['target' => '_blank']) ?>.
    </p>
    <div class="row">
        <div class="col-md-6">
            <div class="mb-3">
                <label class="form-label" for="waiver-select"><?= __('Liability Waiver') ?></label>
                <select name="club_liability_waiver_id" id="waiver-select" class="form-select">
                    <option value=""><?= __('-- None / Skip --') ?></option>
                    <?php foreach ($liabilityWaivers as $wid => $wlabel): ?>
                    <option value="<?= h($wid) ?>"<?= ($saved['club_liability_waiver_id'] ?? '') == $wid ? ' selected' : '' ?>><?= h($wlabel) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
    </div>
</fieldset>

<div class="mt-3">
    <?= $this->Form->hidden('_wizard_action', ['value' => 'next', 'id' => 'wizard-action']) ?>
    <button type="submit" class="btn btn-primary">
        <span class="bi bi-chevron-right" aria-hidden="true"></span>
        <?= __('Next: Fee Schedules') ?>
    </button>
</div>
<?= $this->Form->end() ?>
<?= $this->element('rich-text-editor') ?>
