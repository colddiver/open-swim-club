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
            <?= $this->Form->control('first_name', [
                'type' => 'text',
                'label' => ['text' => __('First Name') . ' <span class="text-danger">*</span>', 'escape' => false],
                'value' => $d1['first_name'] ?? '',
                'id' => 'first-name',
                'required' => true,
                'autocomplete' => 'given-name',
            ]) ?>
        </div>
        <div class="col-sm-6">
            <?= $this->Form->control('last_name', [
                'type' => 'text',
                'label' => ['text' => __('Last Name') . ' <span class="text-danger">*</span>', 'escape' => false],
                'value' => $d1['last_name'] ?? '',
                'id' => 'last-name',
                'required' => true,
                'autocomplete' => 'family-name',
            ]) ?>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-sm-6">
            <?= $this->Form->control('date_of_birth', [
                'type' => 'date',
                'label' => __('Date of Birth'),
                'value' => $d1['date_of_birth'] ?? '',
                'max' => date('Y-m-d'),
                'id' => 'date-of-birth',
                'autocomplete' => 'bday',
            ]) ?>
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
            <?= $this->Form->control('club_name', [
                'type' => 'text',
                'label' => __('Club / Team Name'),
                'value' => $d1['club_name'] ?? '',
                'id' => 'club-name',
                'placeholder' => __('e.g. Masters Aquatics'),
            ]) ?>
        </div>
        <div class="col-sm-6">
            <?= $this->Form->control('club_code', [
                'type' => 'text',
                'label' => __('Club Code'),
                'value' => $d1['club_code'] ?? '',
                'id' => 'club-code',
                'maxlength' => '10',
                'placeholder' => __('e.g. MA'),
            ]) ?>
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
