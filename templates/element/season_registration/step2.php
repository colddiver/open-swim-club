<?php
/**
 * Step 2 — Membership package & practice group selection.
 *
 * @var \App\View\AppView $this
 * @var object   $season
 * @var iterable $packages   SeasonMembershipPackage entities (with ClubPracticeGroups)
 * @var string   $wizardBase
 * @var array    $wizardData
 * @var bool     $isCoach
 * @var bool     $isLikelyReturning  Best-effort guess used only to recommend a package.
 */
$savedPkgId      = (int)($wizardData['step2']['season_membership_package_id'] ?? 0);
$savedPgId       = (int)($wizardData['step2']['club_practice_group_id'] ?? 0);
$isCoach         = $isCoach ?? false;
$likelyReturning = $isLikelyReturning ?? false;
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/2', 'id' => 'reg-step2']) ?>

<h2 class="h5 fw-semibold mb-3"><?= __('Choose a Membership Package') ?></h2>

<?php if (empty($packages) || !count($packages)): ?>
<div class="alert alert-warning">
    <?= __('No membership packages are currently available for this season. Please check back later or contact the club.') ?>
</div>
<?php else: ?>

<?php if (!$isCoach): ?>
<div class="alert alert-info d-flex gap-2 small">
    <i class="bi bi-info-circle-fill mt-1" aria-hidden="true"></i>
    <div>
        <?php if ($likelyReturning): ?>
        <?= __('Based on your registration history, you likely already hold a valid registration with the swimming governing body for this swim year, so a <strong>returning-swimmer</strong> package is recommended below. If you are registering for the first time, choose a <strong>new-swimmer</strong> package instead.') ?>
        <?php else: ?>
        <?= __('You will likely need to register with the provincial or national swimming governing body for this season, so a <strong>new-swimmer</strong> package is recommended below. If you already hold a valid governing-body registration this swim year (for example, transferring from another club), you may choose a <strong>returning-swimmer</strong> package.') ?>
        <?php endif; ?>
        <?= __('You can select whichever package applies to you.') ?>
    </div>
</div>
<?php endif; ?>

<!-- Package list -->
<div class="d-flex flex-column gap-3 mb-4" id="pkg-list">
<?php foreach ($packages as $pkg): ?>
<?php
    $pgList   = $pkg->club_practice_groups ?? [];
    $hasPg    = count($pgList) > 0;
    $isSelect = ($savedPkgId === (int)$pkg->id);
