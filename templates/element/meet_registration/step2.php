<?php
/**
 * Step 2 — Meet Package Review.
 *
 * Shows the meet details, sessions, and requires an eligibility acknowledgment.
 *
 * @var \App\View\AppView $this
 * @var object $meet
 * @var array  $wizardData
 * @var string $wizardBase
 * @var int    $meetId
 * @var string $csrfToken
 */
?>
<div class="mb-4">
    <h5 class="fw-semibold"><?= hd($meet->name ?? '') ?></h5>

    <dl class="row mb-3">
        <?php if ($meet->start_datetime): ?>
        <dt class="col-sm-4"><?= __('Start') ?></dt>
        <dd class="col-sm-8"><?= h($meet->start_datetime->i18nFormat([\IntlDateFormatter::LONG, \IntlDateFormatter::SHORT])) ?></dd>
        <?php endif; ?>
        <?php if ($meet->end_datetime): ?>
        <dt class="col-sm-4"><?= __('End') ?></dt>
        <dd class="col-sm-8"><?= h($meet->end_datetime->i18nFormat([\IntlDateFormatter::LONG, \IntlDateFormatter::SHORT])) ?></dd>
        <?php endif; ?>
        <?php if ($meet->registration_deadline): ?>
        <dt class="col-sm-4"><?= __('Registration Deadline') ?></dt>
        <dd class="col-sm-8"><?= h($meet->registration_deadline->i18nFormat([\IntlDateFormatter::LONG, \IntlDateFormatter::SHORT])) ?></dd>
        <?php endif; ?>
        <?php if ($meet->place_type): ?>
        <dt class="col-sm-4"><?= __('Course') ?></dt>
        <dd class="col-sm-8"><?= hd($meet->place_type->name ?? '') ?></dd>
        <?php endif; ?>
    </dl>

    <?php if ($meet->description): ?>
    <div class="border rounded p-3 bg-light mb-3">
        <?= html_entity_decode($meet->description ?? '', ENT_QUOTES | ENT_HTML5, 'UTF-8') ?>
    </div>
    <?php endif; ?>
</div>

<form method="post" action="<?= h($wizardBase) ?>/2">
    <input type="hidden" name="_csrfToken" value="<?= h($csrfToken) ?>">

    <div class="card border-warning mb-4">
        <div class="card-body">
            <div class="form-check">
                <input class="form-check-input" type="checkbox" name="eligible_confirmed"
                       id="eligible" value="1" required
                       <?= !empty($wizardData['step2']['eligible_confirmed']) ? 'checked' : '' ?>>
                <label class="form-check-label fw-semibold" for="eligible">
                    <?= __('I confirm that I am eligible to participate in this meet and that I meet all age, registration, and qualification requirements.') ?>
                </label>
            </div>
        </div>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" name="_wizard_action" value="back" class="btn btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i> <?= __('Back') ?>
        </button>
        <button type="submit" name="_wizard_action" value="next" id="next-btn"
                class="btn btn-primary" disabled>
            <?= __('Continue to Event Selection') ?> <i class="bi bi-arrow-right ms-1"></i>
        </button>
    </div>
</form>

<script>
(function () {
    var checkbox = document.getElementById('eligible');
    var nextBtn  = document.getElementById('next-btn');

    function sync() { nextBtn.disabled = !checkbox.checked; }
    checkbox.addEventListener('change', sync);
    sync();
}());
</script>
