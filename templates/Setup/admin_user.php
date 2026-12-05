<?php
/**
 * Setup Step 3 — Admin account creation.
 * @var array $genders   Gender entities from Genders table (may be empty before DB seeded)
 * @var array $formData  Re-populated on validation error
 */
?>
<nav aria-label="<?= __('Setup wizard progress') ?>">
    <div class="wizard-steps mb-4">
        <div class="wizard-step done"><small><?= __('Languages') ?></small></div>
        <div class="wizard-step done"><small><?= __('Site Info') ?></small></div>
        <div class="wizard-step active"><small><?= __('Admin User') ?></small></div>
        <div class="wizard-step"><small><?= __('Complete') ?></small></div>
    </div>
</nav>

<h2><?= __('Create your Administrator Account') ?></h2>
<p class="text-muted">
    <?= __('This account will have full administrative access. You can create other user accounts after setup.') ?>
</p>
<?php if (empty($genders)): ?>
<div class="alert alert-info small">
    <i class="bi bi-info-circle me-1"></i>
    <?= __('Gender options will be available after the database is initialized on the next step. You may leave that field empty for now.') ?>
</div>
<?php endif; ?>

<form method="post" action="<?= $this->Url->build(['action' => 'adminUser']) ?>">
    <?= $this->Form->hidden('_csrfToken', ['value' => $this->request->getAttribute('csrfToken')]) ?>

    <?= $this->element('user_registration', [
        'genders'            => $genders,
        'formData'           => $formData,
        'showLocationFields' => false,  // asked later via HereGeocoder
        'showPrivacyConsent' => false,  // no policy exists yet
        'showPhoto'          => false,
        'isSetupWizard'      => true,
    ]) ?>

    <div class="d-flex justify-content-between mt-3">
        <a href="<?= $this->Url->build(['action' => 'siteInfo']) ?>" class="btn btn-secondary">
            <i class="bi bi-arrow-left me-1"></i><?= __('Back') ?>
        </a>
        <button type="submit" class="btn btn-primary">
            <i class="bi bi-gear me-1" aria-hidden="true"></i>
            <?= __('Run Setup') ?>
        </button>
    </div>
</form>
