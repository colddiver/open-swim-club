<?php
/**
 * Swimmer Registration Step 1: Personal Information
 *
 * @var \App\View\AppView $this
 * @var array $wizardData
 * @var \App\Model\Entity\Meet $meet
 * @var int $step
 * @var string $wizardBase
 */
$d = $wizardData['step1'] ?? [];
$v = fn(string $key, $default = '') => $d[$key] ?? $default;
?>
<?= $this->Form->create(null, ['url' => $wizardBase . '/' . $step, 'method' => 'post']) ?>

<div class="row g-3">
    <div class="col-md-6">
        <label class="form-label required" for="first-name"><?= __('First Name') ?></label>
        <input type="text" name="first_name" id="first-name" class="form-control"
               value="<?= h($v('first_name')) ?>" required autocomplete="given-name">
    </div>
    <div class="col-md-6">
        <label class="form-label required" for="last-name"><?= __('Last Name') ?></label>
        <input type="text" name="last_name" id="last-name" class="form-control"
               value="<?= h($v('last_name')) ?>" required autocomplete="family-name">
    </div>

    <div class="col-md-4">
        <label class="form-label" for="dob"><?= __('Date of Birth') ?></label>
        <input type="date" max="<?= date('Y-m-d') ?>" name="date_of_birth" id="dob" class="form-control"
               value="<?= h($v('date_of_birth')) ?>" autocomplete="bday">
    </div>
    <div class="col-md-4">
        <?php $genders = \Cake\ORM\TableRegistry::getTableLocator()->get('SwimGenders')->listForIndividuals(); ?>
        <label class="form-label" for="gender-id"><?= __('Gender') ?></label>
        <?= $this->Form->select('swim_gender_id', $genders, ['id' => 'gender-id', 'empty' => __('-- Select --'), 'class' => 'form-select', 'value' => $v('swim_gender_id')]) ?>
    </div>
    <div class="col-md-4">
        <label class="form-label required" for="email"><?= __('Email') ?></label>
        <input type="email" name="email" id="email" class="form-control"
               value="<?= h($v('email')) ?>" required autocomplete="email">
    </div>

    <div class="col-12"><hr class="my-1"><p class="fw-semibold small text-muted mb-0"><?= __('Club (optional)') ?></p></div>
    <div class="col-md-8">
        <label class="form-label" for="club-name"><?= __('Club Name') ?></label>
        <input type="text" name="club_name" id="club-name" class="form-control"
               value="<?= h($v('club_name')) ?>" placeholder="<?= __('e.g. Halifax Trojans Swim Club') ?>">
    </div>
    <div class="col-md-4">
        <label class="form-label" for="club-code"><?= __('Club Code') ?></label>
        <input type="text" name="club_code" id="club-code" class="form-control"
               value="<?= h($v('club_code')) ?>" maxlength="10" placeholder="<?= __('e.g. HTSC') ?>">
    </div>
</div>

<div class="d-flex gap-2 mt-4">
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
        <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
    </button>
</div>
<?= $this->Form->end() ?>
