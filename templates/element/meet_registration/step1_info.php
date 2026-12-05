<?php
/**
 * Step 1 — Personal information form.
 *
 * Shown after email has been verified.
 *
 * @var \App\View\AppView $this
 * @var array  $wizardData
 * @var array  $swimGenders  [id => name]
 * @var string $wizardBase
 * @var int    $meetId
 * @var string $csrfToken
 */

$email = $wizardData['email'] ?? '';
$d1    = $wizardData['step1'] ?? [];
?>

<div class="alert alert-success py-2 small mb-3">
    <i class="bi bi-check-circle me-1"></i>
    <?= __('Email verified: <strong>{0}</strong>', h($email)) ?>
</div>

<form method="post" action="<?= h($wizardBase) ?>/1">
    <input type="hidden" name="_csrfToken" value="<?= h($csrfToken) ?>">

    <div class="row g-3 mb-3">
        <div class="col-sm-6">
            <label class="form-label" for="first-name"><?= __('First Name') ?> <span class="text-danger">*</span></label>
            <input type="text" name="first_name" id="first-name" class="form-control" required autocomplete="given-name"
                   value="<?= h($d1['first_name'] ?? '') ?>">
        </div>
        <div class="col-sm-6">
            <label class="form-label" for="last-name"><?= __('Last Name') ?> <span class="text-danger">*</span></label>
            <input type="text" name="last_name" id="last-name" class="form-control" required autocomplete="family-name"
                   value="<?= h($d1['last_name'] ?? '') ?>">
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-sm-6">
            <label class="form-label" for="date-of-birth"><?= __('Date of Birth') ?></label>
            <input type="date" max="<?= date('Y-m-d') ?>" name="date_of_birth" id="date-of-birth" class="form-control" autocomplete="bday"
                   value="<?= h($d1['date_of_birth'] ?? '') ?>">
        </div>
        <div class="col-sm-6">
            <label class="form-label" for="swim-gender"><?= __('Swimming Gender Category') ?></label>
            <select name="swim_gender_id" id="swim-gender" class="form-select">
                <option value=""><?= __('— Select —') ?></option>
                <?php foreach ($swimGenders as $gId => $gName): ?>
                <option value="<?= h($gId) ?>"<?= ((string)($d1['swim_gender_id'] ?? '') === (string)$gId) ? ' selected' : '' ?>>
                    <?= h($gName) ?>
                </option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-sm-6">
            <label class="form-label" for="club-name"><?= __('Club / Team Name') ?></label>
            <input type="text" name="club_name" id="club-name" class="form-control"
                   value="<?= h($d1['club_name'] ?? '') ?>" placeholder="<?= __('e.g. Masters Aquatics') ?>">
        </div>
        <div class="col-sm-6">
            <label class="form-label" for="club-code"><?= __('Club Code') ?></label>
            <input type="text" name="club_code" id="club-code" class="form-control" maxlength="10"
                   value="<?= h($d1['club_code'] ?? '') ?>" placeholder="<?= __('e.g. MA') ?>">
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-sm-6">
            <?= $this->Form->control('registration_number', [
                'label' => \App\Service\GoverningBodyName::numberLabel(),
                'value' => $d1['registration_number'] ?? '',
                'maxlength' => 20,
                'required' => false,
                'help' => __('If you have one. It is on your registration with your swimming federation.'),
            ]) ?>
        </div>
    </div>

    <div class="form-check mb-4">
        <input class="form-check-input" type="checkbox" name="is_registered_with_governing_body"
               id="is-registered" value="1"
               <?= !empty($d1['is_registered_with_governing_body']) ? 'checked' : '' ?>>
        <label class="form-check-label" for="is-registered">
            <?= __('I am a registered swimmer with the appropriate national/provincial swimming governing body.') ?>
        </label>
    </div>

    <div class="d-flex gap-2">
        <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
            <?= __('Save & Continue') ?> <i class="bi bi-arrow-right ms-1"></i>
        </button>
    </div>
</form>
