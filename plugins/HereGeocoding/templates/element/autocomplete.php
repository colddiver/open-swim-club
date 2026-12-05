<?php
/**
 * HereGeocoding autocomplete element.
 *
 * Parameters:
 *   $fieldName      string    Form field name for the hidden FK.       Default: 'location_id'
 *   $label          string    Visible label.                           Default: __('Location')
 *   $type           string    'address' or 'place'; a place offers no
 *                             manual-entry fallback. The search itself
 *                             is the same for both.                    Default: 'address'
 *   $required       bool      Whether the field is required.           Default: false
 *   $constrain      bool      Restrict search to base location's
 *                             country (from site_settings).            Default: true
 *   $locationId     int|null  Current location_id (edit forms).        Default: null
 *   $locationTitle  string    Display title for current value.         Default: null
 *   $showUnit       bool      Render an Apartment/Unit input beside the
 *                             address (HERE can't store units).         Default: false
 *   $unitFieldName  string    Form field name for the unit.             Default: 'address_unit'
 *   $unitValue      string    Current unit value (edit forms).          Default: null
 *   $unitLabel      string    Visible label for the unit field.         Default: __('Apartment / Unit')
 *
 * @var \App\View\AppView $this
 */

$fieldName     = $fieldName     ?? 'location_id';
$label         = $label         ?? __('Location');
$type          = $type          ?? 'address';
$required      = $required      ?? false;
$constrain     = $constrain     ?? true;
$locationId    = $locationId    ?? null;
$locationTitle = $locationTitle ?? null;
$showUnit      = $showUnit      ?? false;
$unitFieldName = $unitFieldName ?? 'address_unit';
$unitValue     = $unitValue     ?? null;
$unitLabel     = $unitLabel     ?? __('Apartment / Unit');
// Prefill values for the manual-entry fallback (used when HERE can't find the
// address). Keys: street, city, state, postal_code. Address type only.
$manualDefaults = $manualDefaults ?? [];
$allowManual    = ($type === 'address') && ($allowManual ?? true);

$searchLang = $lang ?? 'en';

$baseCountryCode = '';
if ($constrain) {
    $ss = $siteSettings ?? [];
    $baseCountryCode = $ss['base_location_country_code'] ?? '';
}

// ── Emit helper functions once per page (delegates to geocoder_scripts element) ─
echo $this->element('HereGeocoding.geocoder_scripts');
?>
<div class="here-geocoder-wrapper"
     data-type="<?= h($type) ?>"
     data-lang="<?= h($searchLang) ?>"
     data-country="<?= h($baseCountryCode) ?>">

    <label class="form-label<?= $required ? ' required' : '' ?>">
        <?= h($label) ?>
    </label>

    <div class="input-group">
        <span class="input-group-text text-muted">
            <i class="bi bi-geo-alt"></i>
        </span>
        <input type="text"
               class="form-control here-search-input"
               placeholder="<?= h(__('Start typing to search…')) ?>"
               autocomplete="off"
               value="<?= hd($locationTitle ?? '') ?>">
        <button type="button"
                class="btn btn-outline-secondary here-clear-btn"
                title="<?= h(__('Clear')) ?>"
                <?= empty($locationId) ? 'style="display:none"' : '' ?>>
            <i class="bi bi-x-lg"></i>
        </button>
    </div>
    <div class="small text-danger here-error" role="alert" style="display:none"></div>

    <ul class="here-suggestions list-group position-absolute shadow"
        style="display:none;z-index:1050;min-width:100%;max-height:320px;overflow-y:auto;"></ul>

    <?php if ($allowManual): ?>
        <!-- Manual-entry fallback (shown when HERE can't find the address) -->
        <div class="here-manual mt-2 p-3 border rounded bg-body-tertiary" style="display:none">
            <div class="small text-muted mb-2"><?= __('Enter the address manually:') ?></div>
            <input type="text" class="form-control form-control-sm mb-2 here-manual-street"
                   placeholder="<?= h(__('Street address (e.g. 12 Millstream Road)')) ?>"
                   value="<?= h($manualDefaults['street'] ?? '') ?>" maxlength="150" autocomplete="off">
            <div class="row g-2">
                <div class="col-sm-5">
                    <input type="text" class="form-control form-control-sm here-manual-city"
                           placeholder="<?= h(__('City')) ?>" value="<?= h($manualDefaults['city'] ?? '') ?>"
                           maxlength="80" autocomplete="off">
                </div>
                <div class="col-sm-3">
                    <input type="text" class="form-control form-control-sm here-manual-state"
                           placeholder="<?= h(__('Prov.')) ?>" value="<?= h($manualDefaults['state'] ?? '') ?>"
                           maxlength="20" autocomplete="off">
                </div>
                <div class="col-sm-4">
                    <input type="text" class="form-control form-control-sm here-manual-postal"
                           placeholder="<?= h(__('Postal code')) ?>" value="<?= h($manualDefaults['postal_code'] ?? '') ?>"
                           maxlength="12" autocomplete="off">
                </div>
            </div>
            <div class="mt-2 d-flex gap-2 align-items-center">
                <button type="button" class="btn btn-sm btn-primary here-manual-save">
                    <?= __('Use this address') ?>
                </button>
                <button type="button" class="btn btn-sm btn-link text-muted here-manual-cancel">
                    <?= __('Cancel') ?>
                </button>
                <span class="small text-danger here-manual-error" style="display:none"></span>
            </div>
        </div>
        <div class="mt-1 here-manual-prompt">
            <a href="#" class="small here-manual-toggle"><?= __("Can't find your address? Enter it manually") ?></a>
        </div>
    <?php endif; ?>

    <input type="hidden"
           name="<?= h($fieldName) ?>"
           value="<?= h($locationId ?? '') ?>">

    <?php if ($showUnit): ?>
        <div class="mt-2" style="max-width:240px">
            <label class="form-label small mb-1">
                <?= h($unitLabel) ?>
                <span class="text-muted fw-normal">— <?= __('optional') ?></span>
            </label>
            <input type="text"
                   class="form-control form-control-sm"
                   name="<?= h($unitFieldName) ?>"
                   value="<?= h($unitValue ?? '') ?>"
                   maxlength="20"
                   autocomplete="off"
                   placeholder="<?= h(__('e.g. Apt 4B')) ?>">
        </div>
    <?php endif; ?>
</div>
<script>
(function () {
    var wrap = document.currentScript.previousElementSibling;
    window.hereGeo.init(wrap);
}());
</script>
