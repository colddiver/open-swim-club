<?php
/**
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \App\Model\Entity\Season|null $previousSeason
 * @var array $configuredLocales
 * @var array $feeTypes
 * @var array $practiceGroups
 */
$saved      = $wizardData['step4'] ?? [];
$s2         = $wizardData['step2'] ?? [];
$seasonStart = $wizardData['step1']['start_date'] ?? '';
$seasonEnd   = $wizardData['step1']['end_date']   ?? '';

// Number of weeks in the season — used to auto-calc weekly<->total practice limits.
$seasonWeeks = 0;
if ($seasonStart && $seasonEnd) {
    try {
        $days = (int)(new \DateTime($seasonStart))->diff(new \DateTime($seasonEnd))->days;
        $seasonWeeks = max(1, (int)ceil($days / 7));
    } catch (\Exception $e) {
        $seasonWeeks = 0;
    }
}

// Build fee type metadata maps
$feeTypeLabels   = [];
$feeTypeAppliesTo = [];
$govFeeTypeIdSet  = []; // governing-body fee type ids (now year-owned)
foreach ($feeTypes ?? [] as $ft) {
    $feeTypeLabels[$ft->id]    = $ft->description ?? $ft->code; // current-locale (find('translations'))
    $feeTypeAppliesTo[$ft->id] = $ft->applies_to; // 'swimmer' | 'coach' | 'club'
    if (!empty($ft->is_governing_body_fee)) {
        $govFeeTypeIdSet[$ft->id] = true;
    }
}

$s2Fees = $s2['fees'] ?? [];

// Only swimmer fees appear in "Included Fees" per package — and never a per-season
// governing-body fee (those are year-owned and injected below), so any stale
// per-season copy left in the session is filtered out to avoid duplicates.
$s2SwimmerFees = array_filter(
    $s2Fees,
    fn($f) => ($feeTypeAppliesTo[$f['fee_type_id'] ?? ''] ?? '') === 'swimmer'
        && empty($govFeeTypeIdSet[$f['fee_type_id'] ?? ''])
);

// Append the governing-body year's swimmer fee(s) as additional includable fees.
// These are year-owned schedules referenced directly via a 'gov:{id}' key (rather
// than a step-2 index), so packages can include them without re-entering them.
$govFeeTypes   = $govFeeTypes ?? [];
$govFeesByType = $govFeesByType ?? [];
foreach ($govFeeTypes as $gft) {
    if (($gft->applies_to ?? '') !== 'swimmer') {
        continue;
    }
    $gsched = $govFeesByType[$gft->id] ?? null;
    if (!$gsched) {
        continue;
    }
    $gkey  = 'gov:' . $gsched->id;
    $entry = ['fee_type_id' => $gft->id, 'amount' => $gsched->amount];
    $s2SwimmerFees[$gkey] = $entry;
    $s2Fees[$gkey]        = $entry;
    if (empty($feeTypeLabels[$gft->id])) {
        $feeTypeLabels[$gft->id] = $gft->description ?? $gft->code;
    }
}

$savedPackages = $saved['packages'] ?? [];

// Split saved packages into swimmer/coach groups — preserve original indices as keys
$savedSwimmerPackages = array_filter($savedPackages, fn($p) => empty($p['is_coach_package']));
$savedCoachPackages   = array_filter($savedPackages, fn($p) => !empty($p['is_coach_package']));

// Next pkgIdx for JS-added rows must be above all saved indices
$nextPkgIdx = count($savedPackages) ?: 0;

/**
 * Render a package card body (PHP helper closure).
 * Returns HTML string for the fields inside a package-row card.
 */