?>
<label class="card pkg-card<?= $isSelect ? ' border-primary shadow-sm' : '' ?>"
       style="cursor:pointer" for="pkg-<?= $pkg->id ?>">
    <div class="card-body d-flex gap-3 align-items-start py-3">
        <input type="radio" name="season_membership_package_id"
               id="pkg-<?= $pkg->id ?>" value="<?= $pkg->id ?>"
               class="form-check-input mt-1 flex-shrink-0 pkg-radio"
               data-has-groups="<?= $hasPg ? '1' : '0' ?>"
               data-pkg-id="<?= $pkg->id ?>"
               <?= $isSelect ? 'checked' : '' ?>>
        <div class="flex-grow-1">
            <?php
            // Soft eligibility hint (swimmers only). is_for_new_swimmers: null = all,
            // 1 = new-only, 0 = returning-only. Recommend the package matching the
            // swimmer's likely Swim NB status; the others stay selectable.
            $forNew      = $pkg->is_for_new_swimmers;
            $recommended = !$isCoach && $forNew !== null && ((bool)$forNew === !$likelyReturning);
            $caution     = !$isCoach && $forNew !== null && ((bool)$forNew === $likelyReturning);
            ?>
            <div class="fw-semibold">
                <?= hd($pkg->name ?? '') ?>
                <?php if ($recommended): ?>
                <span class="badge text-bg-success ms-1"><i class="bi bi-star-fill" aria-hidden="true"></i> <?= __('Recommended for you') ?></span>
                <?php endif; ?>
            </div>
            <?php if (!empty($pkg->description)): ?>
            <div class="text-muted small mt-1"><?= $pkg->description ?></div>
            <?php endif; ?>
            <?php if ($caution): ?>
            <div class="small text-warning-emphasis mt-1">
                <i class="bi bi-exclamation-triangle" aria-hidden="true"></i>
                <?php if ($forNew): ?>
                <?= __('Includes a governing-body registration fee — choose this only if you are not yet registered with the swimming governing body for this swim year.') ?>
                <?php else: ?>
                <?= __('For swimmers who already hold a valid governing-body registration this swim year — choose only if that applies to you.') ?>
                <?php endif; ?>
            </div>
            <?php endif; ?>
            <?php if ($pkg->fee !== null && $pkg->fee > 0): ?>
            <div class="mt-1 fw-bold text-primary"><?= '$' . number_format((float)$pkg->fee, 2) ?></div>
            <?php elseif ($pkg->fee === null || $pkg->fee == 0): ?>
            <div class="mt-1 badge text-bg-success"><?= __('Free') ?></div>
            <?php endif; ?>

            <?php
            $wkLimit  = $pkg->weekly_practice_limit;
            $totLimit = $pkg->total_practice_limit;
            $fmtLimit = fn($v) => rtrim(rtrim(number_format((float)$v, 2), '0'), '.');

            // A season can be sold as more than one session, so say which part of
            // it this package covers rather than leaving the swimmer to infer it
            // from the package name. Full-season packages say nothing extra.
            $covers = \App\Lib\PackageValidity::hasExplicitWindow($pkg)
                ? \App\Lib\PackageValidity::window($pkg, $season)
                : null;
            ?>
            <?php if ($covers !== null): ?>
            <div class="mt-1 small text-muted">
                <i class="bi bi-calendar-range me-1" aria-hidden="true"></i>
                <?= __('Covers {0} to {1}',
                    h($covers['start']->i18nFormat(\IntlDateFormatter::MEDIUM)),
                    h($covers['end']->i18nFormat(\IntlDateFormatter::MEDIUM))
                ) ?>
            </div>
            <?php endif; ?>
            <?php if ($wkLimit !== null || $totLimit !== null): ?>
            <div class="mt-1 small text-muted">
                <i class="bi bi-calendar-check me-1" aria-hidden="true"></i>
                <?php if ($wkLimit !== null && $totLimit !== null): ?>
                    <?= __('Practices included: {0} a week, {1} in total', $fmtLimit($wkLimit), $fmtLimit($totLimit)) ?>
                <?php elseif ($wkLimit !== null): ?>
                    <?= __('Practices included: {0} a week', $fmtLimit($wkLimit)) ?>
                <?php else: ?>
                    <?= $covers !== null
                        ? __('Practices included over this period: {0}', $fmtLimit($totLimit))
                        : __('Practices included for the season: {0}', $fmtLimit($totLimit)) ?>
                <?php endif; ?>
            </div>
            <?php else: ?>
            <div class="mt-1 small text-muted">
                <i class="bi bi-infinity me-1" aria-hidden="true"></i><?= __('Unlimited practices') ?>
            </div>
            <?php endif; ?>

            <?php if ($hasPg): ?>
            <!-- Practice group selector (shown when this package is selected) -->
            <div class="pkg-pg-section mt-3<?= $isSelect ? '' : ' d-none' ?>"
                 id="pg-section-<?= $pkg->id ?>">
                <label class="form-label small fw-semibold mb-1" for="pg-select-<?= $pkg->id ?>">
                    <?= __('Practice Group') ?>
                    <?= count($pgList) === 1 ? '' : '<span class="text-danger">*</span>' ?>
                </label>
                <select name="practice_group[<?= (int)$pkg->id ?>]"
                        id="pg-select-<?= $pkg->id ?>"
                        class="form-select form-select-sm pg-select"
                        style="max-width:280px"
                        <?= $isSelect && count($pgList) > 1 ? 'required' : '' ?>>
                    <?php if (count($pgList) > 1): ?>
                    <option value=""><?= __('-- Select group --') ?></option>
                    <?php endif; ?>
                    <?php foreach ($pgList as $pg): ?>
                    <option value="<?= $pg->id ?>"
                            <?= ($savedPkgId === (int)$pkg->id && $savedPgId === (int)$pg->id) || count($pgList) === 1 ? 'selected' : '' ?>>
                        <?= hd($pg->name ?? '') ?>
                    </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
        </div>
    </div>
</label>
<?php endforeach; ?>
</div>

<?php endif; ?>

<div class="d-flex gap-2 flex-wrap mt-2">
    <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary" formnovalidate>
        <i class="bi bi-chevron-left me-1"></i><?= __('Back') ?>
    </button>
    <button type="submit" name="_wizard_action" value="save_for_later" class="btn btn-outline-secondary" formnovalidate>
        <i class="bi bi-floppy me-1"></i><?= __('Save for Later') ?>
    </button>
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary ms-auto">
        <?= __('Continue') ?><i class="bi bi-chevron-right ms-1"></i>
    </button>
</div>
<?= $this->Form->end() ?>

<script>
(function () {
    'use strict';
    var radios = document.querySelectorAll('.pkg-radio');
    radios.forEach(function (radio) {
        radio.addEventListener('change', function () {
            // Highlight selected card
            document.querySelectorAll('.pkg-card').forEach(function (c) {
                c.classList.remove('border-primary', 'shadow-sm');
            });
            radio.closest('.pkg-card').classList.add('border-primary', 'shadow-sm');
            // Show/hide practice group sections
            document.querySelectorAll('.pkg-pg-section').forEach(function (sec) {
                sec.classList.add('d-none');
                sec.querySelectorAll('.pg-select').forEach(function (sel) { sel.required = false; });
            });
            if (radio.dataset.hasGroups === '1') {
                var sec = document.getElementById('pg-section-' + radio.dataset.pkgId);
                if (sec) {
                    sec.classList.remove('d-none');
                    sec.querySelectorAll('.pg-select').forEach(function (sel) { sel.required = true; });
                }
            }
        });
    });
}());
</script>
