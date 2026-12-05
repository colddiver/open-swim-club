<?php
/**
 * Volunteer Registration Step 1: Personal Information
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

    <div class="col-md-6">
        <label class="form-label required" for="email"><?= __('Email') ?></label>
        <input type="email" name="email" id="email" class="form-control"
               value="<?= h($v('email')) ?>" required autocomplete="email">
    </div>
    <div class="col-md-3">
        <label class="form-label" for="phone"><?= __('Phone') ?></label>
        <input type="tel" name="phone" id="phone" class="form-control"
               value="<?= h($v('phone')) ?>" autocomplete="tel">
    </div>
    <div class="col-md-3">
        <label class="form-label" for="city"><?= __('City') ?></label>
        <input type="text" name="city" id="city" class="form-control"
               value="<?= h($v('city')) ?>" autocomplete="address-level2">
    </div>
</div>

<div class="d-flex gap-2 mt-4">
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
        <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
    </button>
</div>
<?= $this->Form->end() ?>
