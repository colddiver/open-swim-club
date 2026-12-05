<?php
/**
 * Entering times by hand: one event at the top, a time box per swimmer below.
 *
 * For the coach with a clipboard and a pace clock. The swimmers marked present are listed already;
 * anybody else can be added, and saving a time for them marks them present in the lane chosen —
 * which is why a swimmer added here has a lane box and one already present does not. A row left
 * empty is skipped, so a coach works down the list filling in only who swam.
 *
 * Coaches, executives and administrators, from the start of the practice, with no closing time
 * (PracticeAccess::canEnterTimes()). JS-driven fields throughout; the script is
 * practice_times/enter_times_script.
 *
 * @var \App\View\AppView $this
 * @var array<string, string> $strokeLabels
 * @var array<string, string> $variationLabels
 * @var bool $needsCourseSelection
 * @var int  $defaultCourseId
 */
?>
<div class="modal fade" id="enterTimesModal" tabindex="-1" aria-labelledby="enterTimesModalLabel">
    <div class="modal-dialog modal-fullscreen-sm-down modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header py-2">
                <h5 class="modal-title" id="enterTimesModalLabel">
                    <i class="bi bi-pencil-square me-1"></i><?= __('Enter times') ?>
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="<?= h(__('Close')) ?>"></button>
            </div>

            <div class="modal-body">
                <h6 class="fw-semibold"><?= __('What was swum') ?></h6>

                <div class="mb-2">
                    <span class="form-label fw-semibold small d-block"><?= __('Stroke') ?></span>
                    <div class="d-flex flex-wrap gap-2" id="et-strokes" role="radiogroup" aria-label="<?= h(__('Stroke')) ?>">
                        <?php foreach ($strokeLabels as $code => $label): ?>
                        <input type="radio" class="btn-check" name="et-stroke" id="et-stroke-<?= h($code) ?>" value="<?= h($code) ?>">
                        <label class="btn btn-outline-primary btn-sm" for="et-stroke-<?= h($code) ?>"><?= h($label) ?></label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <div class="mb-2" id="et-distance-row" style="display:none">
                    <span class="form-label fw-semibold small d-block"><?= __('Distance') ?></span>
                    <div class="d-flex flex-wrap gap-2" id="et-distances" role="radiogroup" aria-label="<?= h(__('Distance')) ?>"></div>
                </div>

                <?php if ($needsCourseSelection): ?>
                <div class="mb-2">
                    <span class="form-label fw-semibold small d-block"><?= __('Course') ?></span>
                    <div class="d-flex gap-3">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="et-course" id="et-course-sc" value="1"
                                   <?= $defaultCourseId === 1 ? 'checked' : '' ?>>
                            <label class="form-check-label" for="et-course-sc"><?= __('Short Course (25m)') ?></label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="et-course" id="et-course-lc" value="2"
                                   <?= $defaultCourseId === 2 ? 'checked' : '' ?>>
                            <label class="form-check-label" for="et-course-lc"><?= __('Long Course (50m)') ?></label>
                        </div>
                    </div>
                </div>
                <?php else: ?>
                <input type="hidden" id="et-course-fixed" value="<?= h($defaultCourseId) ?>">
                <?php endif; ?>

                <?= $this->element('practice_times/variation_fields', ['prefix' => 'et', 'variationLabels' => $variationLabels]) ?>

                <h6 class="fw-semibold mt-3"><?= __('Times') ?></h6>
                <p class="small text-muted mb-2">
                    <?= __('Type each time as 1:05.32 or 65.32. Leave a swimmer empty if they did not swim it.') ?>
                </p>
                <div id="et-msg-top" class="small mb-2"></div>
                <div id="et-rows" class="list-group mb-2">
                    <div class="list-group-item text-muted small"><?= __('Loading…') ?></div>
                </div>

                <label class="form-label fw-semibold small" for="et-search"><?= __('Add a swimmer') ?></label>
                <div class="input-group">
                    <span class="input-group-text"><i class="bi bi-person-plus"></i></span>
                    <input type="text" id="et-search" class="form-control" autocomplete="off"
                           placeholder="<?= h(__('Search by name…')) ?>">
                </div>
                <div id="et-search-results" class="list-group mt-1" style="display:none"></div>
                <div class="form-text"><?= __('Somebody not marked present yet is marked present, in the lane you choose, when their time is saved.') ?></div>
            </div>

            <div class="modal-footer flex-column align-items-stretch">
                <div id="et-msg" class="small"></div>
                <div class="d-flex gap-2">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal"><?= __('Close') ?></button>
                    <button type="button" class="btn btn-primary flex-fill fw-semibold" id="et-save">
                        <i class="bi bi-floppy me-1"></i><?= __('Save times') ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