$fmtCurrency = fn($n) => '$' . number_format((float)$n, 2);
$renderCardFields = function(int $pkgIdx, array $pkg, bool $isCoach) use (
    $configuredLocales, $feeTypeLabels, $s2SwimmerFees, $practiceGroups, $seasonStart, $seasonEnd, $fmtCurrency
): void {
    $savedPgIds = array_map('intval', $pkg['practice_group_ids'] ?? []);
?>
<!-- Stable package id so saving updates this package in place instead of
     deleting + recreating it (which would orphan members' registrations). -->
<input type="hidden" name="packages[<?= $pkgIdx ?>][id]" value="<?= h($pkg['id'] ?? '') ?>">
<!-- Names -->
<div class="row">
    <?php foreach ($configuredLocales as $locale): ?>
    <div class="col-md-4">
        <div class="mb-3">
            <label class="form-label" for="pkg-<?= $pkgIdx ?>-name-<?= h($locale) ?>">
                <?= __('Name') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
            </label>
            <input type="text" id="pkg-<?= $pkgIdx ?>-name-<?= h($locale) ?>"
                   name="packages[<?= $pkgIdx ?>][_translations][<?= h($locale) ?>][name]"
                   value="<?= h($pkg['_translations'][$locale]['name'] ?? '') ?>"
                   class="form-control" maxlength="100">
        </div>
    </div>
    <?php endforeach; ?>
</div>
<!-- Descriptions -->
<div class="row">
    <?php foreach ($configuredLocales as $locale): ?>
    <div class="col-md-6">
        <div class="mb-3">
            <label class="form-label" for="pkg-<?= $pkgIdx ?>-desc-<?= h($locale) ?>">
                <?= __('Description') ?> <span class="badge bg-secondary"><?= strtoupper(h($locale)) ?></span>
            </label>
            <textarea id="pkg-<?= $pkgIdx ?>-desc-<?= h($locale) ?>"
                      name="packages[<?= $pkgIdx ?>][_translations][<?= h($locale) ?>][description]"
                      class="form-control rtEditor" rows="2"><?= h($pkg['_translations'][$locale]['description'] ?? '') ?></textarea>
        </div>
    </div>
    <?php endforeach; ?>
</div>
<!-- Row 1: total fee + included fees -->
<div class="row align-items-start">
    <div class="col-md-6">
        <div class="mb-3">
            <label class="form-label fw-semibold" for="pkg-<?= $pkgIdx ?>-fee"><?= __('Total Fee ($)') ?></label>
            <input type="number" id="pkg-<?= $pkgIdx ?>-fee"
                   name="packages[<?= $pkgIdx ?>][fee]"
                   value="<?= h($pkg['fee'] ?? '') ?>"
                   class="form-control pkg-fee-input" min="0" step="0.01" placeholder="0.00">
        </div>
    </div>
    <div class="col-md-6">
        <div class="mb-3">
            <label class="form-label"><?= __('Included Fees (swimmer)') ?></label>
            <?php if (empty($s2SwimmerFees)): ?>
            <p class="text-muted small"><?= __('No swimmer fee schedules defined in step 2.') ?></p>
            <?php else: ?>
            <?php foreach ($s2SwimmerFees as $fi => $fee): ?>
            <div class="form-check">
                <input class="form-check-input fee-schedule-cb" type="checkbox"
                       name="packages[<?= $pkgIdx ?>][fee_schedule_idxs][]"
                       value="<?= $fi ?>"
                       id="pkg-<?= $pkgIdx ?>-fee-<?= $fi ?>"
                       <?= in_array((string)$fi, array_map('strval', $pkg['fee_schedule_idxs'] ?? [])) ? 'checked' : '' ?>>
                <label class="form-check-label" for="pkg-<?= $pkgIdx ?>-fee-<?= $fi ?>">
                    <?= h($feeTypeLabels[$fee['fee_type_id'] ?? ''] ?? 'Fee ' . $fi) ?>
                    — <?= $fmtCurrency($fee['amount'] ?? 0) ?>
                </label>
            </div>
            <?php endforeach; ?>
            <div class="mt-2 small">
                <span class="text-muted"><?= __('Included subtotal:') ?></span>
                <strong class="pkg-included-total">$0.00</strong>
            </div>
            <div class="small">
                <span class="text-muted"><?= __('Club portion:') ?></span>
                <strong class="pkg-club-portion text-primary">$0.00</strong>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php
// Capture the dates + practice-groups cells once; their row placement differs
// between swimmer and coach layouts.
ob_start(); ?>
<label class="form-label"><?= __('Available Dates') ?></label>
<?php if ($seasonStart || $seasonEnd): ?>
<div class="small text-muted mb-1">
    <span class="bi bi-calendar-range" aria-hidden="true"></span>
    <?= __('Season:') ?> <?= h($seasonStart) ?> &rarr; <?= h($seasonEnd) ?>
</div>
<?php endif; ?>
<div class="row g-2">
    <div class="col-6">
        <label class="form-label form-label-sm" for="pkg-<?= $pkgIdx ?>-start"><?= __('From') ?><?php if (!$isCoach): ?> <span class="text-danger">*</span><?php endif; ?></label>
        <input type="date" id="pkg-<?= $pkgIdx ?>-start"
               name="packages[<?= $pkgIdx ?>][available_start_date]"
               value="<?= h($pkg['available_start_date'] ?? '') ?>"
               class="form-control form-control-sm"<?= $isCoach ? '' : ' required' ?>>
    </div>
    <div class="col-6">
        <label class="form-label form-label-sm" for="pkg-<?= $pkgIdx ?>-end"><?= __('Until') ?><?php if (!$isCoach): ?> <span class="text-danger">*</span><?php endif; ?></label>
        <input type="date" id="pkg-<?= $pkgIdx ?>-end"
               name="packages[<?= $pkgIdx ?>][available_end_date]"
               value="<?= h($pkg['available_end_date'] ?? '') ?>"
               class="form-control form-control-sm"<?= $isCoach ? '' : ' required' ?>>
    </div>
</div>
<div class="form-text">
    <?= __('When the package can be bought — it only appears during registration between these dates. This is not the period it covers.') ?>
</div>
<?php $datesBlock = ob_get_clean(); ob_start(); ?>
<div class="mb-3">
    <label class="form-label"><?= __('Coverage Dates') ?></label>
    <div class="row g-2">
        <div class="col-6">
            <label class="form-label form-label-sm mb-0" for="pkg-<?= $pkgIdx ?>-valid-start"><?= __('Covers from') ?></label>
            <input type="date" id="pkg-<?= $pkgIdx ?>-valid-start"
                   name="packages[<?= $pkgIdx ?>][validity_start_date]"
                   value="<?= h($pkg['validity_start_date'] ?? '') ?>"
                   class="form-control form-control-sm pkg-valid-start">
        </div>
        <div class="col-6">
            <label class="form-label form-label-sm mb-0" for="pkg-<?= $pkgIdx ?>-valid-end"><?= __('Covers until') ?></label>
            <input type="date" id="pkg-<?= $pkgIdx ?>-valid-end"
                   name="packages[<?= $pkgIdx ?>][validity_end_date]"
                   value="<?= h($pkg['validity_end_date'] ?? '') ?>"
                   class="form-control form-control-sm pkg-valid-end">
        </div>
    </div>
    <div class="form-text">
        <?= __('Blank = the whole season. Set these when one season is sold as more than one session (a Fall package inside a September-to-June season), so practice counts and attendance are measured over the right window.') ?>
    </div>
</div>
<?php $coverageBlock = ob_get_clean(); ob_start(); ?>
<div class="mb-3">
    <label class="form-label"><?= __('Practice Groups') ?></label>
    <?php if (empty($practiceGroups)): ?>
    <p class="text-muted small"><?= __('No practice groups defined.') ?></p>
    <?php else: ?>
    <?php foreach ($practiceGroups as $pg): ?>
    <div class="form-check">
        <input class="form-check-input" type="checkbox"
               name="packages[<?= $pkgIdx ?>][practice_group_ids][]"
               value="<?= $pg->id ?>"
               id="pkg-<?= $pkgIdx ?>-pg-<?= $pg->id ?>"
               <?= (in_array((int)$pg->id, $savedPgIds) || count($practiceGroups) === 1) ? 'checked' : '' ?>>
        <label class="form-check-label" for="pkg-<?= $pkgIdx ?>-pg-<?= $pg->id ?>">
            <span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:<?= h($pg->color ?? '#aaa') ?>;vertical-align:middle;margin-right:3px"></span>
            <?= h($pg->name) ?>
        </label>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>
<?php $pgBlock = ob_get_clean(); ?>
<?php
// Available To and the practice limits are captured too, so the rows below can
// pair each window with the thing it governs.
ob_start(); ?>
<div class="mb-3">
    <label class="form-label"><?= __('Available To') ?></label>
    <div>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="packages[<?= $pkgIdx ?>][is_for_new_swimmers]"
                   id="pkg-<?= $pkgIdx ?>-isnew-null" value=""
                   <?= ($pkg['is_for_new_swimmers'] ?? '') === '' ? 'checked' : '' ?>>
            <label class="form-check-label" for="pkg-<?= $pkgIdx ?>-isnew-null"><?= __('All members') ?></label>
        </div>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="packages[<?= $pkgIdx ?>][is_for_new_swimmers]"
                   id="pkg-<?= $pkgIdx ?>-isnew-1" value="1"
                   <?= ($pkg['is_for_new_swimmers'] ?? '') === '1' ? 'checked' : '' ?>>
            <label class="form-check-label" for="pkg-<?= $pkgIdx ?>-isnew-1"><?= __('New members') ?></label>
        </div>
        <div class="form-check form-check-inline">
            <input class="form-check-input" type="radio" name="packages[<?= $pkgIdx ?>][is_for_new_swimmers]"
                   id="pkg-<?= $pkgIdx ?>-isnew-0" value="0"
                   <?= ($pkg['is_for_new_swimmers'] ?? '') === '0' ? 'checked' : '' ?>>
            <label class="form-check-label" for="pkg-<?= $pkgIdx ?>-isnew-0"><?= __('Returning members') ?></label>
        </div>
    </div>
    <div class="form-text"><?= __('Who the package is meant for. New members pay the governing-body registration fee; returning members already hold one for this swim year. During registration this recommends a package rather than restricting the list — a swimmer transferring from another club may already be registered, and the club cannot tell.') ?></div>
</div>
<?php $availToBlock = ob_get_clean(); ob_start(); ?>
<div class="mb-3">
    <label class="form-label"><?= __('Practices Included') ?></label>
    <div class="row g-1">
        <div class="col-6">
            <label class="form-label form-label-sm mb-0" for="pkg-<?= $pkgIdx ?>-weekly"><?= __('Per week') ?></label>
            <input type="number" min="0" step="0.01" id="pkg-<?= $pkgIdx ?>-weekly"
                   name="packages[<?= $pkgIdx ?>][weekly_practice_limit]"
                   value="<?= h($pkg['weekly_practice_limit'] ?? '') ?>"
                   class="form-control form-control-sm pkg-weekly-limit" placeholder="&#8734;">
        </div>
        <div class="col-6">
            <label class="form-label form-label-sm mb-0" for="pkg-<?= $pkgIdx ?>-total"><?= __('Total') ?></label>
            <input type="number" min="0" step="0.01" id="pkg-<?= $pkgIdx ?>-total"
                   name="packages[<?= $pkgIdx ?>][total_practice_limit]"
                   value="<?= h($pkg['total_practice_limit'] ?? '') ?>"
                   class="form-control form-control-sm pkg-total-limit" placeholder="&#8734;">
        </div>
    </div>
    <div class="form-text">
        <?= __('Blank = unlimited (all practices). Filling one auto-calculates the other,') ?>
        <span class="pkg-weeks-hint"></span>
    </div>
</div>
<?php $limitsBlock = ob_get_clean(); ?>

<?php if ($isCoach): ?>
<!-- Coach: when the package is on offer, and the groups they may swim with.
     Coach packages have no coverage window — they are not sold by session. -->
<div class="row align-items-start">
    <div class="col-md-6"><?= $datesBlock ?></div>
    <div class="col-md-6"><?= $pgBlock ?></div>
</div>
<?php else: ?>
<!-- Each row pairs a window with what it governs, so the pairing is readable
     across rather than down: when it can be bought / who may buy it, then what
     it covers / how many practices that covers. -->
<div class="row align-items-start">
    <div class="col-md-6"><?= $datesBlock ?></div>
    <div class="col-md-6"><?= $availToBlock ?></div>
</div>
<div class="row align-items-start">
    <div class="col-md-6"><?= $coverageBlock ?></div>
    <div class="col-md-6"><?= $limitsBlock ?></div>
</div>
<div class="row align-items-start">
    <div class="col-md-6"><?= $pgBlock ?></div>
</div>
<?php endif; ?>
<?php
};
?>
<?= $this->Form->create(null, ['url' => ($wizardBase ?? '/seasons/wizard') . '/4', 'id' => 'wizard-step4']) ?>

<?php
// This card is an informational recap of fees defined in step 2 only.
// The governing-body year fee (a 'gov:{id}' key) is injected for package
// inclusion below — it is NOT a step-2 fee, so exclude it here.
$displayS2Fees = array_filter(
    $s2Fees,
    fn($k) => !(is_string($k) && str_starts_with($k, 'gov:')),
    ARRAY_FILTER_USE_KEY
);
?>
<?php if (!empty($displayS2Fees)): ?>
<div class="card border-info mb-3">
    <div class="card-header"><h3 class="card-title mb-0"><?= __('Fee Schedules from Step 2') ?></h3></div>
    <div class="card-body p-0">
        <table class="table table-sm mb-0">
            <thead><tr>
                <th>#</th>
                <th><?= __('Fee Type') ?></th>
                <th><?= __('Applies To') ?></th>
                <th class="text-end"><?= __('Amount') ?></th>
            </tr></thead>
            <tbody>
            <?php foreach ($displayS2Fees as $fi => $fee): ?>
            <tr>
                <td><?= $fi ?></td>
                <td><?= h($feeTypeLabels[$fee['fee_type_id'] ?? ''] ?? ('ID ' . ($fee['fee_type_id'] ?? '?'))) ?></td>
                <td><span class="badge bg-secondary"><?= h($feeTypeAppliesTo[$fee['fee_type_id'] ?? ''] ?? '?') ?></span></td>
                <td class="text-end"><?= $this->Number->currency($fee['amount'] ?? 0) ?></td>
            </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</div>
<?php elseif (empty($s2Fees)): ?>
<?php // Only warn when there are no includable fees at all. A governing-body
      // year fee (gov:* key) still counts — it appears in each package's
      // "Included Fees" list below, so no warning is needed in that case. ?>
<div class="alert alert-info"><?= __('No fee schedules defined in step 2. Packages will have no fees linked. You can go back and add fees.') ?></div>
<?php endif; ?>

<fieldset>
    <legend><?= __('Membership Packages') ?></legend>
    <p class="form-text text-muted"><?= __('Define membership packages available this season. Use the tabs to manage swimmer and coach packages separately.') ?></p>

<?php if (!empty($previousSeason?->membership_packages)): ?>
    <div class="card mb-3">
        <div class="card-header"><h4 class="card-title mb-0"><?= __('Previous Season Packages (click to use as template)') ?></h4></div>
        <div class="card-body">
            <table class="table table-sm table-hover">
                <thead><tr>
                    <?php foreach ($configuredLocales as $reviewLocale): ?>
                    <th><?= __('Name') ?> (<?= strtoupper(h($reviewLocale)) ?>)</th>
                    <?php endforeach; ?>
                    <th><?= __('Type') ?></th>
                    <th><span class="visually-hidden"><?= __('Actions') ?></span></th>
                </tr></thead>
                <tbody>
                <?php foreach ($previousSeason->membership_packages as $pp): ?>
                <tr>
                    <?php foreach ($configuredLocales as $loc): ?>
                    <td><?= h($pp->translation($loc)->name ?? $pp->name) ?></td>
                    <?php endforeach; ?>
                    <td><span class="badge <?= !empty($pp->is_coach_package) ? 'bg-warning text-dark' : 'bg-primary' ?>"><?= !empty($pp->is_coach_package) ? __('Coach') : __('Swimmer') ?></span></td>
                    <td>
                        <button type="button" class="btn btn-sm btn-secondary use-prev-pkg-btn"
                                data-is-coach="<?= !empty($pp->is_coach_package) ? '1' : '0' ?>"
                                data-translations="<?= h(json_encode(array_combine($configuredLocales, array_map(fn($l) => ['name' => $pp->translation($l)->name ?? $pp->name], $configuredLocales)))) ?>"
                                data-start="<?= h($pp->available_start_date ?? '') ?>"
                                data-end="<?= h($pp->available_end_date ?? '') ?>"
                                data-is-for-new="<?= h($pp->is_for_new_swimmers === null ? '' : ($pp->is_for_new_swimmers ? '1' : '0')) ?>">
                            <?= __('Use as template') ?>
                        </button>
                    </td>
                </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

    <!-- ── Tabs ──────────────────────────────────────────────────────────────── -->
    <ul class="nav nav-tabs mb-3" id="pkg-tabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="swimmer-tab" data-bs-toggle="tab"
                    data-bs-target="#swimmer-tab-pane" type="button" role="tab"
                    aria-controls="swimmer-tab-pane" aria-selected="true">
                <span class="bi bi-person-fill" aria-hidden="true"></span>
                <?= __('Swimmer Packages') ?>
                <span class="badge bg-secondary ms-1" id="swimmer-pkg-count"><?= count($savedSwimmerPackages) ?></span>
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="coach-tab" data-bs-toggle="tab"
                    data-bs-target="#coach-tab-pane" type="button" role="tab"
                    aria-controls="coach-tab-pane" aria-selected="false">
                <span class="bi bi-stopwatch-fill" aria-hidden="true"></span>
                <?= __('Coach Packages') ?>
                <span class="badge bg-secondary ms-1" id="coach-pkg-count"><?= count($savedCoachPackages) ?></span>
            </button>
        </li>
    </ul>
    <div class="tab-content" id="pkg-tab-content">

        <!-- ── Swimmer Packages tab ──────────────────────────────────────────── -->
        <div class="tab-pane fade show active" id="swimmer-tab-pane" role="tabpanel" aria-labelledby="swimmer-tab">
            <p class="text-muted small mb-3"><?= __('These packages are displayed to swimmers during registration.') ?></p>

            <div id="swimmer-packages-container">
            <?php foreach ($savedSwimmerPackages as $pkgIdx => $pkg): ?>
            <div class="card card-body bg-light mb-2 package-row" data-pkg-idx="<?= $pkgIdx ?>">
                <input type="hidden" name="packages[<?= $pkgIdx ?>][is_coach_package]" value="0">
                <?php $renderCardFields($pkgIdx, $pkg, false); ?>
                <div class="text-end">
                    <button type="button" class="btn btn-sm btn-danger remove-pkg-btn">
                        <span class="bi bi-x" aria-hidden="true"></span>
                        <?= __('Remove Package') ?>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
            </div>

            <button type="button" class="btn btn-secondary mb-3" id="add-swimmer-pkg-btn">
                <span class="bi bi-plus" aria-hidden="true"></span>
                <?= __('Add Swimmer Package') ?>
            </button>
        </div>

        <!-- ── Coach Packages tab ────────────────────────────────────────────── -->
        <div class="tab-pane fade" id="coach-tab-pane" role="tabpanel" aria-labelledby="coach-tab">
            <div class="alert alert-info">
                <strong><?= __('About Coach Packages') ?></strong><br>
                <?= __('These packages are <em>never</em> shown to swimmers during registration. They allow coaches to train during practices they are not coaching and to compete as club swimmers. Setting coach packages is optional, but will be needed at step 6 if coaches are allowed to swim and compete. Set the price to $0 for a free membership, or a discounted amount for a paid membership.') ?>
            </div>

            <div id="coach-packages-container">
            <?php foreach ($savedCoachPackages as $pkgIdx => $pkg): ?>
            <div class="card card-body bg-light mb-2 package-row" data-pkg-idx="<?= $pkgIdx ?>">
                <input type="hidden" name="packages[<?= $pkgIdx ?>][is_coach_package]" value="1">
                <?php $renderCardFields($pkgIdx, $pkg, true); ?>
                <div class="text-end">
                    <button type="button" class="btn btn-sm btn-danger remove-pkg-btn">
                        <span class="bi bi-x" aria-hidden="true"></span>
                        <?= __('Remove Package') ?>
                    </button>
                </div>
            </div>
            <?php endforeach; ?>
            </div>

            <button type="button" class="btn btn-secondary mb-3" id="add-coach-pkg-btn">
                <span class="bi bi-plus" aria-hidden="true"></span>
                <?= __('Add Coach Package') ?>
            </button>
        </div>

    </div><!-- .tab-content -->
</fieldset>

<div class="mt-3">
    <?= $this->Form->hidden('_wizard_action', ['value' => 'next', 'id' => 'wizard-action']) ?>
    <button type="submit" class="btn btn-secondary me-2"
            formnovalidate onclick="document.getElementById('wizard-action').value='back'">
        <span class="bi bi-chevron-left" aria-hidden="true"></span>
        <?= __('Back') ?>
    </button>
    <button type="submit" class="btn btn-primary">
        <span class="bi bi-chevron-right" aria-hidden="true"></span>
        <?= __('Next: Recurring Events') ?>
    </button>
</div>
<?= $this->Form->end() ?>

<script>
(function () {
    'use strict';

    var configuredLocales  = <?= json_encode($configuredLocales) ?>;
    var swimmerContainer   = document.getElementById('swimmer-packages-container');
    var coachContainer     = document.getElementById('coach-packages-container');
    var swimmerCountBadge  = document.getElementById('swimmer-pkg-count');
    var coachCountBadge    = document.getElementById('coach-pkg-count');
    var pkgIdx             = <?= json_encode($nextPkgIdx) ?>;
    var seasonStart        = <?= json_encode($seasonStart) ?>;
    var seasonEnd          = <?= json_encode($seasonEnd) ?>;
    var seasonWeeks        = <?= json_encode($seasonWeeks) ?>;

    // Practice groups: [{id, name, color}, ...]
    var practiceGroups = <?= json_encode(array_map(fn($pg) => [
        'id'    => $pg->id,
        'name'  => $pg->name ?? '',
        'color' => $pg->color ?? '#aaa',
    ], $practiceGroups ?? [])) ?>;

    // All step-2 fees keyed by their original step-2 index (object, not array)
    var s2Fees        = <?= json_encode($s2Fees) ?>;
    var feeTypeLabels = <?= json_encode($feeTypeLabels) ?>;

    // Only the step-2 indices whose fee type applies_to = 'swimmer'
    var swimmerFeeKeys = <?= json_encode(array_keys($s2SwimmerFees)) ?>;

    function fmt(n) { return '$' + parseFloat(n || 0).toFixed(2); }

    function updateBadges() {
        swimmerCountBadge.textContent = swimmerContainer.querySelectorAll('.package-row').length;
        coachCountBadge.textContent   = coachContainer.querySelectorAll('.package-row').length;
    }

    // ── Recalculate included total and club portion ────────────────────────────
    function recalcPkg(pkgDiv) {
        var includedTotal = 0;
        pkgDiv.querySelectorAll('.fee-schedule-cb:checked').forEach(function (cb) {
            var fi = cb.value; // numeric step-2 index OR 'gov:{id}' for a year fee
            if (s2Fees[fi]) includedTotal += parseFloat(s2Fees[fi].amount || 0);
        });
        var feeVal     = parseFloat(pkgDiv.querySelector('.pkg-fee-input')?.value || 0);
        var clubPortion = Math.max(0, feeVal - includedTotal);
        var inclEl = pkgDiv.querySelector('.pkg-included-total');
        var clubEl = pkgDiv.querySelector('.pkg-club-portion');
        if (inclEl) inclEl.textContent = fmt(includedTotal);
        if (clubEl) clubEl.textContent = fmt(clubPortion);
    }

    // ── Build swimmer-only fee checkboxes HTML ─────────────────────────────────
    function buildFeeCheckboxes(i) {
        if (!swimmerFeeKeys.length) {
            return '<p class="text-muted small">' + <?= json_encode(h(__('No swimmer fee schedules defined in step 2.'))) ?> + '</p>';
        }
        var html = '';
        swimmerFeeKeys.forEach(function (fi) {
            var fee   = s2Fees[fi];
            if (!fee) return;
            var label = feeTypeLabels[fee.fee_type_id] || ('Fee ' + fi);
            html +=
                '<div class="form-check">' +
                '<input class="form-check-input fee-schedule-cb" type="checkbox"' +
                ' name="packages[' + i + '][fee_schedule_idxs][]"' +
                ' value="' + fi + '" id="pkg-' + i + '-fee-' + fi + '">' +
                '<label class="form-check-label" for="pkg-' + i + '-fee-' + fi + '">' +
                escHtml(label) + ' — ' + fmt(fee.amount) +
                '</label></div>';
        });
        html +=
            '<div class="mt-2 small"><span class="text-muted">' + <?= json_encode(h(__('Included subtotal:'))) ?> + '</span> ' +
            '<strong class="pkg-included-total">$0.00</strong></div>' +
            '<div class="small"><span class="text-muted">' + <?= json_encode(h(__('Club portion:'))) ?> + '</span> ' +
            '<strong class="pkg-club-portion text-primary">$0.00</strong></div>';
        return html;
    }

    function buildPracticeGroupCheckboxes(i) {
        if (!practiceGroups.length) {
            return '<p class="text-muted small">' + <?= json_encode(h(__('No practice groups defined.'))) ?> + '</p>';
        }
        var autoCheck = practiceGroups.length === 1;
        var html = '';
        practiceGroups.forEach(function (pg) {
            var dot = '<span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' +
                escHtml(pg.color) + ';vertical-align:middle;margin-right:3px"></span>';
            html +=
                '<div class="form-check">' +
                '<input class="form-check-input" type="checkbox"' +
                ' name="packages[' + i + '][practice_group_ids][]"' +
                ' value="' + pg.id + '" id="pkg-' + i + '-pg-' + pg.id + '"' +
                (autoCheck ? ' checked' : '') + '>' +
                '<label class="form-check-label" for="pkg-' + i + '-pg-' + pg.id + '">' +
                dot + escHtml(pg.name) +
                '</label></div>';
        });
        return html;
    }

    function buildIsForNewRadios(i) {
        return '<div class="form-check form-check-inline">' +
            '<input class="form-check-input" type="radio" name="packages[' + i + '][is_for_new_swimmers]"' +
            ' id="pkg-' + i + '-isnew-null" value="" checked>' +
            '<label class="form-check-label" for="pkg-' + i + '-isnew-null">' + <?= json_encode(h(__('All members'))) ?> + '</label>' +
            '</div>' +
            '<div class="form-check form-check-inline">' +
            '<input class="form-check-input" type="radio" name="packages[' + i + '][is_for_new_swimmers]"' +
            ' id="pkg-' + i + '-isnew-1" value="1">' +
            '<label class="form-check-label" for="pkg-' + i + '-isnew-1">' + <?= json_encode(h(__('New members'))) ?> + '</label>' +
            '</div>' +
            '<div class="form-check form-check-inline">' +
            '<input class="form-check-input" type="radio" name="packages[' + i + '][is_for_new_swimmers]"' +
            ' id="pkg-' + i + '-isnew-0" value="0">' +
            '<label class="form-check-label" for="pkg-' + i + '-isnew-0">' + <?= json_encode(h(__('Returning members'))) ?> + '</label>' +
            '</div>';
    }

    // isCoach=true hides the is_for_new_swimmers radios
    function buildPackageRow(i, isCoach, data) {
        data = data || {};
        var translations = data._translations || {};
        var div = document.createElement('div');
        div.className = 'card card-body bg-light mb-2 package-row';
        div.setAttribute('data-pkg-idx', i);

        var nameInputsHtml = '';
        var descInputsHtml = '';
        configuredLocales.forEach(function (locale) {
            var localeUpper = locale.toUpperCase();
            var tData = translations[locale] || {};
            nameInputsHtml +=
                '<div class="col-md-4"><div class="mb-3">' +
                '<label class="form-label" for="pkg-' + i + '-name-' + locale + '">' + <?= json_encode(h(__('Name'))) ?> + ' <span class="badge bg-secondary">' + localeUpper + '</span></label>' +
                '<input type="text" id="pkg-' + i + '-name-' + locale + '"' +
                ' name="packages[' + i + '][_translations][' + locale + '][name]"' +
                ' value="' + escHtml(tData.name || '') + '" class="form-control" maxlength="100">' +
                '</div></div>';
            descInputsHtml +=
                '<div class="col-md-6"><div class="mb-3">' +
                '<label class="form-label" for="pkg-' + i + '-desc-' + locale + '">' + <?= json_encode(h(__('Description'))) ?> + ' <span class="badge bg-secondary">' + localeUpper + '</span></label>' +
                '<textarea id="pkg-' + i + '-desc-' + locale + '"' +
                ' name="packages[' + i + '][_translations][' + locale + '][description]"' +
                ' class="form-control rtEditor" rows="2"></textarea>' +
                '</div></div>';
        });

        var availToHtml = isCoach
            ? ''
            : '<div class="mb-3"><label class="form-label">' + <?= json_encode(h(__('Available To'))) ?> + '</label><div>' +
              buildIsForNewRadios(i) + '</div>' +
              '<div class="form-text">' + <?= json_encode(h(__('Who the package is meant for. New members pay the governing-body registration fee; returning members already hold one for this swim year. During registration this recommends a package rather than restricting the list — a swimmer transferring from another club may already be registered, and the club cannot tell.'))) ?> + '</div></div>';

        // Coverage dates sit under the availability dates, in the same column.
        var coverageHtml = isCoach ? '' :
            '<div class="mb-3"><label class="form-label">' + <?= json_encode(h(__('Coverage Dates'))) ?> + '</label>' +
            '<div class="row g-2">' +
            '<div class="col-6"><label class="form-label form-label-sm mb-0" for="pkg-' + i + '-valid-start">' + <?= json_encode(h(__('Covers from'))) ?> + '</label>' +
            '<input type="date" id="pkg-' + i + '-valid-start" name="packages[' + i + '][validity_start_date]"' +
            ' value="' + escHtml(data.validity_start_date || '') + '" class="form-control form-control-sm pkg-valid-start"></div>' +
            '<div class="col-6"><label class="form-label form-label-sm mb-0" for="pkg-' + i + '-valid-end">' + <?= json_encode(h(__('Covers until'))) ?> + '</label>' +
            '<input type="date" id="pkg-' + i + '-valid-end" name="packages[' + i + '][validity_end_date]"' +
            ' value="' + escHtml(data.validity_end_date || '') + '" class="form-control form-control-sm pkg-valid-end"></div>' +
            '</div>' +
            '<div class="form-text">' + <?= json_encode(h(__('Blank = the whole season. Set these when one season is sold as more than one session.'))) ?> + '</div></div>';

        var limitsHtml = isCoach ? '' :
            '<div class="mb-3"><label class="form-label">' + <?= json_encode(h(__('Practices Included'))) ?> + '</label>' +
            '<div class="row g-1">' +
            '<div class="col-6"><label class="form-label form-label-sm mb-0" for="pkg-' + i + '-weekly">' + <?= json_encode(h(__('Per week'))) ?> + '</label>' +
            '<input type="number" min="0" step="0.01" id="pkg-' + i + '-weekly" name="packages[' + i + '][weekly_practice_limit]"' +
            ' value="' + escHtml(data.weekly_practice_limit || '') + '" class="form-control form-control-sm pkg-weekly-limit" placeholder="∞"></div>' +
            '<div class="col-6"><label class="form-label form-label-sm mb-0" for="pkg-' + i + '-total">' + <?= json_encode(h(__('Total'))) ?> + '</label>' +
            '<input type="number" min="0" step="0.01" id="pkg-' + i + '-total" name="packages[' + i + '][total_practice_limit]"' +
            ' value="' + escHtml(data.total_practice_limit || '') + '" class="form-control form-control-sm pkg-total-limit" placeholder="∞"></div>' +
            '</div><div class="form-text">' + <?= json_encode(h(__('Blank = unlimited (all practices). Filling one auto-calculates the other,'))) ?> +
            ' <span class="pkg-weeks-hint"></span></div></div>';

        var datesHtml =
            '<label class="form-label">' + <?= json_encode(h(__('Available Dates'))) ?> + '</label>' +
            (seasonStart || seasonEnd
                ? '<div class="small text-muted mb-1"><span class="bi bi-calendar-range" aria-hidden="true"></span> ' + <?= json_encode(h(__('Season:'))) ?> + ' ' + escHtml(seasonStart) + ' &rarr; ' + escHtml(seasonEnd) + '</div>'
                : '') +
            '<div class="row g-2">' +
            '<div class="col-6"><label class="form-label form-label-sm" for="pkg-' + i + '-start">' + <?= json_encode(h(__('From'))) ?> + (isCoach ? '' : ' <span class="text-danger">*</span>') + '</label>' +
            '<input type="date" id="pkg-' + i + '-start" name="packages[' + i + '][available_start_date]"' +
            ' value="' + escHtml(data.available_start_date || '') + '" class="form-control form-control-sm"' + (isCoach ? '' : ' required') + '></div>' +
            '<div class="col-6"><label class="form-label form-label-sm" for="pkg-' + i + '-end">' + <?= json_encode(h(__('Until'))) ?> + (isCoach ? '' : ' <span class="text-danger">*</span>') + '</label>' +
            '<input type="date" id="pkg-' + i + '-end" name="packages[' + i + '][available_end_date]"' +
            ' value="' + escHtml(data.available_end_date || '') + '" class="form-control form-control-sm"' + (isCoach ? '' : ' required') + '></div>' +
            '</div>' +
            '<div class="form-text">' + <?= json_encode(h(__('When the package can be bought — it only appears during registration between these dates. This is not the period it covers.'))) ?> + '</div>';

        var pgCellInner =
            '<div class="mb-3"><label class="form-label">' + <?= json_encode(h(__('Practice Groups'))) ?> + '</label>' +
            buildPracticeGroupCheckboxes(i) + '</div>';

        div.innerHTML =
            '<input type="hidden" name="packages[' + i + '][id]" value="' + escHtml(data.id || '') + '">' +
            '<input type="hidden" name="packages[' + i + '][is_coach_package]" value="' + (isCoach ? '1' : '0') + '">' +
            '<div class="row">' + nameInputsHtml + '</div>' +
            '<div class="row">' + descInputsHtml + '</div>' +
            // Row 1: total fee + included fees
            '<div class="row align-items-start">' +
            '<div class="col-md-6"><div class="mb-3">' +
            '<label class="form-label fw-semibold" for="pkg-' + i + '-fee">' + <?= json_encode(h(__('Total Fee ($)'))) ?> + '</label>' +
            '<input type="number" id="pkg-' + i + '-fee" name="packages[' + i + '][fee]"' +
            ' value="' + escHtml(data.fee || '') + '" class="form-control pkg-fee-input" min="0" step="0.01" placeholder="0.00">' +
            '</div></div>' +
            '<div class="col-md-6"><div class="mb-3">' +
            '<label class="form-label">' + <?= json_encode(h(__('Included Fees (swimmer)'))) ?> + '</label>' +
            buildFeeCheckboxes(i) +
            '</div></div>' +
            '</div>' +
            // Same pairing as the server-rendered rows above: when it can be
            // bought / who may buy it, then what it covers / how many practices.
            (isCoach
                ? '<div class="row align-items-start">' +
                  '<div class="col-md-6">' + datesHtml + '</div>' +
                  '<div class="col-md-6">' + pgCellInner + '</div>' +
                  '</div>'
                : '<div class="row align-items-start">' +
                  '<div class="col-md-6">' + datesHtml + '</div>' +
                  '<div class="col-md-6">' + availToHtml + '</div>' +
                  '</div>' +
                  '<div class="row align-items-start">' +
                  '<div class="col-md-6">' + coverageHtml + '</div>' +
                  '<div class="col-md-6">' + limitsHtml + '</div>' +
                  '</div>' +
                  '<div class="row align-items-start">' +
                  '<div class="col-md-6">' + pgCellInner + '</div>' +
                  '</div>') +
            '<div class="text-end"><button type="button" class="btn btn-sm btn-danger remove-pkg-btn">' +
            '<span class="bi bi-x" aria-hidden="true"></span> ' + <?= json_encode(h(__('Remove Package'))) ?> +
            '</button></div>';

        bindPackageRow(div);
        return div;
    }

    function bindPackageRow(div) {
        div.querySelector('.remove-pkg-btn')?.addEventListener('click', function () {
            div.remove();
            updateBadges();
        });
        div.querySelectorAll('.fee-schedule-cb').forEach(function (cb) {
            cb.addEventListener('change', function () { recalcPkg(div); });
        });
        var feeInput = div.querySelector('.pkg-fee-input');
        if (feeInput) feeInput.addEventListener('input', function () { recalcPkg(div); });
        bindLimitAutoCalc(div);
        recalcPkg(div);
        if (window.MhPickers) window.MhPickers.init(div);
    }

    // Whole weeks between two ISO dates, rounded up, never below 1 — the same
    // rule as App\Lib\PackageValidity::weeksBetween(), so a package saved here
    // and one recalculated server-side agree.
    function weeksBetween(startIso, endIso) {
        var start = Date.parse(startIso), end = Date.parse(endIso);
        if (isNaN(start) || isNaN(end) || end < start) { return 0; }
        return Math.max(1, Math.ceil((end - start) / 86400000 / 7));
    }

    // Weeks this particular package covers. Its own coverage dates when set,
    // otherwise the season's — a season sold as a Fall and a Winter/Spring
    // session must not credit either half with all 42 weeks of the season.
    function packageWeeks(div) {
        var vs = div.querySelector('.pkg-valid-start');
        var ve = div.querySelector('.pkg-valid-end');
        var from = (vs && vs.value) || seasonStart;
        var to   = (ve && ve.value) || seasonEnd;
        return weeksBetween(from, to) || seasonWeeks;
    }

    // Weekly <-> total practice-limit auto-calc (total = weekly x the weeks the
    // package actually covers).
    function bindLimitAutoCalc(div) {
        var weekly = div.querySelector('.pkg-weekly-limit');
        var total  = div.querySelector('.pkg-total-limit');
        if (!weekly || !total) return;

        var hint = div.querySelector('.pkg-weeks-hint');

        function refreshHint() {
            if (!hint) { return; }
            var n = packageWeeks(div);
            hint.textContent = n
                ? <?= json_encode(__('over {0} week(s).')) ?>.replace('{0}', n)
                : '';
        }

        function syncTotal() {
            var n = packageWeeks(div);
            if (!n || weekly.value === '') { return; }
            var w = parseFloat(weekly.value);
            total.value = isNaN(w) ? '' : Math.round(w * n * 100) / 100;
        }

        weekly.addEventListener('input', syncTotal);
        total.addEventListener('input', function () {
            var n = packageWeeks(div);
            if (!n || total.value === '') { return; }
            var t = parseFloat(total.value);
            weekly.value = isNaN(t) ? '' : Math.round(t / n * 100) / 100;
        });

        // Changing the coverage dates rebases the total that was derived from the
        // old window; leaving the stale number there is how a Fall package ended
        // up promising a full year of practices.
        [div.querySelector('.pkg-valid-start'), div.querySelector('.pkg-valid-end')]
            .forEach(function (input) {
                if (!input) { return; }
                input.addEventListener('change', function () { refreshHint(); syncTotal(); });
            });

        refreshHint();
    }

    // Bind existing server-rendered rows
    swimmerContainer.querySelectorAll('.package-row').forEach(bindPackageRow);
    coachContainer.querySelectorAll('.package-row').forEach(bindPackageRow);

    document.getElementById('add-swimmer-pkg-btn').addEventListener('click', function () {
        var newRow = buildPackageRow(pkgIdx, false);
        swimmerContainer.appendChild(newRow);
        pkgIdx++;
        updateBadges();
        if (typeof window.initRteInContainer === 'function') window.initRteInContainer(newRow);
    });

    document.getElementById('add-coach-pkg-btn').addEventListener('click', function () {
        var newRow = buildPackageRow(pkgIdx, true);
        coachContainer.appendChild(newRow);
        pkgIdx++;
        updateBadges();
        if (typeof window.initRteInContainer === 'function') window.initRteInContainer(newRow);
    });

    document.querySelectorAll('.use-prev-pkg-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var translations = {};
            var isCoach = btn.getAttribute('data-is-coach') === '1';
            try { translations = JSON.parse(btn.getAttribute('data-translations')); } catch(e) {}
            var data = {
                _translations:        translations,
                available_start_date: btn.getAttribute('data-start'),
                available_end_date:   btn.getAttribute('data-end'),
                is_for_new_swimmers:  btn.getAttribute('data-is-for-new'),
            };
            var targetContainer = isCoach ? coachContainer : swimmerContainer;
            var newRow = buildPackageRow(pkgIdx, isCoach, data);
            targetContainer.appendChild(newRow);
            pkgIdx++;
            updateBadges();
            // Switch to the appropriate tab
            var tabId = isCoach ? 'coach-tab' : 'swimmer-tab';
            var tabEl = document.getElementById(tabId);
            if (tabEl && typeof bootstrap !== 'undefined') {
                bootstrap.Tab.getOrCreateInstance(tabEl).show();
            }
            if (typeof window.initRteInContainer === 'function') window.initRteInContainer(newRow);
        });
    });

    if (typeof window.initRteInContainer === 'function') {
        window.initRteInContainer(swimmerContainer);
        window.initRteInContainer(coachContainer);
    }
}());
</script>

<?php // Rich-text editor init (incl. quill-table-better) is provided by the shared
      // element below, which exposes window.initRteInContainer() for the package
      // rows added at runtime above. A separate, table-better-less init here caused
      // quill-table-better to crash on list-apply in dynamically-added editors. ?>
<?= $this->element('rich-text-editor') ?>
