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
        <?= $this->Form->control('first_name', [
            'type' => 'text',
            'label' => __('First Name'),
            'value' => $v('first_name'),
            'id' => 'first-name',
            'required' => true,
            'autocomplete' => 'given-name',
        ]) ?>
    </div>
    <div class="col-md-6">
        <?= $this->Form->control('last_name', [
            'type' => 'text',
            'label' => __('Last Name'),
            'value' => $v('last_name'),
            'id' => 'last-name',
            'required' => true,
            'autocomplete' => 'family-name',
        ]) ?>
    </div>

    <div class="col-md-6">
        <?= $this->Form->control('email', [
            'type' => 'email',
            'label' => __('Email'),
            'value' => $v('email'),
            'id' => 'email',
            'required' => true,
            'autocomplete' => 'email',
        ]) ?>
    </div>
    <div class="col-md-3">
        <?= $this->Form->control('phone', [
            'type' => 'tel',
            'label' => __('Phone'),
            'value' => $v('phone'),
            'id' => 'phone',
            'autocomplete' => 'tel',
        ]) ?>
    </div>
    <div class="col-md-3">
        <?= $this->Form->control('city', [
            'type' => 'text',
            'label' => __('City'),
            'value' => $v('city'),
            'id' => 'city',
            'autocomplete' => 'address-level2',
        ]) ?>
    </div>
</div>

<div class="d-flex gap-2 mt-4">
    <button type="submit" name="_wizard_action" value="next" class="btn btn-primary">
        <?= __('Next') ?> <i class="bi bi-arrow-right"></i>
    </button>
</div>
<?= $this->Form->end() ?>
